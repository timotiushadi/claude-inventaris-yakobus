<?php

namespace App\Http\Controllers\Assets;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetDraft;
use App\Models\AssetStatusHistory;
use App\Models\MasterStatus;
use App\Support\Assets\AssetListQuery;
use App\Support\Authorization\AbilityResolver;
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
 * boleh dilihat; tombol tindakan fase lain (Pindahkan, Pinjamkan, Ganti,
 * Hapus, Ekspor) belum dikirim sama sekali. Tombol Edit (`can.edit`, 4.4b)
 * dikirim bila `AssetPolicy::update` mengizinkan dan rute `assets.edit` ada.
 * Ini layar baca: nilai buku tidak pernah dapat diubah dari sini (BR-19).
 */
class AssetController extends Controller
{
    public function __construct(
        protected AssetListQuery $listQuery,
        protected AbilityResolver $abilities,
    ) {}

    public function index(Request $request): Response
    {
        // Query string bukan formulir: nilai yang tak valid diabaikan (dianggap tidak
        // ada) alih-alih mengalihkan balik dengan galat yang tak punya tempat tampil.
        $filters = Validator::make($request->query(), AssetListQuery::rules())->valid();
        $user = $request->user();
        $assets = $this->listQuery->paginate($filters);

        return Inertia::render('assets/index', [
            'assets' => [
                'data' => $assets->getCollection()->map(fn (Asset $asset): array => $this->row($asset))->values()->all(),
                'current_page' => $assets->currentPage(),
                'last_page' => $assets->lastPage(),
                'per_page' => $assets->perPage(),
                'total' => $assets->total(),
                'from' => $assets->firstItem(),
                'to' => $assets->lastItem(),
                'prev_url' => $assets->previousPageUrl(),
                'next_url' => $assets->nextPageUrl(),
            ],
            'filters' => array_filter($filters, fn (mixed $value): bool => filled($value)),
            'options' => $this->listQuery->options(),
            'has_any_asset' => Asset::query()->exists(),
            'draft_count' => $this->abilities->has($user, 'asset.bulk-draft') ? AssetDraft::query()->count() : null,
            'can' => [
                'create' => $this->abilities->has($user, 'asset.manage'),
                'print_sticker' => $this->abilities->has($user, 'asset.manage'),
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
        $blocked = $canChangeStatus && $asset->status->isOwnedByProcess();
        $viewMovement = $this->abilities->has($user, 'movement.view');
        $viewMaintenance = $this->abilities->has($user, 'maintenance.view');
        $viewDepreciation = $this->abilities->has($user, 'depreciation.view');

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
                $viewMaintenance ? 'maintenance_history' : null,
                $viewDepreciation ? 'depreciation_history' : null,
                'files',
            ])),
            // Dua prop di bawah dipakai dialog Ubah Status (SCR-C16):
            // tombol nonaktif beralasan bila aset dipegang proses resminya (S-01, ST-P4).
            'changeable_statuses' => ! $blocked && $canChangeStatus ? $this->changeableStatuses($asset) : [],
            'change_status_blocked_reason' => $blocked ? __('validation.custom.status_id.owned_by_process_source') : null,
            'can' => [
                'change_status' => $canChangeStatus,
                'print_sticker' => $this->abilities->has($user, 'asset.manage'),
                // Tombol Edit (SCR-C11, 4.4b): cukup wewenang Policy; rutenya sudah ada.
                'edit' => $user->can('update', $asset),
            ],
        ]);
    }

    /**
     * Baris Daftar Aset. Nilai buku hanya jalur pembukuan; jalur pajak ada di
     * Detail.
     *
     * @return array<string, mixed>
     */
    protected function row(Asset $asset): array
    {
        $primary = $asset->photos->firstWhere('is_primary', true);

        return [
            'id' => $asset->id,
            'asset_number' => $asset->asset_number,
            'name' => $asset->item->name,
            'name_note' => $asset->name_note,
            'category' => "{$asset->category->name} › {$asset->item->category->name}",
            'room' => $this->roomLabel($asset),
            'division' => $asset->division->name,
            'status' => $this->statusPayload($asset->status),
            'is_on_loan' => $asset->is_on_loan,
            'imported_without_photo' => $asset->imported_without_photo,
            'unit_type' => $asset->unit_type,
            'book_value_accounting' => $asset->book_value_accounting,
            'photo_url' => $primary === null ? null : Storage::disk('public')->url($primary->path),
        ];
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
            'photo_url' => $primary === null ? null : Storage::disk('public')->url($primary->path),
            'photos' => $asset->photos->map(fn ($photo): array => [
                'id' => $photo->id,
                'url' => Storage::disk('public')->url($photo->path),
                'is_primary' => $photo->is_primary,
            ])->values()->all(),
            'acquired' => $this->acquiredLabel($asset),
            'acquisition_source' => $asset->acquisition_source,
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
     * Status yang boleh dipilih di dialog Ubah Status: aktif, bukan status
     * sekarang, bukan milik proses (SCR-C16).
     *
     * @return array<int, array<string, mixed>>
     */
    protected function changeableStatuses(Asset $asset): array
    {
        return MasterStatus::query()->where('is_active', true)->orderBy('name')->get()
            ->reject(fn (MasterStatus $status): bool => $status->is($asset->status) || $status->isOwnedByProcess())
            ->map(fn (MasterStatus $status): array => ['id' => $status->id, ...$this->statusPayload($status)])
            ->values()->all();
    }

    /**
     * Badge Kanal 1 dihitung klien dari tiga penanda, bukan dari nama (BR-165).
     *
     * @return array{name: string, dihitung_aset_aktif: bool, wajib_diaudit: bool, mengunci_transaksi: bool}
     */
    protected function statusPayload(MasterStatus $status): array
    {
        return [
            'name' => $status->name,
            'dihitung_aset_aktif' => $status->dihitung_aset_aktif,
            'wajib_diaudit' => $status->wajib_diaudit,
            'mengunci_transaksi' => $status->mengunci_transaksi,
        ];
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
