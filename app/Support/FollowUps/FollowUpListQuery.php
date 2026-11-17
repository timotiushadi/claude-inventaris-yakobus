<?php

namespace App\Support\FollowUps;

use App\Enums\VendorStatusProposalDecision;
use App\Models\Asset;
use App\Models\FollowUpItem;
use App\Models\PurchaseOrder;
use App\Models\VendorStatusProposal;
use App\Support\Assets\FiscalCalendar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Kueri Daftar Tindak Lanjut (SCR-G11, BR-45, FR-15, checkpoint 6.10a, DA-6.10-8..11, 19). HANYA membaca: tanpa kunci, tanpa transaksi
 * (K22). Semua lewat `FollowUpItem::query()` (TenantScope); filter `asset`/`po`/`origin` berupa subkueri `whereIn` dari model yang juga
 * ber-TenantScope. Satu sumber per kolom: `status` hanya lewat `FollowUpItemBuilder::open()/closed()`, asal hanya lewat
 * `VendorStatusProposalBuilder::decidedAs()`. Urutan tunggal `created_at` naik lalu `id` naik (paling lama di atas), semua filter.
 *
 * Batas tanggal = hari kalender WIB: `from` -> `created_at >= tengah malam WIB (UTC)`, `to` -> `created_at < tengah malam WIB hari
 * berikutnya (UTC)` (setengah-terbuka, tanpa mikrodetik). Pencocokan teks memakai `like ... escape '!'` (sama di MySQL dan SQLite;
 * `%` dan `_` pengguna di-escape). Eager load berdaftar kolom TANPA `active_purchase_order_id`: payload dilarang memanggil petunjuk
 * "PO aktif" (D-5 `LogicException`).
 */
class FollowUpListQuery
{
    public const PER_PAGE = 25;

    public const STATUS_OPEN = 'terbuka';

    public const STATUS_CLOSED = 'ditutup';

    public const STATUS_ALL = 'semua';

    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'status' => ['nullable', Rule::in([self::STATUS_OPEN, self::STATUS_CLOSED, self::STATUS_ALL])],
            'origin' => ['nullable', Rule::in([VendorStatusProposalDecision::Disetujui->value, VendorStatusProposalDecision::Ditolak->value])],
            'asset' => ['nullable', 'string', 'max:100'],
            'po' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * Saring masukan mentah (query string): nilai tak sah DIABAIKAN (bukan galat), yang sah dipertahankan.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function filtersFrom(array $input): array
    {
        $valid = [];

        foreach (self::rules() as $key => $rule) {
            $single = Validator::make([$key => $input[$key] ?? null], [$key => $rule]);

            if (! $single->fails() && filled($single->valid()[$key] ?? null)) {
                $valid[$key] = $single->valid()[$key];
            }
        }

        return $valid;
    }

    /**
     * @param  array<string, mixed>  $filters  hasil {@see self::filtersFrom()}
     * @return LengthAwarePaginator<int, FollowUpItem>
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        return $this->filtered($filters)
            ->with([
                'asset:id,tenant_id,asset_number,master_item_id,master_status_id',
                'asset.item:id,name',
                'asset.status',
                'proposal:id,tenant_id,purchase_order_id,asset_id,from_status_id,proposed_status_id,vendor_note,decision,auto_rejection,decided_by,decided_at,decision_note',
                'proposal.fromStatus',
                'proposal.proposedStatus',
                'proposal.decider:id,name',
                'proposal.purchaseOrder:id,po_number',
                'closer:id,name',
            ])
            ->orderBy('created_at')
            ->orderBy('id')
            ->paginate(self::PER_PAGE, page: (int) ($filters['page'] ?? 1));
    }

    /**
     * Jumlah baris menurut filter yang sama dengan {@see self::paginate()} (untuk pengalihan "halaman di luar jangkauan").
     *
     * @param  array<string, mixed>  $filters
     */
    public function total(array $filters): int
    {
        return $this->filtered($filters)->count();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<FollowUpItem>
     */
    public function filtered(array $filters): Builder
    {
        $query = FollowUpItem::query();

        match ($filters['status'] ?? self::STATUS_OPEN) {
            self::STATUS_CLOSED => $query->closed(),
            self::STATUS_ALL => null,
            default => $query->open(),
        };

        if (filled($filters['origin'] ?? null)) {
            $query->whereIn('vendor_status_proposal_id', VendorStatusProposal::query()
                ->decidedAs(VendorStatusProposalDecision::from((string) $filters['origin']))->select('id'));
        }

        if (filled($filters['asset'] ?? null)) {
            $like = self::like((string) $filters['asset']);
            $query->whereIn('asset_id', Asset::query()->where(function (Builder $match) use ($like): void {
                $match->whereRaw("assets.asset_number like ? escape '!'", [$like])
                    ->orWhereHas('item', fn (Builder $item) => $item->whereRaw("master_items.name like ? escape '!'", [$like]));
            })->select('id'));
        }

        if (filled($filters['po'] ?? null)) {
            $like = self::like((string) $filters['po']);
            $query->whereIn('vendor_status_proposal_id', VendorStatusProposal::query()->whereIn(
                'purchase_order_id',
                PurchaseOrder::query()->whereRaw("purchase_orders.po_number like ? escape '!'", [$like])->select('id'),
            )->select('id'));
        }

        if (filled($filters['from'] ?? null)) {
            $query->where('created_at', '>=', FiscalCalendar::parseDate((string) $filters['from'])->utc());
        }

        if (filled($filters['to'] ?? null)) {
            $query->where('created_at', '<', FiscalCalendar::parseDate((string) $filters['to'])->addDay()->utc());
        }

        return $query;
    }

    /**
     * Ada Tindak Lanjut di tenant aktif (apa pun statusnya), untuk membedakan "kosong positif" dari "tersaring kosong".
     */
    public function hasAny(): bool
    {
        return FollowUpItem::query()->exists();
    }

    public function openCount(): int
    {
        return FollowUpItem::query()->open()->count();
    }

    private static function like(string $text): string
    {
        // Karakter escape klausa adalah "!" (`escape '!'`): awalan "!" untuk "!", "%", dan "_" supaya ketiganya cocok harfiah dan sama di
        // MySQL dan SQLite. Jangan memakai `addcslashes` (awalan "\" bukan karakter escape di sini, jadi wildcard tetap hidup).
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($text)).'%';
    }
}
