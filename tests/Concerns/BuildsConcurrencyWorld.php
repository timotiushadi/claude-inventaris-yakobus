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
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Dunia uji untuk test konkurensi MySQL (checkpoint 4.7b): skema dibangun
 * ulang (`migrate:fresh`) lalu di-seed di database uji `_test`, dan tenant SY
 * dipasang sebagai tenant aktif proses induk.
 *
 * Sengaja TIDAK memakai `DatabaseMigrations`: trait itu menjalankan
 * `migrate:rollback` di akhir, yang menunggu kunci metadata bila ada proses
 * anak atau koneksi penahan kunci yang belum bubar. Database uji dibangun
 * ulang di awal setiap test, jadi sisa data aman. Data harus ter-commit
 * (tanpa transaksi pembungkus) supaya terlihat oleh proses anak.
 *
 * Test pemakai harus memakai {@see RequiresMySqlTestDatabase} -- penjaga nama
 * database wajib berjalan sebelum `migrate:fresh` di sini.
 */
trait BuildsConcurrencyWorld
{
    protected Tenant $sy;

    protected User $admin;

    protected function setUpBuildsConcurrencyWorld(): void
    {
        Artisan::call('migrate:fresh', ['--force' => true]);
        $this->seed(DatabaseSeeder::class);

        $this->sy = Tenant::query()->where('code', 'SY')->firstOrFail();
        app(TenantContext::class)->set($this->sy, remember: false);
        $this->admin = User::factory()->create();
    }

    protected function statusOf(string $code): MasterStatus
    {
        return MasterStatus::query()->where('code', $code)->firstOrFail();
    }

    /**
     * Aset final berstatus Baik di SY (nomor langsung dari pabrik).
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function makeAsset(array $overrides = []): Asset
    {
        // Kategori dan Jenis Barang seed diberikan eksplisit: pabrik membuat
        // Kategori Induk dengan kode acak yang bisa menabrak kode seed.
        $parent = $this->seededSubcategory()->parent;

        return Asset::factory()->create([
            'tenant_id' => $this->sy->id,
            'master_category_id' => $parent->id,
            'master_item_id' => $this->makeItem('Barang '.fake()->unique()->numerify('####'))->id,
            'location_id' => $this->makeRoom()->id,
            'division_id' => $this->division()->id,
            'master_status_id' => $this->statusOf('BAIK')->id,
            ...$overrides,
        ]);
    }

    protected function seededSubcategory(string $name = 'Kursi'): MasterCategory
    {
        return MasterCategory::query()->whereNotNull('parent_id')->where('name', $name)->firstOrFail();
    }

    protected function makeItem(string $name = 'Kursi Lipat Besi'): MasterItem
    {
        return MasterItem::factory()->create([
            'tenant_id' => $this->sy->id,
            'master_category_id' => $this->seededSubcategory()->id,
            'name' => $name,
        ]);
    }

    protected function makeRoom(): Location
    {
        $main = Location::query()->whereNull('parent_id')->where('code', '!=', Location::CODE_UNKNOWN)->orderBy('code')->firstOrFail();

        return Location::factory()->room($main)->create();
    }

    protected function division(): Division
    {
        return Division::query()->where('name', 'Liturgi')->firstOrFail();
    }

    protected function supplier(): Partner
    {
        return Partner::query()->where('name', 'Toko Sumber Rejeki')->firstOrFail();
    }

    /**
     * Draft Input Tunggal yang lolos validasi finalisasi (bentuk payload sama
     * dengan yang disimpan wizard). Kategori Induk-nya `seededSubcategory()->parent`.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function makeDraft(MasterItem $item, Location $room, array $overrides = []): AssetDraft
    {
        $draft = new AssetDraft([
            'created_by' => $this->admin->id,
            'master_item_id' => $item->id,
            'payload' => [
                'master_item_id' => $item->id,
                'brand' => 'Chitose',
                'model_type' => 'CH-200',
                'serial_number' => '',
                'acquired_day' => '12',
                'acquired_month' => '3',
                'acquired_year' => '2024',
                'location_id' => $room->id,
                'division_id' => $this->division()->id,
                'unit_type' => Asset::UNIT_BENDA_SENDIRI,
                'purchase_price' => '1500000',
                'other_costs' => '25000.50',
                'useful_life_years' => '5',
                'tax_group' => 'I',
                'acquisition_source' => AcquisitionSource::Pembelian->value,
                'invoice_number' => 'NOTA-001',
                'purchase_date' => '2024-03-12',
                'mitra_id' => $this->supplier()->id,
                'custom_fields' => [],
                'photos' => [],
                ...$overrides,
            ],
        ]);
        $draft->save();

        return $draft;
    }

    /**
     * Jumlah baris sebuah tabel tanpa menyaring tenant (untuk asersi akhir).
     */
    protected function rowCount(string $table, ?string $column = null, ?string $value = null): int
    {
        $query = DB::table($table);

        if ($column !== null) {
            $query->where($column, $value);
        }

        return $query->count();
    }
}
