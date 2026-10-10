<?php

namespace App\Support\Assets;

use App\Models\AssetTransfer;

/**
 * Hasil Pemindahan Massal ({@see AssetMover::moveMany()}, SCR-F03, checkpoint 5.3):
 * aset yang berpindah (berurutan menurut id aset, sama dengan urutan tulis riwayat)
 * dan aset yang ditolak beserta kunci alasannya (`AssetTransferException::REASON_*`).
 */
final readonly class BulkTransferResult
{
    /**
     * @param  string|null  $batchId  `transfer_batch_id` baris riwayat; null bila tak satu pun berpindah
     * @param  list<AssetTransfer>  $moved
     * @param  array<string, string>  $rejected  id aset (huruf kecil) => kunci alasan
     */
    public function __construct(
        public ?string $batchId,
        public array $moved,
        public array $rejected,
    ) {}
}
