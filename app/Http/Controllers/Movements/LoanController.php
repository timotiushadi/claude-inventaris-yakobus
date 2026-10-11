<?php

namespace App\Http\Controllers\Movements;

use App\Http\Controllers\Controller;
use App\Models\AssetLoan;
use App\Support\Assets\Loans\LoanTiming;
use App\Support\Authorization\AbilityResolver;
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
        $rows = $this->query->paginate($filters);

        // Halaman di luar jangkauan: arahkan ke halaman terakhir (pola MovementController).
        if ($rows->total() > 0 && $rows->isEmpty() && $rows->currentPage() > $rows->lastPage()) {
            return redirect()->to($request->fullUrlWithQuery(['page' => $rows->lastPage()]));
        }

        return Inertia::render('loans/index', [
            'loans' => [
                'data' => $rows->getCollection()->map(fn (AssetLoan $loan): array => $this->row($loan))->values()->all(),
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'per_page' => $rows->perPage(),
                'total' => $rows->total(),
                'from' => $rows->firstItem(),
                'to' => $rows->lastItem(),
                'prev_url' => $rows->previousPageUrl(),
                'next_url' => $rows->nextPageUrl(),
            ],
            'filters' => array_filter(array_intersect_key($filters, array_flip(['state'])), fn (mixed $value): bool => filled($value)),
            'has_any' => $this->query->hasAny(),
            'overdue_count' => $this->query->overdueCount(),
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
            'borrower' => ['name' => $loan->borrower->name, 'institution' => $loan->borrower->institution],
            'loan_date' => $loan->loan_date->toDateString(),
            'planned_return_date' => $loan->planned_return_date->toDateString(),
            'note' => $loan->note,
            'state' => $timing->state->value,
            'days_overdue' => $timing->daysOverdue,
            'days_remaining' => $timing->daysRemaining,
        ];
    }
}
