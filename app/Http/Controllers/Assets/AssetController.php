<?php

namespace App\Http\Controllers\Assets;

use App\Contracts\Assets\AssetTransactionConditions;
use App\Enums\ChildItemType;
use App\Exceptions\AssetStatusException;
use App\Exceptions\InterTenantGrantException;
use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetChildItem;
use App\Models\AssetChildItemHistory;
use App\Models\AssetDraft;
use App\Models\AssetStatusHistory;
use App\Models\AssetTransfer;
use App\Models\MasterStatus;
use App\Models\MasterUnit;
use App\Models\User;
use App\Support\Assets\AssetListQuery;
use App\Support\Assets\AssetListRowPayload;
use App\Support\Assets\AssetLoanPayload;
use App\Support\Assets\AssetStatusChanger;
use App\Support\Assets\AssetTransferPayload;
use App\Support\Assets\ChangeableStatuses;
use App\Support\Assets\ChildItems\DueStatus;
use App\Support\Assets\PieceCounter;
use App\Support\Assets\StatusBadgePayload;
use App\Support\Authorization\AbilityResolver;
use App\Support\Maintenance\MaintenanceRecordPayload;
use App\Support\Maintenance\MaintenanceSchedulePayload;
use App\Support\Maintenance\VendorMaintenancePayload;
use App\Support\PurchaseOrders\AssetPurchaseOrderPayload;
use App\Support\Transfers\AssetGrantPayload;
use App\Support\Transfers\InterTenantGrantor;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SCR-C01 Daftar Aset (`asset_list`) dan SCR-C03 Detail Aset
 * (`asset_detail`) beserta linimasa SCR-C14 Riwayat Status, checkpoint 4.4a.
 *
 * Wewenang: `asset.view`, dipegang ketujuh role (UI Blueprint §7: Admin,
 * Inventaris, Sie Sarpras dengan tombol; empat lainnya baca saja). Rute
 * ini sengaja di luar grup `asset.manage`. Aset tenant lain tidak ditemukan
 * (404) karena binding rute lewat `TenantScope` (ADR-0001).
 *
 * Tab Detail mengikuti kapabilitas lihat modul pemiliknya (PRD-10): Pemindahan
 * `movement.view`, Pemeliharaan dan Jadwal `maintenance.view`, Penyusutan
 * `depreciation.view`. Server mengirim penanda `can.*` dan daftar tab yang
 * boleh dilihat; tombol Pindahkan (`can.move`, 5.1b) dikirim bersama alasan terhalang
 * dan pilihan tujuannya; tombol Pinjamkan/Kembalikan (`can.lend`, `can.return_loan`, 5.4b)
 * ikut dikirim dengan peminjaman terbuka dan riwayat peminjaman; tombol tindakan fase lain
 * (Ganti, Hapus, Ekspor) belum dikirim sama sekali. Tombol Edit (`can.edit`, 4.4b)
 * dikirim bila `AssetPolicy::update` mengizinkan dan rute `assets.edit` ada.
 * Ini layar baca: nilai buku tidak pernah dapat diubah dari sini (BR-19).
 */
class AssetController extends Controller
{
    /** Batas riwayat penuntasan yang dikirim ke Detail Aset. */
    protected const SETTLEMENT_LIMIT = 50;

    /** Batas riwayat status komponen (Tipe B) yang dikirim ke Detail Aset. */
    protected const COMPONENT_HISTORY_LIMIT = 50;

    public function __construct(
        protected AssetListQuery $listQuery,
        protected AbilityResolver $abilities,
        protected DueStatus $dueStatus,
        protected PieceCounter $pieceCounter,
        protected AssetTransferPayload $transferPayload,
        protected AssetLoanPayload $loanPayload,
        protected AssetListRowPayload $rowPayload,
        protected AssetGrantPayload $grantPayload,
        protected MaintenanceSchedulePayload $maintenancePayload,
        protected MaintenanceRecordPayload $maintenanceRecordPayload,
        protected VendorMaintenancePayload $vendorMaintenancePayload,
        protected AssetStatusChanger $statusChanger,
        protected AssetTransactionConditions $conditions,
        protected AssetPurchaseOrderPayload $purchaseOrderPayload,
        protected InterTenantGrantor $grantor,
    ) {}

