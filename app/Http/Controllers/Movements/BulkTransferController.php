<?php

namespace App\Http\Controllers\Movements;

use App\Exceptions\AssetTransferException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Movements\StoreBulkTransferRequest;
use App\Models\Asset;
use App\Models\AssetTransfer;
use App\Support\Assets\AssetMover;
use App\Support\Assets\AssetTransferOptions;
use App\Support\Authorization\AbilityResolver;
use App\Support\Concurrency\ConcurrencyFailure;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SCR-F03 Pemindahan Massal (`bulk_transfer`), checkpoint 5.3 (BR-136, G-79 sepola BR-157). Wewenang `asset.move`
 * di rute (setara `AssetPolicy::move` per aset). Seluruh penulisan lewat {@see AssetMover::moveMany()}.
 *
 * `create` menerima `?ids[]=` (maksimum {@see AssetMover::MAX_BULK_ASSETS}) dari Daftar Aset atau scan
 * berantai. `blocked_reason` per baris hanya petunjuk tanpa kunci (S-01); server tetap menilai ulang
 * setiap aset yang dikirim. Aset tenant lain dan aset yang tidak ada diperlakukan sama (`unavailable_ids`).
 *
 * Hasil ditampilkan lewat `Inertia::flash('bulk_transfer_result')` (±20 KB untuk 100 aset; aman dengan
 * `SESSION_DRIVER=database`, tetapi TIDAK dengan driver cookie yang dibatasi 4 KB).
 */
class BulkTransferController extends Controller
{
    public function __construct(
        protected AssetMover $mover,
        protected AssetTransferOptions $options,
        protected AbilityResolver $abilities,
    ) {}

    public function create(Request $request): Response
    {
        $truncated = false;
        $ids = $this->ids($request->query('ids'), $truncated);
        $user = $request->user();

        /** @var Collection<string, Asset> $assets */
        $assets = $ids === [] ? new Collection : Asset::query()
            ->whereKey($ids)
            ->with([
                'status:id,mengunci_transaksi',
                'item:id,name',
                'location:id,room_number,name',
                'photos' => fn ($query) => $query->where('is_primary', true),
            ])
            ->get()
            ->keyBy('id');

        $rows = [];
        $unavailable = [];

        foreach ($ids as $id) {
            $asset = $assets->get($id);

            if ($asset === null) {
                $unavailable[] = $id;

                continue;
            }

            $blocking = $this->mover->blockingReason($asset);
            $primary = $asset->photos->first();

            $rows[] = [
                'id' => $asset->id,
                'asset_number' => $asset->asset_number,
                'name' => $asset->item->name,
                'photo_url' => $primary === null ? null : Storage::disk('public')->url($primary->path),
                'location_id' => $asset->location_id,
                'location_label' => $this->roomLabel($asset),
                'blocked_reason' => $blocking === null ? null : AssetTransferException::messageFor($blocking),
            ];
        }

        $rooms = $this->options->rooms(null);

        return Inertia::render('movements/bulk', [
            'rows' => $rows,
            'unavailable_ids' => $unavailable,
            'truncated' => $truncated,
            'options' => ['rooms' => $rooms, 'reasons' => $this->options->reasons()],
            // Tujuan terisi dari tombol "Pindahkan ke Sini" di SCR-D02 (5.7): hanya bila `?to=` ada di pilihan tujuan
            // yang sama dengan `options.rooms`; selain itu null, tanpa galat dan tanpa memantulkan nilainya.
            'preset_destination' => $this->presetDestination($request->query('to'), $rooms),
            'max_assets' => AssetMover::MAX_BULK_ASSETS,
            'can' => [
                'scan' => $this->abilities->has($user, 'asset.scan-qr'),
                'view_history' => $this->abilities->has($user, 'movement.view'),
            ],
        ]);
    }

