<?php

namespace Tests\Feature\Transfers;

use App\Models\Borrower;
use App\Models\InterTenantTransfer;
use App\Models\InterTenantTransferStep;
use App\Support\Tenancy\TenantContext;
use App\Support\Transfers\InterTenantTransferLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Concerns\BuildsInterTenantWorld;
use Tests\TestCase;

/**
 * `transfers:backfill-inter-tenant-loans` (ADR-0012 butir 9, G-162, C36), checkpoint 5.5a.
 */
class BackfillInterTenantLoansCommandTest extends TestCase
{
    use BuildsInterTenantWorld, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTenants();
        $this->travelTo('2026-10-12 03:00:00');
    }

    protected function tearDown(): void
    {
        $this->travelBack();

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function borrowerNamed(string $name, array $attributes = []): Borrower
    {
        return Borrower::factory()->create(['tenant_id' => $this->context->id(), 'name' => $name, ...$attributes]);
    }

    private function ledgerCount(): int
    {
        return $this->context->runWithout(fn (): int => InterTenantTransfer::query()->count());
    }

    /**
     * Angka satu baris ringkasan ("Langkah 2: Buku dibuat" atau "akan dibuat") dari keluaran perintah.
     *
     * @return array{marked: int, created: int}
     */
    private function runAndRead(bool $dryRun): array
    {
        Artisan::call('transfers:backfill-inter-tenant-loans', $dryRun ? ['--dry-run' => true] : []);
        $output = Artisan::output();

        preg_match('/Langkah 1: Peminjam (?:akan )?ditandai[ .]*(\d+)/', $output, $marked);
        preg_match('/Langkah 2: Buku (?:akan )?dibuat[ .]*(\d+)/', $output, $created);

        return ['marked' => (int) $marked[1], 'created' => (int) $created[1]];
    }

    public function test_it_backfills_open_internal_loans_selected_by_the_marker_not_by_name(): void
    {
        // Nama sama sekali tidak "Internal", tetapi berpenanda: dipilih menurut penanda.
        $marked = $this->borrowerNamed('Paroki Tetangga', ['internal_tenant_id' => $this->destination->id]);
        // Nama persis, tetapi JP sudah dipegang Peminjam berpenanda aktif: dilaporkan, TIDAK ditandai,
        // sehingga peminjamannya tidak dipilih.
        $plain = $this->borrowerNamed('Internal — Tenant JP');
        $viaMarker = $this->loanFor($this->assetInActiveTenant(), $marked);
        $this->loanFor($this->assetInActiveTenant(), $plain);

        $this->artisan('transfers:backfill-inter-tenant-loans')->assertSuccessful();

        $this->assertNull($plain->fresh()->internal_tenant_id);
        $this->assertSame(1, $this->ledgerCount());
        $this->assertSame($viaMarker->id, InterTenantTransfer::query()->sole()->asset_loan_id);
        $this->assertNotNull(InterTenantTransfer::query()->sole()->backfilled_at);
        $this->assertSame(2, InterTenantTransferStep::query()->count());
    }

    public function test_step_one_marks_exact_names_or_institutions_and_only_reports_the_rest(): void
    {
        $byName = $this->borrowerNamed('Internal — Tenant JP');
        $byInstitution = $this->borrowerNamed('Komunitas Tetangga', ['institution' => 'Internal — Tenant AG']);
        $ascii = $this->borrowerNamed('Internal -- Tenant AG', ['institution' => 'X']);
        $unknown = $this->borrowerNamed('Internal — Tenant ZZ');
        $self = $this->borrowerNamed('Internal — Tenant SY');
        $loose = $this->borrowerNamed('internal tenant jp');
        $conflict = $this->borrowerNamed('Internal — Tenant JP', ['institution' => 'Internal — Tenant AG']);

        $this->artisan('transfers:backfill-inter-tenant-loans')
            ->expectsOutputToContain('Langkah 1: tak cocok (dilaporkan)')
            ->assertSuccessful();

        $this->assertSame($this->destination->id, $byName->fresh()->internal_tenant_id);
        $this->assertSame($this->outsider->id, $byInstitution->fresh()->internal_tenant_id);

        foreach ([$ascii, $unknown, $self, $loose, $conflict] as $notMatched) {
            $this->assertNull($notMatched->fresh()->internal_tenant_id, $notMatched->name);
        }
    }

    public function test_it_is_idempotent_and_skips_closed_loans(): void
    {
        $borrower = $this->internalBorrower();
        $this->loanFor($this->assetInActiveTenant(), $borrower);
        $this->loanFor($this->assetInActiveTenant(), $borrower, true);

        $this->artisan('transfers:backfill-inter-tenant-loans')->assertSuccessful();
        $first = InterTenantTransfer::query()->pluck('id', 'transfer_number')->all();

        $this->artisan('transfers:backfill-inter-tenant-loans')->assertSuccessful();

        $this->assertCount(1, $first);
        $this->assertSame($first, InterTenantTransfer::query()->pluck('id', 'transfer_number')->all());
        $this->assertSame(2, InterTenantTransferStep::query()->count());
        $this->assertSame('SY-BP-2026-0001', array_key_first($first));
    }

    public function test_dry_run_writes_nothing(): void
    {
        $exact = $this->borrowerNamed('Internal — Tenant JP');
        $this->loanFor($this->assetInActiveTenant(), $this->internalBorrower($this->outsider));

        $this->artisan('transfers:backfill-inter-tenant-loans --dry-run')
            ->expectsOutputToContain('Mode --dry-run')
            ->assertSuccessful();

        $this->assertNull($exact->fresh()->internal_tenant_id);
        $this->assertSame(0, $this->ledgerCount());
        $this->assertSame(0, DB::table('inter_tenant_transfer_counters')->count());
    }

    public function test_dry_run_on_legacy_unmarked_data_reports_the_same_counts_as_the_real_run(): void
    {
        // Data lama: belum ada penanda. Dua kandidat untuk JP (hanya satu yang boleh), satu untuk AG.
        $jpByName = $this->borrowerNamed('Internal — Tenant JP');
        $jpByInstitution = $this->borrowerNamed('Zzz Komunitas', ['institution' => 'Internal — Tenant JP']);
        $agByInstitution = $this->borrowerNamed('Komunitas AG', ['institution' => 'Internal — Tenant AG']);
        $this->loanFor($this->assetInActiveTenant(), $jpByName);
        $this->loanFor($this->assetInActiveTenant(), $jpByInstitution);
        $this->loanFor($this->assetInActiveTenant(), $agByInstitution);
        $this->loanFor($this->assetInActiveTenant(), $agByInstitution, true);

        $dry = $this->runAndRead(true);

        $this->assertSame(0, $this->ledgerCount());
        $this->assertSame(0, Borrower::query()->whereNotNull('internal_tenant_id')->count());

        $real = $this->runAndRead(false);

        $this->assertSame(['marked' => 2, 'created' => 2], $dry);
        $this->assertSame($dry, $real);
        $this->assertSame(2, $this->ledgerCount());
        $this->assertNull($jpByInstitution->fresh()->internal_tenant_id);
    }

    public function test_every_tenant_is_processed_with_its_own_context_and_the_previous_one_is_restored(): void
    {
        $this->loanFor($this->assetInActiveTenant(), $this->internalBorrower());

        $this->context->set($this->destination);
        $this->loanFor($this->assetInActiveTenant(), $this->internalBorrower($this->origin));

        $this->context->set($this->outsider);
        $this->artisan('transfers:backfill-inter-tenant-loans')->assertSuccessful();

        $this->assertSame($this->outsider->id, app(TenantContext::class)->id());
        $numbers = $this->context->runWithout(fn (): array => InterTenantTransfer::query()->orderBy('transfer_number')->pluck('transfer_number')->all());
        $this->assertSame(['JP-BP-2026-0001', 'SY-BP-2026-0001'], $numbers);
    }

    public function test_an_initially_empty_context_is_restored_to_empty(): void
    {
        $this->loanFor($this->assetInActiveTenant(), $this->internalBorrower());
        $this->context->forget(false);

        $this->artisan('transfers:backfill-inter-tenant-loans')->assertSuccessful();

        $this->assertFalse(app(TenantContext::class)->has());
        $this->assertSame(1, $this->ledgerCount());
    }

    public function test_one_failing_loan_does_not_stop_the_others_and_the_command_fails(): void
    {
        $borrower = $this->internalBorrower();
        $failing = $this->loanFor($this->assetInActiveTenant(), $borrower);
        $okOne = $this->loanFor($this->assetInActiveTenant(), $borrower);
        $okTwo = $this->loanFor($this->assetInActiveTenant(), $borrower);

        $this->app->bind(InterTenantTransferLedger::class, fn () => new class(app(TenantContext::class), $failing->id) extends InterTenantTransferLedger
        {
            public function __construct(TenantContext $context, private readonly string $failingLoanId)
            {
                parent::__construct($context);
            }

            public function ensureForOpenLoan(string $assetId, string $loanId): ?InterTenantTransfer
            {
                if ($loanId === $this->failingLoanId) {
                    throw new RuntimeException('gagal sengaja');
                }

                return parent::ensureForOpenLoan($assetId, $loanId);
            }
        });

        $this->artisan('transfers:backfill-inter-tenant-loans')
            ->expectsOutputToContain('gagal sengaja')
            ->assertFailed();

        $this->assertEqualsCanonicalizing(
            [$okOne->id, $okTwo->id],
            $this->context->runWithout(fn (): array => InterTenantTransfer::query()->pluck('asset_loan_id')->all()),
        );
    }
}
