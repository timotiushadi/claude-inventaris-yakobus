<?php

namespace App\Http\Controllers\Movements;

use App\Http\Controllers\Controller;
use App\Models\AssetLoan;
use App\Support\Assets\Loans\LoanTiming;
use App\Support\Authorization\AbilityResolver;
use App\Support\Loans\BorrowerSummary;
use App\Support\Loans\LoanListQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SCR-F05 Daftar Peminjaman Aktif (`loans.index`), checkpoint 5.4b. Layar baca:
 * tanpa rute tulis, ubah, atau hapus (BR-20, S-04); pencatatan dan pengembalian lewat
 * `assets.loans.store` / `assets.loans.return.store`. Wewenang `movement.view` di rute.
 * Hanya peminjaman terbuka (default arsitek, belum dikonfirmasi pemilik).
 */
class LoanController extends Controller
{
    public function __construct(
        protected LoanListQuery $query,
        protected LoanTiming $timing,
        protected AbilityResolver $abilities,
    ) {}

    public function index(Request $request): Response|RedirectResponse
    {
        // Query string bukan formulir: nilai tak valid diabaikan, bukan galat.
        $filters = Validator::make($request->query(), LoanListQuery::rules())->valid();
        $user = $request->user();
        $page = (int) ($filters['page'] ?? 1);

        // Halaman di luar jangkauan: arahkan ke halaman terakhir (pola MovementController).
        // Baris sendiri dimuat tertunda, jadi jumlahnya dihitung lewat total() (pembangun
        // kueri yang sama dengan paginate()) HANYA bila page > 1; halaman 1 tanpa COUNT tambahan.
        if ($page > 1) {
            $total = $this->query->total($filters);
            $lastPage = max(1, (int) ceil($total / LoanListQuery::PER_PAGE));

            if ($total > 0 && $page > $lastPage) {
                return redirect()->to($request->fullUrlWithQuery(['page' => $lastPage]));
            }
        }

        return Inertia::render('loans/index', [
            // Seluruh kerja baris (kueri, payload, penilaian keterlambatan) terjadi DI DALAM
            // closure supaya kerangka tampil lebih dulu (ST-P1, G-191). `rescue` menyalakan
            // pesan gagal + Coba Lagi di klien; galatnya tetap dilaporkan (report()).
            'loans' => Inertia::defer(function () use ($filters): array {
                $rows = $this->query->paginate($filters);

                return [
                    'data' => $rows->getCollection()->map(fn (AssetLoan $loan): array => $this->row($loan))->values()->all(),
                    'current_page' => $rows->currentPage(),
                    'last_page' => $rows->lastPage(),
                    'per_page' => $rows->perPage(),
                    'total' => $rows->total(),
                    'from' => $rows->firstItem(),
                    'to' => $rows->lastItem(),
                    'prev_url' => $rows->previousPageUrl(),
                    'next_url' => $rows->nextPageUrl(),
                ];
            }, rescue: true),
            'filters' => array_filter(array_intersect_key($filters, array_flip(['state'])), fn (mixed $value): bool => filled($value)),
            // Berkuery, jadi dibungkus fn: permintaan parsial (hanya `loans`) tidak
            // menjalankannya lagi (Inertia hanya menyelesaikan closure yang diminta).
            'has_any' => fn (): bool => $this->query->hasAny(),
            'overdue_count' => fn (): int => $this->query->overdueCount(),
            'can' => [
                // Setara AssetPolicy::recordLoan (kapabilitas `asset.loan.record`, tanpa batasan
                // tambahan per aset), jadi Policy tidak dipanggil per baris. Hanya petunjuk
                // tombol: penolakan sebenarnya tetap dari rute pengembalian (`can:recordLoan,asset`).
                'return' => $this->abilities->has($user, 'asset.loan.record'),
                'view_asset' => $this->abilities->has($user, 'asset.view'),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function row(AssetLoan $loan): array
    {
        $timing = $this->timing->evaluate($loan);

        return [
            'id' => $loan->id,
            'asset' => [
                'id' => $loan->asset->id,
                'asset_number' => $loan->asset->asset_number,
                'name' => $loan->asset->item->name,
            ],
            'borrower' => BorrowerSummary::for($loan->borrower),
            'loan_date' => $loan->loan_date->toDateString(),
            'planned_return_date' => $loan->planned_return_date->toDateString(),
            'note' => $loan->note,
            'state' => $timing->state->value,
            'days_overdue' => $timing->daysOverdue,
            'days_remaining' => $timing->daysRemaining,
        ];
    }
}
