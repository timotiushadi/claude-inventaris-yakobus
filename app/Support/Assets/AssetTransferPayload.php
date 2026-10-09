<?php

namespace App\Support\Assets;

use App\Exceptions\AssetTransferException;
use App\Models\Asset;
use App\Models\User;

/**
 * Empat field aksi Pindahkan yang dikirim Detail Aset dan kartu scan
 * (checkpoint 5.1b), satu bentuk untuk keduanya. Larangan dibaca lewat
 * {@see AssetMover::blockingReason()} tanpa kunci: hanya petunjuk, penolakan
 * sebenarnya tetap dari pemindahan itu sendiri (S-01).
 */
class AssetTransferPayload
{
    public function __construct(
        protected AssetMover $mover,
        protected AssetTransferOptions $options,
    ) {}

    /**
     * @return array{location_id: string, can_move: bool, move_blocked_reason: string|null, transfer_options: array<string, mixed>|null}
     */
    public function for(User $user, Asset $asset): array
    {
        $canMove = $user->can('move', $asset);
        $reason = $canMove ? $this->mover->blockingReason($asset) : null;

        return [
            'location_id' => $asset->location_id,
            'can_move' => $canMove,
            'move_blocked_reason' => $reason === null ? null : AssetTransferException::messageFor($reason),
            'transfer_options' => $canMove && $reason === null ? $this->options->for($asset) : null,
        ];
    }
}
