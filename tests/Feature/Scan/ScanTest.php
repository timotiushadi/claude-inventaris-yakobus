<?php

namespace Tests\Feature\Scan;

use App\Enums\ScanCodeKind;
use App\Models\Asset;
use App\Models\AssetPhoto;
use App\Models\Location;
use App\Models\MasterStatus;
use App\Models\Role;
use App\Models\Tenant;
use App\Support\Assets\ChangeableStatuses;
use App\Support\Scan\ScanCodeResolver;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterStatusSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * Checkpoint 4.6 (tahap 1, backend) -- SCR-D01 titik masuk scan: penggolongan
 * kode (nomor aset, URL ruangan, tidak dikenali), kartu ringkas aset, batas
 * kapabilitas `asset.scan-qr`, dan isolasi tenant (ADR-0001).
 */
class ScanTest extends TestCase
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

    private function actingAsRole(string $roleCode): static
    {
        $user = $this->userWithRole($this->tenant, Role::query()->where('code', $roleCode)->firstOrFail());

        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->tenant->id]);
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
        $main = Location::factory()->create(['tenant_id' => ($tenant ?? $this->tenant)->id]);

        return Location::factory()->room($main)->create();
    }

    private function scan(string $code): TestResponse
    {
        return $this->post(route('scan.resolve'), ['code' => $code]);
    }

    public function test_the_scan_screen_opens_for_a_holder_of_the_capability(): void
    {
        $this->actingAsRole('sarpras')->get(route('scan.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('scan/index')->where('result', null));
    }

    public function test_the_exact_asset_number_redirects_to_the_card(): void
    {
        $asset = $this->asset();

        $this->actingAsRole('inventaris')->scan($asset->asset_number)
            ->assertRedirect(route('scan.assets.show', $asset));
    }

    /**
     * @return array<string, array{0: callable(string): string}>
     */
    public static function noisyForms(): array
    {
        return [
            'huruf kecil' => [fn (string $n): string => strtolower($n)],
            'spasi di ujung' => [fn (string $n): string => "  {$n}  "],
            'baris baru di ujung' => [fn (string $n): string => "\n{$n}\r\n"],
            'tanda pisah en dash' => [fn (string $n): string => str_replace('-', "\u{2013}", $n)],
            'tanda pisah em dash' => [fn (string $n): string => str_replace('-', "\u{2014}", $n)],
            'tanda hubung U+2010' => [fn (string $n): string => str_replace('-', "\u{2010}", $n)],
            'tanda hubung U+2011' => [fn (string $n): string => str_replace('-', "\u{2011}", $n)],
            'tanda minus U+2212' => [fn (string $n): string => str_replace('-', "\u{2212}", $n)],
            'NBSP di ujung' => [fn (string $n): string => "\u{00A0}{$n}\u{00A0}"],
            'zero-width space di ujung' => [fn (string $n): string => "\u{200B}{$n}\u{200B}"],
        ];
    }

    /**
     * @param  callable(string): string  $mangle
     */
    #[DataProvider('noisyForms')]
    public function test_noisy_asset_numbers_are_still_recognised(callable $mangle): void
    {
        $asset = $this->asset();

        $this->actingAsRole('admin')->scan($mangle($asset->asset_number))
            ->assertRedirect(route('scan.assets.show', $asset));
    }

    public function test_a_well_formed_number_that_does_not_exist_is_reported_as_not_found(): void
    {
        $this->actingAsRole('admin')->scan('SY-070-999999-2026')
            ->assertRedirect(route('scan.index'))
            ->assertSessionHasErrors(['code' => __('ui.asset_scan.errors.asset_not_found')]);
    }

    public function test_another_tenants_number_is_indistinguishable_from_a_missing_one(): void
    {
        $foreign = $this->asset($this->other);

        $missing = $this->actingAsRole('admin')->scan('SY-070-999999-2026');
        $leaky = $this->scan($foreign->asset_number);

        $this->assertSame($missing->getStatusCode(), $leaky->getStatusCode());
        $this->assertSame($missing->headers->get('Location'), $leaky->headers->get('Location'));
        $leaky->assertRedirect(route('scan.index'))
            ->assertSessionHasErrors(['code' => __('ui.asset_scan.errors.asset_not_found')]);
        $this->assertSame(
            session('errors')->get('code'),
            [__('ui.asset_scan.errors.asset_not_found')],
        );
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function unrecognisedCodes(): array
    {
        return [
            'teks acak' => ['halo dunia'],
            'javascript' => ['javascript:alert(1)'],
            'url path lain' => ['https://contoh.test/assets/abc'],
            'path ruangan tanpa uuid' => ['https://contoh.test/qr/ruangan/bukan-uuid'],
            'skema ftp' => ['ftp://contoh.test/qr/ruangan/0190c0de-0000-7000-8000-000000000000'],
            'nomor kurang segmen' => ['SY-070-2026'],
            'path traversal' => ['https://x/qr/ruangan/../0190c0de-0000-7000-8000-000000000000'],
            'garis miring ganda' => ['https://x//qr/ruangan/0190c0de-0000-7000-8000-000000000000'],
            'tanpa skema' => ['//x/qr/ruangan/0190c0de-0000-7000-8000-000000000000'],
        ];
    }

    #[DataProvider('unrecognisedCodes')]
    public function test_unrecognised_codes_are_rejected(string $code): void
    {
        $this->actingAsRole('admin')->scan($code)
            ->assertRedirect(route('scan.index'))
            ->assertSessionHasErrors(['code' => __('ui.asset_scan.errors.unrecognized')]);
    }

    public function test_a_room_url_redirects_to_the_own_room_route_whatever_the_host(): void
    {
        $room = $this->room();
        $expected = route('qr.rooms.show', $room);

        $this->actingAsRole('admin')->scan("https://host-lain.example/qr/ruangan/{$room->id}/")->assertRedirect($expected);
        $this->scan("http://localhost:9999/qr/ruangan/{$room->id}?x=1#y")->assertRedirect($expected);
        $this->scan("  {$room->id}  ")->assertSessionHasErrors(['code' => __('ui.asset_scan.errors.unrecognized')]);
    }

    public function test_a_room_url_with_an_uppercase_uuid_still_resolves(): void
    {
        $room = $this->room();

        $this->actingAsRole('admin')->scan('https://x/qr/ruangan/'.strtoupper($room->id))
            ->assertRedirect(route('qr.rooms.show', $room));
    }

    public function test_foreign_main_and_discarded_rooms_are_reported_as_not_found(): void
    {
        $foreign = $this->room($this->other);
        $main = Location::factory()->create(['tenant_id' => $this->tenant->id]);
        $discarded = $this->room();
        app(TenantContext::class)->set($this->tenant, remember: false);
        $discarded->delete();

        $this->actingAsRole('admin');

        foreach ([$foreign, $main, $discarded] as $location) {
            $this->scan("https://contoh.test/qr/ruangan/{$location->id}")
                ->assertRedirect(route('scan.index'))
                ->assertSessionHasErrors(['code' => __('ui.asset_scan.errors.room_not_found')]);
        }
    }

    public function test_an_oversized_code_is_a_validation_error(): void
    {
        $this->actingAsRole('admin')->scan(str_repeat('A', 2049))
            ->assertRedirect(route('scan.index'))->assertSessionHasErrors('code');
        $this->scan('')->assertRedirect(route('scan.index'))->assertSessionHasErrors('code');
    }

    public function test_roles_without_the_scan_capability_get_403_on_all_routes(): void
    {
        $asset = $this->asset();

        foreach (['bendahara', 'sekretariat', 'romo'] as $role) {
            $this->actingAsRole($role);
            $this->get(route('scan.index'))->assertForbidden();
            $this->scan($asset->asset_number)->assertForbidden();
            $this->get(route('scan.assets.show', $asset))->assertForbidden();
        }
    }

    public function test_the_auditor_sees_the_card_without_the_change_status_button(): void
    {
        $asset = $this->asset();

        $this->actingAsRole('auditor')->get(route('scan.assets.show', $asset))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('scan/index')
                ->where('result.id', $asset->id)
                ->where('result.asset_number', $asset->asset_number)
                ->where('result.name', $asset->item->name)
                ->where('result.status.name', 'Baik')
                ->where('result.photo_url', null)
                ->where('result.can.view_detail', true)
                ->where('result.can.change_status', false)
                ->where('result.changeable_statuses', [])
                ->where('result.change_status_blocked_reason', null));
    }

    public function test_the_card_carries_the_four_transfer_fields_for_a_mover(): void
    {
        $asset = $this->asset();
        $target = $this->room();

        $this->actingAsRole('inventaris')->get(route('scan.assets.show', $asset))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('result.location_id', $asset->location_id)
                ->where('result.can.move', true)
                ->where('result.move_blocked_reason', null)
                ->has('result.transfer_options.rooms', 1)
                ->where('result.transfer_options.rooms.0.id', $target->id)
                ->has('result.transfer_options.reasons', 0));
    }

    public function test_the_auditor_cannot_move_from_the_card_and_gets_no_options(): void
    {
        $asset = $this->asset();

        $this->actingAsRole('auditor')->get(route('scan.assets.show', $asset))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('result.location_id', $asset->location_id)
                ->where('result.can.move', false)
                ->where('result.move_blocked_reason', null)
                ->where('result.transfer_options', null));
    }

    public function test_an_asset_on_loan_shows_the_blocked_reason_on_the_card(): void
    {
        $asset = $this->asset();
        $asset->forceFill(['is_on_loan' => true])->saveQuietly();

        $this->actingAsRole('sarpras')->get(route('scan.assets.show', $asset))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('result.can.move', true)
                ->where('result.move_blocked_reason', __('validation.custom.asset_transfer.on_loan'))
                ->where('result.transfer_options', null));
    }

    public function test_the_card_carries_the_primary_photo_url_and_both_categories(): void
    {
        Storage::fake('public');
        $asset = $this->asset();
        $path = 'assets/'.$asset->id.'/utama.jpg';
        Storage::disk('public')->put($path, 'x');
        $photo = new AssetPhoto(['asset_id' => $asset->id, 'path' => $path, 'is_primary' => true]);
        $photo->tenant_id = $asset->tenant_id;
        $photo->save();

        $this->actingAsRole('auditor')->get(route('scan.assets.show', $asset))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('result.photo_url', Storage::disk('public')->url($path))
                ->where('result.category', "{$asset->category->name} › {$asset->item->category->name}"));
    }

    public function test_the_inventory_role_gets_the_change_status_button_on_the_card(): void
    {
        $asset = $this->asset();

        $this->actingAsRole('inventaris')->get(route('scan.assets.show', $asset))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('result.can.change_status', true)
                ->where('result.change_status_blocked_reason', null));
    }

    public function test_a_status_changer_gets_the_changeable_statuses(): void
    {
        $asset = $this->asset();

        $this->actingAsRole('sarpras')->get(route('scan.assets.show', $asset))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('result.can.change_status', true)
                ->where('result.changeable_statuses', ChangeableStatuses::for($asset->load('status')))
                ->where('result.change_status_blocked_reason', null));
    }

    public function test_a_process_owned_asset_blocks_the_status_change_with_a_reason(): void
    {
        $asset = $this->asset(statusCode: 'DIHAPUS');

        $this->actingAsRole('admin')->get(route('scan.assets.show', $asset))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('result.can.change_status', true)
                ->where('result.changeable_statuses', [])
                ->where('result.change_status_blocked_reason', __('validation.custom.status_id.owned_by_process_source')));
    }

    public function test_the_card_of_another_tenants_asset_is_404(): void
    {
        $foreign = $this->asset($this->other);

        $this->actingAsRole('admin')->get(route('scan.assets.show', $foreign))->assertNotFound();
    }

    public function test_guests_are_sent_to_login(): void
    {
        $asset = $this->asset();

        $this->get(route('scan.index'))->assertRedirect(route('login'));
        $this->post(route('scan.resolve'), ['code' => 'x'])->assertRedirect(route('login'));
        $this->get(route('scan.assets.show', $asset))->assertRedirect(route('login'));
    }

    public function test_the_resolver_classifies_and_writes_nothing(): void
    {
        $asset = $this->asset();
        $this->room();
        app(TenantContext::class)->set($this->tenant, remember: false);
        $counts = [Asset::withoutGlobalScopes()->count(), Location::withoutGlobalScopes()->count(), AssetPhoto::withoutGlobalScopes()->count()];

        $result = app(ScanCodeResolver::class)->resolve(strtolower($asset->asset_number));

        $this->assertSame(ScanCodeKind::Asset, $result->kind);
        $this->assertTrue($result->asset?->is($asset));
        $this->assertSame(ScanCodeKind::Unrecognized, app(ScanCodeResolver::class)->resolve('???')->kind);
        $this->assertSame($counts, [Asset::withoutGlobalScopes()->count(), Location::withoutGlobalScopes()->count(), AssetPhoto::withoutGlobalScopes()->count()]);
    }

    public function test_changeable_statuses_exclude_the_current_inactive_and_process_owned_ones(): void
    {
        $asset = $this->asset();
        MasterStatus::query()->where('code', 'RUSAK_RINGAN')->update(['is_active' => false]);

        $ids = collect(ChangeableStatuses::for($asset->load('status')))->pluck('id');

        $this->assertFalse($ids->contains($asset->master_status_id));
        $this->assertFalse($ids->contains(MasterStatus::query()->where('code', 'RUSAK_RINGAN')->value('id')));
        $this->assertFalse($ids->contains(MasterStatus::query()->where('code', 'DIHAPUS')->value('id')));
        $this->assertTrue($ids->contains(MasterStatus::query()->where('code', 'RUSAK_BERAT')->value('id')));
    }
}
