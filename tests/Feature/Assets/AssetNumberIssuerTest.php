<?php

namespace Tests\Feature\Assets;

use App\Exceptions\AssetNumberException;
use App\Exceptions\TenantContextMissingException;
use App\Models\AssetNumberCounter;
use App\Models\MasterCategory;
use App\Models\Tenant;
use App\Support\Assets\AssetNumberIssuer;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/**
 * Checkpoint 4.1 -- penomoran aset `[TENANT]-[KATEGORI]-[URUT 6 digit]-[TAHUN]`
 * (FR-04, BR-12, BR-13, BR-14, BR-173, ADR-0007 D-06). Keamanan terhadap dua
 * pencatat bersamaan diuji terpisah di {@see AssetNumberConcurrencyTest}
 * karena butuh MySQL sungguhan.
 */
class AssetNumberIssuerTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private MasterCategory $category;

    private AssetNumberIssuer $issuer;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-09-25 10:00:00');

        $this->tenant = Tenant::factory()->create(['code' => 'SY']);
        $this->category = MasterCategory::factory()->create(['code' => '070']);
        app(TenantContext::class)->set($this->tenant);
        $this->issuer = app(AssetNumberIssuer::class);
    }

    public function test_the_first_number_follows_the_official_format(): void
    {
        $this->assertSame('SY-070-000001-2026', $this->issuer->issue($this->category, 2026));
    }

    public function test_numbers_run_in_sequence_within_one_tenant_and_category(): void
    {
        $this->assertSame('SY-070-000001-2026', $this->issuer->issue($this->category, 2026));
        $this->assertSame('SY-070-000002-2024', $this->issuer->issue($this->category, 2024));
        $this->assertSame('SY-070-000003-2026', $this->issuer->issue($this->category, 2026));
    }

    public function test_each_category_has_its_own_sequence(): void
    {
        $other = MasterCategory::factory()->create(['code' => '080']);

        $this->issuer->issue($this->category, 2026);

        $this->assertSame('SY-080-000001-2026', $this->issuer->issue($other, 2026));
    }

    public function test_each_tenant_has_its_own_sequence_for_the_same_category(): void
    {
        $this->issuer->issue($this->category, 2026);
        $this->issuer->issue($this->category, 2026);

        app(TenantContext::class)->set(Tenant::factory()->create(['code' => 'AG']));

        $this->assertSame('AG-070-000001-2026', $this->issuer->issue($this->category, 2026));
    }

    public function test_an_empty_or_implausible_acquisition_year_falls_back_to_the_recording_year(): void
    {
        foreach ([null, 1949, 2027] as $year) {
            $this->assertStringEndsWith('-2026', $this->issuer->issue($this->category, $year));
        }
    }

    public function test_the_earliest_plausible_year_is_kept(): void
    {
        $this->assertStringEndsWith('-1950', $this->issuer->issue($this->category, 1950));
    }

    public function test_a_number_that_was_issued_and_then_abandoned_is_never_reused(): void
    {
        $abandoned = $this->issuer->issue($this->category, 2026);
        // Aset yang memakai nomor itu batal dibuat: penghitung tidak boleh mundur.
        $next = $this->issuer->issue($this->category, 2026);

        $this->assertSame('SY-070-000001-2026', $abandoned);
        $this->assertSame('SY-070-000002-2026', $next);
        $this->assertSame(2, AssetNumberCounter::query()->sole()->last_number);
    }

    public function test_a_number_issued_inside_a_rolled_back_transaction_leaves_no_gap(): void
    {
        try {
            DB::transaction(function (): void {
                $this->issuer->issue($this->category, 2026);

                throw new RuntimeException('finalisasi gagal');
            });
        } catch (RuntimeException) {
            // diharapkan
        }

        $this->assertSame('SY-070-000001-2026', $this->issuer->issue($this->category, 2026));
    }

    public function test_preparing_a_counter_does_not_consume_a_number(): void
    {
        $this->issuer->prepare($this->category, $this->category);

        $this->assertSame(0, AssetNumberCounter::query()->sole()->last_number);

        // Memanggil lagi tidak membuat baris kedua dan tidak menggeser nomor.
        $this->issuer->prepare($this->category);
        $this->assertSame(1, AssetNumberCounter::query()->count());
        $this->assertSame('SY-070-000001-2026', $this->issuer->issue($this->category, 2026));
    }

    public function test_issuing_inside_a_transaction_without_preparation_still_creates_the_counter(): void
    {
        $this->assertSame(0, AssetNumberCounter::query()->count());

        $number = DB::transaction(fn (): string => $this->issuer->issue($this->category, 2026));

        $this->assertSame('SY-070-000001-2026', $number);
        $this->assertSame(1, AssetNumberCounter::query()->sole()->last_number);
    }

    public function test_locking_counters_creates_missing_rows_without_consuming_numbers(): void
    {
        $other = MasterCategory::factory()->create(['code' => '080']);

        DB::transaction(fn () => $this->issuer->lockCounters($other, $this->category, $other));

        $this->assertSame(2, AssetNumberCounter::query()->count());
        $this->assertSame(0, (int) AssetNumberCounter::query()->sum('last_number'));
    }

    public function test_a_sub_category_is_refused_because_only_the_parent_has_a_code(): void
    {
        $sub = MasterCategory::factory()->sub($this->category)->create();

        $this->expectException(AssetNumberException::class);

        $this->issuer->issue($sub, 2026);
    }

    public function test_the_sequence_stops_at_six_digits(): void
    {
        $this->issuer->issue($this->category, 2026);
        AssetNumberCounter::query()->update(['last_number' => AssetNumberIssuer::MAX_SEQUENCE]);

        $this->expectException(AssetNumberException::class);

        $this->issuer->issue($this->category, 2026);
    }

    public function test_issuing_without_an_active_tenant_is_refused(): void
    {
        app(TenantContext::class)->forget();

        $this->expectException(TenantContextMissingException::class);

        $this->issuer->issue($this->category, 2026);
    }
}