    public function index(Request $request): Response
    {
        // Query string bukan formulir: nilai yang tak valid diabaikan (dianggap tidak
        // ada) alih-alih mengalihkan balik dengan galat yang tak punya tempat tampil.
        $filters = Validator::make($request->query(), AssetListQuery::rules())->valid();
        $user = $request->user();

        return Inertia::render('assets/index', [
            // Seluruh kerja baris (kueri, payload, kondisi hibah) DI DALAM closure supaya kerangka
            // tampil lebih dulu (ST-P1, G-191). Tanpa pengalihan "halaman di luar jangkauan" dan
            // tanpa total() di layar ini: perilakunya memang tak pernah mengalihkan.
            'assets' => Inertia::defer(function () use ($filters): array {
                $assets = $this->listQuery->paginate($filters);

                return [
                    // Bentuk baris + kondisi hibah (SATU kueri per halaman, pola G-146): kelas bersama dengan SCR-D02/E03.
                    'data' => $this->rowPayload->forAssets($assets->getCollection()),
                    'current_page' => $assets->currentPage(),
                    'last_page' => $assets->lastPage(),
                    'per_page' => $assets->perPage(),
                    'total' => $assets->total(),
                    'from' => $assets->firstItem(),
                    'to' => $assets->lastItem(),
                    'prev_url' => $assets->previousPageUrl(),
                    'next_url' => $assets->nextPageUrl(),
                ];
            }, rescue: true),
            'filters' => array_filter($filters, fn (mixed $value): bool => filled($value)),
            // Berkuery: dibungkus fn supaya permintaan parsial (hanya `assets`) tidak menjalankannya lagi.
            'options' => fn (): array => $this->listQuery->options(),
            'has_any_asset' => fn (): bool => Asset::query()->exists(),
            'draft_count' => fn (): ?int => $this->abilities->has($user, 'asset.bulk-draft') ? AssetDraft::query()->count() : null,
            'can' => [
                'create' => $this->abilities->has($user, 'asset.manage'),
                'print_sticker' => $this->abilities->has($user, 'asset.manage'),
                // Tombol Pindahkan Massal (SCR-C01 move_bulk, 5.3): pemegang `asset.move`, tidak dirender bagi yang lain (S-01).
                'move_bulk' => $this->abilities->has($user, 'asset.move'),
            ],
        ]);
    }

