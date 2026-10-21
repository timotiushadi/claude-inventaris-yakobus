<?php

namespace App\Support\Loans;

use App\Models\AssetLoan;
use App\Support\Assets\FiscalCalendar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

/**
 * Pembacaan Daftar Peminjaman Aktif (SCR-F05, checkpoint 5.4b): hanya peminjaman
 * TERBUKA (default arsitek), yang paling mendesak di atas: rencana kembali terlama
 * lebih dulu (otomatis menaruh yang terlambat di depan), lalu tanggal pinjam, lalu id;
 * 25 per halaman. Dibaca lewat `TenantScope` (ADR-0001), jadi peminjaman tenant lain
 * tidak pernah ikut. Peminjam yang kelak dibuang tetap terbaca (G-73). Hanya nama dan
 * instansi Peminjam yang dimuat; telepon dan alamat tidak pernah dikirim.
 *
 * Filter `state=overdue` memakai `AssetLoanBuilder::overdue()` dengan "hari ini" menurut
 * kalender WIB, kembaran `LoanTiming` di sisi baris.
 */
class LoanListQuery
{
    public const PER_PAGE = 25;

    public const STATE_OVERDUE = 'overdue';

    /**
     * Aturan validasi query string. Nilai tak valid diabaikan oleh pemanggil.
     *
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'state' => ['nullable', Rule::in([self::STATE_OVERDUE])],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters  hasil validasi {@see self::rules()}
     * @return LengthAwarePaginator<int, AssetLoan>
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        return $this->filtered($filters)
            ->with([
                'asset:id,tenant_id,asset_number,master_item_id',
                'asset.item:id,name',
                ...BorrowerSummary::with(),
            ])
            ->orderBy('planned_return_date')
            ->orderBy('loan_date')
            ->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    /**
     * Jumlah baris yang lolos filter, dari pembangun kueri yang SAMA dengan
     * {@see self::paginate()}. Dipakai pengalihan "halaman di luar jangkauan"
     * di permintaan awal, karena baris sendiri dimuat tertunda.
     *
     * @param  array<string, mixed>  $filters  hasil validasi {@see self::rules()}
     */
    public function total(array $filters): int
    {
        return $this->filtered($filters)->count();
    }

    /**
     * Himpunan baris (peminjaman terbuka + filter), bagian bersama paginate() dan total().
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<AssetLoan>
     */
    protected function filtered(array $filters): Builder
    {
        $query = AssetLoan::query()->open();

        if (($filters['state'] ?? null) === self::STATE_OVERDUE) {
            $query->overdue($this->today());
        }

        return $query;
    }

    /**
     * Ada peminjaman terbuka sama sekali (tanpa filter), pembeda "kosong" dan "tersaring".
     */
    public function hasAny(): bool
    {
        return AssetLoan::query()->open()->exists();
    }

    public function overdueCount(): int
    {
        return AssetLoan::query()->overdue($this->today())->count();
    }

    protected function today(): string
    {
        return FiscalCalendar::now()->format('Y-m-d');
    }
}
