<?php

namespace App\Support\DemoData;

use App\Exceptions\DemoDataException;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Assets\FiscalCalendar;
use App\Support\DemoData\Steps\DemoAssetStep;
use App\Support\DemoData\Steps\DemoMaintenanceStep;
use App\Support\DemoData\Steps\DemoMasterStep;
use App\Support\DemoData\Steps\DemoMovementStep;
use App\Support\DemoData\Steps\DemoStep;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;

/**
 * Penulis tunggal DATA CONTOH staging (jalur D, checkpoint D.3d, G-360; perintah `demo:seed`). Perintah hanya
 * membaca opsi, memanggil kelas ini, dan mencetak ringkasan. Data contoh BUKAN bagian `db:seed` dan TIDAK PERNAH
 * dipanggil dari `database/seeders/**` (dijaga penjaga statis DS2): data demo di produksi tidak boleh terjadi
 * lewat jalur seed yang dijalankan otomatis.
 *
 * Urutan pintu:
 *  1. {@see DemoGate}: flag `INVENTORY_DEMO_ACCOUNTS` DAN lingkungan staging/local (dua sumber lingkungan).
 *  2. `Cache::lock('demo:seed')`: dua jalan bersamaan ditolak, tanpa tulisan.
 *  3. FASE PERIKSA ({@see DemoPlanChecker}) atas seluruh rencana TANPA menulis; satu temuan menghentikan semuanya.
 *  4. Tahap tulis per tenant (urutan SY, JP, AG), tiap tahap lewat penulis resmi masing-masing.
 *
 * Konteks tenant dipasang per tenant dengan `TenantContext::set($tenant, remember: false)` dan DIPULIHKAN di
 * `finally` (juga bila semula kosong); tidak ada `runWithout` dan tidak ada `withoutGlobalScope`. Tidak ada
 * transaksi di sini: setiap penulis resmi menuntut dirinya transaksi TERLUAR. Konsekuensinya jalan yang gagal
 * di tengah meninggalkan data yang SUDAH ter-commit dalam keadaan konsisten (tiap penulis atomik), dan
 * menjalankan ulang meneruskan dari keadaan sekarang (pola "samakan ke keadaan tujuan", idempoten per tahap).
 * "Hari ini WIB" dibekukan SEKALI per jalan ({@see DemoRun}).
 *
 * Tahap baru (mis. Purchase Order dan pekerjaan vendor di PR-2) cukup ditambahkan ke {@see self::STEPS}.
 */
final class DemoDataSeeder
{
    /** Nama kunci `Cache::lock` yang mencegah jalan ganda. */
    public const LOCK_NAME = 'demo:seed';

    /** Masa kunci (detik); dilepas di `finally`, batas ini hanya pengaman bila proses mati. */
    public const LOCK_SECONDS = 1800;

    /**
     * Tahap tulis, berurutan: master -> aset (+ status awal) -> gerak (pindah lalu pinjam) -> pemeliharaan.
     *
     * @var list<class-string<DemoStep>>
     */
    public const STEPS = [
        DemoMasterStep::class,
        DemoAssetStep::class,
        DemoMovementStep::class,
        DemoMaintenanceStep::class,
    ];

    public function __construct(
        private readonly TenantContext $context,
        private readonly DemoPlanChecker $checker,
    ) {}

    /**
     * @throws DemoDataException pintu tertutup, jalan ganda, temuan fase periksa, atau penulis resmi menolak satu data
     * @throws QueryException kegagalan basis data diteruskan apa adanya; hanya perintah yang menanganinya (SQLSTATE saja, pesan asli memuat nilai ikatan)
     */
    public function run(): DemoResult
    {
        if (! DemoGate::allows()) {
            throw DemoDataException::gateClosed();
        }

        $lock = Cache::lock(self::LOCK_NAME, self::LOCK_SECONDS);

        if (! $lock->get()) {
            throw DemoDataException::busy();
        }

        try {
            $tenants = Tenant::query()->whereIn('code', DemoCatalog::tenantCodes())->get()->keyBy('code');

            $this->check($tenants->all());

            return $this->write($tenants->all());
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  array<string, Tenant>  $tenants
     *
     * @throws DemoDataException
     */
    private function check(array $tenants): void
    {
        $problems = $this->checker->checkGlobal();
        $checkedIds = [];

        foreach (DemoCatalog::tenantCodes() as $code) {
            $tenant = $tenants[$code] ?? null;

            if ($tenant === null || ! $tenant->is_active) {
                continue;
            }

            $checkedIds[] = $tenant->id;
            $problems = [...$problems, ...$this->inTenant($tenant, fn (): array => $this->checker->checkTenant($tenant))];
        }

        // Q6: data nyata di tenant MANA PUN menghentikan perintah, juga tenant di luar rencana, nonaktif, atau dihapus
        // lunak. Tiap tenant dibaca dengan konteksnya sendiri (tanpa membuka scope tenant).
        foreach (Tenant::query()->withTrashed()->orderBy('code')->get() as $other) {
            if (in_array($other->id, $checkedIds, true)) {
                continue;
            }

            $problems = [...$problems, ...$this->inTenant($other, fn (): array => $this->checker->checkForeignAssets($other))];
        }

        if ($problems !== []) {
            throw DemoDataException::checkFailed($problems);
        }
    }

    /**
     * @param  array<string, Tenant>  $tenants
     */
    private function write(array $tenants): DemoResult
    {
        $result = new DemoResult;
        $demo = new DemoRun(FiscalCalendar::today());
        $steps = array_map(fn (string $class): DemoStep => app($class), self::STEPS);

        foreach (DemoCatalog::tenantCodes() as $code) {
            $tenant = $tenants[$code];
            $spec = DemoCatalog::forTenant($code);

            $this->inTenant($tenant, function () use ($tenant, $spec, $steps, $demo, $result): void {
                $actor = User::query()->where('email', $spec['actor_email'])->firstOrFail();
                $run = new DemoTenantRun($tenant, $actor, $spec);

                foreach ($steps as $step) {
                    $step->run($run, $demo, $result);
                }
            });
        }

        return $result;
    }

    /**
     * Pasang tenant sebagai konteks selama `$callback`, lalu pulihkan konteks semula (juga bila semula kosong).
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    private function inTenant(Tenant $tenant, Closure $callback): mixed
    {
        $previousTenantId = $this->context->idOrNull();
        $this->context->set($tenant, false);

        try {
            return $callback();
        } finally {
            $previousTenantId === null ? $this->context->forget(false) : $this->context->set($previousTenantId, false);
        }
    }
}
