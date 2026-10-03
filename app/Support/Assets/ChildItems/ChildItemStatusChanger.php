<?php

namespace App\Support\Assets\ChildItems;

use App\Enums\AssetStatusChangeSource;
use App\Enums\ChildItemType;
use App\Exceptions\ChildItemException;
use App\Models\Asset;
use App\Models\AssetChildItem;
use App\Models\AssetChildItemHistory;
use App\Models\MasterStatus;
use App\Models\User;
use App\Support\Assets\AssetStatusChanger;
use App\Support\Assets\FiscalCalendar;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya penulis `asset_child_items.master_status_id` dan baris riwayat
 * status Item Anak Tipe B (BR-63, BR-64, BR-65, BR-68), checkpoint 4.5b. Pola
 * {@see AssetStatusChanger}: perubahan status di luar kelas ini ditolak penjaga
 * kolom di {@see AssetChildItem::booted()}.
 *
 * Dalam satu transaksi, urutan kunci tetap aset lalu item (sama dengan
 * {@see ChildItemEditor}): baris aset dikunci dan statusnya dibaca darinya
 * (milik proses menolak seluruh penulisan), lalu baris item dikunci. Status
 * terkini dibaca dari baris terkunci itu, bukan dari instans pemanggil yang bisa
 * basi, lalu dibandingkan dengan `$expectedFromId` yang dilihat pemanggil: beda
 * berarti ada pengubah lain lebih dulu (`stale_status`), jadi dua permintaan
 * serentak tidak menulis dua baris riwayat dari status asal yang sama.
 *
 * Status tujuan harus ada, aktif, belum dibuang, berbeda, dan bukan status milik
 * proses ({@see MasterStatus::isOwnedByProcess()}); komponen yang statusnya milik
 * proses juga tidak dapat dilepas manual. Status milik proses dipasang proses
 * resminya kelak lewat {@see self::change()} (J06, Fase 8).
 *
 * Tidak menyentuh tabel `assets` sama sekali: status induk, lokasi, nilai buku,
 * dan `updated_at` induk tidak berubah (BR-67, BR-68: nilai buku melekat di
 * induk, pelepasan komponen tidak mengubah angka pembukuan; tanpa BA).
 * `fiscal_year` riwayat adalah tahun saat dicatat menurut WIB (ADR-0007 D-02).
 */
class ChildItemStatusChanger
{
    /**
     * Ubah status komponen secara manual (SCR-C03, tab Komponen). Catatan wajib.
     *
     * @param  string  $expectedFromId  status komponen yang dilihat pemanggil
     *
     * @throws ChildItemException
     */
    public function changeManually(AssetChildItem $item, MasterStatus $target, User $by, string $note, string $expectedFromId): AssetChildItemHistory
    {
        $note = trim($note);

        if ($note === '') {
            throw ChildItemException::noteRequired();
        }

        return $this->change($item, $target, $by, AssetStatusChangeSource::Manual, null, $note, $expectedFromId, guardProcessStatuses: true);
    }

    /**
     * @throws ChildItemException
     */
    protected function change(
        AssetChildItem $item,
        MasterStatus $target,
        User $by,
        AssetStatusChangeSource $source,
        ?string $sourceId,
        ?string $note,
        string $expectedFromId,
        bool $guardProcessStatuses,
    ): AssetChildItemHistory {
        $history = DB::transaction(function () use ($item, $target, $by, $source, $sourceId, $note, $expectedFromId, $guardProcessStatuses): AssetChildItemHistory {
            // Hanya dikunci dan dibaca: tabel aset tidak pernah ditulis dari sini.
            /** @var Asset $asset */
            $asset = Asset::query()->lockForUpdate()->findOrFail($item->asset_id);
            $assetStatus = MasterStatus::withTrashed()->findOrFail($asset->master_status_id);

            if ($assetStatus->isOwnedByProcess()) {
                throw ChildItemException::assetLocked($assetStatus->name);
            }

            /** @var AssetChildItem $locked */
            $locked = AssetChildItem::query()->lockForUpdate()->findOrFail($item->getKey());

            if ($locked->type !== ChildItemType::B) {
                throw ChildItemException::typeUnsupported($locked->type->value, 'status_id');
            }

            $current = $locked->master_status_id === null ? null : MasterStatus::withTrashed()->find($locked->master_status_id);

            if ($current === null || $current->id !== $expectedFromId) {
                throw ChildItemException::staleStatus($expectedFromId, $current?->id);
            }

            if ($guardProcessStatuses && $current->isOwnedByProcess()) {
                throw ChildItemException::componentLocked($current->name);
            }

            $next = MasterStatus::query()->find($target->id);

            if ($next === null || ! $next->is_active) {
                throw ChildItemException::targetUnavailable($target->name);
            }

            if ($next->is($current)) {
                throw ChildItemException::sameStatus($current->name);
            }

            if ($guardProcessStatuses && $next->isOwnedByProcess()) {
                throw ChildItemException::targetOwnedByProcess($next->name);
            }

            $history = new AssetChildItemHistory([
                'asset_child_item_id' => $locked->id,
                'asset_id' => $locked->asset_id,
                'type' => ChildItemType::B,
                'from_status_id' => $current->id,
                'to_status_id' => $next->id,
                'source_type' => $source,
                'source_id' => $sourceId,
                'note' => $note,
                'fiscal_year' => FiscalCalendar::now()->year,
                'created_by' => $by->id,
            ]);
            // Tenant riwayat selalu tenant itemnya (ADR-0001), bukan tebakan konteks.
            $history->tenant_id = $locked->tenant_id;
            $history->save();

            AssetChildItem::unlocking(['master_status_id'], function () use ($locked, $next, $by): void {
                $locked->master_status_id = $next->id;
                $locked->updated_by = $by->id;
                $locked->save();
            });

            return $history;
        });

        $item->refresh();
        $item->unsetRelation('status');

        return $history;
    }
}
