<?php

namespace Tests\Support;

use App\Models\VendorStatusProposal;
use App\Models\VendorWorkItem;
use App\Support\VendorWork\VendorWorkRecorder;
use Carbon\CarbonInterface;
use Closure;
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

    /** 6.9a: lewati pencarian usulan menunggu, sehingga UNIQUE `vsp_pending_asset_unique` menjadi satu-satunya penjaga usul ganda. */
    public bool $skipPendingLookup = false;

    /** 6.9a: dilempar saat INSERT usulan, sesudah semua kunci (atomisitas dan UNIQUE selain `vsp_pending_asset_unique`). */
    public ?Throwable $failProposalInsertWith = null;

    /** 6.9b-2: dipanggil saat INSERT usulan untuk MEMBUAT pengecualian di titik lempar (jejaknya lewat bingkai penulis, bukan bingkai test). */
    public ?Closure $failProposalInsertUsing = null;

    /** 6.9b-2: isian yang diterima `propose()` terakhir (bukti HTTP hanya meneruskan `status_id` dan `note`). */
    public ?array $lastProposeData = null;

    public function propose(string $sessionId, #[\SensitiveParameter] string $presentedHash, string $assetNumber, array $data, CarbonInterface $now): VendorStatusProposal
    {
        $this->lastProposeData = $data;

        return parent::propose($sessionId, $presentedHash, $assetNumber, $data, $now);
    }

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

    protected function hasPendingProposal(string $assetId): bool
    {
        return $this->skipPendingLookup ? false : parent::hasPendingProposal($assetId);
    }

    protected function persistNewProposal(VendorStatusProposal $proposal): void
    {
        if ($this->failProposalInsertUsing !== null) {
            throw ($this->failProposalInsertUsing)();
        }

        if ($this->failProposalInsertWith !== null) {
            throw $this->failProposalInsertWith;
        }

        parent::persistNewProposal($proposal);
    }
}
