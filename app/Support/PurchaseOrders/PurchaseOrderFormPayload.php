<?php

namespace App\Support\PurchaseOrders;

use App\Enums\PurchaseOrderType;
use App\Models\Asset;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\User;
use App\Support\Authorization\AbilityResolver;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\OptionalProp;

/**
 * Props form Buat dan Ubah Draft PO (SCR-G04/G05), checkpoint 6.5b. Layar tulis tanpa penulis sendiri: yang menyimpan
 * tetap {@see PurchaseOrderWriter} lewat `PurchaseOrderController` (6.5a). Di sini hanya BACA, semuanya lewat model
 * bertenant (TenantScope, ADR-0001): tanpa `DB::table()` dan tanpa `runWithout()`.
 *
 *  - `mitra_options`: {@see Partner::scopeEligibleForPurchaseOrder()} (SATU aturan dengan penulis); pada Ubah, Mitra
 *    terpasang tetap ikut walau tak layak lagi (`is_eligible: false`, pola Borrower G-168);
 *  - `rows`: dari `?ids[]=` (Buat) atau baris Draft (Ubah), bentuk kandidat {@see PurchaseOrderCandidatePayload} +
 *    `unit_price`/`quantity`/`note`; id tenant lain atau tak ada hanya dihitung (`unavailable_count`), tidak dipantulkan;
 *  - `asset_candidates`: prop `Inertia::optional` (hanya pada partial reload dengan `asset_q`), maksimal 20, bentuk
 *    kandidat yang sama. Kotak cari dan scan butuh `asset.scan-qr` DAN `asset.view` (S2); di luar itu kosong.
 */
class PurchaseOrderFormPayload
{
    public const CANDIDATE_LIMIT = 20;

    public const QUERY_MIN = 2;

    public const QUERY_MAX = 100;

    public function __construct(
        protected AbilityResolver $abilities,
        protected PurchaseOrderCandidatePayload $candidates,
    ) {}

    /**
     * Form Buat Draft baru.
     *
     * @param  list<string>  $requestedIds  `?ids[]=` mentah dari Rekomendasi
     * @return array<string, mixed>
     */
    public function forCreate(User $user, PurchaseOrderType $type, array $requestedIds, ?string $assetQuery): array
    {
        $ids = array_values(array_unique(array_map(fn (string $id): string => strtolower($id), $requestedIds)));
        $truncated = count($ids) > PurchaseOrderRules::MAX_ITEMS;
        $ids = array_slice($ids, 0, PurchaseOrderRules::MAX_ITEMS);
        $valid = array_values(array_filter($ids, fn (string $id): bool => Str::isUuid($id)));

        // Prop berkuery dibungkus fn: partial reload kotak cari (`only: asset_candidates`) tidak menjalankannya.
        // Satu pemuatan dipakai bersama `rows` dan `unavailable_count`.
        $rows = null;
        $load = function () use (&$rows, $valid): array {
            return $rows ??= $this->createRows($valid);
        };

        return [
            'po_type' => $type->value,
            'purchase_order' => fn (): null => null,
            'rows' => fn (): array => $load(),
            'unavailable_count' => fn (): int => count($ids) - count($load()),
            'truncated' => fn (): bool => $truncated,
            ...$this->shared($user, null, $assetQuery),
        ];
    }

    /**
     * Baris form Buat dari id aset yang sah (tenant aktif saja lewat TenantScope), urutan permintaan.
     *
     * @param  list<string>  $valid
     * @return list<array<string, mixed>>
     */
    protected function createRows(array $valid): array
    {
        $assets = $valid === []
            ? collect()
            : Asset::query()->with(PurchaseOrderCandidatePayload::RELATIONS)->whereIn('id', $valid)->get()->keyBy('id');
        $rows = [];

        foreach ($valid as $id) {
            $asset = $assets->get($id);

            if ($asset !== null) {
                $rows[] = [...$this->candidates->row($asset), 'unit_price' => '', 'quantity' => 1, 'note' => ''];
            }
        }

        return $rows;
    }

