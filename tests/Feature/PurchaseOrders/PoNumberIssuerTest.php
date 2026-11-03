<?php

namespace Tests\Feature\PurchaseOrders;

use App\Enums\PurchaseOrderType;
use App\Exceptions\PurchaseOrderException;
use App\Models\PoNumberCounter;
use App\Models\Tenant;
use App\Support\PurchaseOrders\PoNumberIssuer;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Database\Seeders\TenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/**
 * Checkpoint 6.5a, S2 sampai S4 -- penomoran PO (G-194): `{KODE}/PO/{R|I}/{urut 4 digit}/{tahun WIB}`, penghitung
 * per tenant + jenis + tahun, rollback mengembalikan penghitung, dan urutan habis di 9999. Waktu dibekukan (`travelTo`).
 * Pemanggil di dunia nyata memanggil `prepare()` di luar transaksi; di sini RefreshDatabase sudah membungkus test
 * dalam satu transaksi, jadi `prepare()` dipanggil sebelum `DB::transaction()` bersarang (savepoint) milik test.
 */
class PoNumberIssuerTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $sy;

    private Tenant $ag;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(TenantSeeder::class);
        $this->sy = Tenant::query()->where('code', 'SY')->firstOrFail();
        $this->ag = Tenant::query()->where('code', 'AG')->firstOrFail();
        $this->travelTo(CarbonImmutable::parse('2026-10-15 03:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        $this->travelBack();

        parent::tearDown();
    }

    private function issuer(): PoNumberIssuer
    {
        return app(PoNumberIssuer::class);
    }

    private function useTenant(Tenant $tenant): void
    {
        app(TenantContext::class)->set($tenant, remember: false);
    }

    /**
     * @return array{0: string, 1: int, 2: int}
     */
    private function issue(PurchaseOrderType $type): array
    {
        $this->issuer()->prepare($type, PoNumberIssuer::yearNow());
        $issued = DB::transaction(fn () => $this->issuer()->issue($type, PoNumberIssuer::yearNow()));

        return [$issued->poNumber, $issued->year, $issued->sequence];
    }

    public function test_s2_numbers_count_per_tenant_type_and_year(): void
    {
        $this->assertSame('UTC', config('app.timezone'), 'Prasyarat: zona aplikasi UTC, supaya tahun WIB berbeda dari tahun UTC di tes batas.');

        $this->useTenant($this->sy);
        $this->assertSame(['SY/PO/R/0001/2026', 2026, 1], $this->issue(PurchaseOrderType::Rutin));
        $this->assertSame(['SY/PO/R/0002/2026', 2026, 2], $this->issue(PurchaseOrderType::Rutin));
        $this->assertSame(['SY/PO/I/0001/2026', 2026, 1], $this->issue(PurchaseOrderType::Insidental));

        // Penghitung tenant lain berdiri sendiri; tanpa syarat tenant ia akan memakai penghitung SY (0003).
        $this->useTenant($this->ag);
        $this->assertSame(['AG/PO/R/0001/2026', 2026, 1], $this->issue(PurchaseOrderType::Rutin));
        $this->assertSame(3, PoNumberCounter::query()->withoutGlobalScopes()->count());
    }

    public function test_s2_the_year_is_the_wib_year_not_the_utc_year(): void
    {
        $this->useTenant($this->sy);

        // 2026-12-31 17:30 UTC = 2027-01-01 00:30 WIB.
        $this->travelTo(CarbonImmutable::parse('2026-12-31 17:30:00', 'UTC'));
        $this->assertSame(2026, now()->year, 'Prasyarat: tahun UTC masih 2026.');
        $this->assertSame(['SY/PO/R/0001/2027', 2027, 1], $this->issue(PurchaseOrderType::Rutin));

        // Sebelum batas WIB (2026-12-31 16:59 UTC = 23:59 WIB) tahun masih 2026, urutan sendiri.
        $this->travelTo(CarbonImmutable::parse('2026-12-31 16:59:00', 'UTC'));
        $this->assertSame(['SY/PO/R/0001/2026', 2026, 1], $this->issue(PurchaseOrderType::Rutin));
    }

    public function test_s3_a_rolled_back_draft_gives_the_number_back(): void
    {
        $this->useTenant($this->sy);
        $this->issuer()->prepare(PurchaseOrderType::Rutin, PoNumberIssuer::yearNow());

        try {
            DB::transaction(function (): void {
                $this->issuer()->issue(PurchaseOrderType::Rutin, PoNumberIssuer::yearNow());

                throw new RuntimeException('Draft gagal sesudah penghitung naik.');
            });
            $this->fail('Transaksi seharusnya gagal.');
        } catch (RuntimeException) {
            // diharapkan
        }

        $this->assertSame(0, PoNumberCounter::query()->sole()->last_number, 'Rollback harus mengembalikan penghitung.');
        $this->assertSame(['SY/PO/R/0001/2026', 2026, 1], $this->issue(PurchaseOrderType::Rutin));
    }

    public function test_s4_the_sequence_stops_at_9999_with_sequence_exhausted_and_the_counter_does_not_move(): void
    {
        $this->useTenant($this->sy);
        $this->issuer()->prepare(PurchaseOrderType::Rutin, PoNumberIssuer::yearNow());
        PoNumberCounter::query()->update(['last_number' => 9998]);

        $this->assertSame(['SY/PO/R/9999/2026', 2026, 9999], $this->issue(PurchaseOrderType::Rutin));

        try {
            DB::transaction(fn () => $this->issuer()->issue(PurchaseOrderType::Rutin, PoNumberIssuer::yearNow()));
            $this->fail('Nomor ke-10000 tidak boleh terbit.');
        } catch (PurchaseOrderException $e) {
            $this->assertSame(PurchaseOrderException::REASON_SEQUENCE_EXHAUSTED, $e->reason);
        }

        $this->assertSame(9999, PoNumberCounter::query()->sole()->last_number);
        $this->assertSame('Nomor urut PO tahun ini sudah habis (9999). Hubungi Admin.', $this->exhaustedText());
    }

    private function exhaustedText(): string
    {
        return PurchaseOrderException::messageFor(PurchaseOrderException::REASON_SEQUENCE_EXHAUSTED);
    }

    public function test_s3_the_year_computed_once_by_the_caller_survives_a_year_change_between_prepare_and_issue(): void
    {
        $this->useTenant($this->sy);

        // Penulis menghitung tahun SEKALI (23:59 WIB, 31 Des 2026), menyiapkan baris, lalu jam melewati tengah malam WIB.
        $this->travelTo(CarbonImmutable::parse('2026-12-31 16:59:00', 'UTC'));
        $year = PoNumberIssuer::yearNow();
        $this->issuer()->prepare(PurchaseOrderType::Rutin, $year);

        $this->travelTo(CarbonImmutable::parse('2026-12-31 17:01:00', 'UTC'));
        $this->assertSame(2027, PoNumberIssuer::yearNow(), 'Prasyarat: tahun WIB sudah 2027.');
        $issued = DB::transaction(fn () => $this->issuer()->issue(PurchaseOrderType::Rutin, $year));

        $this->assertSame(['SY/PO/R/0001/2026', 2026, 1], [$issued->poNumber, $issued->year, $issued->sequence]);
        $this->assertSame([2026], PoNumberCounter::query()->pluck('year')->all(), 'Tidak boleh lahir baris penghitung 2027.');
    }

    public function test_s3_the_fallback_creates_and_locks_a_row_that_was_not_prepared(): void
    {
        $this->useTenant($this->sy);
        $this->issuer()->prepare(PurchaseOrderType::Rutin, 2026);

        // Tahun 2027 belum disiapkan: jalur cadangan menyisip (INSERT IGNORE) lalu mengunci ulang.
        $issued = DB::transaction(fn () => $this->issuer()->issue(PurchaseOrderType::Rutin, 2027));

        $this->assertSame(['SY/PO/R/0001/2027', 2027, 1], [$issued->poNumber, $issued->year, $issued->sequence]);
        $this->assertEqualsCanonicalizing([2026, 2027], PoNumberCounter::query()->pluck('year')->all());
    }

    public function test_prepare_creates_the_counter_row_with_zero_and_is_idempotent(): void
    {
        $this->useTenant($this->sy);

        $this->issuer()->prepare(PurchaseOrderType::Insidental, PoNumberIssuer::yearNow());
        $this->issuer()->prepare(PurchaseOrderType::Insidental, PoNumberIssuer::yearNow());

        $counter = PoNumberCounter::query()->sole();
        $this->assertSame([PurchaseOrderType::Insidental, 2026, 0, $this->sy->id], [$counter->po_type, $counter->year, $counter->last_number, $counter->tenant_id]);
    }
}