    public function store(StoreBulkTransferRequest $request): RedirectResponse
    {
        /** @var list<array{asset_id: string, to_location_id: string, master_transfer_reason_id: string, expected_location_id: string}> $items */
        $items = array_values($request->validated('items'));

        try {
            $result = $this->mover->moveMany($items, $request->user(), $request->boolean('audit_period_confirmed'));
        } catch (DeadlockException|QueryException $e) {
            // Kegagalan proses (deadlock, batas tunggu kunci): seluruh batch sudah dibatalkan, tak ada yang berubah.
            if (! ConcurrencyFailure::detects($e)) {
                throw $e;
            }

            Log::warning('Pemindahan massal dibatalkan seluruhnya karena kegagalan proses basis data.', [
                'items' => count($items),
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);
            Inertia::flash('toast', ['type' => 'error', 'message' => __('ui.movement_bulk.flash.failed_retry')]);

            return back(303, fallback: route('movements.bulk.create'));
        }

        $movedCount = count($result->moved);
        $rejectedCount = count($result->rejected);

        Log::info('Pemindahan massal selesai.', [
            'batch_id' => $result->batchId,
            'moved' => $movedCount,
            'rejected' => $rejectedCount,
        ]);

        $ids = [...array_map(fn (AssetTransfer $transfer): string => $transfer->asset_id, $result->moved), ...array_keys($result->rejected)];

        /** @var Collection<string, Asset> $assets */
        $assets = Asset::query()
            ->whereKey($ids)
            ->with(['item:id,name', 'location:id,room_number,name'])
            ->get()
            ->keyBy('id');

        Inertia::flash('bulk_transfer_result', [
            'batch_id' => $result->batchId,
            'moved' => array_map(function (AssetTransfer $transfer) use ($assets): array {
                /** @var Asset $asset */
                $asset = $assets->get($transfer->asset_id);

                return [
                    'asset_id' => $asset->id,
                    'asset_number' => $asset->asset_number,
                    'name' => $asset->item->name,
                    'to_room' => $this->roomLabel($asset),
                ];
            }, $result->moved),
            'rejected' => array_map(function (string $assetId, string $reason) use ($assets): array {
                $asset = $assets->get($assetId);

                return [
                    'asset_id' => $assetId,
                    'asset_number' => $asset?->asset_number,
                    'name' => $asset?->item->name,
                    'reason' => $reason,
                    'message' => AssetTransferException::messageFor($reason),
                ];
            }, array_keys($result->rejected), $result->rejected),
        ]);

        Inertia::flash('toast', match (true) {
            $movedCount === 0 => ['type' => 'info', 'message' => __('ui.movement_bulk.flash.none_moved')],
            $rejectedCount === 0 => ['type' => 'success', 'message' => __('ui.movement_bulk.flash.all_moved', ['count' => $movedCount])],
            default => ['type' => 'info', 'message' => __('ui.movement_bulk.flash.partial', ['moved' => $movedCount, 'rejected' => $rejectedCount])],
        });

        return back(303, fallback: route('movements.bulk.create'));
    }

    /**
     * Id dari query string: buang yang bukan UUID (diabaikan diam-diam, tidak dipantulkan ke layar
     * dan tidak dihitung ke `unavailable_ids`), ulangan, dan kelebihan batas. Kelebihan tidak
     * digagalkan; `$truncated` memberi tahu layar bahwa sebagian id UUID yang sah tidak dimuat.
     * Elemen mentah dipotong dulu (bukan hanya hasil saringan) agar query string raksasa murah.
     *
     * @return list<string>
     */
    protected function ids(mixed $raw, bool &$truncated): array
    {
        $candidates = is_array($raw) ? array_slice($raw, 0, 1000) : [];

        $ids = array_values(array_unique(array_map(
            strtolower(...),
            array_filter($candidates, fn (mixed $id): bool => is_string($id) && Str::isUuid($id)),
        )));

        $truncated = count($ids) > AssetMover::MAX_BULK_ASSETS;

        return array_slice($ids, 0, AssetMover::MAX_BULK_ASSETS);
    }

    /**
     * @param  array<int, array{id: string, label: string, main_location: string|null}>  $rooms
     * @return array{id: string, label: string}|null
     */
    protected function presetDestination(mixed $raw, array $rooms): ?array
    {
        if (! is_string($raw) || ! Str::isUuid($raw)) {
            return null;
        }

        foreach ($rooms as $room) {
            if ($room['id'] === strtolower($raw)) {
                return ['id' => $room['id'], 'label' => $room['label']];
            }
        }

        return null;
    }

    protected function roomLabel(Asset $asset): string
    {
        return "{$asset->location->room_number} · {$asset->location->name}";
    }
}
