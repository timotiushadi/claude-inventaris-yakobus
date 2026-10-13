<?php

namespace Tests\Feature\Transfers;

use App\Enums\GrantBaStatus;
use App\Enums\InterTenantTransferStatus as S;
use App\Exceptions\InterTenantTransferException;
use App\Models\InterTenantTransfer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsGrantWorld;
use Tests\TestCase;

/**
 * Matriks penjaga `updating` Buku jenis Hibah (G-171): sisi x kolom x tahap. Setiap sel
 * menyatakan apakah perubahan DITERIMA atau DITOLAK; semuanya lewat `unlocking()`.
 */
class GrantGuardMatrixTest extends TestCase
{
    use BuildsGrantWorld, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTenants();
    }

    private const COLUMN = 'tidak boleh diubah oleh sisi';

    private const STATUS = 'bukan langkah milik sisi';

    private const MAP = 'tidak ada di peta transisi';

    private const TERMINAL = 'berstatus akhir';

    /**
     * Sel matriks: [tahap awal, sisi, perubahan, potongan pesan penolakan (null = DITERIMA), atribut baris awal].
     * Pesan dicocokkan, bukan hanya kelas pengecualian, supaya tiap sel terbukti ditolak OLEH PENJAGA YANG DIMAKSUD.
     *
     * @return iterable<string, array{0: S, 1: string, 2: array<string, mixed>, 3: ?string, 4: array<string, mixed>}>
     */
    public static function cells(): iterable
    {
        $finalBa = ['ba_number' => 'BA/009/2026', 'ba_status' => GrantBaStatus::Final, 'document_path' => 'grants/x/y.pdf'];
        $draftId = '019a0000-0000-7000-8000-000000000001';

        // Tahap Diajukan, sisi asal.
        yield 'diajukan/asal: BA final + ditutup + ruangan + uraian' => [S::Diajukan, 'asal', ['status' => S::DitutupDiAsal, ...$finalBa, 'from_room_text' => 'Ruang Baru', 'item_description' => 'Uraian baru'], null, []];
        yield 'diajukan/asal: batal dengan alasan' => [S::Diajukan, 'asal', ['status' => S::Dibatalkan, 'cancel_reason' => 'Keliru'], null, []];
        yield 'diajukan/asal: batal tanpa alasan' => [S::Diajukan, 'asal', ['status' => S::Dibatalkan], 'batal butuh alasan', []];
        yield 'diajukan/asal: alasan batal tanpa status' => [S::Diajukan, 'asal', ['cancel_reason' => 'Keliru'], 'alasan batal hanya ditulis bersama status dibatalkan', []];
        yield 'diajukan/asal: ditutup tanpa BA' => [S::Diajukan, 'asal', ['status' => S::DitutupDiAsal], 'Ditutup di Asal butuh BA final lengkap', []];
        yield 'diajukan/asal: ditutup dengan BA tetapi tanpa nomor' => [S::Diajukan, 'asal', ['status' => S::DitutupDiAsal, 'ba_status' => GrantBaStatus::Final, 'document_path' => 'grants/x/y.pdf'], 'Ditutup di Asal butuh BA final lengkap', []];
        yield 'diajukan/asal: ruangan saja' => [S::Diajukan, 'asal', ['from_room_text' => 'Ruang Baru'], null, []];
        yield 'diajukan/asal: uraian saja' => [S::Diajukan, 'asal', ['item_description' => 'Uraian baru'], null, []];
        yield 'diajukan/asal: nomor BA tanpa langkah BA final' => [S::Diajukan, 'asal', ['ba_number' => 'BA/1'], 'kolom BA hanya berubah bersama status ditutup_di_asal', []];
        yield 'diajukan/asal: berkas BA tanpa langkah BA final' => [S::Diajukan, 'asal', ['document_path' => 'grants/x/y.pdf'], 'kolom BA hanya berubah bersama status ditutup_di_asal', []];
        yield 'diajukan/asal: ba_status dikosongkan' => [S::Diajukan, 'asal', ['ba_status' => null], 'kolom BA hanya berubah bersama status ditutup_di_asal', []];
        yield 'diajukan/asal: BA final kedua kali (berkas sudah ada)' => [S::Diajukan, 'asal', ['status' => S::DitutupDiAsal, ...$finalBa], 'BA final hanya diunggah sekali', ['document_path' => 'grants/x/lama.pdf']];
        yield 'diajukan/asal: lompat ke selesai' => [S::Diajukan, 'asal', ['status' => S::Selesai], self::MAP, []];
        yield 'diajukan/asal: kolom sisi tujuan' => [S::Diajukan, 'asal', ['to_room_text' => 'Ruang JP'], self::COLUMN, []];

        // Tahap Diajukan, sisi tujuan: tidak boleh menulis apa pun.
        yield 'diajukan/tujuan: status selesai' => [S::Diajukan, 'tujuan', ['status' => S::Selesai], self::MAP, []];
        yield 'diajukan/tujuan: draft penerima' => [S::Diajukan, 'tujuan', ['to_draft_id' => $draftId], 'hasil Terima Hibah hanya ditulis selama Ditutup di Asal', []];
        yield 'diajukan/tujuan: kolom BA' => [S::Diajukan, 'tujuan', ['ba_number' => 'X'], self::COLUMN, []];
        yield 'diajukan/tujuan: batal' => [S::Diajukan, 'tujuan', ['status' => S::Dibatalkan, 'cancel_reason' => 'x'], self::COLUMN, []];

        // Tahap Ditutup di Asal, sisi asal: tidak ada lagi yang boleh diubah.
        yield 'ditutup/asal: batal' => [S::DitutupDiAsal, 'asal', ['status' => S::Dibatalkan, 'cancel_reason' => 'x'], self::MAP, []];
        yield 'ditutup/asal: selesai dengan kolom hasil' => [S::DitutupDiAsal, 'asal', ['status' => S::Selesai, 'to_asset_number' => 'JP-1'], self::COLUMN, []];
        yield 'ditutup/asal: selesai saja, aset tujuan sudah terisi (hanya pemilik langkah yang menolak)' => [S::DitutupDiAsal, 'asal', ['status' => S::Selesai], self::STATUS, ['to_asset_id' => '@asset', 'to_asset_number' => 'JP-I-2026-0001']];
        yield 'ditutup/asal: nomor BA' => [S::DitutupDiAsal, 'asal', ['ba_number' => 'BA/lain'], 'kolom BA hanya berubah bersama status ditutup_di_asal', []];
        yield 'ditutup/asal: ruangan' => [S::DitutupDiAsal, 'asal', ['from_room_text' => 'Lain'], 'ruangan asal dan uraian hanya berubah selama Diajukan', []];
        yield 'ditutup/asal: alasan batal' => [S::DitutupDiAsal, 'asal', ['cancel_reason' => 'x'], 'alasan batal hanya ditulis bersama status dibatalkan', []];
        yield 'ditutup/asal: alasan batal pada Buku dengan BA final lengkap' => [S::DitutupDiAsal, 'asal', ['cancel_reason' => 'x'], 'alasan batal hanya ditulis bersama status dibatalkan', $finalBa];
        yield 'ditutup/asal: draft penerima' => [S::DitutupDiAsal, 'asal', ['to_draft_id' => $draftId], self::COLUMN, []];

        // Tahap Ditutup di Asal, sisi tujuan.
        yield 'ditutup/tujuan: draft penerima' => [S::DitutupDiAsal, 'tujuan', ['to_draft_id' => $draftId], null, []];
        yield 'ditutup/tujuan: ruangan tujuan' => [S::DitutupDiAsal, 'tujuan', ['to_room_text' => 'Ruang JP'], null, []];
        yield 'ditutup/tujuan: selesai tanpa aset' => [S::DitutupDiAsal, 'tujuan', ['status' => S::Selesai], 'Selesai butuh aset tujuan', []];
        yield 'ditutup/tujuan: selesai dengan aset' => [S::DitutupDiAsal, 'tujuan', ['status' => S::Selesai, 'to_asset_number' => 'JP-I-2026-0009', 'to_asset_id' => '@asset'], null, []];
        yield 'ditutup/tujuan: batal' => [S::DitutupDiAsal, 'tujuan', ['status' => S::Dibatalkan, 'cancel_reason' => 'x'], self::MAP, []];
        yield 'ditutup/tujuan: kolom BA' => [S::DitutupDiAsal, 'tujuan', ['ba_number' => 'X'], self::COLUMN, []];
        yield 'ditutup/tujuan: ruangan asal' => [S::DitutupDiAsal, 'tujuan', ['from_room_text' => 'X'], self::COLUMN, []];

        // Status akhir: tidak ada yang boleh berubah.
        foreach ([S::Selesai, S::Dibatalkan] as $terminal) {
            foreach (['asal', 'tujuan'] as $side) {
                yield "{$terminal->value}/{$side}: apa pun" => [$terminal, $side, ['to_room_text' => 'Lain'], self::TERMINAL, []];
                yield "{$terminal->value}/{$side}: mundur" => [$terminal, $side, ['status' => S::Diajukan], self::TERMINAL, []];
            }
        }
    }

    /**
     * @param  array<string, mixed>  $changes
     * @param  array<string, mixed>  $row
     */
    #[DataProvider('cells')]
    public function test_the_guard_matrix(S $original, string $side, array $changes, ?string $rejection, array $row): void
    {
        $resolve = fn ($v) => $v === '@asset' ? $this->assetOf($this->destination)->id : $v;
        $transfer = $this->grantAt($original, array_map($resolve, $row));
        $changes = array_map($resolve, $changes);

        $this->actAs($side === 'asal' ? $this->origin : $this->destination);
        $transfer = InterTenantTransfer::query()->findOrFail($transfer->id);

        if ($rejection === null) {
            $this->writeColumns($transfer, $changes);
            $this->assertSame($changes['status'] ?? $original, $transfer->fresh()->status);

            return;
        }

        $before = $transfer->fresh()->getAttributes();

        try {
            $this->writeColumns($transfer, $changes);
            $this->fail('Perubahan harus ditolak.');
        } catch (InterTenantTransferException $e) {
            $this->assertStringContainsString($rejection, $e->getMessage());
            $this->assertSame($before, InterTenantTransfer::query()->findOrFail($transfer->id)->getAttributes());
        }
    }

    public function test_a_third_tenant_cannot_see_or_write_a_grant(): void
    {
        $transfer = $this->grantAt();
        $this->actAs($this->outsider);

        $this->assertNull(InterTenantTransfer::query()->find($transfer->id));

        // Model basi yang dimuat sebelum pergantian tenant tetap ditolak saat disimpan.
        $this->expectException(InterTenantTransferException::class);
        $this->writeColumns($transfer, ['from_room_text' => 'Curang']);
    }

    public function test_the_bypass_skips_the_side_checks_but_not_the_transition_map(): void
    {
        $transfer = $this->grantAt();

        $this->context->runWithout(fn () => $this->writeColumns($transfer, ['from_room_text' => 'X']));
        $this->assertSame('X', $transfer->fresh()->from_room_text);

        $this->expectException(InterTenantTransferException::class);
        $this->context->runWithout(fn () => $this->writeColumns($transfer, ['status' => S::Selesai]));
    }

    public function test_only_the_origin_tenant_creates_a_grant_parent(): void
    {
        $this->actAs($this->destination);

        $this->expectException(InterTenantTransferException::class);

        InterTenantTransfer::factory()->grant()->create([
            'from_tenant_id' => $this->origin->id,
            'to_tenant_id' => $this->destination->id,
        ]);
    }

    public function test_the_parent_cannot_be_created_between_the_same_tenant(): void
    {
        $this->expectException(InterTenantTransferException::class);

        InterTenantTransfer::factory()->grant()->create([
            'from_tenant_id' => $this->origin->id,
            'to_tenant_id' => $this->origin->id,
        ]);
    }

    public function test_a_loan_row_keeps_its_behaviour(): void
    {
        $loan = InterTenantTransfer::factory()->create([
            'from_tenant_id' => $this->origin->id,
            'to_tenant_id' => $this->destination->id,
            'status' => S::Berjalan,
        ]);

        // Sisi asal: status maju lewat peta (berjalan -> selesai sah).
        $this->writeColumns($loan, ['status' => S::Selesai]);
        $this->assertSame(S::Selesai, $loan->fresh()->status);

        // Status akhir tidak mundur.
        $this->expectException(InterTenantTransferException::class);
        $this->writeColumns($loan, ['status' => S::Berjalan]);
    }

    public function test_a_loan_row_is_not_writable_by_the_destination_or_for_hibah_columns(): void
    {
        $loan = InterTenantTransfer::factory()->create([
            'from_tenant_id' => $this->origin->id,
            'to_tenant_id' => $this->destination->id,
            'status' => S::Berjalan,
        ]);

        foreach ([['tujuan', ['status' => S::Selesai]], ['asal', ['to_room_text' => 'X']], ['asal', ['ba_number' => 'X']]] as [$side, $changes]) {
            $this->actAs($side === 'asal' ? $this->origin : $this->destination);
            $row = InterTenantTransfer::query()->findOrFail($loan->id);

            try {
                $this->writeColumns($row, $changes);
                $this->fail('Harus ditolak.');
            } catch (InterTenantTransferException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(S::Berjalan, $loan->fresh()->status);
    }

    public function test_the_process_columns_are_the_union_of_both_sides(): void
    {
        $union = array_values(array_unique([...InterTenantTransfer::ORIGIN_COLUMNS, ...InterTenantTransfer::DESTINATION_COLUMNS]));

        $this->assertEqualsCanonicalizing($union, InterTenantTransfer::PROCESS_COLUMNS);
    }
}