    /**
     * Form Ubah Draft: baris dari Draft tersimpan. Syarat pemanggil: PO berstatus Draft.
     *
     * @return array<string, mixed>
     */
    public function forEdit(User $user, PurchaseOrder $order, ?string $assetQuery): array
    {
        return [
            'po_type' => $order->po_type->value,
            'purchase_order' => fn (): array => [
                'id' => $order->id,
                'po_number' => $order->po_number,
                'po_type' => $order->po_type->value,
                'revision' => $order->revision,
                'mitra_id' => $order->mitra_id,
                'subject' => $order->subject,
                'planned_start_date' => $order->planned_start_date?->toDateString(),
                'planned_end_date' => $order->planned_end_date?->toDateString(),
                'problem_description' => $order->problem_description,
                'note' => $order->note,
                'has_offer' => $order->offer_path !== null,
            ],
            'rows' => fn (): array => $order->items()->with(['asset.item', 'asset.location', 'asset.status'])->get()
                ->sortBy(fn (PurchaseOrderItem $item): string => $item->asset->asset_number, SORT_STRING)
                ->map(fn (PurchaseOrderItem $item): array => [
                    ...$this->candidates->row($item->asset),
                    'unit_price' => $item->unit_price,
                    'quantity' => $item->quantity,
                    'note' => $item->note ?? '',
                ])->values()->all(),
            'unavailable_count' => fn (): int => 0,
            'truncated' => fn (): bool => false,
            ...$this->shared($user, $order, $assetQuery),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function shared(User $user, ?PurchaseOrder $order, ?string $assetQuery): array
    {
        $canScan = $this->abilities->has($user, 'asset.scan-qr') && $this->abilities->has($user, 'asset.view');
        $offerMb = max(1, intdiv((int) config('inventory.purchase_order_offer.max_kb'), 1024));

        return [
            'mitra_options' => fn (): array => $this->mitraOptions($order),
            'limits' => [
                'max_items' => PurchaseOrderRules::MAX_ITEMS,
                'offer_max_mb' => $offerMb,
                'offer_extensions' => PurchaseOrderFiles::extensions(),
            ],
            'can' => ['scan_assets' => $canScan],
            // Hanya dihitung pada partial reload yang memintanya (kotak cari); muat awal tidak menyertakannya.
            'asset_candidates' => $this->candidateSearch($canScan, $assetQuery),
            // Kata kunci yang dijawab (apa adanya, hanya di-trim): klien menampilkan hasil HANYA bila sama dengan kata
            // kunci aktif, jadi hasil lama atau jawaban tak berurutan tidak tampil untuk kata kunci baru.
            'asset_candidates_q' => Inertia::optional(fn (): string => trim((string) $assetQuery)),
        ];
    }

    /**
     * @return list<array{id: string, name: string, work_category: string|null, is_eligible: bool}>
     */
    protected function mitraOptions(?PurchaseOrder $order): array
    {
        $options = [];

        foreach (Partner::query()->eligibleForPurchaseOrder()->orderBy('name')->get(['id', 'name', 'work_category']) as $partner) {
            $options[] = [
                'id' => $partner->id,
                'name' => $partner->name,
                'work_category' => $partner->work_category,
                'is_eligible' => true,
            ];
        }

        if ($order === null || in_array($order->mitra_id, array_column($options, 'id'), true)) {
            return $options;
        }

        // Mitra terpasang yang tak layak lagi tetap tampil (nilai terpasang dipertahankan), ditandai tak layak.
        $current = Partner::withTrashed()->find($order->mitra_id);

        if ($current !== null) {
            $options[] = [
                'id' => $current->id,
                'name' => $current->name,
                'work_category' => $current->work_category,
                'is_eligible' => $current->isEligibleForPurchaseOrder(),
            ];
        }

        return $options;
    }

    protected function candidateSearch(bool $canScan, ?string $assetQuery): OptionalProp
    {
        return Inertia::optional(function () use ($canScan, $assetQuery): array {
            // `%`, `_`, dan `\` dibuang: pembanding LIKE tidak boleh menjadi pola dari masukan pengguna.
            $term = trim((string) preg_replace('/[%_\\\\]/', '', (string) $assetQuery));
            $length = mb_strlen($term);

            if (! $canScan || $length < self::QUERY_MIN || $length > self::QUERY_MAX) {
                return [];
            }

            return Asset::query()
                ->with(PurchaseOrderCandidatePayload::RELATIONS)
                ->where(fn ($query) => $query
                    ->where('assets.asset_number', 'like', "%{$term}%")
                    ->orWhereHas('item', fn ($item) => $item->where('name', 'like', "%{$term}%")))
                ->orderBy('assets.asset_number')
                ->limit(self::CANDIDATE_LIMIT)
                ->get()
                ->map(fn (Asset $asset): array => $this->candidates->row($asset))
                ->values()->all();
        });
    }
}
