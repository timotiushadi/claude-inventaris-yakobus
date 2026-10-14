<?php

namespace Tests\Concerns;

use App\Enums\AcquisitionSource;
use App\Models\Asset;
use App\Models\AssetDraft;
use App\Models\Division;
use App\Models\Location;
use App\Models\MasterCategory;
use App\Models\MasterItem;
use App\Models\MasterStatus;
use App\Models\Partner;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserTenantRole;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/**
 * Perkakas test integrasi Fase 5 (checkpoint 5.8a, G-71 dst.): salinan perkakas
 * `Fase4IntegrationTest` (login sungguhan, pilih tenant lewat SCR-A02, aset lewat
 * wizard) yang dipakai bersama oleh `Fase5IntegrationTest`. Berkas Fase 4 SENGAJA
 * tidak direfaktor ke sini (di luar lingkup 5.8a).
 *
 * Pemakai wajib `RefreshDatabase` dan memanggil `bootIntegrationWorld()` di `setUp()`
 * serta `releaseIntegrationWorld()` di `tearDown()`.
 */
trait BuildsIntegrationFlow
{
    protected Tenant $sy;

    protected Tenant $jp;

    protected Tenant $ag;

    /** @var array<string, Location> ruangan uji bawaan per id tenant */
    protected array $rooms = [];

    /** Tahun perolehan yang dipakai `draftInput()`. */
    protected function acquisitionYear(): int
    {
        return 2024;
    }

    /**
     * Seed matriks sungguhan, bekukan waktu pada 10:00 WIB, dan kunci konfigurasi
     * yang memengaruhi hasil (kebijakan nilai hibah, disk berkas).
     */
    protected function bootIntegrationWorld(): void
    {
        Carbon::setTestNow('2026-10-15 03:00:00');
        config(['inventory.gift_valuation_policy' => 'original_cost']);
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);

