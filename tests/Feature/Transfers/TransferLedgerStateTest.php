<?php

namespace Tests\Feature\Transfers;

use App\Enums\InterTenantTransferStatus;
use App\Enums\InterTenantTransferType;
use App\Models\InterTenantTransfer;
use App\Support\Transfers\TransferLedgerState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsInterTenantWorld;
use Tests\TestCase;

/**
 * Rumus tunggal "Tertahan" untuk Pinjam (ADR-0012 butir 7, G-157): bentuk per baris dan
 * bentuk per kueri harus sepakat untuk setiap kombinasi status Buku dan keadaan peminjaman.
 */
class TransferLedgerStateTest extends TestCase
{
    use BuildsInterTenantWorld, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTenants();
    }

    /**
     * @return iterable<string, array{0: InterTenantTransferStatus, 1: bool, 2: bool}>
     */
    public static function combinations(): iterable
    {
        foreach (InterTenantTransferStatus::cases() as $status) {
            foreach ([true, false] as $loanOpen) {
                $held = ($status === InterTenantTransferStatus::Berjalan && ! $loanOpen)
                    || ($status === InterTenantTransferStatus::Selesai && $loanOpen);

                yield "{$status->value} / ".($loanOpen ? 'terbuka' : 'ditutup') => [$status, $loanOpen, $held];
            }
        }
    }

    #[DataProvider('combinations')]
    public function test_row_and_query_forms_agree_with_the_formula(InterTenantTransferStatus $status, bool $loanOpen, bool $expected): void
    {
        $asset = $this->assetInActiveTenant();
        $borrower = $this->internalBorrower();
        $loan = $this->loanFor($asset, $borrower, ! $loanOpen);
        $transfer = InterTenantTransfer::factory()->create([
            'from_tenant_id' => $this->origin->id,
            'to_tenant_id' => $this->destination->id,
            'from_asset_id' => $asset->id,
            'asset_loan_id' => $loan->id,
            'status' => $status,
        ]);

        $this->assertSame($expected, TransferLedgerState::isHeld($transfer->type, $status, $loanOpen));
        $this->assertSame($expected, TransferLedgerState::isRowHeld($transfer->fresh()));
        $this->assertSame($expected, InterTenantTransfer::query()->held()->whereKey($transfer->id)->exists());

        // Sisi tujuan tidak melihat peminjaman (TenantScope), tetapi turunannya sama.
        $this->context->set($this->destination);
        $this->assertSame($expected, InterTenantTransfer::query()->held()->whereKey($transfer->id)->exists());
    }

    public function test_an_overdue_open_loan_with_a_running_row_is_not_held(): void
    {
        $asset = $this->assetInActiveTenant();
        $loan = $this->loanFor($asset, $this->internalBorrower(), false, [
            'loan_date' => '2020-01-01',
            'planned_return_date' => '2020-02-01',
        ]);
        $transfer = InterTenantTransfer::factory()->create([
            'from_tenant_id' => $this->origin->id,
            'to_tenant_id' => $this->destination->id,
            'from_asset_id' => $asset->id,
            'asset_loan_id' => $loan->id,
            'status' => InterTenantTransferStatus::Berjalan,
        ]);

        $this->assertFalse(TransferLedgerState::isRowHeld($transfer->fresh()));
        $this->assertFalse(InterTenantTransfer::query()->held()->exists());
    }

    public function test_a_row_without_a_loan_and_a_hibah_row_are_never_held(): void
    {
        $withoutLoan = InterTenantTransfer::factory()->create([
            'from_tenant_id' => $this->origin->id,
            'to_tenant_id' => $this->destination->id,
            'status' => InterTenantTransferStatus::Berjalan,
        ]);
        $hibah = InterTenantTransfer::factory()->create([
            'from_tenant_id' => $this->origin->id,
            'to_tenant_id' => $this->destination->id,
            'type' => InterTenantTransferType::Hibah,
            'status' => InterTenantTransferStatus::Berjalan,
        ]);

        $this->assertFalse(TransferLedgerState::isRowHeld($withoutLoan));
        $this->assertFalse(TransferLedgerState::isHeld(InterTenantTransferType::Hibah, InterTenantTransferStatus::Berjalan, false));
        $this->assertFalse(TransferLedgerState::isRowHeld($hibah));
        $this->assertSame(0, InterTenantTransfer::query()->held()->count());
    }

    public function test_the_held_query_stays_inside_the_side_scope(): void
    {
        $asset = $this->assetInActiveTenant();
        $loan = $this->loanFor($asset, $this->internalBorrower(), true);
        InterTenantTransfer::factory()->create([
            'from_tenant_id' => $this->origin->id,
            'to_tenant_id' => $this->destination->id,
            'from_asset_id' => $asset->id,
            'asset_loan_id' => $loan->id,
            'status' => InterTenantTransferStatus::Berjalan,
        ]);

        $this->context->set($this->outsider);

        $this->assertSame(0, InterTenantTransfer::query()->held()->count());
    }
}
