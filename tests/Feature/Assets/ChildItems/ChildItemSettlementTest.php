<?php

namespace Tests\Feature\Assets\ChildItems;

use App\Enums\ChildItemType;
use App\Exceptions\AppendOnlyRecordException;
use App\Exceptions\ChildItemException;
use App\Models\Asset;
use App\Models\AssetChildItem;
use App\Models\AssetChildItemHistory;
use App\Models\User;
use App\Support\Assets\ChildItems\ChildItemEditor;
use App\Support\Assets\ChildItems\ChildItemRules;
use App\Support\Assets\ChildItems\ChildItemSettler;
use App\Support\Assets\ChildItems\DueStatus;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\PreparesChildItemTests;
use Tests\TestCase;

/**
 * Checkpoint 4.5a -- penuntasan Tipe A (BR-34, BR-35, BR-65): riwayat lengkap,
 * tahun buku WIB, biaya, tanggal bayar, "sekali saja", penuntasan berturutan
 * dan permintaan ganda, nilai buku aset tidak berubah, wewenang dan isolasi.
 */
class ChildItemSettlementTest extends TestCase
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

    /**
     * @param  array<string, mixed>  $extra
     */
    private function settle(AssetChildItem $item, string $period, string $paid, array $extra = []): AssetChildItemHistory
    {
        return app(ChildItemSettler::class)->settle(
            $item,
            ['period_due_date' => $period, 'paid_date' => $paid, ...$extra],
            $this->user,
        );
    }

    /**
     * @return array{0: ?string, 1: ?string, 2: ?string}
     */
    private function dates(AssetChildItem $item): array
    {
        $fresh = $item->fresh();

        return [$fresh->due_date?->toDateString(), $fresh->paid_date?->toDateString(), $fresh->next_due_date?->toDateString()];
    }

    private function settleVia(string $role, AssetChildItem $item, array $payload): TestResponse
    {
        return $this->actingAsRole($role)->post(route('assets.child-items.settlements.store', [$item->asset_id, $item->id]), $payload);
    }

    public function test_a_settlement_writes_the_full_history_row_and_the_three_dates(): void
    {
        $item = $this->item();

        $this->settleVia('inventaris', $item, [
            'period_due_date' => '2026-03-17',
            'paid_date' => '2026-03-25',
            'cost' => '250000.50',
            'note' => 'Lunas di Samsat',
        ])->assertRedirect(route('assets.show', $item->asset_id))->assertSessionHasNoErrors();

        $this->assertSame(['2026-03-17', '2026-03-25', '2027-03-17'], $this->dates($item));

        $history = AssetChildItemHistory::query()->sole();
        $this->assertSame(ChildItemType::A, $history->type);
        $this->assertSame($item->id, $history->asset_child_item_id);
        $this->assertSame($item->asset_id, $history->asset_id);
        $this->assertSame($this->tenant->id, $history->tenant_id);
        $this->assertSame('2026-03-17', $history->period_due_date->toDateString());
        $this->assertSame('2026-03-25', $history->paid_date->toDateString());
        $this->assertSame('2027-03-17', $history->next_due_date->toDateString());
        $this->assertSame('250000.50', $history->cost);
        $this->assertSame('Lunas di Samsat', $history->note);
        $this->assertSame(2026, $history->fiscal_year);
        $this->assertNotNull($history->created_by);
        $this->assertNull($history->from_status_id);
        $this->assertNull($history->source_type);
    }

    public function test_the_fiscal_year_follows_the_wib_calendar_at_recording_time(): void
    {
        $item = $this->item();
        // 31 Des 2026 18:00 UTC = 1 Jan 2027 01:00 WIB.
        $this->travelTo(Carbon::parse('2026-12-31 18:00:00', 'UTC'));

        $history = $this->settle($item, '2026-03-17', '2026-03-25');

        $this->assertSame(2027, $history->fiscal_year);
    }

    /**
     * @return array<string, array{0: mixed, 1: ?string}>
     */
    public static function validCosts(): array
    {
        return [
            'tanpa biaya' => [null, null],
            'nol' => ['0', '0.00'],
            'bulat' => ['250000', '250000.00'],
            'dua desimal' => ['10.5', '10.50'],
        ];
    }

    #[DataProvider('validCosts')]
    public function test_valid_costs_are_stored(mixed $cost, ?string $stored): void
    {
        $item = $this->item();

        $this->settleVia('admin', $item, ['period_due_date' => '2026-03-17', 'paid_date' => '2026-03-25', 'cost' => $cost])
            ->assertSessionHasNoErrors();

        $this->assertSame($stored, AssetChildItemHistory::query()->sole()->cost);
    }

    public function test_the_cost_rule_accepts_the_widest_value_of_the_decimal_column(): void
    {
        $rules = ['cost' => ChildItemRules::settlement()['cost']];

        $this->assertTrue(Validator::make(['cost' => '9999999999999999.99'], $rules)->passes());
        $this->assertFalse(Validator::make(['cost' => '10000000000000000.00'], $rules)->passes());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidCosts(): array
    {
        return [
            'negatif' => ['-1'],
            'tiga desimal' => ['1.234'],
            'terlalu besar' => ['10000000000000000'],
            'bukan angka' => ['seratus'],
            'koma' => ['1,5'],
        ];
    }

    #[DataProvider('invalidCosts')]
    public function test_invalid_costs_are_refused(string $cost): void
    {
        $item = $this->item();

        $this->settleVia('admin', $item, ['period_due_date' => '2026-03-17', 'paid_date' => '2026-03-25', 'cost' => $cost])
            ->assertSessionHasErrors('cost');

        $this->assertSame(0, AssetChildItemHistory::query()->count());
        $this->assertSame(['2026-03-17', null, null], $this->dates($item));
    }

    public function test_a_paid_date_in_the_future_is_refused_but_today_in_wib_is_accepted(): void
    {
        $item = $this->item();

        $this->settleVia('admin', $item, ['period_due_date' => '2026-03-17', 'paid_date' => '2026-10-02'])->assertSessionHasErrors('paid_date');
        $this->assertSame(0, AssetChildItemHistory::query()->count());

        // 1 Okt 2026 18:00 UTC sudah 2 Okt di WIB: hari ini adalah 2 Okt.
        $this->travelTo(Carbon::parse('2026-10-01 18:00:00', 'UTC'));
        $this->settleVia('admin', $item, ['period_due_date' => '2026-03-17', 'paid_date' => '2026-10-02'])->assertSessionHasNoErrors();
        $this->assertSame(1, AssetChildItemHistory::query()->count());
    }

    public function test_a_paid_date_earlier_than_the_previous_one_warns_first_and_writes_only_after_confirmation(): void
    {
        $item = $this->item(['interval_type' => 'month', 'interval_value' => 1, 'interval_basis' => 'paid', 'due_date' => '2026-03-17']);
        $this->settle($item, '2026-03-17', '2026-03-25');
        $payload = ['period_due_date' => '2026-04-25', 'paid_date' => '2026-03-20'];

        // Tanpa konfirmasi: peringatan terstruktur di flash, tidak menulis apa pun.
        $this->settleVia('admin', $item, $payload)
            ->assertRedirect(route('assets.show', $item->asset_id))
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('child_item_warning.code', 'paid_before_previous')
            ->assertInertiaFlash('child_item_warning.previous_paid_date', '2026-03-25')
            ->assertInertiaFlash('child_item_warning.paid_date', '2026-03-20')
            ->assertInertiaFlash('child_item_warning.name', 'STNK');
        $this->assertSame(1, AssetChildItemHistory::query()->count());
        $this->assertSame(['2026-03-17', '2026-03-25', '2026-04-25'], $this->dates($item));

        // Konfirmasi untuk tanggal lain membatalkan konfirmasi.
        $this->settleVia('admin', $item, [...$payload, 'confirm_paid_date' => '2026-03-21'])
            ->assertInertiaFlash('child_item_warning.code', 'paid_before_previous');
        $this->assertSame(1, AssetChildItemHistory::query()->count());

        // Dengan konfirmasi tanggal yang sama: menulis (K-3: basis tanggal bayar boleh memundurkan tenggat).
        $this->settleVia('admin', $item, [...$payload, 'confirm_paid_date' => '2026-03-20'])->assertSessionHasNoErrors();
        $this->assertSame(2, AssetChildItemHistory::query()->count());
        $this->assertSame(['2026-04-25', '2026-03-20', '2026-04-20'], $this->dates($item));
    }

    public function test_the_same_or_a_later_paid_date_does_not_warn(): void
    {
        $item = $this->item(['interval_type' => 'month', 'interval_value' => 1, 'interval_basis' => 'due', 'due_date' => '2026-03-17']);
        $this->settle($item, '2026-03-17', '2026-03-25');

        $this->settleVia('admin', $item, ['period_due_date' => '2026-04-17', 'paid_date' => '2026-03-25'])->assertSessionHasNoErrors();

        $this->assertSame(2, AssetChildItemHistory::query()->count());
    }

    public function test_the_first_settlement_never_warns(): void
    {
        $item = $this->item();

        $this->assertNull(app(ChildItemSettler::class)->warningFor($item, '2000-01-01'));
    }

    public function test_a_paid_date_basis_can_make_the_next_due_date_earlier_than_its_own_period(): void
    {
        // Didokumentasikan (K-3): bayar sangat awal pada basis tanggal bayar memajukan siklus.
        $item = $this->item(['interval_type' => 'month', 'interval_value' => 1, 'interval_basis' => 'paid', 'due_date' => '2026-06-30']);

        $history = $this->settle($item, '2026-06-30', '2026-03-01');

        $this->assertSame('2026-04-01', $history->next_due_date->toDateString());
        $this->assertTrue($history->next_due_date->lessThan($history->period_due_date));
    }

    public function test_an_inactive_item_cannot_be_settled_but_can_after_reactivation(): void
    {
        $item = $this->item();
        app(ChildItemEditor::class)->update($item, ['is_active' => false], $this->user);

        $this->settleVia('admin', $item, ['period_due_date' => '2026-03-17', 'paid_date' => '2026-03-25'])->assertSessionHasErrors('paid_date');
        $this->assertSame(0, AssetChildItemHistory::query()->count());

        try {
            $this->settle($item, '2026-03-17', '2026-03-25');
            $this->fail('Item nonaktif tidak boleh dituntaskan.');
        } catch (ChildItemException $exception) {
            $this->assertSame(ChildItemException::REASON_INACTIVE, $exception->reason);
        }

        app(ChildItemEditor::class)->update($item, ['is_active' => true], $this->user);
        $this->settleVia('admin', $item, ['period_due_date' => '2026-03-17', 'paid_date' => '2026-03-25'])->assertSessionHasNoErrors();
        $this->assertSame(1, AssetChildItemHistory::query()->count());
    }

    public function test_a_next_due_date_from_the_year_2100_is_refused_before_writing(): void
    {
        $item = $this->item(['due_date' => '2099-06-01']);

        $this->settleVia('admin', $item, ['period_due_date' => '2099-06-01', 'paid_date' => '2026-09-01'])->assertSessionHasErrors('paid_date');

        $this->assertSame(0, AssetChildItemHistory::query()->count());
        $this->assertSame(['2099-06-01', null, null], $this->dates($item));
    }

    public function test_a_next_due_date_in_the_last_supported_year_is_accepted(): void
    {
        $item = $this->item(['due_date' => '2098-06-01']);

        $history = $this->settle($item, '2098-06-01', '2026-09-01');

        $this->assertSame('2099-06-01', $history->next_due_date->toDateString());
    }

    public function test_a_corrupt_item_without_interval_value_or_basis_is_refused_with_a_validation_error(): void
    {
        $value = $this->item();
        DB::table('asset_child_items')->where('id', $value->id)->update(['interval_value' => null]);
        $basis = $this->item();
        DB::table('asset_child_items')->where('id', $basis->id)->update(['interval_basis' => null]);

        $this->settleVia('admin', $value, ['period_due_date' => '2026-03-17', 'paid_date' => '2026-03-25'])->assertSessionHasErrors('interval_value');
        $this->settleVia('admin', $basis, ['period_due_date' => '2026-03-17', 'paid_date' => '2026-03-25'])->assertSessionHasErrors('interval_basis');

        $this->assertSame(0, AssetChildItemHistory::query()->count());
    }

    public function test_the_writer_refuses_a_future_paid_date_without_the_request(): void
    {
        $item = $this->item();

        $this->expectException(ChildItemException::class);
        $this->settle($item, '2026-03-17', '2026-10-02');
    }

    public function test_the_paid_date_and_period_are_required_and_valid(): void
    {
        $item = $this->item();

        $this->settleVia('admin', $item, [])->assertSessionHasErrors(['paid_date', 'period_due_date']);
        $this->settleVia('admin', $item, ['period_due_date' => '2026-03-17', 'paid_date' => '2026-02-30'])->assertSessionHasErrors('paid_date');
        $this->assertSame(0, AssetChildItemHistory::query()->count());
    }

    public function test_three_consecutive_monthly_settlements_follow_the_stored_anchor_with_late_and_early_payments(): void
    {
        // Basis tenggat, jangkar tgl 31, dibayar terlambat lalu lebih awal.
        $item = $this->item(['interval_type' => 'month', 'interval_value' => 1, 'interval_basis' => 'due', 'due_date' => '2026-01-31']);
        $status = app(DueStatus::class);
        $active = fn () => $status->activeDueDate($item->fresh()->due_date, $item->fresh()->paid_date, $item->fresh()->next_due_date)->toDateString();

        $this->assertSame('2026-01-31', $active());

        // 1: bayar telat 10 Feb -> tenggat berikutnya tetap 28 Feb (siklus tidak bergeser).
        $this->settle($item, '2026-01-31', '2026-02-10');
        $this->assertSame(['2026-01-31', '2026-02-10', '2026-02-28'], $this->dates($item));
        $this->assertSame('2026-02-28', $active());

        // 2: bayar telat 5 Mar; periode 28 Feb -> berikutnya 31 Mar (jangkar 31, bukan 28 Mar).
        $this->settle($item, '2026-02-28', '2026-03-05');
        $this->assertSame(['2026-02-28', '2026-03-05', '2026-03-31'], $this->dates($item));
        $this->assertSame('2026-03-31', $active());

        // 3: bayar lebih awal 30 Mar; periode 31 Mar -> berikutnya 30 Apr.
        $this->settle($item, '2026-03-31', '2026-03-30');
        $this->assertSame(['2026-03-31', '2026-03-30', '2026-04-30'], $this->dates($item));
        $this->assertSame('2026-04-30', $active());

        $rows = AssetChildItemHistory::query()->where('asset_child_item_id', $item->id)->orderBy('period_due_date')->get();
        $this->assertSame(['2026-01-31', '2026-02-28', '2026-03-31'], $rows->map(fn ($row) => $row->period_due_date->toDateString())->all());
        $this->assertSame(['2026-02-28', '2026-03-31', '2026-04-30'], $rows->map(fn ($row) => $row->next_due_date->toDateString())->all());
    }

    public function test_the_paid_date_basis_starts_each_cycle_from_the_actual_payment(): void
    {
        $item = $this->item(['interval_type' => 'month', 'interval_value' => 1, 'interval_basis' => 'paid', 'due_date' => '2026-03-17']);

        $this->settle($item, '2026-03-17', '2026-03-25');
        $this->assertSame(['2026-03-17', '2026-03-25', '2026-04-25'], $this->dates($item));

        $this->settle($item, '2026-04-25', '2026-05-02');
        $this->assertSame(['2026-04-25', '2026-05-02', '2026-06-02'], $this->dates($item));

        $this->settle($item, '2026-06-02', '2026-06-01');
        $this->assertSame(['2026-06-02', '2026-06-01', '2026-07-01'], $this->dates($item));
    }

    public function test_a_fixed_date_interval_settles_on_the_anchor(): void
    {
        $item = $this->item(['interval_type' => 'fixed_monthly', 'interval_value' => 1, 'interval_basis' => 'due', 'due_date' => '2026-03-15']);

        $this->settle($item, '2026-03-15', '2026-03-12');
        $this->assertSame('2026-04-15', $this->dates($item)[2]);

        $this->settle($item, '2026-04-15', '2026-05-20');
        $this->assertSame('2026-05-15', $this->dates($item)[2]);
    }

    public function test_once_is_settled_a_single_time_and_the_second_attempt_is_refused(): void
    {
        $item = $this->item(['interval_type' => 'once', 'due_date' => '2026-03-17']);

        $history = $this->settle($item, '2026-03-17', '2026-03-25');
        $this->assertNull($history->next_due_date);
        $this->assertSame(['2026-03-17', '2026-03-25', null], $this->dates($item));
        $this->assertTrue($item->fresh()->is_active);

        $this->settleVia('admin', $item, ['period_due_date' => '2026-03-17', 'paid_date' => '2026-03-26'])->assertSessionHasErrors('paid_date');

        $this->assertSame(1, AssetChildItemHistory::query()->count());
        $this->assertSame(['2026-03-17', '2026-03-25', null], $this->dates($item));
    }

    public function test_a_second_submission_for_the_same_period_does_not_duplicate_the_history(): void
    {
        $item = $this->item();

        $this->settle($item, '2026-03-17', '2026-03-25');

        try {
            $this->settle($item, '2026-03-17', '2026-03-25');
            $this->fail('Penuntasan ganda untuk periode yang sama seharusnya ditolak.');
        } catch (ChildItemException $exception) {
            $this->assertSame(ChildItemException::REASON_STALE_PERIOD, $exception->reason);
        }

        $this->settleVia('admin', $item, ['period_due_date' => '2026-03-17', 'paid_date' => '2026-03-25'])->assertSessionHasErrors('period_due_date');

        $this->assertSame(1, AssetChildItemHistory::query()->count());
        $this->assertSame(['2026-03-17', '2026-03-25', '2027-03-17'], $this->dates($item));
    }

    public function test_a_stale_instance_cannot_settle_twice_because_the_locked_row_is_read_fresh(): void
    {
        $item = $this->item();
        $stale = AssetChildItem::query()->findOrFail($item->id);

        $this->settle($item, '2026-03-17', '2026-03-25');

        // `$stale` masih menyimpan tenggat lama; yang dipakai penulis adalah baris terkunci.
        $this->expectException(ChildItemException::class);
        $this->settle($stale, '2026-03-17', '2026-03-26');
    }

    public function test_the_cost_never_changes_the_book_value_of_the_asset(): void
    {
        $asset = $this->asset([
            'book_value_accounting' => '900000.00',
            'book_value_tax' => '800000.00',
            'purchase_price' => '1000000.00',
            'acquisition_value' => '1000000.00',
        ]);
        $item = $this->item([], $asset);
        $before = $asset->fresh()->only(['book_value_accounting', 'book_value_tax', 'purchase_price', 'acquisition_value', 'updated_at', 'master_status_id', 'location_id']);

        $this->settle($item, '2026-03-17', '2026-03-25', ['cost' => '5000000.00']);

        $this->assertEquals($before, $asset->fresh()->only(['book_value_accounting', 'book_value_tax', 'purchase_price', 'acquisition_value', 'updated_at', 'master_status_id', 'location_id']));
        $this->assertSame('900000.00', $asset->fresh()->book_value_accounting);
    }

    public function test_the_history_rows_remain_append_only(): void
    {
        $item = $this->item();
        $history = $this->settle($item, '2026-03-17', '2026-03-25');

        $this->expectException(AppendOnlyRecordException::class);
        $history->update(['cost' => '1']);
    }

    public function test_the_settlement_routes_offer_no_update_or_delete_of_history(): void
    {
        $item = $this->item();
        $this->settle($item, '2026-03-17', '2026-03-25');
        $url = '/assets/'.$item->asset_id.'/child-items/'.$item->id.'/settlements';

        $this->actingAsRole('admin')->delete($url)->assertStatus(405);
        $this->actingAsRole('admin')->patch($url)->assertStatus(405);
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function roles(): array
    {
        return [
            'admin' => ['admin', true],
            'inventaris' => ['inventaris', true],
            'sarpras' => ['sarpras', true],
            'bendahara' => ['bendahara', false],
            'sekretariat' => ['sekretariat', false],
            'romo' => ['romo', false],
            'auditor' => ['auditor', false],
        ];
    }

    #[DataProvider('roles')]
    public function test_the_route_follows_the_capability_of_each_role(string $role, bool $allowed): void
    {
        $item = $this->item();

        $response = $this->settleVia($role, $item, ['period_due_date' => '2026-03-17', 'paid_date' => '2026-03-25']);

        if ($allowed) {
            $response->assertRedirect();
            $this->assertSame(1, AssetChildItemHistory::query()->count());
        } else {
            $response->assertForbidden();
            $this->assertSame(0, AssetChildItemHistory::query()->count());
        }
    }

    public function test_an_item_of_another_tenant_or_asset_is_404(): void
    {
        $item = $this->item();
        $foreignAsset = $this->asset([], $this->other);
        $foreign = AssetChildItem::factory()->typeA()->create(['asset_id' => $foreignAsset->id, 'tenant_id' => $this->other->id]);
        $payload = ['period_due_date' => '2026-03-17', 'paid_date' => '2026-03-25'];

        $this->actingAsRole('admin')
            ->post(route('assets.child-items.settlements.store', [$foreignAsset->id, $foreign->id]), $payload)->assertNotFound();
        $this->actingAsRole('admin')
            ->post(route('assets.child-items.settlements.store', [$item->asset_id, $foreign->id]), $payload)->assertNotFound();
        $this->actingAsRole('admin')
            ->post(route('assets.child-items.settlements.store', [$this->asset()->id, $item->id]), $payload)->assertNotFound();

        $this->assertSame(0, AssetChildItemHistory::query()->withoutGlobalScopes()->count());
    }

    public function test_an_asset_with_a_process_owned_status_refuses_settlement(): void
    {
        $asset = $this->asset();
        $item = $this->item([], $asset);
        $asset->forceFill(['master_status_id' => $this->statusOf('DIHIBAHKAN')->id]);
        Asset::unlocking(['master_status_id'], fn () => $asset->save());

        $this->settleVia('admin', $item, ['period_due_date' => '2026-03-17', 'paid_date' => '2026-03-25'])->assertSessionHasErrors('asset');

        try {
            $this->settle($item, '2026-03-17', '2026-03-25');
            $this->fail('Penulis harus menolak aset berstatus milik proses.');
        } catch (ChildItemException $exception) {
            $this->assertSame(ChildItemException::REASON_ASSET_LOCKED, $exception->reason);
        }

        $this->assertSame(0, AssetChildItemHistory::query()->count());
    }
}