    public function show(Request $request, Asset $asset): Response
    {
        $user = $request->user();
        $asset->load([
            'item', 'category', 'location.parent', 'division', 'status', 'photos',
            'customFieldValues.field', 'statusHistories.fromStatus', 'statusHistories.toStatus', 'statusHistories.changer',
        ]);

        $canChangeStatus = $user->can('changeStatus', $asset);
        // SATU sumber aturan (milik proses + PO aktif): AssetStatusChanger, sama dengan yang dipakai changeManually (6.5a).
        $blockingReason = $canChangeStatus ? $this->statusChanger->manualChangeBlockingReason($asset) : null;
        $blocked = $blockingReason !== null;
        $canManageChildItems = $user->can('manageChildItems', $asset);
        $childItemsLocked = $canManageChildItems && $asset->status->isOwnedByProcess();
        $componentsB = $this->componentsB($asset);
        $viewMovement = $this->abilities->has($user, 'movement.view');
        $transfer = $this->transferPayload->for($user, $asset);
        $loan = $this->loanPayload->for($user, $asset);
        $grant = $this->grantPayload->forAsset($asset);
        $viewMaintenance = $this->abilities->has($user, 'maintenance.view');
        $maintenance = $this->maintenancePayload->for($user, $asset);
        $maintenanceRecord = $this->maintenanceRecordPayload->for($user, $asset);
        $viewDepreciation = $this->abilities->has($user, 'depreciation.view');
        $canGrant = $user->can('grant', $asset);
        // Hibahkan nonaktif beralasan untuk SEMUA alasan penulis hibah (6.5b, Q6); SATU sumber aturan: InterTenantGrantor.
        $grantBlockingReason = $canGrant ? $this->grantor->blockingReason($asset) : null;

        return Inertia::render('assets/show', [
            'asset' => $this->detail($asset),
            'status_history' => $asset->statusHistories->map(fn (AssetStatusHistory $history): array => [
                'id' => $history->id,
                'created_at' => $history->created_at->toIso8601String(),
                'from_status' => $history->fromStatus->name,
                'to_status' => $history->toStatus->name,
                'source' => $history->source_type->value,
                'changed_by' => $history->changer->name,
                'note' => $history->note,
            ])->values()->all(),
            'tabs' => array_values(array_filter([
                'summary',
                'child_a',
                'child_b',
                $viewMaintenance ? 'schedule' : null,
                'status_history',
                $viewMovement ? 'movement_history' : null,
                // Riwayat Pemeliharaan: gerbang asset.view (K9, keputusan pemilik), bukan maintenance.view (6.3b).
                'maintenance_history',
                $viewDepreciation ? 'depreciation_history' : null,
                'files',
            ])),
            // Dua prop di bawah dipakai dialog Ubah Status (SCR-C16):
            // tombol nonaktif beralasan bila aset dipegang proses resminya (S-01, ST-P4).
            'changeable_statuses' => ! $blocked && $canChangeStatus ? ChangeableStatuses::for($asset) : [],
            'change_status_blocked_reason' => $blockingReason === null ? null : AssetStatusException::messageFor($blockingReason),
            // Item Anak Tipe A (4.5a): daftar dengan tenggat aktif dan riwayat penuntasan.
            // Penanda wewenang ada di `can.manage_child_items`. Aset berstatus milik proses hanya dibaca; alasannya dikirim bagi yang berwenang.
            'child_items_a' => $this->childItemsA($asset),
            'child_item_settlements' => $this->childItemSettlements($asset),
            'child_items_locked_reason' => $childItemsLocked
                ? __('validation.custom.child_item.asset_locked')
                : null,
            // Item Anak Tipe B (4.5b): komponen fisik, riwayat statusnya, hitungan per biji
            // aset ini, dan pilihan formulir (hanya bagi yang berwenang dan aset tidak terkunci).
            'child_items_b' => $componentsB->map(fn (AssetChildItem $item): array => [
                'id' => $item->id,
                'name' => $item->name,
                'quantity' => $item->quantity,
                'unit' => $item->unit === null ? null : ['id' => $item->unit->id, 'name' => $item->unit->name],
                'status' => $item->status === null ? null : ['id' => $item->status->id, ...$this->statusPayload($item->status)],
                'is_status_owned_by_process' => $item->status?->isOwnedByProcess() ?? false,
            ])->values()->all(),
            'child_item_status_history' => $this->componentStatusHistory($asset),
            'piece_count' => [
                'unit_type' => $asset->unit_type,
                'counted_parent' => $asset->status->dihitung_aset_aktif,
                'pieces' => $this->pieceCounter->forAsset($asset, $componentsB),
            ],
            // Pemindahan (5.1b): aksi Pindahkan (SCR-F02, dialog) dan tab Riwayat Pemindahan, semua baris (G-115, G-116).
            // Riwayat hanya bagi pemegang `movement.view`; `asset.view` saja tidak cukup.
            'move_blocked_reason' => $transfer['move_blocked_reason'],
            'transfer_options' => $transfer['transfer_options'],
            'transfers' => $viewMovement ? $this->transfers($asset) : [],
            // Peminjaman (5.4b): peminjaman terbuka (bagi `movement.view` atau `asset.loan.record`),
            // alasan terhalang dan pilihan Peminjam bagi yang berwenang, serta Riwayat Peminjaman
            // (bagian di tab Riwayat Pemindahan, hanya bagi `movement.view`).
            'current_loan' => $loan['current_loan'],
            'lend_blocked_reason' => $loan['lend_blocked_reason'],
            'loan_options' => $loan['loan_options'],
            'loans' => $viewMovement ? $this->loanPayload->history($asset) : [],
            // Hibah Antar Tenant (5.6a): kondisi dan blok hibah aktif; tautan F12 hanya bagi pemegang kapabilitas Policy.
            'conditions' => $this->grantPayload->conditions($grant),
            'grant' => $this->grantPayload->detail($user, $grant),
            // Jadwal Pemeliharaan (6.2a): daftar putih; semuanya null bagi yang tanpa `maintenance.view`.
            'maintenance_schedule' => $maintenance['maintenance_schedule'],
            'maintenance_schedule_hint' => $maintenance['maintenance_schedule_hint'],
            'maintenance_schedule_locked_reason' => $maintenance['maintenance_schedule_locked_reason'],
            // Pemeliharaan Internal (6.3a): riwayat bagi pemegang `asset.view`; biaya dan pencatat ikut untuk
            // semua pemegang `asset.view` (G-211, keputusan pemilik a = B, 6.3b), serta data dialog Catat bagi yang berwenang.
            'maintenance_records' => $maintenanceRecord['maintenance_records'],
            // Riwayat gabungan (6.11d, Q-G5 = A): catatan internal + pekerjaan vendor selesai, SATU urutan dari server (tanggal menurun).
            // Sumber vendor: `vendor_work_items` (baca-saja); null bagi yang tanpa `asset.view`.
            'maintenance_history' => $this->maintenanceHistory($user, $asset, $maintenanceRecord['maintenance_records']),
            'maintenance_record_locked_reason' => $maintenanceRecord['locked_reason'],
            'maintenance_record_options' => $maintenanceRecord['options'],
            'maintenance_record_schedule' => $maintenanceRecord['schedule'],
            'child_item_b_options' => $canManageChildItems && ! $childItemsLocked ? $this->componentOptions() : null,
            // Dalam PO Aktif (6.5b): nomor PO + tautan hanya bagi `maintenance.view`; chip ada di `asset.in_active_purchase_order`.
            'active_purchase_order' => $this->purchaseOrderPayload->for($user, $asset),
            'grant_blocked_reason' => $grantBlockingReason === null ? null : InterTenantGrantException::messageFor($grantBlockingReason),
            'can' => [
                'change_status' => $canChangeStatus,
                'manage_child_items' => $canManageChildItems,
                'print_sticker' => $this->abilities->has($user, 'asset.manage'),
                // Tombol Edit (SCR-C11, 4.4b): cukup wewenang Policy; rutenya sudah ada.
                'edit' => $user->can('update', $asset),
                'move' => $transfer['can_move'],
                'lend' => $loan['can_lend'],
                'return_loan' => $loan['can_return'],
                'grant' => $canGrant,
                'manage_maintenance_schedule' => $maintenance['can_manage'],
                'record_maintenance' => $maintenanceRecord['can_record'],
            ],
        ]);
    }

