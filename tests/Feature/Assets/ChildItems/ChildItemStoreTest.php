<?php

namespace Tests\Feature\Assets\ChildItems;

use App\Enums\ChildItemType;
use App\Enums\IntervalBasis;
use App\Enums\IntervalType;
use App\Exceptions\ChildItemException;
use App\Models\AssetChildItem;
use App\Models\MasterUnit;
use App\Models\User;
use App\Support\Assets\ChildItems\ChildItemEditor;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\PreparesChildItemTests;
use Tests\TestCase;

/**
 * Checkpoint 4.5a -- Tambah Item Anak Tipe A (FR-07, BR-35): validasi, jangkar
 * yang disimpan, tolak Tipe B, wewenang, isolasi tenant, aset milik proses.
 */
class ChildItemStoreTest extends TestCase
{
    use PreparesChildItemTests, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedChildItemWorld();
    }

    private function store(string $role, string $assetId, array $payload, ?string $tenantCode = null): TestResponse
    {
        return $this->actingAsRole($role)->post(route('assets.child-items.store', $assetId), $payload);
    }

    public function test_an_item_is_created_for_the_asset_and_the_active_tenant(): void
    {
        $asset = $this->asset();

        $this->store('admin', $asset->id, $this->definition())
            ->assertRedirect(route('assets.show', $asset))
            ->assertSessionHasNoErrors();

        $item = AssetChildItem::query()->withoutGlobalScopes()->sole();
        $this->assertSame($asset->id, $item->asset_id);
        $this->assertSame($this->tenant->id, $item->tenant_id);
        $this->assertSame(ChildItemType::A, $item->type);
        $this->assertSame('STNK', $item->name);
        $this->assertTrue($item->is_active);
        $this->assertSame(IntervalType::Year, $item->interval_type);
        $this->assertSame(1, $item->interval_value);
        $this->assertSame(IntervalBasis::DueDate, $item->interval_basis);
        $this->assertSame('2026-03-17', $item->due_date->toDateString());
        $this->assertNull($item->paid_date);
        $this->assertNull($item->next_due_date);
        $this->assertNotNull($item->created_by);
        $this->assertSame($item->created_by, $item->updated_by);
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: ?int, 3: ?int}>
     */
    public static function anchors(): array
    {
        // [jenis, tenggat pertama, jangkar hari, jangkar bulan] -- dari tenggat itu (keputusan K-2).
        return [
            'bulan menyimpan hari' => ['month', '2026-01-31', 31, null],
            'tahun menyimpan hari dan bulan' => ['year', '2028-02-29', 29, 2],
            'tanggal tetap bulanan menyimpan hari' => ['fixed_monthly', '2026-03-15', 15, null],
            'tanggal tetap tahunan menyimpan hari dan bulan' => ['fixed_yearly', '2026-03-15', 15, 3],
            'hari tanpa jangkar' => ['day', '2026-03-15', null, null],
            'minggu tanpa jangkar' => ['week', '2026-03-15', null, null],
            'sekali saja tanpa jangkar' => ['once', '2026-03-15', null, null],
        ];
    }

    #[DataProvider('anchors')]
    public function test_the_anchor_is_derived_from_the_first_due_date_and_stored(string $type, string $due, ?int $day, ?int $month): void
    {
        $this->store('admin', $this->asset()->id, $this->definition(['interval_type' => $type, 'due_date' => $due]))
            ->assertSessionHasNoErrors();

        $item = AssetChildItem::query()->withoutGlobalScopes()->sole();
        $this->assertSame($day, $item->anchor_day);
        $this->assertSame($month, $item->anchor_month);
    }

    public function test_once_ignores_the_value_and_basis_and_stores_them_empty(): void
    {
        $this->store('admin', $this->asset()->id, $this->definition(['interval_type' => 'once', 'interval_value' => 0, 'interval_basis' => 'bukan']))
            ->assertSessionHasNoErrors();

        $item = AssetChildItem::query()->withoutGlobalScopes()->sole();
        $this->assertSame(IntervalType::Once, $item->interval_type);
        $this->assertNull($item->interval_value);
        $this->assertNull($item->interval_basis);
    }

    public function test_a_first_due_date_in_the_past_is_accepted(): void
    {
        $this->store('admin', $this->asset()->id, $this->definition(['due_date' => '2024-01-05']))
            ->assertSessionHasNoErrors();

        $this->assertSame(1, AssetChildItem::query()->withoutGlobalScopes()->count());
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function invalidInputs(): array
    {
        return [
            'nama kosong' => [['name' => ''], 'name'],
            'nama terlalu panjang' => [['name' => str_repeat('a', 101)], 'name'],
            'jenis interval tidak dikenal' => [['interval_type' => 'decade'], 'interval_type'],
            'jenis interval hilang' => [['interval_type' => null], 'interval_type'],
            'nilai nol' => [['interval_value' => 0], 'interval_value'],
            'nilai 101' => [['interval_value' => 101], 'interval_value'],
            'nilai pecahan' => [['interval_value' => 1.5], 'interval_value'],
            'nilai kosong' => [['interval_value' => null], 'interval_value'],
            'basis tidak dikenal' => [['interval_basis' => 'paid_date'], 'interval_basis'],
            'basis kosong' => [['interval_basis' => null], 'interval_basis'],
            'tenggat hilang' => [['due_date' => null], 'due_date'],
            'tenggat bukan tanggal' => [['due_date' => '2026-02-30'], 'due_date'],
            'tenggat format lain' => [['due_date' => '17/03/2026'], 'due_date'],
            'tenggat terlalu lampau' => [['due_date' => '1990-01-01'], 'due_date'],
        ];
    }

    /**
     * @param  array<string, mixed>  $override
     */
    #[DataProvider('invalidInputs')]
    public function test_invalid_input_is_refused_and_writes_nothing(array $override, string $field): void
    {
        $this->store('admin', $this->asset()->id, $this->definition($override))->assertSessionHasErrors($field);

        $this->assertSame(0, AssetChildItem::query()->withoutGlobalScopes()->count());
    }

    public function test_the_boundary_values_of_the_interval_are_accepted(): void
    {
        $asset = $this->asset();

        $this->store('admin', $asset->id, $this->definition(['interval_value' => 1]))->assertSessionHasNoErrors();
        $this->store('admin', $asset->id, $this->definition(['interval_value' => 100, 'name' => 'Seratus']))->assertSessionHasNoErrors();

        $this->assertSame(2, AssetChildItem::query()->withoutGlobalScopes()->count());
    }

    /**
     * Diubah di 4.5b: Tipe B kini didukung, jadi penolakannya berpindah dari
     * "Tipe B belum tersedia" menjadi penolakan pencampuran tipe (isian Tipe A
     * pada Tipe B ditolak, dan jumlah/satuan wajib).
     */
    public function test_type_b_with_type_a_fields_is_refused_as_mixed_types(): void
    {
        $this->store('admin', $this->asset()->id, $this->definition(['type' => 'B']))
            ->assertSessionHasErrors(['interval_type', 'interval_value', 'interval_basis', 'due_date', 'quantity', 'master_unit_id']);

        $this->assertSame(0, AssetChildItem::query()->withoutGlobalScopes()->count());
    }

    public function test_an_unknown_type_is_refused(): void
    {
        $this->store('admin', $this->asset()->id, $this->definition(['type' => 'C']))->assertSessionHasErrors('type');

        $this->assertSame(0, AssetChildItem::query()->withoutGlobalScopes()->count());
    }

    public function test_type_a_with_type_b_fields_is_refused_as_mixed_types(): void
    {
        $this->store('admin', $this->asset()->id, $this->definition(['type' => 'A', 'quantity' => 2, 'master_unit_id' => MasterUnit::factory()->create()->id, 'master_status_id' => $this->statusOf('BAIK')->id]))
            ->assertSessionHasErrors(['quantity', 'master_unit_id', 'master_status_id']);

        $this->assertSame(0, AssetChildItem::query()->withoutGlobalScopes()->count());
    }

    public function test_an_explicit_type_a_is_accepted(): void
    {
        $this->store('admin', $this->asset()->id, $this->definition(['type' => 'A']))->assertSessionHasNoErrors();

        $this->assertSame(1, AssetChildItem::query()->withoutGlobalScopes()->count());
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
        $response = $this->store($role, $this->asset()->id, $this->definition());

        if ($allowed) {
            $response->assertRedirect();
            $this->assertSame(1, AssetChildItem::query()->withoutGlobalScopes()->count());
        } else {
            $response->assertForbidden();
            $this->assertSame(0, AssetChildItem::query()->withoutGlobalScopes()->count());
        }
    }

    public function test_an_asset_of_another_tenant_is_404(): void
    {
        $this->store('admin', $this->asset([], $this->other)->id, $this->definition())->assertNotFound();

        $this->assertSame(0, AssetChildItem::query()->withoutGlobalScopes()->count());
    }

    public function test_an_asset_with_a_process_owned_status_refuses_writes(): void
    {
        $this->store('admin', $this->asset([], null, 'DIHIBAHKAN')->id, $this->definition())->assertSessionHasErrors('asset');

        $this->assertSame(0, AssetChildItem::query()->withoutGlobalScopes()->count());
    }

    public function test_fields_the_client_must_not_decide_are_ignored(): void
    {
        $asset = $this->asset();
        $otherAsset = $this->asset();
        $impostor = User::factory()->create();

        $this->store('admin', $asset->id, $this->definition([
            'tenant_id' => $this->other->id,
            'asset_id' => $otherAsset->id,
            'paid_date' => '2026-03-25',
            'next_due_date' => '2027-03-17',
            'created_by' => $impostor->id,
            'updated_by' => $impostor->id,
            'anchor_day' => 5,
            'anchor_month' => 6,
            'is_active' => true,
        ]))->assertSessionHasNoErrors();

        $item = AssetChildItem::query()->withoutGlobalScopes()->sole();
        $this->assertSame($this->tenant->id, $item->tenant_id);
        $this->assertSame($asset->id, $item->asset_id);
        $this->assertNull($item->paid_date);
        $this->assertNull($item->next_due_date);
        $this->assertNotSame($impostor->id, $item->created_by);
        $this->assertNotSame($impostor->id, $item->updated_by);
        // jangkar diturunkan dari tenggat (17 Mar, tahunan), bukan dari kiriman klien
        $this->assertSame([17, 3], [$item->anchor_day, $item->anchor_month]);
    }

    public function test_a_first_due_date_from_the_year_2100_is_refused(): void
    {
        $this->store('admin', $this->asset()->id, $this->definition(['due_date' => '2100-01-01']))->assertSessionHasErrors('due_date');
        $this->store('admin', $this->asset()->id, $this->definition(['due_date' => '2099-12-31']))->assertSessionHasNoErrors();

        $this->assertSame(1, AssetChildItem::query()->withoutGlobalScopes()->count());
    }

    public function test_the_writer_also_refuses_a_process_owned_asset_without_the_policy(): void
    {
        $asset = $this->asset([], null, 'DIHIBAHKAN');
        $user = User::factory()->create();
        app(TenantContext::class)->set($this->tenant);

        $this->expectException(ChildItemException::class);
        app(ChildItemEditor::class)->create($asset, $this->definition(), $user);
    }
}
