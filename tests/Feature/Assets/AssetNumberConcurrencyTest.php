<?php

namespace Tests\Feature\Assets;

use App\Models\AssetNumberCounter;
use App\Models\MasterCategory;
use App\Models\Tenant;
use App\Support\Assets\AssetNumberIssuer;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Checkpoint 4.1 -- bukti bahwa dua pencatat yang bersamaan tidak pernah
 * mendapat nomor urut yang sama (BR-13, DD-02, NFR-06, ADR-0007 D-06).
 *
 * **Hanya berjalan di MySQL sungguhan.** SQLite (database test biasa) tidak
 * punya penguncian baris `SELECT ... FOR UPDATE`, jadi test ini dilewati di
 * sana dengan keterangan -- batas cakupan ketujuh Fase 4 (`docs/ROADMAP.md`
 * §20B). Jalankan dengan:
 *
 *     DB_CONNECTION=mysql DB_DATABASE=<db uji> php artisan test tests/Feature/Assets/AssetNumberConcurrencyTest.php
 *
 * Caranya: koneksi kedua (pencatat A) mengunci baris penghitung. Proses PHP
 * terpisah (pencatat B) meminta nomor lewat penerbit sungguhan dan harus
 * menunggu. Selagi B menunggu, A menaikkan penghitung lima langkah lalu commit.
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
class AssetNumberConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Butuh MySQL sungguhan: SQLite tidak punya penguncian baris FOR UPDATE (ROADMAP §20B, batas ketujuh).');
        }

        config(['database.connections.mysql_second' => config('database.connections.'.config('database.default'))]);
    }

    protected function tearDown(): void
    {
        DB::purge('mysql_second');

        parent::tearDown();
    }

    public function test_a_second_recorder_waits_for_the_counter_lock_and_never_gets_a_used_number(): void
    {
        $tenant = Tenant::factory()->create(['code' => 'SY']);
        $category = MasterCategory::factory()->create(['code' => '070']);
        app(TenantContext::class)->set($tenant);

        // Nomor pertama sudah ter-commit, jadi baris penghitung ada (last_number = 1).
        $this->assertSame('SY-070-000001-2026', app(AssetNumberIssuer::class)->issue($category, 2026));

        $recorderA = DB::connection('mysql_second');
        $recorderA->beginTransaction();
        $recorderA->table('asset_number_counters')->where('tenant_id', $tenant->id)->lockForUpdate()->get();

        $script = sprintf(
            'app(%s::class)->set(%s::query()->findOrFail("%s")); echo "ISSUED:", app(%s::class)->issue(%s::query()->findOrFail("%s"), 2026);',
            TenantContext::class,
            Tenant::class,
            $tenant->id,
            AssetNumberIssuer::class,
            MasterCategory::class,
            $category->id,
        );

        $process = proc_open(
            [PHP_BINARY, base_path('artisan'), 'tinker', '--execute='.$script],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            base_path(),
        );

        $this->assertIsResource($process);

        // Beri waktu pencatat B untuk mulai dan tertahan di kunci baris.
        sleep(6);

        // Pencatat A memakai lima nomor lagi (2-6) lalu commit dan melepas kunci.
        $recorderA->table('asset_number_counters')->where('tenant_id', $tenant->id)->update(['last_number' => 6]);
        $recorderA->commit();

        $output = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        $this->assertStringContainsString('ISSUED:SY-070-000007-2026', $output);
        $this->assertSame(7, AssetNumberCounter::query()->sole()->last_number);
    }
}
