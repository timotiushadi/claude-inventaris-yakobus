<?php

namespace App\Providers;

use App\Contracts\Assets\AssetTransactionConditions;
use App\Contracts\Dashboard\DashboardDataProvider;
use App\Contracts\Invoice\InvoiceReader;
use App\Contracts\MasterData\AssetUsageProvider;
use App\Contracts\MasterData\DonorVisibilityProvider;
use App\Contracts\PurchaseOrders\ClosingScheduleAdvancer;
use App\Contracts\PurchaseOrders\PendingProposalRejector;
use App\Contracts\PurchaseOrders\WorkSessionTerminator;
use App\Contracts\Task\TaskProvider;
use App\Exceptions\AssetUsageDataSourceException;
use App\Exceptions\DashboardDataSourceException;
use App\Exceptions\DonorVisibilityDataSourceException;
use App\Exceptions\TaskDataSourceException;
use App\Models\User;
use App\Support\Authorization\AbilityResolver;
use App\Support\Dashboard\FixtureDashboardProvider;
use App\Support\Deploy\WebHealthCheck;
use App\Support\Help\TourCatalog;
use App\Support\Invoice\GeminiInvoiceReader;
use App\Support\Maintenance\VendorCompletionScheduleAdvancer;
use App\Support\MasterData\EloquentAssetUsageProvider;
use App\Support\MasterData\FixtureDonorVisibilityProvider;
use App\Support\PasswordPolicy;
use App\Support\Portal\PortalConfig;
use App\Support\Portal\PortalSessionManager;
use App\Support\PurchaseOrders\ActivePurchaseOrderConditions;
use App\Support\Task\FixtureTaskProvider;
use App\Support\Tenancy\TenantContext;
use App\Support\VendorProposals\VendorProposalDecider;
use App\Support\WorkSessions\WorkSessionManager;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Pembaca invoice (ADR-0011, checkpoint 4.2b): Gemini. Test mengganti
        // lewat Http::fake, tidak pernah menyentuh jaringan sungguhan.
        $this->app->bind(InvoiceReader::class, GeminiInvoiceReader::class);

        // Kondisi PO aktif (BR-137) dan Periode Stock Opname berjalan (BR-142)
        // untuk Pemindahan (G-71). PO aktif sungguhan sejak 6.5a (penanda di baris aset,
        // K-1); Periode Stock Opname masih "modul belum ada" (Fase 7): ganti binding ini
        // lagi begitu `stock_opname_periods` lahir; test penjaga akan gagal.
        $this->app->bind(AssetTransactionConditions::class, ActivePurchaseOrderConditions::class);

        // Penutup Sesi Kerja saat PO dibatalkan (G-200, G-288, Q7): WorkSessionManager, satu-satunya penulis sesi
        // kerja (6.7a, ADR-0013 butir 18); menggantikan implementasi sementara 6.6a. `WorkSessionTerminatorGuardTest` (D17)
        // menjaga binding ini.
        $this->app->bind(WorkSessionTerminator::class, WorkSessionManager::class);

        // Penolak otomatis usulan status vendor yang masih menunggu saat PO dibatalkan (6.9b-1, keputusan pemilik 15-16 November
        // 2026, ADR-0013 butir 18): VendorProposalDecider, satu-satunya pemutus usulan. `PendingProposalRejectorGuardTest` (D18)
        // menjaga binding ini.
        $this->app->bind(PendingProposalRejector::class, VendorProposalDecider::class);

        // "Perbarui jadwal aset PO ini" saat PO Ditutup (6.11e, Q-G4 = C): Lifecycle hanya mengenal kontraknya; tulisan jadwal
        // tetap lewat `MaintenanceScheduleEditor`.
        $this->app->bind(ClosingScheduleAdvancer::class, VendorCompletionScheduleAdvancer::class);

        // scoped, bukan singleton: tenant aktif milik satu request. Pada server
        // yang berumur panjang (Octane, queue worker) singleton akan membawa
        // tenant request sebelumnya ke request berikutnya.
        $this->app->scoped(TenantContext::class);

        // Pengelola sesi Portal Vendor (6.7b, ADR-0013 butir 9): scoped dan, karena kernel HTTP tidak
        // mengosongkan instans scoped antar permintaan, diatur ulang `PortalStartSession` di tiap
        // permintaan (`beginRequest()`). Konfigurasinya milik portal sendiri, bukan `config('session')`.
        $this->app->scoped(PortalSessionManager::class);

        // scoped: katalog tur memoisasi hasil baca berkas selama satu request (ADR-0014); test menggantinya
        // dengan katalog fixture lewat `app()->instance()`.
        $this->app->scoped(TourCatalog::class);

        // scoped juga, dengan alasan yang sama: memo ability milik satu request.
        // ADR-0003 melarang menyimpan role dan ability di session; memoisasi
        // selama satu request tidak termasuk larangan itu karena request
        // berikutnya tetap menghitung ulang dari database, sehingga pencabutan
        // tetap berlaku seketika. Lihat catatan klarifikasi di ADR-0003.
        $this->app->scoped(AbilityResolver::class);

        // scoped, bukan singleton: FixtureDashboardProvider memoisasi data
        // fixture tenant aktif (lihat class-nya) -- tenant bisa berbeda antar
        // request pada worker yang berumur panjang.
        $this->app->scoped(DashboardDataProvider::class, function (Application $app) {
            return $this->resolveDashboardDataProvider($app);
        });

        // scoped, alasan sama seperti DashboardDataProvider di atas --
        // FixtureTaskProvider memoisasi data fixture tenant aktif juga.
        $this->app->scoped(TaskProvider::class, function (Application $app) {
            return $this->resolveTaskDataProvider($app);
        });

        // scoped, alasan sama -- provider ini bergantung pada TenantContext
        // yang milik satu request (keputusan K-2 Fase 3, domain sejak 4.5c).
        $this->app->scoped(AssetUsageProvider::class, function (Application $app) {
            return $this->resolveAssetUsageProvider($app);
        });

        // scoped, alasan sama -- FixtureDonorVisibilityProvider memoisasi
        // berkas fixture per tenant (BR-151, checkpoint 3.5).
        $this->app->scoped(DonorVisibilityProvider::class, function (Application $app) {
            return $this->resolveDonorVisibilityProvider($app);
        });
    }

    /**
     * Bentuk binding AssetUsageProvider dari ASSET_USAGE_DATA_SOURCE
     * (keputusan K-2 Fase 3, pola ADR-0004) -- fail closed persis
     * {@see self::resolveDashboardDataProvider()}. Fixture dipensiunkan di
     * checkpoint 4.5c: satu-satunya nilai sah `domain`.
     */
    protected function resolveAssetUsageProvider(Application $app): AssetUsageProvider
    {
        $source = config('master_data.asset_usage_data_source');

        if ($source === null || $source === '') {
            throw AssetUsageDataSourceException::forMissingValue();
        }

        return match ($source) {
            'domain' => $app->make(EloquentAssetUsageProvider::class),
            default => throw AssetUsageDataSourceException::forUnknownValue($source),
        };
    }

    /**
     * Bentuk binding DonorVisibilityProvider dari DONOR_VISIBILITY_DATA_SOURCE
     * (BR-151, pola ADR-0004, checkpoint 3.5). Fail closed sama seperti
     * {@see self::resolveAssetUsageProvider()} -- lihat PHPDoc di sana.
     */
    protected function resolveDonorVisibilityProvider(Application $app): DonorVisibilityProvider
    {
        $source = config('master_data.donor_visibility_data_source');

        if ($source === null || $source === '') {
            throw DonorVisibilityDataSourceException::forMissingValue();
        }

        return match ($source) {
            'fixture' => $app->make(FixtureDonorVisibilityProvider::class),
            'domain' => throw DonorVisibilityDataSourceException::forUnimplementedDomainProvider(),
            default => throw DonorVisibilityDataSourceException::forUnknownValue($source),
        };
    }

    /**
     * Bentuk binding DashboardDataProvider dari DASHBOARD_DATA_SOURCE
     * (ADR-0004 "Fixture Provider Boundary", checkpoint 2.10).
     *
     * Fail closed di ketiga cabang gagal: kosong, nilai tidak dikenal, dan
     * `domain` yang dipilih padahal implementasinya belum ada -- tidak ada
     * fallback diam-diam ke fixture maupun ke provider kosong.
     */
    protected function resolveDashboardDataProvider(Application $app): DashboardDataProvider
    {
        $source = config('dashboard.data_source');

        if ($source === null || $source === '') {
            throw DashboardDataSourceException::forMissingValue();
        }

        return match ($source) {
            'fixture' => $app->make(FixtureDashboardProvider::class),
            'domain' => throw DashboardDataSourceException::forUnimplementedDomainProvider(),
            default => throw DashboardDataSourceException::forUnknownValue($source),
        };
    }

    /**
     * Bentuk binding TaskProvider dari TASK_DATA_SOURCE (ADR-0004 diperluas,
     * checkpoint 2.12). Fail closed sama seperti
     * {@see self::resolveDashboardDataProvider()} -- lihat PHPDoc di sana.
     */
    protected function resolveTaskDataProvider(Application $app): TaskProvider
    {
        $source = config('dashboard.task_data_source');

        if ($source === null || $source === '') {
            throw TaskDataSourceException::forMissingValue();
        }

        return match ($source) {
            'fixture' => $app->make(FixtureTaskProvider::class),
            'domain' => throw TaskDataSourceException::forUnimplementedDomainProvider(),
            default => throw TaskDataSourceException::forUnknownValue($source),
        };
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Pembacaan invoice lewat Gemini (checkpoint 4.2b): batas per petugas per
        // menit, supaya kuota tier gratis tidak habis oleh satu orang.
        RateLimiter::for('invoice-read', fn (Request $request): Limit => Limit::perMinute((int) config('gemini.reads_per_minute', 6))->by((string) $request->user()?->id));

        // Kesehatan sisi web pada `/up` (D.4a, G-362): PHP web >= 8.4, `zend.exception_ignore_args`, driver `mysql`, isolasi sesi.
        // Aturannya satu sumber dengan `deploy:preflight`; tidak berjalan di lingkungan local dan testing.
        Event::listen(DiagnosingHealth::class, [WebHealthCheck::class, 'handle']);

        $this->configurePortalRateLimits();
        $this->configureDefaults();
        $this->configureAuthorization();
    }

    /**
     * Batas laju Portal Vendor (6.7b, ADR-0013 butir 10, DA-13-5, DA-6.7b-13). Penukaran: dua batas BERKUNCI BERBEDA per IP
     * klien sungguhan (`REMOTE_ADDR`; tanpa proxy tepercaya) -- kunci sama berarti satu penghitung dipakai bersama. IP di-HMAC
     * supaya penyimpanan cache tidak memuat IP yang bisa ditebak; token TIDAK PERNAH masuk kunci. Halaman: per id sesi portal.
     */
    protected function configurePortalRateLimits(): void
    {
        RateLimiter::for('portal-exchange', function (Request $request): array {
            $ip = hash_hmac('sha256', (string) $request->ip(), (string) config('app.key'));

            return [
                Limit::perMinute(PortalConfig::exchangePerMinute())->by('m|'.$ip),
                Limit::perHour(PortalConfig::exchangePerHour())->by('h|'.$ip),
            ];
        });

        RateLimiter::for('portal-page', fn (Request $request): Limit => Limit::perMinute(PortalConfig::pagePerMinute())->by('p|'.$request->session()->getId()));
        // Penyaji foto (6.8b, Q3): penghitung SENDIRI per sesi portal (kunci berbeda dari halaman dan tulisan).
        RateLimiter::for('portal-photo', fn (Request $request): Limit => Limit::perMinute(PortalConfig::photoPerMinute())->by('f|'.$request->session()->getId()));
    }

    /**
     * Sambungkan AbilityResolver ke Gate.
     *
     * Dipasang lewat Gate::after, bukan Gate::define per kode kapabilitas.
     * Alasannya dua: daftar kode hidup di tabel `permissions` dan tidak perlu
     * dibaca setiap request hanya untuk mendaftarkan gate, dan Gate::before
     * justru salah — nilainya menang atas Policy, sehingga Policy pembatas
     * seperti BR-152 tidak akan pernah dipanggil.
     *
     * Urutan yang berlaku dengan Gate::after: bila ada Policy untuk objek yang
     * diperiksa, Policy yang memutuskan; bila tidak ada, kepemilikan kapabilitas
     * yang memutuskan. Ability yang tidak dimiliki berakhir false, dan tamu
     * tidak pernah sampai ke sini karena callback ini menuntut User.
     *
     * **Konsekuensi yang wajib diingat saat menulis Policy:** karena Policy
     * memutuskan lebih dulu, setiap Policy harus memeriksa sendiri kepemilikan
     * kapabilitasnya — misalnya lewat AbilityResolver — lalu menambahkan
     * batasannya. Policy yang hanya memeriksa tenant akan memberi akses kepada
     * role yang sebenarnya tidak memegang kapabilitas itu.
     */
    protected function configureAuthorization(): void
    {
        Gate::after(function (User $user, string $ability): ?bool {
            return app(AbilityResolver::class)->has($user, $ability) ? true : null;
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => PasswordPolicy::rule());
    }
}