    /**
     * Riwayat pemindahan aset ini, SEMUA baris terbaru di atas (hanya-tambah, BR-20).
     * Ruangan asal/tujuan dan Alasan yang kelak dibuang tetap tampil (relasi
     * `withTrashed`, G-73). Penanda periode audit ikut dikirim tetapi
     * baru dirender di Fase 7; penanda koreksi (`is_cancellation`, `cancels`, `cancelled_at`)
     * dirender sejak 5.2.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function transfers(Asset $asset): array
    {
        return $asset->transfers()
            ->with(['fromLocation:id,room_number,name', 'toLocation:id,room_number,name', 'reason:id,name', 'creator:id,name', 'cancellation:id,cancels_transfer_id,created_at', 'cancelledTransfer:id,created_at'])
            ->get()
            ->map(fn (AssetTransfer $transfer): array => [
                'id' => $transfer->id,
                'created_at' => $transfer->created_at->toIso8601String(),
                'kind' => $transfer->kind->value,
                'from_room' => "{$transfer->fromLocation->room_number} · {$transfer->fromLocation->name}",
                'to_room' => "{$transfer->toLocation->room_number} · {$transfer->toLocation->name}",
                'reason' => $transfer->reason->name,
                'actor' => $transfer->creator->name,
                'during_audit_period' => $transfer->during_audit_period,
                'is_cancellation' => $transfer->is_cancellation,
                // Penanda koreksi saja: tombol Koreksi hanya di SCR-F01, tidak pernah di linimasa tab ini.
                'cancels' => $transfer->cancelledTransfer === null ? null : [
                    'id' => $transfer->cancelledTransfer->id,
                    'occurred_at' => $transfer->cancelledTransfer->created_at->toIso8601String(),
                ],
                'cancelled_at' => $transfer->cancellation?->created_at->toIso8601String(),
            ])->values()->all();
    }

    /**
     * Item Anak Tipe A aset ini (FR-07) beserta tenggat aktifnya. Tenggat aktif
     * dan keadaannya (WIB) dihitung {@see DueStatus}, satu definisi untuk model
     * dan layar; item nonaktif tidak punya keadaan tenggat (tidak lagi dipantau).
     * `can_edit_due_date` benar selama belum ada penuntasan (BR-35).
     *
     * @return array<int, array<string, mixed>>
     */
    protected function childItemsA(Asset $asset): array
    {
        $lastCosts = $this->lastSettlementCosts($asset);

        return $asset->childItems()->where('type', ChildItemType::A)->get()
            ->map(function (AssetChildItem $item) use ($lastCosts): array {
                $active = $this->dueStatus->activeDueDate($item->due_date, $item->paid_date, $item->next_due_date);
                $evaluation = $this->dueStatus->evaluate($item->is_active ? $active : null);

                return [
                    'id' => $item->id,
                    'name' => $item->name,
                    'is_active' => $item->is_active,
                    'interval_type' => $item->interval_type?->value,
                    'interval_value' => $item->interval_value,
                    'interval_basis' => $item->interval_basis?->value,
                    'due_date' => $item->due_date?->toDateString(),
                    'paid_date' => $item->paid_date?->toDateString(),
                    'next_due_date' => $item->next_due_date?->toDateString(),
                    'active_due_date' => $active?->toDateString(),
                    'due_state' => $evaluation->state->value,
                    'due_days' => $evaluation->days,
                    'can_edit_due_date' => $item->paid_date === null,
                    'is_finished' => $item->paid_date !== null && $item->next_due_date === null,
                    'last_cost' => $lastCosts[$item->id] ?? null,
                ];
            })->values()->all();
    }

