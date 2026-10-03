<?php

namespace Tests\Feature\Assets\ChildItems;

use App\Models\Asset;
use App\Models\AssetChildItem;
use App\Models\AssetChildItemHistory;
use App\Models\User;
use App\Support\Assets\ChildItems\ChildItemEditor;
use App\Support\Assets\ChildItems\ChildItemSettler;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\PreparesChildItemTests;
use Tests\TestCase;

/**
 * Checkpoint 4.5a -- pratinjau baca-saja "Tenggat Berikutnya" dialog Tuntaskan:
 * rumus yang sama dengan penuntasan, tanpa menulis, otorisasi dan isolasi
 * sama dengan penuntasan, penolakan menjadi 422 (bukan 500).
 */
class ChildItemSettlementPreviewTest extends TestCase
{
    use PreparesChildItemTests, RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedChildItemWorld();
        $this->user = User::factory()->create();
        app(TenantContext::class)->set($this->tenant);
        $this->travelTo(Carbon::parse('2026-10-01 10:00:00', 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        $this->travelBack();

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function item(array $definition = [], ?Asset $asset = null): AssetChildItem
    {
        return app(ChildItemEditor::class)->create($asset ?? $this->asset(), $this->definition($definition), $this->user);
    }

    private function preview(AssetChildItem $item, ?string $paid, string $role = 'admin'): TestResponse
    {
        return $this->actingAsRole($role)->getJson(route('assets.child-items.settlements.preview', [$item->asset_id, $item->id, 'paid_date' => $paid]));
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string, 3: string}>
     */
    public static function scenarios(): array
    {
        return [
            'bulanan jangkar 31 dijepit ke akhir Februari' => [
                ['interval_type' => 'month', 'due_date' => '2026-01-31'], '2026-02-05', '2026-01-31', '2026-02-28',
            ],
            'tahunan 29 Februari menjadi 28 Februari' => [
                ['interval_type' => 'year', 'due_date' => '2028-02-29'], '2026-10-01', '2028-02-29', '2029-02-28',
            ],
            'basis tenggat mengabaikan tanggal bayar' => [
                ['interval_type' => 'year', 'interval_basis' => 'due', 'due_date' => '2026-03-17'], '2026-03-25', '2026-03-17', '2027-03-17',
            ],
            'basis tanggal bayar mengikuti tanggal bayar' => [
                ['interval_type' => 'year', 'interval_basis' => 'paid', 'due_date' => '2026-03-17'], '2026-03-25', '2026-03-17', '2027-03-25',
            ],
            'tanggal tetap bulanan' => [
                ['interval_type' => 'fixed_monthly', 'due_date' => '2026-03-15'], '2026-03-20', '2026-03-15', '2026-04-15',
            ],
            'tanggal tetap tahunan' => [
                ['interval_type' => 'fixed_yearly', 'due_date' => '2026-03-15'], '2026-03-20', '2026-03-15', '2027-03-15',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    #[DataProvider('scenarios')]
    public function test_the_preview_equals_the_result_of_a_real_settlement(array $definition, string $paid, string $period, string $expected): void
    {
        $item = $this->item($definition);

        $this->preview($item, $paid)->assertOk()->assertExactJson(['next_due_date' => $expected, 'period_due_date' => $period]);

        $history = app(ChildItemSettler::class)->settle($item, ['period_due_date' => $period, 'paid_date' => $paid], $this->user);

        $this->assertSame($expected, $history->next_due_date->toDateString());
        $this->assertSame($expected, $item->fresh()->next_due_date->toDateString());
    }

    public function test_the_preview_writes_nothing(): void
    {
        $item = $this->item();
        $before = $item->fresh()->getAttributes();

        $this->preview($item, '2026-03-25')->assertOk();

        $this->assertSame(0, AssetChildItemHistory::query()->count());
        $this->assertSame($before, $item->fresh()->getAttributes());
    }

    public function test_the_preview_follows_the_active_due_date_after_a_settlement(): void
    {
        $item = $this->item();
        app(ChildItemSettler::class)->settle($item, ['period_due_date' => '2026-03-17', 'paid_date' => '2026-03-25'], $this->user);

        $this->preview($item->fresh(), '2026-09-01')->assertOk()
            ->assertExactJson(['next_due_date' => '2028-03-17', 'period_due_date' => '2027-03-17']);
    }

    public function test_a_once_item_has_no_next_due_date(): void
    {
        $item = $this->item(['interval_type' => 'once']);

        $this->preview($item, '2026-03-25')->assertOk()
            ->assertExactJson(['next_due_date' => null, 'period_due_date' => '2026-03-17']);
    }

    public function test_a_finished_once_item_answers_null_not_an_error(): void
    {
        $item = $this->item(['interval_type' => 'once']);
        app(ChildItemSettler::class)->settle($item, ['period_due_date' => '2026-03-17', 'paid_date' => '2026-03-25'], $this->user);

        $this->preview($item->fresh(), '2026-03-26')->assertOk()
            ->assertExactJson(['next_due_date' => null, 'period_due_date' => null]);
    }

    public function test_an_inactive_item_answers_null_not_an_error(): void
    {
        $item = $this->item();
        $item->update(['is_active' => false]);

        $this->preview($item, '2026-03-25')->assertOk()
            ->assertExactJson(['next_due_date' => null, 'period_due_date' => null]);
    }

    /**
     * @return array<string, array{0: ?string}>
     */
    public static function invalidDates(): array
    {
        return [
            'masa depan' => ['2026-10-02'],
            'sebelum tahun 2000' => ['1999-12-31'],
            'format salah' => ['25/03/2026'],
            'bukan tanggal' => ['2026-02-30'],
            'kosong' => [null],
        ];
    }

    #[DataProvider('invalidDates')]
    public function test_an_invalid_paid_date_is_422_with_a_message(?string $paid): void
    {
        $item = $this->item();

        $this->preview($item, $paid)->assertUnprocessable()->assertJsonValidationErrors('paid_date');
    }

    public function test_today_in_wib_is_accepted_even_when_utc_is_still_yesterday(): void
    {
        $item = $this->item();
        // 30 Sep 2026 18:00 UTC = 1 Okt 2026 01:00 WIB.
        $this->travelTo(Carbon::parse('2026-09-30 18:00:00', 'UTC'));

        $this->preview($item, '2026-10-01')->assertOk();
    }

    public function test_a_result_beyond_the_supported_range_is_422_not_500(): void
    {
        $item = $this->item(['interval_type' => 'year', 'interval_value' => 100, 'due_date' => '2099-06-01']);

        $this->preview($item, '2026-10-01')->assertUnprocessable()->assertJsonValidationErrors('paid_date');
    }

    public function test_a_process_owned_asset_is_422_like_the_writer(): void
    {
        $item = $this->item();
        $asset = $item->asset;
        $asset->forceFill(['master_status_id' => $this->statusOf('DIHIBAHKAN')->id]);
        Asset::unlocking(['master_status_id'], fn () => $asset->save());

        $this->preview($item, '2026-03-25')->assertUnprocessable()->assertJsonValidationErrors('asset');
    }

    public function test_roles_without_the_capability_get_403(): void
    {
        $item = $this->item();

        foreach (['bendahara', 'sekretariat', 'romo', 'auditor'] as $role) {
            $this->preview($item, '2026-03-25', $role)->assertForbidden();
        }

        $this->preview($item, '2026-03-25', 'sarpras')->assertOk();
    }

    public function test_an_item_of_another_tenant_is_404(): void
    {
        $foreignAsset = $this->asset([], $this->other);
        $foreign = AssetChildItem::factory()->typeA()->create(['asset_id' => $foreignAsset->id, 'tenant_id' => $this->other->id]);

        $this->preview($foreign, '2026-03-25')->assertNotFound();
    }

    public function test_an_item_of_another_asset_is_404(): void
    {
        $mine = $this->asset();
        $item = $this->item();

        $this->actingAsRole('admin')
            ->getJson(route('assets.child-items.settlements.preview', [$mine->id, $item->id, 'paid_date' => '2026-03-25']))
            ->assertNotFound();
    }
}
