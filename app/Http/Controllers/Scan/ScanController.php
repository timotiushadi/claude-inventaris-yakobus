<?php

namespace App\Http\Controllers\Scan;

use App\Contracts\Assets\AssetTransactionConditions;
use App\Enums\ScanCodeKind;
use App\Exceptions\AssetStatusException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Scan\ResolveScanRequest;
use App\Models\Asset;
use App\Support\Assets\AssetLoanPayload;
use App\Support\Assets\AssetStatusChanger;
use App\Support\Assets\AssetTransferPayload;
use App\Support\Assets\ChangeableStatuses;
use App\Support\Assets\StatusBadgePayload;
use App\Support\Scan\ScanCodeResolver;
use App\Support\Transfers\AssetGrantPayload;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SCR-D01 Pemindai QR Aset dan kartu ringkas hasil baca (checkpoint 4.6,
 * FR-06, UI Blueprint §4.2, §5). Satu titik masuk untuk kamera dan ketikan
 * manual: nomor aset membuka kartu aset, URL ruangan membuka `qr.rooms.show`,
 * kode lain ditolak dengan pesan.
 *
 * Wewenang: `asset.scan-qr` di tingkat rute; kartu butuh `asset.view` juga
 * (AssetPolicy::view). Scan tidak menulis apa pun dan tidak dicatat (BR-58:
 * audit tidak pernah dimulai otomatis dari scan). Aset tenant lain
 * menghasilkan 404 lewat binding rute dan pesan "tidak ditemukan" yang sama
 * dengan nomor yang memang tidak ada (ADR-0001).
 */
class ScanController extends Controller
{
    public function __construct(
        protected ScanCodeResolver $resolver,
        protected AssetTransferPayload $transferPayload,
        protected AssetLoanPayload $loanPayload,
        protected AssetGrantPayload $grantPayload,
        protected AssetStatusChanger $statusChanger,
        protected AssetTransactionConditions $conditions,
    ) {}

    public function index(): Response
    {
        return Inertia::render('scan/index', ['result' => null]);
    }

    public function resolve(ResolveScanRequest $request): RedirectResponse
    {
        $result = $this->resolver->resolve($request->validated('code'));

        // Tujuan selalu dibangun dari rute sendiri, bukan dari isi kode.
        if ($result->kind === ScanCodeKind::Asset && $result->asset !== null) {
            return to_route('scan.assets.show', $result->asset);
        }

        if ($result->kind === ScanCodeKind::Room && $result->room !== null) {
            return to_route('qr.rooms.show', $result->room);
        }

        return to_route('scan.index')->withErrors([
            'code' => __('ui.asset_scan.errors.'.($result->kind->errorKey() ?? ScanCodeKind::Unrecognized->value)),
        ]);
    }

    public function show(Request $request, Asset $asset): Response
    {
        Gate::authorize('view', $asset);

        $user = $request->user();
        $asset->load(['item.category', 'category', 'location.parent', 'status', 'photos']);

        $canChangeStatus = $user->can('changeStatus', $asset);
        // SATU sumber aturan (milik proses + PO aktif): AssetStatusChanger, sama dengan Detail Aset (6.5a).
        $blockingReason = $canChangeStatus ? $this->statusChanger->manualChangeBlockingReason($asset) : null;
        $blocked = $blockingReason !== null;
        $primary = $asset->photos->firstWhere('is_primary', true);
        $transfer = $this->transferPayload->for($user, $asset);
        $loan = $this->loanPayload->for($user, $asset);

        return Inertia::render('scan/index', [
            'result' => [
                'id' => $asset->id,
                'location_id' => $transfer['location_id'],
                'asset_number' => $asset->asset_number,
                'name' => $asset->item->name,
                'category' => "{$asset->category->name} › {$asset->item->category->name}",
                'room' => "{$asset->location->room_number} · {$asset->location->name}",
                'main_location' => $asset->location->parent?->name,
                'status' => StatusBadgePayload::for($asset->status),
                'is_on_loan' => $asset->is_on_loan,
                // Chip "Dalam PO Aktif" (6.5b, BR-170): lewat kontrak kondisi. Kartu scan tidak punya tombol Hibahkan,
                // jadi tidak ada alasan hibah di sini.
                'in_active_purchase_order' => $this->conditions->isInActivePurchaseOrder($asset),
                // Kondisi Dalam Proses Hibah dan Tertahan (5.6a): satu kueri, rumus tunggal.
                'conditions' => $this->grantPayload->conditions($this->grantPayload->openGrants([$asset->id])->get($asset->id)),
                'photo_url' => $primary === null ? null : Storage::disk('public')->url($primary->path),
                'can' => [
                    'view_detail' => $user->can('view', $asset),
                    'change_status' => $canChangeStatus,
                    'move' => $transfer['can_move'],
                    'lend' => $loan['can_lend'],
                    'return_loan' => $loan['can_return'],
                ],
                'changeable_statuses' => ! $blocked && $canChangeStatus ? ChangeableStatuses::for($asset) : [],
                'change_status_blocked_reason' => $blockingReason === null ? null : AssetStatusException::messageFor($blockingReason),
                'move_blocked_reason' => $transfer['move_blocked_reason'],
                'transfer_options' => $transfer['transfer_options'],
                'current_loan' => $loan['current_loan'],
                'lend_blocked_reason' => $loan['lend_blocked_reason'],
                'loan_options' => $loan['loan_options'],
            ],
        ]);
    }
}
