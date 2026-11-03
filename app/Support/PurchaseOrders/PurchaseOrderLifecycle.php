<?php

namespace App\Support\PurchaseOrders;

use App\Enums\PurchaseOrderStatus;
use App\Exceptions\PurchaseOrderException;
use App\Models\Asset;
use App\Models\MasterStatus;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseOrderStatusEvent;
use App\Models\User;
use App\Support\Transfers\InterTenantTransferLedger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * SATU-SATUNYA penulis `purchase_orders.status`, `purchase_order_items.active_asset_id`,
 * `assets.active_purchase_order_id`, dan event transisi (BR-137, G-192, G-195), checkpoint 6.5a. Peta transisi
 * ada di {@see PurchaseOrderStatus::allowedNext()} (satu tempat).
 *
 * TANPA pintu publik di 6.5a (K-3): hanya inti {@see self::transition()} / {@see self::transitionLocked()}
 * (`protected`) yang lahir, diuji lewat SUBKELAS test (`Tests\Support\PurchaseOrderLifecycleProbe`, preseden subkelas
 * anonim `AssetMover`). Pintu publik `issue`/`cancel` (wewenang, validasi bisnis Terbit: status aset, dipinjam, hibah
 * Diajukan, Mitra nonaktif) menyusul di 6.6; inti ini hanya menegakkan INVARIAN: masuk himpunan aktif (Terbit,
 * Dalam Pengerjaan, Selesai) = setiap aset harus bebas penanda (jika tidak `asset_in_active_po` dan SELURUH PO
 * ditolak, tanpa klaim sebagian), tenant aset = tenant PO, lalu `active_asset_id` baris dan penanda aset terisi;
 * keluar himpunan aktif = keduanya dikosongkan; antar status aktif = klaim tidak disentuh.
 *
 * URUTAN KUNCI BAKU (analisis deadlock 6.5a, K-1; dibuktikan MySQL M80 sampai M85):
 *  1. [DI LUAR transaksi] id aset baris PO dibaca TANPA kunci (hanya untuk tahu apa yang dikunci);
 *  2. aset EKSKLUSIF, terurut `id` huruf kecil `SORT_STRING`, PERNYATAAN PERTAMA transaksi (G-125, G-235);
 *  3. PO EKSKLUSIF lewat KUNCI UTAMA;
 *  4. `expected_revision` dan peta transisi;
 *  5. baris PO dibaca ulang (snapshot sesudah kunci PO) dan himpunan aset dibandingkan dengan langkah 1
 *     (beda = `po_changed`);
 *  6. (masuk aktif) baris status aset BERSAMA terurut (G-128: Admin yang mengedit status menunggu);
 *  7. tulis `active_asset_id` baris; lalu penanda aset lewat `Asset::unlocking(['active_purchase_order_id'])`
 *     PER BARIS (DILARANG update massal); lalu status PO; lalu event.
 * Penanda aset TIDAK pernah ditulis sebelum PO terkunci (S->X: UPDATE kolom FK memasang kunci BERSAMA pada baris
 * PO induknya). Syarat pemanggil: jangan dipanggil dari transaksi luar yang sudah membaca tanpa kunci (G-235,
 * G-245); {@see self::transitionLocked()} menolak berjalan di luar transaksi.
 */
class PurchaseOrderLifecycle
{
    /**
     * Seluruh transisi, termasuk pembacaan id aset di luar transaksi dan transaksinya sendiri (tanpa percobaan ulang;
     * kegagalan konkurensi diserahkan ke pemanggil lewat `ConcurrencyFailure`).
     *
     * @throws PurchaseOrderException
     */
    protected function transition(PurchaseOrder $order, PurchaseOrderStatus $to, int $expectedRevision, User $by, ?string $note = null, ?string $workSessionId = null): PurchaseOrder
    {
        // Langkah 1: tanpa kunci, di luar transaksi.
        $assetIds = PurchaseOrderRules::sortedAssetIds(
            PurchaseOrderItem::query()->where('purchase_order_id', $order->getKey())->pluck('asset_id')->all(),
        );

        return DB::transaction(
            fn (): PurchaseOrder => $this->transitionLocked((string) $order->getKey(), $to, $expectedRevision, $by, $note, $workSessionId, $assetIds),
            1,
        );
    }

    /**
     * Tulis klaim satu baris (`active_asset_id` = id aset sendiri, atau null) di dalam `unlocking()`.
     *
     * @throws UniqueConstraintViolationException bila UNIQUE `poi_active_asset_unique` menolak klaim ganda
     */
    protected function writeItemClaim(PurchaseOrderItem $item, bool $claim): void
    {
        PurchaseOrderItem::unlocking(['active_asset_id'], function () use ($item, $claim): void {
            $item->active_asset_id = $claim ? $item->asset_id : null;
            $item->save();
        });
    }

    /**
     * Pemeriksaan klaim SEBELUM satu pun tulisan (tidak ada klaim sebagian): tenant aset = tenant PO dan penanda aset
     * kosong. Dibaca dari baris yang SUDAH dikunci EKSKLUSIF. Method terpisah supaya test dapat mematikannya dan
     * membuktikan UNIQUE `poi_active_asset_unique` sebagai lapis terakhir (M87).
     *
     * @param  array<string, Asset>  $assets
     *
     * @throws PurchaseOrderException
     */
    protected function assertClaimable(PurchaseOrder $order, array $assets): void
    {
        foreach ($assets as $asset) {
            if ($asset->tenant_id !== $order->tenant_id) {
                throw PurchaseOrderException::tenantMismatch();
            }

            if ($asset->active_purchase_order_id !== null) {
                throw PurchaseOrderException::assetInActivePurchaseOrder($order->id, $asset->id);
            }
        }
    }