    /**
     * Komponen Tipe B aset ini (FR-07) beserta satuan dan statusnya, dimuat
     * sekaligus (tanpa N+1) dan dipakai ulang oleh {@see PieceCounter}.
     *
     * @return Collection<int, AssetChildItem>
     */
    protected function componentsB(Asset $asset): Collection
    {
        return $asset->childItems()->where('type', ChildItemType::B)->with(['unit', 'status'])->get();
    }

    /**
     * Riwayat status komponen aset ini, 50 terbaru (terbaru di atas). Nama
     * komponen, status, dan pelaku dimuat sekaligus (tanpa N+1).
     *
     * @return array<int, array<string, mixed>>
     */
    protected function componentStatusHistory(Asset $asset): array
    {
        return $asset->childItemHistories()->where('type', ChildItemType::B)
            ->with(['item:id,name', 'fromStatus', 'toStatus', 'author:id,name'])->limit(self::COMPONENT_HISTORY_LIMIT)->get()
            ->map(fn (AssetChildItemHistory $history): array => [
                'id' => $history->id,
                'child_item_id' => $history->asset_child_item_id,
                'name' => $history->item->name,
                'from_status' => $history->fromStatus?->name,
                'to_status' => $history->toStatus?->name,
                'note' => $history->note,
                'source' => $history->source_type?->value,
                'created_by' => $history->author->name,
                'created_at' => $history->created_at->toIso8601String(),
            ])->values()->all();
    }

