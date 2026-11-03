<?php

namespace App\Http\Controllers\Maintenance;

use App\Http\Controllers\Controller;
use App\Models\AssetMaintenanceSchedule;
use App\Models\PurchaseOrder;
use App\Support\Assets\FiscalCalendar;
use App\Support\Authorization\AbilityResolver;
use App\Support\Maintenance\MaintenanceDueTiming;
use App\Support\Maintenance\MaintenanceRecommendationQuery;
use App\Support\Maintenance\MaintenanceRecommendationRowPayload;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SCR-G01 Rekomendasi Pemeliharaan Rutin (`maintenance.recommendations.index`), checkpoint 6.4b
 * (FR-12 Jalur A, G-204, K-1 sampai K-9). Layar baca: tanpa rute tulis, ubah, atau hapus; pencatatan
 * lewat dialog di tab Riwayat Pemeliharaan Detail Aset. Wewenang `maintenance.view` di rute.
 *
 * Dua bagian ("Bulan Berjalan" dan "Terlewat Jadwal") dimuat tertunda dalam SATU grup, masing-masing
 * dengan paginasi sendiri (`month_page`, `overdue_page`). "Hari ini" (WIB) dibekukan SATU kali per
 * permintaan dan diteruskan ke kueri DAN penilai, jadi tidak ada baris yang muncul di kedua bagian
 * di sekitar tengah malam. Himpunan baris dari {@see MaintenanceRecommendationQuery}, keadaan dari
 * {@see MaintenanceDueTiming} lewat {@see MaintenanceRecommendationRowPayload}; tidak ada rumus lain di sini.
 */
class MaintenanceRecommendationController extends Controller
{
    private const PART_PARAMS = ['month_page', 'overdue_page'];

    public function __construct(
        protected MaintenanceRecommendationQuery $query,
        protected MaintenanceRecommendationRowPayload $rows,
        protected AbilityResolver $abilities,
    ) {}

    public function index(Request $request): Response|RedirectResponse
    {
        // Query string bukan formulir: nilai tak valid diabaikan, bukan galat.
        $filters = Validator::make($request->query(), [
            'month_page' => ['nullable', 'integer', 'min:1'],
            'overdue_page' => ['nullable', 'integer', 'min:1'],
        ])->valid();
        $user = $request->user();

        // Dibekukan SEKALI untuk seluruh permintaan (kueri dan penilai).
        $now = FiscalCalendar::now();
        $today = MaintenanceDueTiming::todayWib($now);
        $parts = [
            'month_page' => fn (): Builder => $this->query->dueThisMonth($today),
            'overdue_page' => fn (): Builder => $this->query->overdue($today),
        ];

        // Halaman di luar jangkauan: arahkan ke halaman terakhir bagian itu (pola LoanController). Baris dimuat
        // tertunda, jadi jumlah dihitung lewat total() HANYA bila page > 1; halaman 1 tanpa COUNT tambahan.
        $corrected = [];
        foreach (self::PART_PARAMS as $param) {
            $page = (int) ($filters[$param] ?? 1);

            if ($page > 1) {
                $total = $this->query->total($parts[$param]());
                $lastPage = max(1, (int) ceil($total / MaintenanceRecommendationQuery::PER_PAGE));

                if ($total > 0 && $page > $lastPage) {
                    $corrected[$param] = $lastPage;
                }
            }
        }

        if ($corrected !== []) {
            return redirect()->to($request->fullUrlWithQuery($corrected));
        }

        return Inertia::render('maintenance/recommendations', [
            // Seluruh kerja baris (kueri, payload, penilaian) DI DALAM closure supaya kerangka tampil lebih
            // dulu (ST-P1, G-191). `rescue` menyalakan pesan gagal + Coba Lagi di klien.
            'due_this_month' => Inertia::defer(fn (): array => $this->part($parts['month_page'](), (int) ($filters['month_page'] ?? 1), 'month_page', $now), rescue: true),
            'overdue' => Inertia::defer(fn (): array => $this->part($parts['overdue_page'](), (int) ($filters['overdue_page'] ?? 1), 'overdue_page', $now), rescue: true),
            // Setara AssetPolicy::view (kapabilitas `asset.view`, tanpa batasan per aset): dibaca sekali per
            // permintaan, bukan Policy per baris. Hanya petunjuk tautan "Buka aset".
            'can' => [
                'view_asset' => $this->abilities->has($user, 'asset.view'),
                // Tombol "Buat PO Rutin" (6.5b): wewenang yang sama dengan `purchase-orders.create` (`po.create` DAN
                // `maintenance.view`), bukan sekadar `maintenance.view`.
                'create_po' => $user->can('create', PurchaseOrder::class),
            ],
        ]);
    }

    /**
     * @param  Builder<AssetMaintenanceSchedule>  $part
     * @return array<string, mixed>
     */
    protected function part(Builder $part, int $page, string $pageName, CarbonInterface $now): array
    {
        $rows = $this->query->paginate($part, $page, MaintenanceRecommendationQuery::PER_PAGE, $pageName)->withQueryString();

        return [
            'data' => $rows->getCollection()
                ->map(fn (AssetMaintenanceSchedule $schedule): array => $this->rows->row($schedule, $now))
                ->values()->all(),
            'current_page' => $rows->currentPage(),
            'last_page' => $rows->lastPage(),
            'per_page' => $rows->perPage(),
            'total' => $rows->total(),
            'from' => $rows->firstItem(),
            'to' => $rows->lastItem(),
            'prev_url' => $rows->previousPageUrl(),
            'next_url' => $rows->nextPageUrl(),
        ];
    }
}
