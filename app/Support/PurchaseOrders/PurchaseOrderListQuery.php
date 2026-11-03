<?php

namespace App\Support\PurchaseOrders;

use App\Enums\PurchaseOrderStatus;
use App\Enums\PurchaseOrderType;
use App\Models\PurchaseOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

/**
 * Himpunan baris Daftar Purchase Order (SCR-G03), checkpoint 6.5b (Q7). Dibaca lewat {@see PurchaseOrder::query()}
 * sehingga `TenantScope` aktif (ADR-0001): tidak ada `DB::table()` dan tidak ada `runWithout()`. Filter: status
 * (enum), jenis (enum), dan "periode" = tahun nomor PO (`number_year`, Q7). Nilai filter yang tak sah DIABAIKAN
 * pemanggil lewat `Validator::valid()`, bukan 422. Urutan: tahun terbaru, lalu waktu buat, lalu id. Eager-load
 * Mitra dan nilai baris (kolom terpilih) plus `withCount`, jadi jumlah kueri tidak tumbuh per baris (P9).
 */
class PurchaseOrderListQuery
{
    public const PER_PAGE = 25;

    /**
     * Aturan validasi query string daftar.
     *
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(PurchaseOrderStatus::class)],
            'type' => ['nullable', Rule::enum(PurchaseOrderType::class)],
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters  hasil validasi {@see self::rules()}
     * @return LengthAwarePaginator<int, PurchaseOrder>
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        return $this->query($filters)
            ->with(['mitra:id,name,deleted_at', 'items:id,purchase_order_id,total_price'])
            ->withCount('items')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    /**
     * Jumlah baris untuk himpunan yang sama dengan {@see self::paginate()} (pembangun kueri yang sama), dipakai
     * pengalihan "halaman di luar jangkauan".
     *
     * @param  array<string, mixed>  $filters
     */
    public function total(array $filters): int
    {
        return $this->query($filters)->toBase()->getCountForPagination();
    }

    /**
     * Tahun nomor yang ada di tenant aktif, terbaru dulu (pilihan filter).
     *
     * @return list<int>
     */
    public function years(): array
    {
        $years = PurchaseOrder::query()->select('number_year')->distinct()->orderByDesc('number_year')->pluck('number_year')->all();

        return array_values(array_map(fn (mixed $year): int => (int) $year, $years));
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<PurchaseOrder>
     */
    protected function query(array $filters): Builder
    {
        $query = PurchaseOrder::query();

        if (filled($filters['status'] ?? null)) {
            $query->where('purchase_orders.status', $filters['status']);
        }

        if (filled($filters['type'] ?? null)) {
            $query->where('purchase_orders.po_type', $filters['type']);
        }

        if (filled($filters['year'] ?? null)) {
            $query->where('purchase_orders.number_year', (int) $filters['year']);
        }

        return $query->orderByDesc('purchase_orders.number_year')
            ->orderByDesc('purchase_orders.created_at')
            ->orderByDesc('purchase_orders.id');
    }
}
