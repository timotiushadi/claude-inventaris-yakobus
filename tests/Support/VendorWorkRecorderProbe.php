<?php

namespace Tests\Support;

use App\Models\VendorWorkItem;
use App\Support\VendorWork\VendorWorkRecorder;
use Throwable;

/**
 * Subkelas test untuk {@see VendorWorkRecorder} (checkpoint 6.8a): (1) melewati pencarian baris kerja sehingga INSERT langsung
 * menabrak UNIQUE `vwi_item_unique` (bukti lapis terakhir A5 dengan penulis SUNGGUHAN dan pesan ASLI database); (2) melempar
 * pengecualian buatan pada saat INSERT, sesudah semua kunci dan tulisan transisi, untuk membuktikan atomisitas (rollback seluruh
 * transaksi) dan bahwa pelanggaran UNIQUE selain `vwi_item_unique` tidak dipetakan menjadi `already_started`.
 */
class VendorWorkRecorderProbe extends VendorWorkRecorder
{
    /** Lewati pencarian baris kerja: UNIQUE menjadi satu-satunya penjaga Mulai ganda. */
    public bool $skipWorkItemLookup = false;

    /** Paksa id PO hasil bacaan awal (bukan PO sesi): hanya pemeriksaan kepemilikan sesi sesudah kunci yang dapat menolaknya. */
    public ?string $forceOrderId = null;

    /** Dilempar saat INSERT baris kerja (sesudah transisi PO dan first_work_at ditulis). */
    public ?Throwable $failInsertWith = null;

    protected function orderIdOfSession(string $sessionId): string
    {
        return $this->forceOrderId ?? parent::orderIdOfSession($sessionId);
    }

    protected function findWorkItemId(string $purchaseOrderItemId): ?string
    {
        return $this->skipWorkItemLookup ? null : parent::findWorkItemId($purchaseOrderItemId);
    }

    protected function persistNewItem(VendorWorkItem $item): void
    {
        if ($this->failInsertWith !== null) {
            throw $this->failInsertWith;
        }

        parent::persistNewItem($item);
    }
}
