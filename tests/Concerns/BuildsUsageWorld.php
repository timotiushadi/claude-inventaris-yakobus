<?php

namespace Tests\Concerns;

use App\Models\Asset;
use App\Models\AssetChildItem;
use App\Models\MasterCategory;
use App\Models\MasterItem;
use App\Models\MasterStatus;
use App\Models\MasterUnit;
use App\Models\Tenant;

/**
 * Perkakas test pemakaian master oleh aset (checkpoint 4.5c): aset dan komponen
 * sungguhan lewat factory, menggantikan angka contoh fixture Fase 3.
 */
trait BuildsUsageWorld
{
    /**
     * Sub-kategori baru di bawah Kategori Induk; kosong = Induk baru dengan
     * satuan baru. Sub-kategori mewarisi satuan Induk (BR-174).
     */
    protected function subcategory(?MasterCategory $parent = null): MasterCategory
    {
        $parent ??= MasterCategory::factory()->create();

        return MasterCategory::factory()->sub($parent)->create();
    }

    protected function itemIn(Tenant $tenant, ?MasterCategory $subcategory = null): MasterItem
    {
        return MasterItem::factory()->create([
            'tenant_id' => $tenant->id,
            'master_category_id' => ($subcategory ?? $this->subcategory())->id,
        ]);
    }

    /**
     * Aset di tenant yang Jenis Barang, Sub-kategori, dan Kategori Induknya
     * konsisten (Kategori Induk aset = induk Sub-kategori Jenis Barang itu).
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function assetOf(Tenant $tenant, ?MasterItem $item = null, array $overrides = []): Asset
    {
        $item ??= $this->itemIn($tenant);

        return Asset::factory()->create([
            'tenant_id' => $tenant->id,
            'master_item_id' => $item->id,
            'master_category_id' => $item->category->parent_id,
            ...$overrides,
        ]);
    }

    /**
     * Aset lain di tenant yang sama dengan Jenis Barang, Kategori Induk,
     * Ruangan, Divisi, dan status yang sama dengan `$template`. Murah dipakai
     * berulang (kode Lokasi Utama dari factory hanya 10 nilai unik per test).
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function siblingOf(Asset $template, array $overrides = []): Asset
    {
        return Asset::factory()->create([
            'tenant_id' => $template->tenant_id,
            'master_item_id' => $template->master_item_id,
            'master_category_id' => $template->master_category_id,
            'location_id' => $template->location_id,
            'division_id' => $template->division_id,
            'master_status_id' => $template->master_status_id,
            ...$overrides,
        ]);
    }

    /**
     * Komponen Tipe B pada aset, dengan satuan dan status tertentu.
     */
    protected function componentOn(Asset $asset, ?MasterUnit $unit = null, ?MasterStatus $status = null): AssetChildItem
    {
        return AssetChildItem::factory()->typeB()->create([
            'asset_id' => $asset->id,
            'master_unit_id' => ($unit ?? MasterUnit::factory()->create())->id,
            'master_status_id' => ($status ?? MasterStatus::factory()->create())->id,
        ]);
    }
}
