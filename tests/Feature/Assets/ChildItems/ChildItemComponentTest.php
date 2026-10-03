<?php

namespace Tests\Feature\Assets\ChildItems;

use App\Enums\ChildItemType;
use App\Exceptions\ChildItemException;
use App\Models\Asset;
use App\Models\AssetChildItem;
use App\Models\AssetChildItemHistory;
use App\Models\MasterStatus;
use App\Models\MasterUnit;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Assets\ChildItems\ChildItemEditor;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\PreparesChildItemTests;
use Tests\TestCase;

/**
 * Checkpoint 4.5b -- Tambah dan Ubah Item Anak Tipe B, komponen fisik (FR-07,
 * BR-63): isian wajib, jumlah 1..999, satuan dan status yang boleh dipilih,
 * status awal bawaan "Baik" tanpa riwayat, pencampuran tipe, tanpa penanda
 * aktif, aset/komponen milik proses, wewenang, dan isolasi tenant.
 */
class ChildItemComponentTest extends TestCase
{
    use PreparesChildItemTests, RefreshDatabase;

    private MasterUnit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedChildItemWorld();
        $this->unit = MasterUnit::factory()->create(['name' => 'Buah']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return ['type' => 'B', 'name' => 'Ban Serep', 'quantity' => 1, 'master_unit_id' => $this->unit->id, ...$overrides];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function store(string $role, string $assetId, array $payload): TestResponse
    {
        return $this->actingAsRole($role)->post(route('assets.child-items.store', $assetId), $payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function patchItem(string $role, AssetChildItem $item, array $payload): TestResponse
    {
        return $this->actingAsRole($role)->patch(route('assets.child-items.update', [$item->asset_id, $item->id]), $payload);
    }

    private function only(): AssetChildItem
    {
        return AssetChildItem::query()->withoutGlobalScopes()->sole();
    }

    private function existing(?Asset $asset = null, string $statusCode = 'BAIK'): AssetChildItem
    {
        $asset ??= $this->asset();

        return AssetChildItem::factory()->typeB()->create([
            'asset_id' => $asset->id,
            'name' => 'Kursi Bar',
            'quantity' => 2,
            'master_unit_id' => $this->unit->id,
            'master_status_id' => $this->statusOf($statusCode)->id,
        ]);
    }

    public function test_a_component_is_created_with_the_default_status_and_no_history(): void
    {
        $asset = $this->asset();

        $this->store('admin', $asset->id, $this->payload(['quantity' => 3]))
            ->assertRedirect(route('assets.show', $asset))
            ->assertSessionHasNoErrors();

        $item = $this->only();
        $this->assertSame(ChildItemType::B, $item->type);
        $this->assertSame($asset->id, $item->asset_id);
        $this->assertSame($this->tenant->id, $item->tenant_id);
        $this->assertSame('Ban Serep', $item->name);
        $this->assertSame(3, $item->quantity);
        $this->assertSame($this->unit->id, $item->master_unit_id);
        $this->assertSame($this->statusOf('BAIK')->id, $item->master_status_id);
        $this->assertTrue($item->is_active);
        $this->assertNull($item->interval_type);
        $this->assertNull($item->due_date);
        $this->assertNotNull($item->created_by);
        $this->assertSame($item->created_by, $item->updated_by);
        $this->assertSame(0, AssetChildItemHistory::query()->withoutGlobalScopes()->count());
    }

    public function test_the_chosen_initial_status_is_stored(): void
    {
        $rusak = $this->statusOf('RUSAK_RINGAN');

        $this->store('admin', $this->asset()->id, $this->payload(['master_status_id' => $rusak->id]))->assertSessionHasNoErrors();

        $this->assertSame($rusak->id, $this->only()->master_status_id);
        $this->assertSame(0, AssetChildItemHistory::query()->withoutGlobalScopes()->count());
    }

    public function test_the_asset_row_is_not_touched_by_adding_a_component(): void
    {
        $asset = $this->asset();
        $before = $asset->fresh()->getAttributes();

        $this->store('admin', $asset->id, $this->payload())->assertSessionHasNoErrors();

        $this->assertEquals($before, $asset->fresh()->getAttributes());
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function invalidInputs(): array
    {
        return [
            'nama kosong' => [['name' => ''], 'name'],
            'nama terlalu panjang' => [['name' => str_repeat('a', 101)], 'name'],
            'jumlah hilang' => [['quantity' => null], 'quantity'],
            'jumlah nol' => [['quantity' => 0], 'quantity'],
            'jumlah negatif' => [['quantity' => -1], 'quantity'],
            'jumlah pecahan' => [['quantity' => 1.5], 'quantity'],
            'jumlah teks' => [['quantity' => 'dua'], 'quantity'],
            'jumlah 1000' => [['quantity' => 1000], 'quantity'],
            'satuan hilang' => [['master_unit_id' => null], 'master_unit_id'],
            'penanda aktif ditolak' => [['is_active' => true], 'is_active'],
            'penanda nonaktif ditolak' => [['is_active' => false], 'is_active'],
            'interval ditolak' => [['interval_type' => 'year'], 'interval_type'],
            'nilai interval ditolak' => [['interval_value' => 1], 'interval_value'],
            'basis ditolak' => [['interval_basis' => 'due'], 'interval_basis'],
            'tenggat ditolak' => [['due_date' => '2026-03-17'], 'due_date'],
        ];
    }

    /**
     * @param  array<string, mixed>  $override
     */
    #[DataProvider('invalidInputs')]
    public function test_invalid_input_is_refused_and_writes_nothing(array $override, string $field): void
    {
        $this->store('admin', $this->asset()->id, $this->payload($override))->assertSessionHasErrors($field);

        $this->assertSame(0, AssetChildItem::query()->withoutGlobalScopes()->count());
    }

    public function test_the_quantity_boundaries_one_and_999_are_accepted(): void
    {
        $asset = $this->asset();

        $this->store('admin', $asset->id, $this->payload(['quantity' => 1]))->assertSessionHasNoErrors();
        $this->store('admin', $asset->id, $this->payload(['name' => 'Banyak', 'quantity' => 999]))->assertSessionHasNoErrors();

        $this->assertSame([1, 999], AssetChildItem::query()->withoutGlobalScopes()->orderBy('quantity')->pluck('quantity')->all());
    }

    public function test_an_inactive_unit_is_refused(): void
    {
        $unit = MasterUnit::factory()->create(['is_active' => false]);

        $this->store('admin', $this->asset()->id, $this->payload(['master_unit_id' => $unit->id]))->assertSessionHasErrors('master_unit_id');

        $this->assertSame(0, AssetChildItem::query()->withoutGlobalScopes()->count());
    }

    public function test_a_discarded_unit_is_refused(): void
    {
        $unit = MasterUnit::factory()->create();
        $unit->discard();

        $this->store('admin', $this->asset()->id, $this->payload(['master_unit_id' => $unit->id]))->assertSessionHasErrors('master_unit_id');
    }

    public function test_an_unknown_unit_is_refused(): void
    {
        $this->store('admin', $this->asset()->id, $this->payload(['master_unit_id' => 'bukan-id']))->assertSessionHasErrors('master_unit_id');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function processOwnedStatuses(): array
    {
        return [
            'Hilang' => ['HILANG'],
            'Dalam Proses Penghapusan' => ['DALAM_PROSES_PENGHAPUSAN'],
            'Dihapus' => ['DIHAPUS'],
            'Dihibahkan' => ['DIHIBAHKAN'],
            'Nonaktif (Diganti)' => ['NONAKTIF_DIGANTI'],
        ];
    }

    #[DataProvider('processOwnedStatuses')]
    public function test_a_process_owned_initial_status_is_refused(string $code): void
    {
        $this->store('admin', $this->asset()->id, $this->payload(['master_status_id' => $this->statusOf($code)->id]))
            ->assertSessionHasErrors('master_status_id');

        $this->assertSame(0, AssetChildItem::query()->withoutGlobalScopes()->count());
    }

    public function test_an_inactive_discarded_or_unknown_initial_status_is_refused(): void
    {
        $inactive = MasterStatus::factory()->create(['is_active' => false]);
        $discarded = MasterStatus::factory()->create();
        $discarded->discard();
        $asset = $this->asset();

        foreach ([$inactive->id, $discarded->id, 'bukan-id'] as $id) {
            $this->store('admin', $asset->id, $this->payload(['master_status_id' => $id]))->assertSessionHasErrors('master_status_id');
        }

        $this->assertSame(0, AssetChildItem::query()->withoutGlobalScopes()->count());
    }

    public function test_an_admin_created_status_that_locks_transactions_is_a_valid_initial_status(): void
    {
        $custom = MasterStatus::factory()->create(['mengunci_transaksi' => true]);

        $this->store('admin', $this->asset()->id, $this->payload(['master_status_id' => $custom->id]))->assertSessionHasNoErrors();

        $this->assertSame($custom->id, $this->only()->master_status_id);
    }

    public function test_a_missing_default_status_refuses_the_creation(): void
    {
        // Status bawaan tidak bisa dinonaktifkan lewat model; simulasi data rusak lewat tabel.
        DB::table('master_statuses')->where('code', 'BAIK')->update(['is_active' => false]);

        $this->store('admin', $this->asset()->id, $this->payload())->assertSessionHasErrors('master_status_id');

        $this->assertSame(0, AssetChildItem::query()->withoutGlobalScopes()->count());
    }

    public function test_fields_the_client_must_not_decide_are_ignored(): void
    {
        $asset = $this->asset();
        $impostor = User::factory()->create();

        $this->store('admin', $asset->id, $this->payload([
            'tenant_id' => $this->other->id,
            'asset_id' => $this->asset()->id,
            'created_by' => $impostor->id,
            'updated_by' => $impostor->id,
        ]))->assertSessionHasNoErrors();

        $item = $this->only();
        $this->assertSame($this->tenant->id, $item->tenant_id);
        $this->assertSame($asset->id, $item->asset_id);
        $this->assertNotSame($impostor->id, $item->created_by);
    }

    public function test_an_asset_with_a_process_owned_status_refuses_writes(): void
    {
        $this->store('admin', $this->asset([], null, 'DIHIBAHKAN')->id, $this->payload())->assertSessionHasErrors('asset');

        $this->assertSame(0, AssetChildItem::query()->withoutGlobalScopes()->count());
    }

    public function test_the_writer_also_refuses_a_process_owned_asset_without_the_policy(): void
    {
        $asset = $this->asset([], null, 'HILANG');
        app(TenantContext::class)->set($this->tenant);

        try {
            app(ChildItemEditor::class)->create($asset, $this->payload(), User::factory()->create());
            $this->fail('Penulisan ke aset milik proses seharusnya ditolak.');
        } catch (ChildItemException $exception) {
            $this->assertSame(ChildItemException::REASON_ASSET_LOCKED, $exception->reason);
        }
    }

    public function test_the_writer_refuses_a_bad_quantity_even_without_the_request(): void
    {
        $asset = $this->asset();
        app(TenantContext::class)->set($this->tenant);

        foreach ([0, 1000, 1.5, 'x', null] as $quantity) {
            try {
                app(ChildItemEditor::class)->create($asset, $this->payload(['quantity' => $quantity]), User::factory()->create());
                $this->fail('Jumlah tidak sah seharusnya ditolak penulis.');
            } catch (ChildItemException $exception) {
                $this->assertSame(ChildItemException::REASON_QUANTITY_INVALID, $exception->reason);
            }
        }
    }

    public function test_the_writer_forces_active_even_if_the_data_says_otherwise(): void
    {
        $asset = $this->asset();
        app(TenantContext::class)->set($this->tenant);

        $item = app(ChildItemEditor::class)->create($asset, $this->payload(['is_active' => false]), User::factory()->create());

        $this->assertTrue($item->fresh()->is_active);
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
    public function test_store_and_update_follow_the_capability_of_each_role(string $role, bool $allowed): void
    {
        $asset = $this->asset();
        $existing = $this->existing($asset);

        $created = $this->store($role, $asset->id, $this->payload());
        $updated = $this->patchItem($role, $existing, ['quantity' => 5]);

        if ($allowed) {
            $created->assertRedirect();
            $updated->assertRedirect();
            $this->assertSame(2, AssetChildItem::query()->withoutGlobalScopes()->count());
            $this->assertSame(5, $existing->fresh()->quantity);
        } else {
            $created->assertForbidden();
            $updated->assertForbidden();
            $this->assertSame(1, AssetChildItem::query()->withoutGlobalScopes()->count());
            $this->assertSame(2, $existing->fresh()->quantity);
        }
    }

    public function test_an_asset_of_another_tenant_is_404(): void
    {
        $this->store('admin', $this->asset([], $this->other)->id, $this->payload())->assertNotFound();

        $this->assertSame(0, AssetChildItem::query()->withoutGlobalScopes()->count());
    }

    public function test_name_quantity_and_unit_can_be_changed_without_history(): void
    {
        $item = $this->existing();
        $meter = MasterUnit::factory()->create(['name' => 'Meter']);

        $this->patchItem('admin', $item, ['name' => 'Kursi Lipat', 'quantity' => 8, 'master_unit_id' => $meter->id])
            ->assertRedirect(route('assets.show', $item->asset_id))
            ->assertSessionHasNoErrors();

        $fresh = $item->fresh();
        $this->assertSame('Kursi Lipat', $fresh->name);
        $this->assertSame(8, $fresh->quantity);
        $this->assertSame($meter->id, $fresh->master_unit_id);
        $this->assertSame($this->statusOf('BAIK')->id, $fresh->master_status_id);
        $this->assertNotNull($fresh->updated_by);
        $this->assertSame(0, AssetChildItemHistory::query()->withoutGlobalScopes()->count());
    }

    public function test_an_update_without_fields_changes_nothing(): void
    {
        $item = $this->existing();

        $this->patchItem('admin', $item, [])->assertSessionHasNoErrors();

        $this->assertSame(['Kursi Bar', 2], [$item->fresh()->name, $item->fresh()->quantity]);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function invalidUpdates(): array
    {
        return [
            'nama kosong' => [['name' => ''], 'name'],
            'jumlah nol' => [['quantity' => 0], 'quantity'],
            'jumlah 1000' => [['quantity' => 1000], 'quantity'],
            'jumlah pecahan' => [['quantity' => 2.5], 'quantity'],
            'jumlah teks' => [['quantity' => 'x'], 'quantity'],
            'status tidak lewat editor' => [['master_status_id' => 'x'], 'master_status_id'],
            'penanda aktif ditolak' => [['is_active' => false], 'is_active'],
            'interval ditolak' => [['interval_type' => 'year'], 'interval_type'],
            'tenggat ditolak' => [['due_date' => '2026-03-17'], 'due_date'],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidUpdates')]
    public function test_an_invalid_update_is_refused_and_keeps_the_row(array $payload, string $field): void
    {
        $item = $this->existing();

        $this->patchItem('admin', $item, $payload)->assertSessionHasErrors($field);

        $fresh = $item->fresh();
        $this->assertSame(['Kursi Bar', 2, $this->statusOf('BAIK')->id], [$fresh->name, $fresh->quantity, $fresh->master_status_id]);
    }

    public function test_the_status_cannot_be_changed_through_the_editor_even_to_a_valid_one(): void
    {
        $item = $this->existing();

        $this->patchItem('admin', $item, ['master_status_id' => $this->statusOf('RUSAK_RINGAN')->id])->assertSessionHasErrors('master_status_id');

        $this->assertSame($this->statusOf('BAIK')->id, $item->fresh()->master_status_id);
    }

    public function test_an_update_to_an_inactive_unit_is_refused_but_keeping_an_old_inactive_unit_is_allowed(): void
    {
        $item = $this->existing();
        $inactive = MasterUnit::factory()->create(['is_active' => false]);

        $this->patchItem('admin', $item, ['master_unit_id' => $inactive->id])->assertSessionHasErrors('master_unit_id');
        $this->assertSame($this->unit->id, $item->fresh()->master_unit_id);

        $this->unit->deactivate();
        $this->patchItem('admin', $item, ['master_unit_id' => $this->unit->id, 'quantity' => 4])->assertSessionHasNoErrors();
        $this->assertSame(4, $item->fresh()->quantity);
    }

    #[DataProvider('processOwnedStatuses')]
    public function test_a_component_with_a_process_owned_status_cannot_be_changed(string $code): void
    {
        $item = $this->existing(null, $code);

        $this->patchItem('admin', $item, ['quantity' => 9])->assertSessionHasErrors('asset');

        $this->assertSame(2, $item->fresh()->quantity);
    }

    public function test_a_component_of_an_asset_with_a_process_owned_status_cannot_be_changed(): void
    {
        $item = $this->existing($this->asset([], null, 'DIHIBAHKAN'));

        $this->patchItem('admin', $item, ['quantity' => 9])->assertSessionHasErrors('asset');

        $this->assertSame(2, $item->fresh()->quantity);
    }

    public function test_type_and_asset_never_change_through_an_update(): void
    {
        $item = $this->existing();
        $otherAsset = $this->asset();

        $this->patchItem('admin', $item, ['name' => 'X', 'type' => 'A', 'asset_id' => $otherAsset->id])->assertSessionHasNoErrors();

        $fresh = $item->fresh();
        $this->assertSame(ChildItemType::B, $fresh->type);
        $this->assertSame($item->asset_id, $fresh->asset_id);
    }

    public function test_an_item_of_another_asset_or_tenant_is_404(): void
    {
        $item = $this->existing();
        $foreignAsset = $this->asset([], $this->other);
        $foreign = $this->foreignComponent($foreignAsset, $this->other);

        $this->actingAsRole('admin')
            ->patch(route('assets.child-items.update', [$foreignAsset->id, $foreign->id]), ['name' => 'X'])
            ->assertNotFound();
        $this->actingAsRole('admin')
            ->patch(route('assets.child-items.update', [$item->asset_id, $foreign->id]), ['name' => 'X'])
            ->assertNotFound();
        $this->actingAsRole('admin')
            ->patch(route('assets.child-items.update', [$this->asset()->id, $item->id]), ['name' => 'X'])
            ->assertNotFound();

        $this->assertSame('Kursi Bar', $item->fresh()->name);
        $this->assertNotSame('X', $foreign->fresh()->name);
    }

    private function foreignComponent(Asset $asset, Tenant $tenant): AssetChildItem
    {
        app(TenantContext::class)->set($tenant);
        $item = AssetChildItem::factory()->typeB()->create(['asset_id' => $asset->id, 'master_unit_id' => $this->unit->id, 'master_status_id' => $this->statusOf('BAIK')->id]);
        app(TenantContext::class)->forget();

        return $item;
    }

    public function test_type_a_update_keeps_working_and_refuses_component_fields(): void
    {
        $this->actingAsRole('admin');
        app(TenantContext::class)->set($this->tenant);
        $a = app(ChildItemEditor::class)->create($this->asset(), $this->definition(), User::factory()->create());

        $this->patchItem('admin', $a, ['quantity' => 3])->assertSessionHasErrors('quantity');
        $this->patchItem('admin', $a, ['master_unit_id' => $this->unit->id])->assertSessionHasErrors('master_unit_id');
        $this->patchItem('admin', $a, ['name' => 'STNK Baru', 'is_active' => false])->assertSessionHasNoErrors();

        $this->assertSame('STNK Baru', $a->fresh()->name);
        $this->assertFalse($a->fresh()->is_active);
    }

    public function test_a_discarded_unit_that_did_not_change_still_allows_name_and_quantity_edits(): void
    {
        $item = $this->existing();
        // Dibuang lewat tabel: satuan yang dipakai komponen tidak dapat dibuang lewat model (BR-09 kelak).
        DB::table('master_units')->where('id', $this->unit->id)->update(['deleted_at' => now()]);

        $this->patchItem('admin', $item, ['name' => 'Kursi Lipat', 'quantity' => 6, 'master_unit_id' => $this->unit->id])
            ->assertSessionHasNoErrors();

        $this->assertSame(['Kursi Lipat', 6, $this->unit->id], [$item->fresh()->name, $item->fresh()->quantity, $item->fresh()->master_unit_id]);
    }

    public function test_switching_to_a_discarded_unit_is_refused(): void
    {
        $item = $this->existing();
        $gone = MasterUnit::factory()->create();
        $gone->discard();

        $this->patchItem('admin', $item, ['master_unit_id' => $gone->id])
            ->assertSessionHasErrors(['master_unit_id' => __('validation.custom.child_item.unit_unavailable')]);

        $this->assertSame($this->unit->id, $item->fresh()->master_unit_id);
    }

    public function test_prohibited_fields_use_the_wrong_type_message_and_the_component_quantity_label(): void
    {
        $this->store('admin', $this->asset()->id, $this->definition(['quantity' => 2]))
            ->assertSessionHasErrors(['quantity' => 'Jumlah tidak berlaku untuk tipe ini.']);
        $this->store('admin', $this->asset()->id, $this->payload(['interval_type' => 'year']))
            ->assertSessionHasErrors(['interval_type' => 'Jenis interval tidak berlaku untuk tipe ini.']);
        $this->store('admin', $this->asset()->id, $this->payload(['quantity' => 1000]))
            ->assertSessionHasErrors('quantity');
    }
}