    /**
     * Riwayat Pemeliharaan gabungan (6.11d): catatan internal 6.3a + baris vendor selesai, urutan tanggal menurun dari
     * {@see VendorMaintenancePayload::merge()}. Null bila bukan pemegang `asset.view`.
     *
     * @param  array<int, array<string, mixed>>|null  $internal
     * @return array<int, array<string, mixed>>|null
     */
    protected function maintenanceHistory(User $user, Asset $asset, ?array $internal): ?array
    {
        $vendor = $this->vendorMaintenancePayload->rows($user, $asset);

        if ($vendor === null || $internal === null) {
            return null;
        }

        return $this->vendorMaintenancePayload->merge($internal, $vendor);
    }

    /**
     * Pilihan formulir komponen: satuan aktif dan status yang boleh dipilih
     * manual (aktif, bukan milik proses). `default_status_id` adalah status awal
     * bawaan ("Baik", BR-109) bila masih dapat dipilih.
     *
     * @return array{units: array<int, array{id: string, name: string}>, statuses: array<int, array<string, mixed>>, default_status_id: string|null}
     */
    protected function componentOptions(): array
    {
        $statuses = MasterStatus::query()->active()->orderBy('name')->get()
            ->reject(fn (MasterStatus $status): bool => $status->isOwnedByProcess())->values();

        return [
            'units' => MasterUnit::query()->active()->orderBy('name')->get()
                ->map(fn (MasterUnit $unit): array => ['id' => $unit->id, 'name' => $unit->name])->values()->all(),
            'statuses' => $statuses->map(fn (MasterStatus $status): array => ['id' => $status->id, ...$this->statusPayload($status)])->all(),
            'default_status_id' => $statuses->firstWhere('code', MasterStatus::INITIAL_CODE)?->id,
        ];
    }

    /**
     * Biaya penuntasan TERBARU tiap kewajiban aset ini (null bila biayanya
     * kosong), dalam satu kueri: baris riwayat yang tidak punya baris lebih
     * baru untuk item yang sama. Tidak memakai batas 50 riwayat layar, jadi
     * tetap benar untuk kewajiban yang sudah dituntaskan lebih dari 50 kali.
     *
     * @return array<string, string|null> id item => biaya (2 desimal) atau null
     */
    protected function lastSettlementCosts(Asset $asset): array
    {
        return AssetChildItemHistory::query()
            ->where('asset_id', $asset->id)
            ->where('type', ChildItemType::A)
            ->whereNotExists(fn ($newer) => $newer->from('asset_child_item_histories as newer')
                // tenant_id lebih dulu supaya indeks berawalan tenant_id terpakai (ADR-0001).
                ->whereColumn('newer.tenant_id', 'asset_child_item_histories.tenant_id')
                ->whereColumn('newer.asset_child_item_id', 'asset_child_item_histories.asset_child_item_id')
                ->where(fn ($later) => $later
                    ->whereColumn('newer.created_at', '>', 'asset_child_item_histories.created_at')
                    ->orWhere(fn ($tie) => $tie
                        ->whereColumn('newer.created_at', 'asset_child_item_histories.created_at')
                        ->whereColumn('newer.id', '>', 'asset_child_item_histories.id'))))
            ->pluck('cost', 'asset_child_item_id')
            ->all();
    }

