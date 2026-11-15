<?php

namespace Tests\Feature\MasterData;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\IsMasterData;
use App\Models\MasterConsumableKeyword;
use App\Support\MasterData\EloquentAssetUsageProvider;
use App\Support\MasterData\UsageSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Checkpoint 4.7a -- penjaga cakupan jalur pemakaian master (G-64, G-65).
 *
 * `AssetUsageProviderTest::test_every_master_model_is_registered_in_the_usage_provider`
 * hanya menjaga bahwa setiap master PUNYA entri di `sources()`. Ia tidak
 * menjaga bahwa entri itu LENGKAP: kolom kunci asing baru ke tabel master yang
 * tidak didaftarkan akan membuat master "tidak dipakai" padahal dipakai, lalu
 * barisnya bisa dibuang dan data aset kehilangan rujukan (BR-08, BR-09).
 * Test ini membaca skema sungguhan, jadi tabel/kolom baru yang lupa
 * didaftarkan gagal di sini -- inilah mekanisme penegak G-49.
 *
 * Batas penjaga: ia hanya melihat kunci asing yang DIDEKLARASIKAN di database.
 * Kolom UUID tanpa `constrained()` tidak terjaring (G-64).
 */
class UsageSourceCoverageTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Kunci asing ke tabel master yang SENGAJA tidak ada di `sources()`.
     * Kunci `tabel.kolom`; setiap entri wajib beralasan.
     *
     * @var array<string, string>
     */
    private const EXCEPTIONS = [
        // Riwayat dan draf tidak menahan buang (G-46): relasi riwayat memakai
        // withTrashed() dan finalisasi draf memvalidasi ulang master aktif.
        'asset_status_histories.from_status_id' => 'Riwayat status tidak menahan buang (G-46).',
        'asset_status_histories.to_status_id' => 'Riwayat status tidak menahan buang (G-46).',
        // Usulan status vendor tidak menahan buang Status (DA-6.9-8, 6.9a): Admin tetap boleh membuang status yang sedang diusulkan;
        // Setujui lalu ditolak `status_unavailable` dan relasi usulan memakai withTrashed().
        'vendor_status_proposals.from_status_id' => 'Usulan status vendor tidak menahan buang Status (DA-6.9-8).',
        'vendor_status_proposals.proposed_status_id' => 'Usulan status vendor tidak menahan buang Status; Setujui ditolak status_unavailable (DA-6.9-8).',
        'asset_child_item_histories.from_status_id' => 'Riwayat Item Anak tidak menahan buang (G-46).',
        'asset_child_item_histories.to_status_id' => 'Riwayat Item Anak tidak menahan buang (G-46).',
        'asset_drafts.master_item_id' => 'Draf aset tidak menahan buang; finalisasi memvalidasi ulang (G-46).',
        // Riwayat/data turunan Ruangan, bukan pemakaian oleh aset. LocationCharacteristic tidak
        // memakai IsMasterData dan Location::isUsedByOtherMasters() tidak memeriksanya, jadi
        // keduanya tidak menahan buang; diperlakukan sepola riwayat G-46 (dikonfirmasi pemilik,
        // 8 Oktober 2026). Utang: relasi location() keduanya belum withTrashed() (ROADMAP).
        // Riwayat pemindahan tidak menahan buang Ruangan maupun Alasan Pemindahan (G-73):
        // relasinya memakai withTrashed(). Sebaliknya aset yang masih berada di Ruangan
        // tetap menahan lewat assets.location_id.
        'asset_transfers.from_location_id' => 'Riwayat pemindahan tidak menahan buang Ruangan (G-73).',
        'asset_transfers.to_location_id' => 'Riwayat pemindahan tidak menahan buang Ruangan (G-73).',
        'asset_transfers.master_transfer_reason_id' => 'Riwayat pemindahan tidak menahan buang Alasan Pemindahan (G-73).',
        'location_characteristics.location_id' => 'Karakteristik ruangan adalah data turunan Ruangan, tidak menahan buang (sepola G-46).',
        'location_characteristic_histories.location_id' => 'Riwayat karakteristik ruangan tidak menahan buang (sepola G-46).',
    ];

    /**
     * Pola kunci asing ANTAR-MASTER: master yang menunjuk master lain ditangani
     * `isUsedByOtherMasters()` pada model, bukan `sources()`.
     *
     * @var array<string, string>
     */
    private const INTER_MASTER = [
        'master_categories.parent_id' => 'Sub-kategori menunjuk Induk (MasterCategory::isUsedByOtherMasters()).',
        'master_categories.master_unit_id' => 'Kategori menunjuk Satuan (MasterUnit::isUsedByOtherMasters()).',
        'master_items.master_category_id' => 'Jenis Barang menunjuk Sub-kategori (MasterCategory::isUsedByOtherMasters()).',
        'category_custom_fields.master_category_id' => 'Field kustom menunjuk Kategori (MasterCategory::isUsedByOtherMasters()).',
        'locations.parent_id' => 'Ditahan isUsedByOtherMasters() karena Lokasi Utama masih punya Ruangan.',
    ];

    /**
     * @return array<string, class-string> tabel => kelas model master
     */
    private function masterTables(): array
    {
        $tables = [];

        foreach (glob(app_path('Models/*.php')) as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');

            if (! in_array(IsMasterData::class, class_uses_recursive($class), true)) {
                continue;
            }

            $tables[(new $class)->getTable()] = $class;
        }

        return $tables;
    }

    /**
     * @return list<UsageSource>
     */
    private function sourcesOf(string $table): array
    {
        $method = new ReflectionMethod(EloquentAssetUsageProvider::class, 'sources');

        return $method->invoke(app(EloquentAssetUsageProvider::class), $table);
    }

    public function test_every_foreign_key_to_a_master_table_is_registered_or_explicitly_excepted(): void
    {
        $masters = $this->masterTables();
        $this->assertGreaterThanOrEqual(12, count($masters), 'Penelusuran model master diam-diam kosong.');

        $missing = [];
        $inspected = 0;

        foreach (Schema::getTables() as $table) {
            foreach (Schema::getForeignKeys($table['name']) as $foreignKey) {
                $referenced = $foreignKey['foreign_table'];

                if (! array_key_exists($referenced, $masters)) {
                    continue;
                }

                foreach ($foreignKey['columns'] as $column) {
                    $inspected++;
                    $key = "{$table['name']}.{$column}";

                    if (array_key_exists($key, self::EXCEPTIONS) || array_key_exists($key, self::INTER_MASTER)) {
                        continue;
                    }

                    if (! $this->isRegistered($referenced, $table['name'], $column)) {
                        $missing[] = "{$key} -> {$referenced}";
                    }
                }
            }
        }

        $this->assertGreaterThan(10, $inspected, 'Pemindaian skema tidak menemukan kunci asing ke master.');
        $this->assertSame([], $missing, 'Kunci asing ke tabel master belum didaftarkan di '
            .'EloquentAssetUsageProvider::sources() dan tidak ada di daftar pengecualian bernama: '
            .implode('; ', $missing).'. Daftarkan jalurnya (G-49) atau, bila riwayat/draf/antar-master, '
            .'tambahkan ke pengecualian dengan alasan (G-46, G-64).');
    }

    /**
     * Checkpoint 5.8a (F5-T7a): himpunan kunci asing Fase 5 yang menuju tabel master TERBACA PERSIS empat, dan
     * tiap kunci terklasifikasi: Peminjam terdaftar di `sources()` (peminjaman TERBUKA saja, G-138), tiga sisanya
     * pengecualian bernama riwayat pemindahan (G-73). Bukan lulus kosong: jumlah dan namanya dibandingkan, dan
     * tiap tabel Fase 5 harus ada.
     */
    public function test_the_phase_5_foreign_keys_to_master_tables_are_exactly_the_four_known_ones(): void
    {
        $phase5Tables = ['asset_loans', 'asset_transfers', 'inter_tenant_transfers', 'inter_tenant_transfer_steps', 'inter_tenant_transfer_counters'];
        $existing = array_column(Schema::getTables(), 'name');
        foreach ($phase5Tables as $table) {
            $this->assertContains($table, $existing, "Tabel Fase 5 [{$table}] tidak ditemukan.");
        }

        $masters = $this->masterTables();
        $this->assertGreaterThanOrEqual(12, count($masters), 'Penelusuran model master diam-diam kosong.');

        $found = [];
        foreach ($phase5Tables as $table) {
            foreach (Schema::getForeignKeys($table) as $foreignKey) {
                if (array_key_exists($foreignKey['foreign_table'], $masters)) {
                    foreach ($foreignKey['columns'] as $column) {
                        $found["{$table}.{$column}"] = $foreignKey['foreign_table'];
                    }
                }
            }
        }
        ksort($found);

        $this->assertSame([
            'asset_loans.borrower_id' => 'borrowers',
            'asset_transfers.from_location_id' => 'locations',
            'asset_transfers.master_transfer_reason_id' => 'master_transfer_reasons',
            'asset_transfers.to_location_id' => 'locations',
        ], $found, 'Kunci asing Fase 5 ke tabel master berubah: klasifikasikan yang baru (sources() atau pengecualian bernama).');

        $this->assertTrue($this->isRegistered('borrowers', 'asset_loans', 'borrower_id'), 'Peminjam harus terdaftar di sources().');
        $borrowerSource = collect($this->sourcesOf('borrowers'))->first(fn (UsageSource $source): bool => $source->foreignKey === 'borrower_id');
        $this->assertNotNull($borrowerSource);
        $this->assertSame(['actual_return_date'], $borrowerSource->whereNull, 'Hanya peminjaman terbuka yang menahan buang Peminjam (G-138).');
        foreach (['asset_transfers.from_location_id', 'asset_transfers.to_location_id', 'asset_transfers.master_transfer_reason_id'] as $key) {
            $this->assertArrayHasKey($key, self::EXCEPTIONS, "[{$key}] harus berupa pengecualian bernama (G-73).");
        }
    }

    /**
     * Checkpoint 6.2a (S25): Jadwal Pemeliharaan TIDAK memuat Jenis Pekerjaan (keputusan pemilik
     * 25 Oktober 2026, MRD DD-47), jadi tabelnya tidak punya kunci asing ke tabel master mana pun
     * dan pemakai Jenis Pekerjaan adalah `asset_maintenances` (6.3a), bukan jadwal. Bukan lulus
     * kosong: tabelnya wajib ada dan punya kunci asing (tenant, aset, pengguna).
     */
    public function test_the_maintenance_schedule_table_has_no_foreign_key_to_a_master_table(): void
    {
        $this->assertContains('asset_maintenance_schedules', array_column(Schema::getTables(), 'name'));

        $masters = $this->masterTables();
        $this->assertGreaterThanOrEqual(12, count($masters), 'Penelusuran model master diam-diam kosong.');

        $foreignKeys = Schema::getForeignKeys('asset_maintenance_schedules');
        $this->assertNotEmpty($foreignKeys);

        $toMasters = [];
        foreach ($foreignKeys as $foreignKey) {
            if (array_key_exists($foreignKey['foreign_table'], $masters)) {
                $toMasters[] = $foreignKey['foreign_table'];
            }
        }

        $this->assertSame([], $toMasters);
    }

    /**
     * Checkpoint 6.3a (R24): himpunan kunci asing catatan pemeliharaan ke tabel master TERBACA PERSIS satu
     * (Jenis Pekerjaan) dan terdaftar di `sources()` (keputusan pemilik K1). Bukan lulus kosong.
     */
    public function test_the_maintenance_record_table_has_exactly_one_master_foreign_key_and_it_is_registered(): void
    {
        $this->assertContains('asset_maintenances', array_column(Schema::getTables(), 'name'));

        $masters = $this->masterTables();
        $this->assertGreaterThanOrEqual(12, count($masters), 'Penelusuran model master diam-diam kosong.');

        $found = [];
        foreach (Schema::getForeignKeys('asset_maintenances') as $foreignKey) {
            if (array_key_exists($foreignKey['foreign_table'], $masters)) {
                foreach ($foreignKey['columns'] as $column) {
                    $found["asset_maintenances.{$column}"] = $foreignKey['foreign_table'];
                }
            }
        }

        $this->assertSame(['asset_maintenances.master_work_type_id' => 'master_work_types'], $found);
        $this->assertTrue($this->isRegistered('master_work_types', 'asset_maintenances', 'master_work_type_id'));
    }

    /**
     * Checkpoint 6.5a (K-7, S16; meniru F5-T7a): himpunan kunci asing keempat tabel PO ke tabel master TERBACA
     * PERSIS satu, `purchase_orders.mitra_id` -> `partners`, dan terdaftar di `sources()`. Kunci asing ke
     * `assets`, `purchase_orders`, `users`, dan `tenants` bukan tabel master, jadi tidak dihitung. Bukan lulus kosong.
     */
    public function test_the_purchase_order_tables_have_exactly_one_master_foreign_key_and_it_is_registered(): void
    {
        $poTables = ['purchase_orders', 'purchase_order_items', 'po_number_counters', 'purchase_order_status_events'];
        $existing = array_column(Schema::getTables(), 'name');
        foreach ($poTables as $table) {
            $this->assertContains($table, $existing, "Tabel PO [{$table}] tidak ditemukan.");
        }

        $masters = $this->masterTables();
        $this->assertGreaterThanOrEqual(12, count($masters), 'Penelusuran model master diam-diam kosong.');

        $found = [];
        foreach ($poTables as $table) {
            foreach (Schema::getForeignKeys($table) as $foreignKey) {
                if (array_key_exists($foreignKey['foreign_table'], $masters)) {
                    foreach ($foreignKey['columns'] as $column) {
                        $found["{$table}.{$column}"] = $foreignKey['foreign_table'];
                    }
                }
            }
        }

        $this->assertSame(['purchase_orders.mitra_id' => 'partners'], $found, 'Kunci asing PO ke tabel master berubah: klasifikasikan yang baru.');
        $this->assertTrue($this->isRegistered('partners', 'purchase_orders', 'mitra_id'), 'Mitra harus terdaftar di sources() untuk PO (K-7).');
    }

    public function test_every_exception_still_points_at_a_real_foreign_key(): void
    {
        $actual = [];

        foreach (Schema::getTables() as $table) {
            foreach (Schema::getForeignKeys($table['name']) as $foreignKey) {
                foreach ($foreignKey['columns'] as $column) {
                    $actual["{$table['name']}.{$column}"] = true;
                }
            }
        }

        foreach ([...self::EXCEPTIONS, ...self::INTER_MASTER] as $key => $reason) {
            $this->assertArrayHasKey($key, $actual, "Pengecualian [{$key}] ({$reason}) tidak lagi cocok dengan kunci asing mana pun: hapus dari daftar.");
        }
    }

    public function test_no_tenant_scoped_master_has_an_off_screen_usage_path(): void
    {
        $checked = 0;

        foreach ($this->masterTables() as $table => $class) {
            if (! in_array(BelongsToTenant::class, class_uses_recursive($class), true)) {
                continue;
            }

            if ($class === MasterConsumableKeyword::class) {
                continue;
            }

            foreach ($this->sourcesOf($table) as $source) {
                $this->assertTrue(
                    $source->onScreen,
                    "Master bertenant [{$table}] punya jalur onScreen:false ({$source->model}.{$source->foreignKey}). "
                    .'countInActiveTenant() melewati jalur itu, jadi angkanya bukan dasar boleh-buang (G-65); '
                    .'jadikan jalur itu onScreen atau pastikan penahan buang memakai isUsedInAnyTenant().'
                );
            }

            $checked++;
        }

        $this->assertGreaterThanOrEqual(3, $checked, 'Tidak ada master bertenant yang diperiksa.');
    }

    private function isRegistered(string $masterTable, string $fkTable, string $fkColumn): bool
    {
        foreach ($this->sourcesOf($masterTable) as $source) {
            if ($source->viaTable === null
                && (new $source->model)->getTable() === $fkTable
                && $source->foreignKey === $fkColumn) {
                return true;
            }
        }

        return false;
    }
}
