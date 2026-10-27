<?php

namespace Tests\Feature\Assets;

use App\Models\Asset;
use App\Models\AssetStatusHistory;
use App\Models\MasterStatus;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Assets\AssetStatusChanger;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterStatusSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * Checkpoint 4.4a -- SCR-C03 Detail Aset, SCR-C14 Riwayat Status, dan rute
 * ubah status SCR-C16: tab per kapabilitas lihat, tombol per kapabilitas
 * tindakan, isolasi tenant, dan riwayat yang hanya bertambah.
 */
class AssetDetailTest extends TestCase
{
    use BuildsTenantRoles, RefreshDatabase;

    private Tenant $tenant;

    private Tenant $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([TenantSeeder::class, RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class, MasterStatusSeeder::class]);
        $this->tenant = Tenant::query()->where('code', 'SY')->firstOrFail();
        $this->other = Tenant::query()->where('code', 'JP')->firstOrFail();
    }

    private function actingAsRole(string $roleCode, ?Tenant $tenant = null): static
    {
        $tenant ??= $this->tenant;
        $user = $this->userWithRole($tenant, Role::query()->where('code', $roleCode)->firstOrFail());

        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $tenant->id]);
    }

    private function statusOf(string $code): MasterStatus
    {
        return MasterStatus::query()->where('code', $code)->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function asset(array $overrides = [], ?Tenant $tenant = null, string $statusCode = 'BAIK'): Asset
    {
        return Asset::factory()->create([
            'tenant_id' => ($tenant ?? $this->tenant)->id,
            'master_status_id' => $this->statusOf($statusCode)->id,
            ...$overrides,
        ]);
    }

    /**
     * @return array<string, array{0: string, 1: bool, 2: bool, 3: bool}>
     */
    public static function tabAccess(): array
    {
        // [role, movement, maintenance (HANYA tab Jadwal; maintenance.view), depreciation] -- dari matriks PRD-10 yang di-seed. Tab Riwayat Pemeliharaan digerbang `asset.view` (6.3b, K9): SELALU ada.
        return [
            'admin' => ['admin', true, true, true],
            'inventaris' => ['inventaris', true, true, true],
            'sarpras' => ['sarpras', true, true, true],
            'bendahara' => ['bendahara', true, true, true],
            'sekretariat' => ['sekretariat', true, true, true],
            'romo' => ['romo', true, true, true],
            'auditor' => ['auditor', true, false, false],
        ];
    }

    #[DataProvider('tabAccess')]
    public function test_tabs_follow_the_view_capability_of_their_module(string $role, bool $movement, bool $maintenance, bool $depreciation): void
    {
        $asset = $this->asset();

        $this->actingAsRole($role)->get(route('assets.show', $asset))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('assets/show')
            ->where('tabs', function ($tabs) use ($movement, $maintenance, $depreciation): bool {
                $tabs = collect($tabs);

                return $tabs->contains('movement_history') === $movement
                    && $tabs->contains('maintenance_history')
                    && $tabs->contains('schedule') === $maintenance
                    && $tabs->contains('depreciation_history') === $depreciation
                    && $tabs->contains('summary') && $tabs->contains('status_history') && $tabs->contains('files')
                    && $tabs->contains('child_a') && $tabs->contains('child_b');
            })
        );
    }

    public function test_the_header_and_value_panel_are_sent(): void
    {
        $asset = $this->asset(['book_value_accounting' => '900000.00', 'book_value_tax' => '800000.00', 'is_on_loan' => true]);

        $this->actingAsRole('romo')->get(route('assets.show', $asset))->assertInertia(fn (Assert $page) => $page
            ->where('asset.asset_number', $asset->asset_number)
            ->where('asset.name', $asset->item->name)
            ->where('asset.status.name', 'Baik')
            ->where('asset.status.mengunci_transaksi', false)
            ->where('asset.is_on_loan', true)
            ->where('asset.photo_url', null)
            ->where('asset.acquired', '15/03/2024')
            ->where('asset.purchase_price', '1000000.00')
            ->where('asset.book_value_accounting', '900000.00')
            ->where('asset.book_value_tax', '800000.00')
            ->where('asset.useful_life_years', 5)
            ->where('asset.tax_group', 'I')
        );
    }

    public function test_the_asset_of_another_tenant_is_404_for_show_and_status(): void
    {
        $foreign = $this->asset([], $this->other);

        $this->actingAsRole('admin')->get(route('assets.show', $foreign->id))->assertNotFound();
        $this->actingAsRole('admin')->post(route('assets.status.store', $foreign->id), [
            'status_id' => $this->statusOf('RUSAK_RINGAN')->id,
            'note' => 'Uji',
        ])->assertNotFound();
        $this->assertSame(0, AssetStatusHistory::query()->withoutGlobalScopes()->count());
    }

    public function test_the_timeline_lists_changes_newest_first_with_status_names(): void
    {
        $asset = $this->asset();
        $admin = User::factory()->create(['name' => 'Petugas Satu']);
        $changer = app(AssetStatusChanger::class);
        app(TenantContext::class)->set($this->tenant);

        $changer->changeManually($asset, $this->statusOf('RUSAK_RINGAN'), $admin, 'Retak');
        $changer->changeManually($asset, $this->statusOf('RUSAK_BERAT'), $admin, 'Patah');

        $this->actingAsRole('auditor')->get(route('assets.show', $asset))->assertInertia(fn (Assert $page) => $page
            ->has('status_history', 2)
            ->where('status_history.0.from_status', 'Rusak Ringan')
            ->where('status_history.0.to_status', 'Rusak Berat')
            ->where('status_history.0.note', 'Patah')
            ->where('status_history.0.changed_by', 'Petugas Satu')
            ->where('status_history.0.source', 'manual')
            ->where('status_history.1.from_status', 'Baik')
            ->where('status_history.1.to_status', 'Rusak Ringan')
            ->where('asset.created_at', $asset->created_at->toIso8601String())
        );
    }

    public function test_a_new_asset_has_an_empty_timeline(): void
    {
        $asset = $this->asset();

        $this->actingAsRole('admin')->get(route('assets.show', $asset))
            ->assertInertia(fn (Assert $page) => $page->where('status_history', []));
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function statusButton(): array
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

    #[DataProvider('statusButton')]
    public function test_the_change_status_flag_and_route_follow_the_capability(string $role, bool $allowed): void
    {
        $asset = $this->asset();

        $this->actingAsRole($role)->get(route('assets.show', $asset))->assertInertia(fn (Assert $page) => $page
            ->where('can.change_status', $allowed)
            ->where('can.print_sticker', $allowed)
        );

        $response = $this->actingAsRole($role)->post(route('assets.status.store', $asset), [
            'status_id' => $this->statusOf('RUSAK_RINGAN')->id,
            'note' => 'Layar retak',
        ]);

        if ($allowed) {
            $response->assertRedirect(route('assets.show', $asset));
            $this->assertSame($this->statusOf('RUSAK_RINGAN')->id, $asset->fresh()->master_status_id);
        } else {
            $response->assertForbidden();
            $this->assertSame($this->statusOf('BAIK')->id, $asset->fresh()->master_status_id);
        }
    }

    public function test_changeable_statuses_exclude_the_current_and_process_owned_ones(): void
    {
        $custom = MasterStatus::factory()->create(['name' => 'Dipinjam Keluar', 'mengunci_transaksi' => true]);
        MasterStatus::factory()->create(['name' => 'Nonaktif Buatan', 'is_active' => false]);
        $asset = $this->asset();

        $this->actingAsRole('admin')->get(route('assets.show', $asset))->assertInertia(fn (Assert $page) => $page
            ->where('changeable_statuses', function ($statuses) use ($custom): bool {
                $names = collect($statuses)->pluck('name');

                return $names->contains($custom->name)
                    && $names->contains('Rusak Ringan')
                    && ! $names->contains('Baik')
                    && ! $names->contains('Hilang')
                    && ! $names->contains('Dihapus')
                    && ! $names->contains('Dihibahkan')
                    && ! $names->contains('Dalam Proses Penghapusan')
                    && ! $names->contains('Nonaktif (Diganti)')
                    && ! $names->contains('Nonaktif Buatan');
            })
        );
    }

    public function test_changeable_statuses_carry_the_three_behaviour_flags_and_an_id(): void
    {
        MasterStatus::factory()->create([
            'name' => 'Dipinjam Keluar',
            'dihitung_aset_aktif' => true,
            'wajib_diaudit' => false,
            'mengunci_transaksi' => true,
        ]);
        $asset = $this->asset();

        $this->actingAsRole('admin')->get(route('assets.show', $asset))->assertInertia(fn (Assert $page) => $page
            ->where('changeable_statuses', function ($statuses): bool {
                $custom = collect($statuses)->firstWhere('name', 'Dipinjam Keluar');
                $minor = collect($statuses)->firstWhere('name', 'Rusak Ringan');

                return $custom['id'] === MasterStatus::query()->where('name', 'Dipinjam Keluar')->value('id')
                    && $custom['dihitung_aset_aktif'] === true
                    && $custom['wajib_diaudit'] === false
                    && $custom['mengunci_transaksi'] === true
                    && $minor['mengunci_transaksi'] === false;
            })
        );
    }

    public function test_a_locking_custom_status_can_be_saved_and_writes_history(): void
    {
        $custom = MasterStatus::factory()->create(['name' => 'Dipinjam Keluar', 'mengunci_transaksi' => true]);
        $asset = $this->asset();

        $this->actingAsRole('inventaris')->post(route('assets.status.store', $asset), [
            'status_id' => $custom->id,
            'note' => 'Dipinjamkan ke stasi',
        ])->assertRedirect(route('assets.show', $asset));

        $this->assertSame($custom->id, $asset->fresh()->master_status_id);
        $history = AssetStatusHistory::query()->withoutGlobalScopes()->sole();
        $this->assertSame('Dipinjamkan ke stasi', $history->note);
        $this->assertSame($custom->id, $history->to_status_id);
    }

    public function test_a_blank_note_is_refused_with_the_lang_message(): void
    {
        $asset = $this->asset();

        $this->actingAsRole('admin')->from(route('assets.show', $asset))->post(route('assets.status.store', $asset), [
            'status_id' => $this->statusOf('RUSAK_RINGAN')->id,
            'note' => '   ',
        ])->assertSessionHasErrors(['note' => __('validation.custom.note.note_required')]);

        $this->assertSame($this->statusOf('BAIK')->id, $asset->fresh()->master_status_id);
    }

    public function test_an_asset_held_by_a_process_status_is_blocked_with_a_reason_but_the_capability_stays(): void
    {
        $asset = $this->asset([], null, 'DIHAPUS');

        $this->actingAsRole('admin')->get(route('assets.show', $asset))->assertInertia(fn (Assert $page) => $page
            ->where('can.change_status', true)
            ->where('changeable_statuses', [])
            ->where('change_status_blocked_reason', __('validation.custom.status_id.owned_by_process_source'))
        );

        // Ditegakkan AssetStatusChanger sebagai galat validasi (bukan 403 dari Policy).
        $this->actingAsRole('admin')->from(route('assets.show', $asset))->post(route('assets.status.store', $asset), [
            'status_id' => $this->statusOf('BAIK')->id,
            'note' => 'Uji',
        ])->assertSessionHasErrors(['status_id' => __('validation.custom.status_id.owned_by_process_source')])->assertStatus(302);
        $this->assertSame($this->statusOf('DIHAPUS')->id, $asset->fresh()->master_status_id);
        $this->assertSame(0, AssetStatusHistory::query()->withoutGlobalScopes()->count());
    }

    public function test_the_status_route_answers_422_for_json_when_the_asset_is_held_by_a_process(): void
    {
        $asset = $this->asset([], null, 'DIHAPUS');

        $this->actingAsRole('admin')->postJson(route('assets.status.store', $asset), [
            'status_id' => $this->statusOf('BAIK')->id,
            'note' => 'Uji',
        ])->assertUnprocessable()->assertJsonValidationErrors('status_id');
    }

    public function test_the_blocked_reason_is_null_for_a_normal_asset_and_for_a_user_without_the_capability(): void
    {
        $normal = $this->asset();
        $held = $this->asset([], null, 'DIHAPUS');

        $this->actingAsRole('admin')->get(route('assets.show', $normal))
            ->assertInertia(fn (Assert $page) => $page->where('change_status_blocked_reason', null));

        $this->actingAsRole('romo')->get(route('assets.show', $held))
            ->assertInertia(fn (Assert $page) => $page
                ->where('can.change_status', false)
                ->where('change_status_blocked_reason', null)
                ->where('changeable_statuses', [])
            );
    }

    public function test_status_refusals_show_lang_text_without_requirement_numbers(): void
    {
        $asset = $this->asset();
        $inactive = MasterStatus::factory()->create(['is_active' => false]);
        $cases = [
            [$this->statusOf('HILANG')->id, 'owned_by_process_target'],
            [$this->statusOf('BAIK')->id, 'same_status'],
            [$inactive->id, 'target_inactive'],
        ];

        foreach ($cases as [$statusId, $reason]) {
            $response = $this->actingAsRole('admin')->from(route('assets.show', $asset))
                ->post(route('assets.status.store', $asset), ['status_id' => $statusId, 'note' => 'Uji']);

            $response->assertSessionHasErrors(['status_id' => __("validation.custom.status_id.{$reason}")]);
            $shown = session('errors')->first('status_id');
            $this->assertStringNotContainsString('BR-', $shown);
            $this->assertStringNotContainsString('[', $shown);
        }

        $this->assertSame(0, AssetStatusHistory::query()->withoutGlobalScopes()->count());
    }

    public function test_submitting_the_same_status_twice_writes_one_history_row_and_refuses_the_second(): void
    {
        $asset = $this->asset();
        $payload = ['status_id' => $this->statusOf('RUSAK_RINGAN')->id, 'note' => 'Retak di sisi kiri'];
        $this->actingAsRole('admin');

        $this->from(route('assets.show', $asset))->post(route('assets.status.store', $asset), $payload)
            ->assertRedirect(route('assets.show', $asset))->assertSessionHasNoErrors();
        $this->from(route('assets.show', $asset))->post(route('assets.status.store', $asset), $payload)
            ->assertSessionHasErrors(['status_id' => __('validation.custom.status_id.same_status')]);

        $this->assertSame(1, AssetStatusHistory::query()->withoutGlobalScopes()->count());
    }

    public function test_the_status_form_needs_a_note_and_rejects_a_process_owned_target(): void
    {
        $asset = $this->asset();

        $this->actingAsRole('admin')->post(route('assets.status.store', $asset), ['status_id' => $this->statusOf('RUSAK_RINGAN')->id, 'note' => ''])
            ->assertSessionHasErrors('note');
        $this->actingAsRole('admin')->post(route('assets.status.store', $asset), ['status_id' => $this->statusOf('HILANG')->id, 'note' => 'Uji'])
            ->assertSessionHasErrors('status_id');
        $this->actingAsRole('admin')->post(route('assets.status.store', $asset), ['status_id' => $this->statusOf('BAIK')->id, 'note' => 'Uji'])
            ->assertSessionHasErrors('status_id');
        $this->actingAsRole('admin')->post(route('assets.status.store', $asset), ['status_id' => 'bukan-status', 'note' => 'Uji'])
            ->assertSessionHasErrors('status_id');

        $this->assertSame(0, AssetStatusHistory::query()->withoutGlobalScopes()->count());
    }

    public function test_there_is_no_route_to_edit_or_delete_history_or_change_status_by_other_verbs(): void
    {
        $statusRoutes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route): bool => str_starts_with($route->uri(), 'assets/{asset}') && str_contains($route->uri(), 'status'));

        $this->assertSame(['POST'], $statusRoutes->flatMap(fn ($route) => $route->methods())->reject(fn ($verb) => in_array($verb, ['GET', 'HEAD'], true))->unique()->values()->all());
        $this->assertFalse(Route::has('assets.status.update'));
        $this->assertFalse(Route::has('assets.status.destroy'));
    }

    public function test_the_detail_page_offers_no_actions_of_other_phases(): void
    {
        $asset = $this->asset();

        $this->actingAsRole('admin')->get(route('assets.show', $asset))->assertInertia(fn (Assert $page) => $page
            // Lima tombol lama ditambah Pinjamkan/Kembalikan (5.4b), Hibahkan (5.6a), dan penanda simpan Jadwal Pemeliharaan (6.2a), dan Catat Pemeliharaan (6.3a); tidak ada tombol fase lain.
            ->has('can', 10)
            ->has('can.change_status')
            ->has('can.print_sticker')
            ->has('can.edit')
            ->has('can.manage_child_items')
            ->has('can.move')
            ->has('can.lend')
            ->has('can.return_loan')
            ->has('can.grant')
            ->has('can.manage_maintenance_schedule')
            ->has('can.record_maintenance')
        );
    }
}
