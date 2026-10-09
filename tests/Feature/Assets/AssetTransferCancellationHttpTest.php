<?php

namespace Tests\Feature\Assets;

use App\Exceptions\AssetTransferException;
use App\Models\Asset;
use App\Models\AssetTransfer;
use App\Models\Location;
use App\Models\MasterStatus;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TransferReason;
use App\Models\User;
use App\Support\Assets\AssetMover;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterStatusSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsTenantRoles;
use Tests\Concerns\CapturesLogRecords;
use Tests\TestCase;

/**
 * Checkpoint 5.2 -- `POST assets/{asset}/transfers/{transfer}/cancellation` (SCR-F09)
 * dengan matriks kewenangan sungguhan: wewenang `asset.move` per role, isolasi
 * tenant dan aset, galat per kolom, serta perlakuan konflik (409 / toast info)
 * yang BUKAN galat di log (G-70).
 */
class AssetTransferCancellationHttpTest extends TestCase
{
    use BuildsTenantRoles, CapturesLogRecords, RefreshDatabase;

    private Tenant $tenant;

    private Tenant $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([TenantSeeder::class, RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class, MasterStatusSeeder::class]);
        $this->tenant = Tenant::query()->where('code', 'SY')->firstOrFail();
        $this->other = Tenant::query()->where('code', 'JP')->firstOrFail();
        app(TenantContext::class)->set($this->tenant);
    }

    private function actingAsRole(string $roleCode, ?Tenant $tenant = null): static
    {
        $tenant ??= $this->tenant;
        $user = $this->userWithRole($tenant, Role::query()->where('code', $roleCode)->firstOrFail());

        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $tenant->id]);
    }

    /**
     * Aset yang sudah dipindahkan sekali di tenant tertentu.
     *
     * @return array{0: Asset, 1: AssetTransfer}
     */
    private function movedAsset(?Tenant $tenant = null): array
    {
        $tenant ??= $this->tenant;
        app(TenantContext::class)->set($tenant);
        $asset = Asset::factory()->create([
            'tenant_id' => $tenant->id,
            'master_status_id' => MasterStatus::query()->where('code', 'BAIK')->firstOrFail()->id,
        ]);
        $room = Location::factory()->room(Location::factory()->create(['tenant_id' => $tenant->id]))->create();
        $transfer = app(AssetMover::class)->move(
            $asset,
            $room->id,
            TransferReason::factory()->create(['tenant_id' => $tenant->id])->id,
            $asset->location_id,
            User::factory()->create(),
        );
        app(TenantContext::class)->set($this->tenant);

        return [$asset, $transfer];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(Asset $asset, array $overrides = []): array
    {
        return [
            'master_transfer_reason_id' => TransferReason::factory()->create(['tenant_id' => $asset->tenant_id])->id,
            ...$overrides,
        ];
    }

    private function url(Asset $asset, AssetTransfer $transfer): string
    {
        return route('assets.transfers.cancellation.store', [$asset, $transfer]);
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

    public function test_a_correction_redirects_back_with_a_success_toast(): void
    {
        [$asset, $transfer] = $this->movedAsset();
        $origin = $transfer->from_location_id;

        $this->actingAsRole('inventaris')->from(route('movements.index'))
            ->post($this->url($asset, $transfer), $this->payload($asset))
            ->assertRedirect(route('movements.index'))
            ->assertSessionHas('inertia.flash_data.toast.type', 'success')
            ->assertSessionHas('inertia.flash_data.toast.message', __('ui.movement_correction.flash.saved'));

        $this->assertSame($origin, $asset->fresh()->location_id);
        $this->assertSame(2, AssetTransfer::query()->count());
        $this->assertTrue(AssetTransfer::query()->where('cancels_transfer_id', $transfer->id)->sole()->is_cancellation);
    }

    public function test_without_a_previous_page_it_falls_back_to_the_movement_history(): void
    {
        [$asset, $transfer] = $this->movedAsset();

        $this->actingAsRole('admin')->post($this->url($asset, $transfer), $this->payload($asset))
            ->assertRedirect(route('movements.index'));
    }

    #[DataProvider('roles')]
    public function test_only_roles_with_the_move_capability_may_correct(string $role, bool $allowed): void
    {
        [$asset, $transfer] = $this->movedAsset();
        $moved = $asset->fresh()->location_id;

        $response = $this->actingAsRole($role)->post($this->url($asset, $transfer), $this->payload($asset));

        if ($allowed) {
            $response->assertRedirect();
            $this->assertSame(2, AssetTransfer::query()->count());
            $this->assertSame($transfer->from_location_id, $asset->fresh()->location_id);
        } else {
            $response->assertForbidden();
            $this->assertSame(1, AssetTransfer::query()->count());
            $this->assertSame($moved, $asset->fresh()->location_id);
        }
    }

    public function test_a_custom_role_without_the_move_capability_is_forbidden(): void
    {
        [$asset, $transfer] = $this->movedAsset();
        $role = $this->roleWith('pelihat_aset', ['asset.view', 'movement.view']);
        $user = $this->userWithRole($this->tenant, $role);

        $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->post($this->url($asset, $transfer), $this->payload($asset))
            ->assertForbidden();

        $this->assertSame(1, AssetTransfer::query()->count());
    }

    public function test_a_row_of_another_tenant_is_404(): void
    {
        [$foreignAsset, $foreignTransfer] = $this->movedAsset($this->other);
        $moved = Asset::query()->withoutGlobalScopes()->findOrFail($foreignAsset->id)->location_id;

        $this->actingAsRole('admin')->post($this->url($foreignAsset, $foreignTransfer), $this->payload($foreignAsset))->assertNotFound();

        $this->assertSame(1, AssetTransfer::query()->withoutGlobalScopes()->count());
        $this->assertSame($moved, Asset::query()->withoutGlobalScopes()->findOrFail($foreignAsset->id)->location_id);
    }

    public function test_a_row_that_belongs_to_another_asset_in_the_url_is_404(): void
    {
        [$asset] = $this->movedAsset();
        [, $otherTransfer] = $this->movedAsset();

        $this->actingAsRole('admin')->post($this->url($asset, $otherTransfer), $this->payload($asset))->assertNotFound();

        $this->assertSame(2, AssetTransfer::query()->count());
    }

    public function test_empty_input_is_refused_with_an_indonesian_attribute_name(): void
    {
        [$asset, $transfer] = $this->movedAsset();

        $this->actingAsRole('admin')->from(route('movements.index'))
            ->post($this->url($asset, $transfer), [])
            ->assertSessionHasErrors(['master_transfer_reason_id' => __('validation.required', ['attribute' => 'Alasan pemindahan'])]);

        $this->actingAsRole('admin')->from(route('movements.index'))
            ->post($this->url($asset, $transfer), ['master_transfer_reason_id' => 'bukan-uuid'])
            ->assertSessionHasErrors('master_transfer_reason_id');

        $this->assertSame(1, AssetTransfer::query()->count());
    }

    public function test_an_unavailable_reason_is_a_validation_error_on_the_reason(): void
    {
        [$asset, $transfer] = $this->movedAsset();
        $foreign = TransferReason::factory()->create(['tenant_id' => $this->other->id]);

        $this->actingAsRole('admin')->from(route('movements.index'))
            ->post($this->url($asset, $transfer), ['master_transfer_reason_id' => $foreign->id])
            ->assertSessionHasErrors(['master_transfer_reason_id' => __('validation.custom.asset_transfer.reason_unavailable')]);

        $this->assertSame(1, AssetTransfer::query()->count());
    }

    public function test_a_business_prohibition_is_a_validation_error_on_the_transfer_field(): void
    {
        [$asset, $transfer] = $this->movedAsset();
        $transfer->fromLocation->update(['is_active' => false]);

        $this->actingAsRole('admin')->from(route('movements.index'))
            ->post($this->url($asset, $transfer), $this->payload($asset))
            ->assertRedirect(route('movements.index'))
            ->assertSessionHasErrors(['transfer' => __('validation.custom.asset_transfer.origin_unavailable')]);

        $this->actingAsRole('admin')
            ->postJson($this->url($asset, $transfer), $this->payload($asset))
            ->assertStatus(422)
            ->assertJsonPath('errors.transfer.0', __('validation.custom.asset_transfer.origin_unavailable'));

        $this->assertSame(1, AssetTransfer::query()->count());
    }

    public function test_correcting_a_cancellation_row_is_a_validation_error(): void
    {
        [$asset, $transfer] = $this->movedAsset();
        $cancellation = app(AssetMover::class)->cancelTransfer($transfer, $this->payload($asset)['master_transfer_reason_id'], User::factory()->create());

        $this->actingAsRole('admin')->from(route('movements.index'))
            ->post($this->url($asset, $cancellation), $this->payload($asset))
            ->assertSessionHasErrors(['transfer' => __('validation.custom.asset_transfer.cancellation_not_correctable')]);

        $this->assertSame(2, AssetTransfer::query()->count());
    }

    public function test_a_locking_status_is_a_validation_error_on_the_transfer_field_not_a_403(): void
    {
        [$asset, $transfer] = $this->movedAsset();
        $asset->forceFill(['master_status_id' => MasterStatus::query()->where('code', 'DALAM_PROSES_PENGHAPUSAN')->firstOrFail()->id])->saveQuietly();

        $this->actingAsRole('admin')->from(route('movements.index'))
            ->post($this->url($asset, $transfer), $this->payload($asset))
            ->assertStatus(302)
            ->assertSessionHasErrors(['transfer' => __('validation.custom.asset_transfer.status_locked')]);

        $this->assertSame(1, AssetTransfer::query()->count());
    }

    public function test_a_second_correction_of_the_same_row_is_a_conflict_toast_for_inertia(): void
    {
        [$asset, $transfer] = $this->movedAsset();
        $this->actingAsRole('admin')->post($this->url($asset, $transfer), $this->payload($asset));

        $this->actingAsRole('admin')->from(route('movements.index'))
            ->post($this->url($asset, $transfer), $this->payload($asset))
            ->assertRedirect(route('movements.index'))
            ->assertSessionHas('inertia.flash_data.toast.type', 'info')
            ->assertSessionHas('inertia.flash_data.toast.message', __('ui.movement_correction.flash.already_cancelled'))
            ->assertSessionHasNoErrors();

        $this->assertSame(2, AssetTransfer::query()->count());
    }

    public function test_a_row_that_is_no_longer_the_latest_is_a_conflict_toast_for_inertia(): void
    {
        [$asset, $transfer] = $this->movedAsset();
        $room = Location::factory()->room(Location::factory()->create(['tenant_id' => $this->tenant->id]))->create();
        app(AssetMover::class)->move($asset, $room->id, $this->payload($asset)['master_transfer_reason_id'], $asset->fresh()->location_id, User::factory()->create());

        $this->actingAsRole('admin')->from(route('movements.index'))
            ->post($this->url($asset, $transfer), $this->payload($asset))
            ->assertRedirect(route('movements.index'))
            ->assertSessionHas('inertia.flash_data.toast.type', 'info')
            ->assertSessionHas('inertia.flash_data.toast.message', __('ui.movement_correction.flash.not_latest'));

        $this->assertSame(2, AssetTransfer::query()->count());
    }

    public function test_conflicts_asking_for_json_get_409_with_the_reason(): void
    {
        [$asset, $transfer] = $this->movedAsset();
        $this->actingAsRole('admin')->postJson($this->url($asset, $transfer), $this->payload($asset))->assertRedirect();

        $this->actingAsRole('admin')->postJson($this->url($asset, $transfer), $this->payload($asset))
            ->assertStatus(409)
            ->assertJsonPath('reason', AssetTransferException::REASON_ALREADY_CANCELLED)
            ->assertJsonPath('message', __('ui.movement_correction.flash.already_cancelled'));

        [$otherAsset, $oldTransfer] = $this->movedAsset();
        $room = Location::factory()->room(Location::factory()->create(['tenant_id' => $this->tenant->id]))->create();
        app(AssetMover::class)->move($otherAsset, $room->id, $this->payload($otherAsset)['master_transfer_reason_id'], $otherAsset->fresh()->location_id, User::factory()->create());

        $this->actingAsRole('admin')->postJson($this->url($otherAsset, $oldTransfer), $this->payload($otherAsset))
            ->assertStatus(409)
            ->assertJsonPath('reason', AssetTransferException::REASON_TRANSFER_NOT_LATEST)
            ->assertJsonPath('message', __('ui.movement_correction.flash.not_latest'));
    }

    public function test_handled_rejections_are_logged_as_info_and_never_as_errors(): void
    {
        [$asset, $transfer] = $this->movedAsset();
        $logs = $this->captureLogRecords();

        $this->actingAsRole('admin')->post($this->url($asset, $transfer), $this->payload($asset));
        $this->actingAsRole('admin')->post($this->url($asset, $transfer), $this->payload($asset));
        $this->actingAsRole('admin')->post($this->url($asset, $transfer), ['master_transfer_reason_id' => TransferReason::factory()->create(['tenant_id' => $this->other->id])->id]);

        $this->assertFalse($logs->hasErrorRecords());
        $this->assertFalse($logs->hasCriticalRecords());
        $this->assertFalse($logs->hasEmergencyRecords());

        $reasons = collect($logs->getRecords())
            ->filter(fn ($record): bool => $record->level->getName() === 'INFO')
            ->map(fn ($record): mixed => $record->context['reason'] ?? null)
            ->all();

        $this->assertContains(AssetTransferException::REASON_ALREADY_CANCELLED, $reasons);
        $this->assertTrue($logs->hasInfoThatContains($transfer->id));
    }

    public function test_there_is_no_route_to_update_or_delete_a_transfer(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route): bool => str_contains($route->uri(), 'transfers'));

        $this->assertNotEmpty($routes);

        foreach ($routes as $route) {
            $this->assertSame(['POST'], $route->methods(), "Rute [{$route->uri()}] hanya boleh POST (BR-20, S-04).");
        }
    }
}
