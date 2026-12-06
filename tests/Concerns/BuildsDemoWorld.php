<?php

namespace Tests\Concerns;

use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Closure;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * Perkakas bersama test data contoh staging (jalur D, checkpoint D.3d, G-360): database di-seed seperti
 * `db:seed` sungguhan (tiga tenant, master bersama, status, kategori, lokasi utama), tujuh akun latihan dibuat
 * lewat perintah resminya (bukan baris mentah), lingkungan staging dengan flag menyala, `APP_URL` https, dan
 * waktu dibekukan di Kamis 10 Desember 2026 pukul 10.00 WIB (03:00 UTC), sehingga semua angka tanggal di test
 * ditulis LITERAL.
 *
 * Test pemakai memanggil `prepareDemoWorld()` di `setUp()` SESUDAH `parent::setUp()`.
 */
trait BuildsDemoWorld
{
    use BuildsInitialAccounts;

    /** Hari beku test (UTC): 10 Desember 2026 pukul 10.00 WIB. */
    protected const DEMO_NOW = '2026-12-10 03:00:00';

    protected function prepareDemoWorld(): void
    {
        $this->seed(DatabaseSeeder::class);
        Http::preventStrayRequests();
        Storage::fake('public');
        Storage::fake('local');

        $this->useEnvironment('staging');
        config(['inventory.demo_accounts.enabled' => true, 'app.url' => 'https://staging.test']);
        // Di server, perintah konsol memakai `APP_URL` sebagai permintaan (akar DAN skema). Di test permintaan itu sudah
        // dibuat sebelum `config()` diubah, jadi akar dan skema dipaksa di sini; alamat QR ruangan dibekukan darinya.
        URL::forceRootUrl('https://staging.test');
        URL::forceScheme('https');
        $this->travelTo(CarbonImmutable::parse(self::DEMO_NOW, 'UTC'));

        $this->provisionDemoAccounts();
    }

    /**
     * Tujuh akun latihan lewat `users:staging-accounts` (sandi acak, bukan literal).
     */
    protected function provisionDemoAccounts(): void
    {
        $this->stubStdin($this->strongPassword()."\n");
        [$exit] = $this->runCommand('users:staging-accounts', ['--password-stdin' => true]);

        $this->assertSame(0, $exit, 'Akun latihan harus terbentuk sebelum data contoh.');
    }

    /**
     * Jalankan `demo:seed` dan kembalikan [kode keluar, keluaran].
     *
     * @return array{0: int, 1: string}
     */
    protected function runDemoSeed(): array
    {
        $exit = Artisan::call('demo:seed');

        return [$exit, Artisan::output()];
    }

    /**
     * Jumlah pernyataan INSERT/UPDATE/DELETE/REPLACE yang dijalankan `$callback` (savepoint tidak dihitung).
     */
    protected function writeCount(Closure $callback): int
    {
        $count = 0;
        $active = true;

        DB::listen(function (QueryExecuted $query) use (&$count, &$active): void {
            if ($active && preg_match('/^\s*(insert|update|delete|replace)\b/i', $query->sql) === 1) {
                $count++;
            }
        });

        try {
            $callback();
        } finally {
            $active = false;
        }

        return $count;
    }

    protected function tenantId(string $code): string
    {
        return (string) Tenant::query()->where('code', $code)->value('id');
    }

    protected function userId(string $localPart): string
    {
        return (string) User::query()->where('email', $localPart.'@parokisaya.com')->value('id');
    }

    /**
     * Jumlah baris data contoh per jenis untuk satu tenant (baca langsung dari tabel, tanpa scope).
     *
     * @return array<string, int>
     */
    protected function tenantCounts(string $code): array
    {
        $id = $this->tenantId($code);
        $count = fn (string $table): int => DB::table($table)->where('tenant_id', $id)->count();

        return [
            'ruangan' => DB::table('locations')->where('tenant_id', $id)->where('level', 'ruangan')->where('code', '!=', '99')->whereNull('deleted_at')->count(),
            'jenis_barang' => $count('master_items'),
            'peminjam_eksternal' => DB::table('borrowers')->where('tenant_id', $id)->whereNull('internal_tenant_id')->count(),
            'aset' => $count('assets'),
            'riwayat_status' => $count('asset_status_histories'),
            'pemindahan' => $count('asset_transfers'),
            'peminjaman_terbuka' => DB::table('asset_loans')->where('tenant_id', $id)->whereNull('actual_return_date')->count(),
            'peminjaman_kembali' => DB::table('asset_loans')->where('tenant_id', $id)->whereNotNull('actual_return_date')->count(),
            'jadwal' => $count('asset_maintenance_schedules'),
            'catatan_pemeliharaan' => $count('asset_maintenances'),
            'draft_aset' => $count('asset_drafts'),
        ];
    }

    /**
     * Pasang tenant sebagai konteks (untuk membaca lewat model ber-TenantScope di test).
     */
    protected function actInTenant(string $code): void
    {
        app(TenantContext::class)->set(Tenant::query()->where('code', $code)->firstOrFail(), false);
    }
}
