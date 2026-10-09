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
 * Checkpoint 5.1a -- `POST assets/{asset}/transfers` (SCR-F02) dengan matriks
 * kewenangan sungguhan: wewenang `asset.move` per role, isolasi tenant, dan
 * perlakuan penolakan (G-70): data basi = toast info (Inertia) atau 409 (JSON),
 * larangan bisnis = galat validasi, dan keduanya BUKAN galat di log.
 */
class AssetTransferHttpTest extends TestCase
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

    private function asset(?Tenant $tenant = null, string $statusCode = 'BAIK'): Asset
    {
        return Asset::factory()->create([
            'tenant_id' => ($tenant ?? $this->tenant)->id,
            'master_status_id' => MasterStatus::query()->where('code', $statusCode)->firstOrFail()->id,
        ]);
    }

    private function room(?Tenant $tenant = null): Location
    {
        return Location::factory()->room(Location::factory()->create(['tenant_id' => ($tenant ?? $this->tenant)->id]))->create();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(Asset $asset, array $overrides = []): array
    {
        return [
            'to_location_id' => $this->room()->id,
            'master_transfer_reason_id' => TransferReason::factory()->create(['tenant_id' => $asset->tenant_id])->id,
            'expected_location_id' => $asset->location_id,
            ...$overrides,
        ];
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

    public function test_a_move_redirects_to_the_asset_with_a_success_toast(): void
    {
        $asset = $this->asset();
        $payload = $this->payload($asset);

        $this->actingAsRole('inventaris')->post(route('assets.transfers.store', $asset), $payload)
            ->assertRedirect(route('assets.show', $asset))
            ->assertSessionHas('inertia.flash_data.toast.type', 'success')
            ->assertSessionHas('inertia.flash_data.toast.message', __('ui.asset_transfer.flash.saved'));

        $this->assertSame($payload['to_location_id'], $asset->fresh()->location_id);
        $transfer = AssetTransfer::query()->sole();
        $this->assertSame($payload['master_transfer_reason_id'], $transfer->master_transfer_reason_id);
        $this->assertSame($asset->location_id, $transfer->from_location_id);
    }

    #[DataProvider('roles')]
    public function test_only_roles_with_the_move_capability_may_move(string $role, bool $allowed): void
    {
        $asset = $this->asset();
        $payload = $this->payload($asset);

        $response = $this->actingAsRole($role)->post(route('assets.transfers.store', $asset), $payload);

        if ($allowed) {
            $response->assertRedirect(route('assets.show', $asset));
            $this->assertSame(1, AssetTransfer::query()->count());
            $this->assertSame($payload['to_location_id'], $asset->fresh()->location_id);
        } else {
            $response->assertForbidden();
            $this->assertSame(0, AssetTransfer::query()->count());
            $this->assertSame($asset->location_id, $asset->fresh()->location_id);
        }
    }

    public function test_the_asset_of_another_tenant_is_404(): void
    {
        $foreign = $this->asset($this->other);
        $payload = $this->payload($foreign);

        $this->actingAsRole('admin')->post(route('assets.transfers.store', $foreign), $payload)->assertNotFound();

        $this->assertSame(0, AssetTransfer::query()->withoutGlobalScopes()->count());
        $this->assertSame($foreign->location_id, $foreign->fresh()->location_id);
    }

    public function test_a_business_prohibition_is_a_validation_error_on_the_destination(): void
    {
        $asset = $this->asset();

        $this->actingAsRole('admin')->from(route('assets.show', $asset))
            ->post(route('assets.transfers.store', $asset), $this->payload($asset, ['to_location_id' => $asset->location_id]))
            ->assertRedirect(route('assets.show', $asset))
            ->assertSessionHasErrors(['to_location_id' => __('validation.custom.asset_transfer.same_location')]);

        $this->actingAsRole('admin')
            ->postJson(route('assets.transfers.store', $asset), $this->payload($asset, ['to_location_id' => $asset->location_id]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('to_location_id')
            ->assertJsonPath('errors.to_location_id.0', __('validation.custom.asset_transfer.same_location'));

        $this->assertSame(0, AssetTransfer::query()->count());
    }

    public function test_a_room_of_another_tenant_is_a_validation_error_on_the_destination(): void
    {
        $asset = $this->asset();
        $foreignRoom = $this->room($this->other);

        $this->actingAsRole('admin')->from(route('assets.show', $asset))
            ->post(route('assets.transfers.store', $asset), $this->payload($asset, ['to_location_id' => $foreignRoom->id]))
            ->assertSessionHasErrors(['to_location_id' => __('validation.custom.asset_transfer.destination_unavailable')]);

        $this->assertSame(0, AssetTransfer::query()->withoutGlobalScopes()->count());
        $this->assertSame($asset->location_id, $asset->fresh()->location_id);
    }

    public function test_a_reason_of_another_tenant_is_a_validation_error_on_the_reason(): void
    {
        $asset = $this->asset();
        $foreignReason = TransferReason::factory()->create(['tenant_id' => $this->other->id]);

        $this->actingAsRole('admin')->from(route('assets.show', $asset))
            ->post(route('assets.transfers.store', $asset), $this->payload($asset, ['master_transfer_reason_id' => $foreignReason->id]))
            ->assertSessionHasErrors(['master_transfer_reason_id' => __('validation.custom.asset_transfer.reason_unavailable')]);

        $this->assertSame(0, AssetTransfer::query()->withoutGlobalScopes()->count());
        $this->assertSame($asset->location_id, $asset->fresh()->location_id);
    }

    public function test_a_locking_status_is_a_validation_error_not_a_403(): void
    {
        $asset = $this->asset(statusCode: 'DALAM_PROSES_PENGHAPUSAN');

        $this->actingAsRole('admin')->from(route('assets.show', $asset))
            ->post(route('assets.transfers.store', $asset), $this->payload($asset))
            ->assertStatus(302)
            ->assertSessionHasErrors(['asset' => __('validation.custom.asset_transfer.status_locked')]);

        $this->assertSame(0, AssetTransfer::query()->count());
    }

    public function test_stale_data_redirects_to_the_asset_with_an_info_toast(): void
    {
        $asset = $this->asset();
        $payload = $this->payload($asset, ['expected_location_id' => $this->room()->id]);

        $this->actingAsRole('admin')->from(route('assets.index'))
            ->post(route('assets.transfers.store', $asset), $payload)
            ->assertRedirect(route('assets.show', $asset))
            ->assertSessionHas('inertia.flash_data.toast.type', 'info')
            ->assertSessionHas('inertia.flash_data.toast.message', __('ui.asset_transfer.flash.stale_location'));

        $this->assertSame(0, AssetTransfer::query()->count());
        $this->assertSame($asset->location_id, $asset->fresh()->location_id);
    }

    public function test_stale_data_asking_for_json_gets_409(): void
    {
        $asset = $this->asset();
        $payload = $this->payload($asset, ['expected_location_id' => $this->room()->id]);

        $this->actingAsRole('admin')->postJson(route('assets.transfers.store', $asset), $payload)
            ->assertStatus(409)
            ->assertJsonPath('reason', AssetTransferException::REASON_STALE_LOCATION)
            ->assertJsonPath('message', __('ui.asset_transfer.flash.stale_location'));

        $this->assertSame(0, AssetTransfer::query()->count());
    }

    public function test_handled_rejections_are_logged_as_info_and_never_as_errors(): void
    {
        $asset = $this->asset();
        $logs = $this->captureLogRecords();

        $this->actingAsRole('admin')->post(route('assets.transfers.store', $asset), $this->payload($asset, ['expected_location_id' => $this->room()->id]));
        $this->actingAsRole('admin')->post(route('assets.transfers.store', $asset), $this->payload($asset, ['to_location_id' => $asset->location_id]));

        $this->assertFalse($logs->hasErrorRecords());
        $this->assertFalse($logs->hasCriticalRecords());
        $this->assertFalse($logs->hasEmergencyRecords());

        $reasons = collect($logs->getRecords())
            ->filter(fn ($record): bool => $record->level->getName() === 'INFO')
            ->map(fn ($record): mixed => $record->context['reason'] ?? null)
            ->all();

        $this->assertContains(AssetTransferException::REASON_STALE_LOCATION, $reasons);
        $this->assertContains(AssetTransferException::REASON_SAME_LOCATION, $reasons);
        $this->assertTrue($logs->hasInfoThatContains($asset->id));
    }

    public function test_empty_input_is_refused_with_indonesian_attribute_names(): void
    {
        $asset = $this->asset();

        $this->actingAsRole('admin')->from(route('assets.show', $asset))
            ->post(route('assets.transfers.store', $asset), [])
            ->assertSessionHasErrors([
                'to_location_id' => __('validation.required', ['attribute' => 'Ruangan tujuan']),
                'master_transfer_reason_id' => __('validation.required', ['attribute' => 'Alasan pemindahan']),
                'expected_location_id' => __('validation.required', ['attribute' => 'Lokasi saat ini']),
            ]);

        $this->assertSame(0, AssetTransfer::query()->count());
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