    /**
     * Apakah pelanggaran UNIQUE ini milik `poi_active_asset_unique` (satu aset satu PO aktif)? Dikenali dari PESAN ASLI
     * MySQL ("... for key 'purchase_order_items.poi_active_asset_unique'") dan SQLite ("UNIQUE constraint failed:
     * purchase_order_items.active_asset_id"), pola {@see InterTenantTransferLedger::isStepUniqueViolation()}.
     */
    public static function isActiveAssetUniqueViolation(UniqueConstraintViolationException $e): bool
    {
        return str_contains($e->getMessage(), 'poi_active_asset_unique')
            || str_contains($e->getMessage(), 'purchase_order_items.active_asset_id');
    }

    /**
     * Inti transisi, WAJIB di dalam transaksi dan sebagai pernyataan pertama transaksi itu.
     *
     * @param  list<string>  $assetIds  id aset baris PO yang dibaca tanpa kunci di luar transaksi (terurut baku)
     *
     * @throws PurchaseOrderException
     */
    protected function transitionLocked(string $orderId, PurchaseOrderStatus $to, int $expectedRevision, User $by, ?string $note, ?string $workSessionId, array $assetIds): PurchaseOrder
    {
        if (DB::transactionLevel() < 1) {
            throw PurchaseOrderException::notInTransaction();
        }

        // Langkah 2: aset EKSKLUSIF terurut. Aset tenant lain / tidak ada = PO berubah di bawah pemanggil.
        $assets = [];

        foreach ($assetIds as $assetId) {
            $asset = Asset::query()->lockForUpdate()->find($assetId);

            if ($asset === null) {
                throw PurchaseOrderException::purchaseOrderChanged($orderId);
            }

            $assets[$assetId] = $asset;
        }

        // Langkah 3-4: PO EKSKLUSIF lewat kunci utama, revisi, peta.
        /** @var PurchaseOrder $order */
        $order = PurchaseOrder::query()->lockForUpdate()->findOrFail($orderId);

        if ($order->revision !== $expectedRevision) {
            throw PurchaseOrderException::staleRevision($orderId);
        }

        $from = $order->status;

        if (! $from->canTransitionTo($to)) {
            throw PurchaseOrderException::transitionNotAllowed($orderId, $from->value, $to->value);
        }

        // Langkah 5: baca ulang baris (snapshot sesudah kunci PO) dan bandingkan himpunannya.
        $items = PurchaseOrderItem::query()->where('purchase_order_id', $orderId)->orderBy('id')->get();
        $current = PurchaseOrderRules::sortedAssetIds($items->pluck('asset_id')->all());

        if ($current !== $assetIds) {
            throw PurchaseOrderException::purchaseOrderChanged($orderId);
        }

        $entering = ! $from->isActive() && $to->isActive();
        $leaving = $from->isActive() && ! $to->isActive();

        if ($entering) {
            $this->assertClaimable($order, $assets);

            // Langkah 6: baris status aset BERSAMA terurut (G-128); validasi bisnis status = 6.6.
            $statusIds = array_values(array_unique(array_map(fn (Asset $asset): string => $asset->master_status_id, $assets)));
            sort($statusIds, SORT_STRING);

            foreach ($statusIds as $statusId) {
                MasterStatus::query()->withTrashed()->whereKey($statusId)->sharedLock()->first();
            }
        }

        // Langkah 7: klaim, lalu penanda aset per baris, lalu status PO, lalu event.
        if ($entering || $leaving) {
            $claim = $entering;

            foreach ($items as $item) {
                try {
                    $this->writeItemClaim($item, $claim);
                } catch (UniqueConstraintViolationException $e) {
                    // Lapis terakhir (G-195): UNIQUE `active_asset_id` menolak klaim ganda yang lolos pemeriksaan di atas.
                    if (self::isActiveAssetUniqueViolation($e)) {
                        throw PurchaseOrderException::assetInActivePurchaseOrder($orderId, (string) $item->asset_id);
                    }

                    throw $e;
                }
            }

            foreach ($assets as $asset) {
                Asset::unlocking(['active_purchase_order_id'], function () use ($asset, $order, $claim): void {
                    $asset->active_purchase_order_id = $claim ? $order->id : null;
                    $asset->save();
                });
            }
        }

        PurchaseOrder::unlocking(['status', 'revision', 'updated_by'], function () use ($order, $to, $by): void {
            $order->status = $to;
            $order->revision = $order->revision + 1;
            $order->updated_by = $by->id;
            $order->save();
        });

        $event = new PurchaseOrderStatusEvent([
            'purchase_order_id' => $order->id,
            'from_status' => $from,
            'to_status' => $to,
            'note' => $note,
            'actor_user_id' => $by->id,
            'work_session_id' => $workSessionId,
        ]);
        $event->tenant_id = $order->tenant_id;
        $event->save();

        return $order;
    }
}
