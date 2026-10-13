<?php

namespace Tests\Feature\Transfers;

use App\Enums\InterTenantTransferStatus as S;
use App\Enums\InterTenantTransferType as T;
use App\Models\InterTenantTransfer;
use App\Support\Transfers\TransferLedgerState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsGrantWorld;
use Tests\TestCase;

/**
 * Rumus tunggal "Dalam Proses Hibah" dan "Tertahan" Hibah (C37, G-171): bentuk per baris, per
 * kueri, dan kolom turunan database harus sepakat untuk setiap kombinasi jenis, status, dan draf.
 */
class GrantLedgerStateTest extends TestCase
{
    use BuildsGrantWorld, RefreshDatabase;

    private const DRAFT = '019a0000-0000-7000-8000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTenants();
    }

    /**
     * Satu baris yang statusnya diubah langsung di database (tanpa penjaga) untuk tiap kombinasi.
     */
    private function force(InterTenantTransfer $row, T $type, S $status, ?string $draft): InterTenantTransfer
    {
        DB::table('inter_tenant_transfers')->where('id', $row->id)->update([
            'type' => $type->value,
            'status' => $status->value,
            'to_draft_id' => $draft,
        ]);

        return InterTenantTransfer::query()->findOrFail($row->id);
    }

    public function test_in_grant_process_agrees_across_row_query_and_the_virtual_column(): void
    {
        $row = $this->grantAt();

        foreach (T::cases() as $type) {
            foreach (S::cases() as $status) {
                $current = $this->force($row, $type, $status, null);
                $expected = $type === T::Hibah && ! in_array($status, [S::Selesai, S::Dibatalkan], true);

                $label = "{$type->value}/{$status->value}";
                $this->assertSame($expected, TransferLedgerState::inGrantProcess($type, $status), $label);
                $this->assertSame($expected, InterTenantTransfer::query()->inGrantProcess()->whereKey($row->id)->exists(), $label);
                $this->assertSame($expected, DB::table('inter_tenant_transfers')->where('id', $row->id)->value('open_grant_asset_id') !== null, "{$label} (kolom turunan)");
                $this->assertSame($expected, $current->type === T::Hibah && TransferLedgerState::inGrantProcess($current->type, $current->status), $label);
            }
        }
    }

    public function test_the_virtual_column_literal_equals_the_state_constant(): void
    {
        $migration = (string) file_get_contents(database_path('migrations/2026_10_12_151510_add_grant_columns_to_inter_tenant_transfers_table.php'));

        $this->assertSame(1, preg_match("/case when type = 'hibah' and status not in \(([^)]*)\) then from_asset_id end/", $migration, $match));
        preg_match_all("/'([a-z_]+)'/", $match[1], $values);

        $this->assertEqualsCanonicalizing(
            array_map(fn (S $s): string => $s->value, TransferLedgerState::GRANT_FINISHED),
            $values[1],
        );
    }

    public function test_held_for_a_grant_is_closed_at_origin_with_an_open_draft_and_not_finished(): void
    {
        $row = $this->grantAt();

        foreach (S::cases() as $status) {
            foreach ([null, self::DRAFT] as $draft) {
                $current = $this->force($row, T::Hibah, $status, $draft);
                $expected = $status === S::DitutupDiAsal && $draft !== null;
                $label = "hibah/{$status->value}/".($draft === null ? 'tanpa draf' : 'draf terbuka');

                $this->assertSame($expected, TransferLedgerState::isHeld(T::Hibah, $status, null, $draft !== null), $label);
                $this->assertSame($expected, TransferLedgerState::isRowHeld($current), $label);
                $this->assertSame($expected, InterTenantTransfer::query()->held()->whereKey($row->id)->exists(), $label);
                $this->assertSame($expected ? S::TerbitDiTujuan : null, $expected ? TransferLedgerState::heldStep($status, T::Hibah) : null, $label);
            }
        }
    }

    public function test_the_grant_held_step_is_the_unfinished_arrival_step(): void
    {
        $this->assertSame(S::TerbitDiTujuan, TransferLedgerState::heldStep(S::DitutupDiAsal, T::Hibah));
        $this->assertNull(TransferLedgerState::heldStep(S::Diajukan, T::Hibah));
        $this->assertNull(TransferLedgerState::heldStep(S::Selesai, T::Hibah));
    }

    public function test_the_loan_formula_is_unchanged_by_the_grant_branch(): void
    {
        $this->assertSame(S::Dikembalikan, TransferLedgerState::heldStep(S::Berjalan, T::Pinjam));
        $this->assertSame(S::Berjalan, TransferLedgerState::heldStep(S::Selesai, T::Pinjam));
        $this->assertTrue(TransferLedgerState::isHeld(T::Pinjam, S::Berjalan, false));
        $this->assertFalse(TransferLedgerState::isHeld(T::Pinjam, S::Berjalan, true));
        // Draf tidak berarti apa pun bagi Pinjam.
        $this->assertFalse(TransferLedgerState::isHeld(T::Pinjam, S::DitutupDiAsal, true, true));

        $row = $this->grantAt();
        $loan = $this->force($row, T::Pinjam, S::DitutupDiAsal, self::DRAFT);
        $this->assertFalse(TransferLedgerState::isRowHeld($loan));
        $this->assertFalse(InterTenantTransfer::query()->held()->whereKey($row->id)->exists());
    }
}