        $this->sy = $this->tenantNamed('SY');
        $this->jp = $this->tenantNamed('JP');
        $this->ag = $this->tenantNamed('AG');
    }

    protected function releaseIntegrationWorld(): void
    {
        Carbon::setTestNow();
    }

    protected function tenantNamed(string $code): Tenant
    {
        return Tenant::query()->where('code', $code)->firstOrFail();
    }

    /**
     * @param  list<Tenant>  $tenants
     */
    protected function userWithSeededRole(string $roleCode, array $tenants): User
    {
        $role = Role::query()->where('code', $roleCode)->firstOrFail();
        $user = User::factory()->create();

        foreach ($tenants as $tenant) {
            UserTenantRole::factory()->create([
                'user_id' => $user->id,
                'tenant_id' => $tenant->id,
                'role_id' => $role->id,
                'granted_by' => $user->id,
            ]);
        }

        return $user;
    }

    /**
     * Satu pengguna dengan role BERBEDA per tenant (satu role per tenant, ADR-0002).
     *
     * @param  array<string, Tenant>  $tenantsByRole  kode role => tenant
     */
    protected function userWithRolesIn(array $tenantsByRole): User
    {
        $user = User::factory()->create();

        foreach ($tenantsByRole as $roleCode => $tenant) {
            UserTenantRole::factory()->create([
                'user_id' => $user->id,
                'tenant_id' => $tenant->id,
                'role_id' => Role::query()->where('code', $roleCode)->firstOrFail()->id,
                'granted_by' => $user->id,
            ]);
        }

        return $user;
    }

    /** Login sungguhan lalu pilih tenant lewat SCR-A02. */
    protected function signIn(User $user, Tenant $tenant): void
    {
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('tenant.selection', absolute: false));
        $this->assertAuthenticated();
        $this->selectTenant($tenant);
    }

    protected function signOut(): void
    {
        $this->post(route('logout'))->assertRedirect();
        $this->assertGuest();
    }

    protected function selectTenant(Tenant $tenant): void
    {
        $this->post(route('tenant.selection.store'), ['tenant_id' => $tenant->id])
            ->assertRedirect(route('dashboard', absolute: false));
        $this->assertSame($tenant->id, session(TenantContext::SESSION_KEY));
    }

    /**
     * @return array<string, mixed>
     */
    protected function props(TestResponse $response): array
    {
        return $response->viewData('page')['props'];
    }

    protected function statusOf(string $code): MasterStatus
    {
        return MasterStatus::query()->where('code', $code)->firstOrFail();
    }

    protected function seededSub(string $name = 'Kursi'): MasterCategory
    {
        return MasterCategory::query()->whereNotNull('parent_id')->where('name', $name)->firstOrFail();
    }

    protected function mainLocationOf(Tenant $tenant): Location
    {
        return Location::query()->withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)->whereNull('parent_id')->where('code', '!=', Location::CODE_UNKNOWN)
            ->orderBy('code')->firstOrFail();
    }

    /** Ruangan bawaan tenant (dibuat sekali). */
    protected function roomOf(Tenant $tenant): Location
    {
        return $this->rooms[$tenant->id] ??= Location::factory()->room($this->mainLocationOf($tenant))->create();
    }

    /**
     * Ruangan tambahan di Lokasi Utama tenant yang sama.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function newRoom(Tenant $tenant, array $attributes = []): Location
    {
        return Location::factory()->room($this->mainLocationOf($tenant))->create($attributes);
    }

    protected function roomText(Location $room): string
    {
        return "{$room->room_number} · {$room->name}";
    }

    protected function itemOf(Tenant $tenant, string $name): ?MasterItem
    {
        return MasterItem::query()->withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)->where('name', $name)->first();
    }

    /** Jenis Barang lewat wizard (assets.wizard-items.store), seperti pengguna. */
    protected function ensureItem(Tenant $tenant, string $name, string $subName = 'Kursi'): MasterItem
    {
        if ($this->itemOf($tenant, $name) === null) {
            $this->post(route('assets.wizard-items.store', $this->seededSub($subName)->id), ['name' => $name])
                ->assertSessionHasNoErrors();
        }

        return $this->itemOf($tenant, $name) ?? throw new \RuntimeException("Jenis Barang [{$name}] gagal dibuat.");
    }

    protected function divisionOf(Tenant $tenant, string $name = 'Liturgi'): Division
    {
        return Division::query()->withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)->where('name', $name)->firstOrFail();
    }

    protected function supplier(): Partner
    {
        return Partner::query()->where('name', 'Toko Sumber Rejeki')->firstOrFail();
    }

    /**
     * Isian draft lengkap untuk tenant aktif.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function draftInput(Tenant $tenant, MasterItem $item, array $overrides = []): array
    {
        return [
            'master_item_id' => $item->id,
            'brand' => 'Chitose',
            'model_type' => 'CH-200',
            'serial_number' => '',
            'acquired_day' => '12',
            'acquired_month' => '3',
            'acquired_year' => (string) $this->acquisitionYear(),
            'location_id' => $this->roomOf($tenant)->id,
            'division_id' => $this->divisionOf($tenant)->id,
            'unit_type' => Asset::UNIT_BENDA_SENDIRI,
            'purchase_price' => '1500000',
            'other_costs' => '25000.50',
            'useful_life_years' => '5',
            'tax_group' => 'I',
            'acquisition_source' => AcquisitionSource::Pembelian->value,
            'invoice_number' => 'NOTA-001',
            'purchase_date' => '2024-03-12',
            'mitra_id' => $this->supplier()->id,
            ...$overrides,
        ];
    }

    protected function latestDraft(Tenant $tenant): AssetDraft
    {
        return AssetDraft::query()->withoutGlobalScopes()->where('tenant_id', $tenant->id)->latest('id')->firstOrFail();
    }

    /**
     * Satu aset lewat jalur tunggal: draft -> finalisasi. Pengguna sudah masuk
     * dan tenant yang bersangkutan sudah aktif.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function recordAsset(Tenant $tenant, string $itemName = 'Kursi Lipat Besi', array $overrides = []): Asset
    {
        $item = $this->ensureItem($tenant, $itemName);

        $this->post(route('assets.drafts.store'), $this->draftInput($tenant, $item, $overrides))->assertSessionHasNoErrors();
        $draft = $this->latestDraft($tenant);

        $response = $this->post(route('assets.drafts.finalize.store', $draft->id))->assertSessionHasNoErrors();
        preg_match('~/assets/([0-9a-f-]{36})/finalized~', (string) $response->headers->get('Location'), $matches);

        return Asset::query()->withoutGlobalScopes()->findOrFail($matches[1] ?? throw new \RuntimeException('Finalisasi tidak mengarah ke assets.finalized.'));
    }

    protected function assetRow(string $id): Asset
    {
        return Asset::query()->withoutGlobalScopes()->findOrFail($id);
    }

    /**
     * Empat nilai yang tidak boleh berubah oleh pemindahan/peminjaman (BR-19, BR-34),
     * ditambah Divisi dan nilai perolehan.
     *
     * @return array<string, string|null>
     */
    protected function invariantsOf(string $id): array
    {
        $asset = $this->assetRow($id);

        return [
            'asset_number' => $asset->asset_number,
            'acquisition_value' => (string) $asset->acquisition_value,
            'book_value_accounting' => (string) $asset->book_value_accounting,
            'book_value_tax' => (string) $asset->book_value_tax,
            'division_id' => $asset->division_id,
        ];
    }
}