    /**
     * Riwayat penuntasan Item Anak Tipe A aset ini, 50 terbaru (terbaru di atas).
     * Nama kewajiban dan pelaku dimuat sekaligus (tanpa N+1).
     *
     * @return array<int, array<string, mixed>>
     */
    protected function childItemSettlements(Asset $asset): array
    {
        return $asset->childItemHistories()->where('type', ChildItemType::A)
            ->with(['item:id,name', 'author:id,name'])->limit(self::SETTLEMENT_LIMIT)->get()
            ->map(fn (AssetChildItemHistory $history): array => [
                'id' => $history->id,
                'child_item_id' => $history->asset_child_item_id,
                'name' => $history->item->name,
                'paid_date' => $history->paid_date?->toDateString(),
                'period_due_date' => $history->period_due_date?->toDateString(),
                'next_due_date' => $history->next_due_date?->toDateString(),
                'cost' => $history->cost,
                'note' => $history->note,
                'created_by' => $history->author->name,
                'created_at' => $history->created_at->toIso8601String(),
            ])->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    protected function detail(Asset $asset): array
    {
        $primary = $asset->photos->firstWhere('is_primary', true);

        return [
            'id' => $asset->id,
            'asset_number' => $asset->asset_number,
            'name' => $asset->item->name,
            'name_note' => $asset->name_note,
            'location_id' => $asset->location_id,
            'brand' => $asset->brand,
            'model_type' => $asset->model_type,
            'serial_number' => $asset->serial_number,
            'category' => "{$asset->category->code} · {$asset->category->name} › {$asset->item->category->name}",
            'main_location' => $asset->location->parent?->name,
            'room' => $this->roomLabel($asset),
            'division' => $asset->division->name,
            'unit_type' => $asset->unit_type,
            'status' => $this->statusPayload($asset->status),
            'is_on_loan' => $asset->is_on_loan,
            'imported_without_photo' => $asset->imported_without_photo,
            // Chip "Dalam PO Aktif" (6.5b, BR-170): lewat kontrak kondisi, bukan membaca kolom penanda.
            'in_active_purchase_order' => $this->conditions->isInActivePurchaseOrder($asset),
            'photo_url' => $primary === null ? null : Storage::disk('public')->url($primary->path),
            'photos' => $asset->photos->map(fn ($photo): array => [
                'id' => $photo->id,
                'url' => Storage::disk('public')->url($photo->path),
                'is_primary' => $photo->is_primary,
            ])->values()->all(),
            'acquired' => $this->acquiredLabel($asset),
            'acquisition_source' => $asset->acquisition_source->value,
            'origin_asset_number' => $asset->origin_asset_number,
            'invoice_number' => $asset->invoice_number,
            'has_invoice' => $asset->invoice_path !== null,
            'purchase_date' => $asset->purchase_date?->toDateString(),
            'purchase_price' => $asset->purchase_price,
            'other_costs' => $asset->other_costs,
            'acquisition_value' => $asset->acquisition_value,
            'book_value_accounting' => $asset->book_value_accounting,
            'book_value_tax' => $asset->book_value_tax,
            'useful_life_years' => $asset->useful_life_years,
            'tax_group' => $asset->tax_group?->value,
            'custom_fields' => $asset->customFieldValues
                ->filter(fn ($value): bool => $value->value !== null && $value->value !== '')
                ->map(fn ($value): array => ['name' => $value->field->name, 'value' => $value->value])
                ->values()->all(),
            'created_at' => $asset->created_at?->toIso8601String(),
        ];
    }

    /**
     * Badge Kanal 1 dihitung klien dari tiga penanda, bukan dari nama (BR-165).
     *
     * @return array{name: string, dihitung_aset_aktif: bool, wajib_diaudit: bool, mengunci_transaksi: bool}
     */
    protected function statusPayload(MasterStatus $status): array
    {
        return StatusBadgePayload::for($status);
    }

    protected function roomLabel(Asset $asset): string
    {
        return "{$asset->location->room_number} · {$asset->location->name}";
    }

    /**
     * Tanggal perolehan sebagaimana tercatat: lengkap, bulan dan tahun, atau
     * tahun saja (PRD-03 mengizinkan tanggal sebagian).
     */
    protected function acquiredLabel(Asset $asset): ?string
    {
        if ($asset->acquired_year === null) {
            return null;
        }

        if ($asset->acquired_month === null) {
            return (string) $asset->acquired_year;
        }

        if ($asset->acquired_day === null) {
            return sprintf('%02d/%04d', $asset->acquired_month, $asset->acquired_year);
        }

        return sprintf('%02d/%02d/%04d', $asset->acquired_day, $asset->acquired_month, $asset->acquired_year);
    }
}
