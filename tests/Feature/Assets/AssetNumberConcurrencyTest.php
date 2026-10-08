<?php

namespace Tests\Feature\Assets;

use App\Models\AssetNumberCounter;
use App\Models\MasterCategory;
use App\Models\Tenant;
use App\Support\Assets\AssetNumberIssuer;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\Concerns\RunsConcurrentWorker;
use Tests\TestCase;

/**
 * Checkpoint 4.1 -- bukti bahwa dua pencatat yang bersamaan tidak pernah
 * mendapat nomor urut yang sama (BR-13, DD-02, NFR-06, ADR-0007 D-06).
 *
 * **Hanya berjalan di MySQL sungguhan.** SQLite (database test biasa) tidak
 * punya penguncian baris `SELECT ... FOR UPDATE`, jadi test ini dilewati di
 * sana dengan keterangan -- batas cakupan ketujuh Fase 4 (`docs/ROADMAP.md`
 * §20B). Sejak 4.7b test ini masuk grup `mysql`, memakai penjaga nama database
 * (`_test`, G-62) dan proses anak bersama {@see RunsConcurrentWorker}. Jalankan:
 *
 *     DB_CONNECTION=mysql DB_DATABASE=inventory_yakobus_test php artisan test --group=mysql
 *
 * Caranya: koneksi kedua (pencatat A) mengunci baris penghitung. Proses PHP
 * terpisah (pencatat B) meminta nomor lewat penerbit sungguhan dan harus
 * menunggu -- ditunggu sampai benar-benar tertahan (INNODB_TRX), bukan sleep
 * tetap. Selagi B menunggu, A menaikkan penghitung lima langkah lalu commit.
 * B harus membaca nilai terbaru dan mendapat nomor 7, bukan nomor 2 yang sudah
 * dipakai A.
 *
 * Catatan kejujuran: test ini membuktikan perilaku akhirnya (pencatat kedua
 * menunggu dan tidak pernah mendapat nomor yang sudah terpakai), bukan satu
 * baris `lockForUpdate()` secara terpisah -- `INSERT IGNORE` pada baris yang
 * sudah ada ikut menunggu kunci yang sama. `FOR UPDATE` tetap dipasang karena
 * DD-02 dan ADR-0007 D-06 mewajibkannya, dan tanpanya dua pencatat yang
 * berlomba bisa saling mengunci (deadlock) alih-alih antre.
 *
 * Memakai `DatabaseMigrations` (bukan `RefreshDatabase`) karena data harus
 * benar-benar ter-commit agar terlihat oleh proses lain.
 */
#[Group('mysql')]
class AssetNumberConcurrencyTest extends TestCase
{
    use DatabaseMigrations, RequiresMySqlTestDatabase, RunsConcurrentWorker;

    public function test_a_second_recorder_waits_for_the_counter_lock_and_never_gets_a_used_number(): void
    {
        $tenant = Tenant::factory()->create(['code' => 'SY']);
        $category = MasterCategory::factory()->create(['code' => '070']);
        app(TenantContext::class)->set($tenant);

        // Nomor pertama sudah ter-commit, jadi baris penghitung ada (last_number = 1).
        $this->assertSame('SY-070-000001-2026', app(AssetNumberIssuer::class)->issue($category, 2026));

        $recorderA = $this->extraConnection('mysql_second');
        $recorderA->beginTransaction();
        $recorderA->table('asset_number_counters')->where('tenant_id', $tenant->id)->lockForUpdate()->get();

        try {
            $handle = $this->startWorker('issue_number', ['tenant_id' => $tenant->id, 'category_id' => $category->id, 'year' => 2026]);

            // Tunggu pencatat B benar-benar tertahan di kunci baris.
            $this->waitUntilBlocked(1);

            // Pencatat A memakai lima nomor lagi (2-6) lalu commit dan melepas kunci.
            $recorderA->table('asset_number_counters')->where('tenant_id', $tenant->id)->update(['last_number' => 6]);
        } finally {
            $recorderA->commit();
        }

        $result = $this->collectWorker($handle);

        $this->assertTrue($result['ok'], json_encode($result));
        $this->assertSame('SY-070-000007-2026', $result['data']['asset_number']);
        $this->assertSame(7, AssetNumberCounter::query()->sole()->last_number);
    }
}
