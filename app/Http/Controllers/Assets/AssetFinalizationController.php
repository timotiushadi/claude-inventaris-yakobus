<?php

namespace App\Http\Controllers\Assets;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetDraft;
use App\Models\Division;
use App\Models\Donor;
use App\Models\Location;
use App\Models\Partner;
use App\Support\Assets\AssetDraftRules;
use App\Support\Assets\AssetFinalizer;
use App\Support\Assets\AssetNumberIssuer;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SCR-C09 Konfirmasi Finalisasi (`asset_finalize`), checkpoint 4.2a.
 *
 * Halaman konfirmasi menampilkan ringkasan draft, penegas bahwa nomor aset
 * terbit permanen (BR-12), dan daftar isian yang belum lengkap. Tombol
 * Finalkan terkunci selama masih ada yang kurang; server tetap memeriksa
 * ulang saat tombol ditekan. Sesudah berhasil, halaman hasil menampilkan
 * nomor aset, QR, dan status awal Baik (BR-109).
 */
class AssetFinalizationController extends Controller
{
    public function __construct(
        protected AssetDraftRules $rules,
        protected AssetFinalizer $finalizer,
        protected AssetNumberIssuer $issuer,
    ) {}

    public function show(AssetDraft $draft): Response
    {
        $payload = $draft->payload;
        $validator = $this->rules->finalize($payload);
        $item = $this->rules->activeItem($payload['master_item_id'] ?? null);
        $category = $item?->category;
        $parent = $category?->parent;
        $year = filter_var($payload['acquired_year'] ?? null, FILTER_VALIDATE_INT);

        return Inertia::render('assets/drafts/finalize', [
            'draft' => [
                'id' => $draft->id,
                'item_name' => $item?->name,
                'category' => $parent === null ? null : "{$parent->code} · {$parent->name} › {$category->name}",
                'name_note' => $payload['name_note'] ?? null,
                'brand' => $payload['brand'] ?? null,
                'model_type' => $payload['model_type'] ?? null,
                'serial_number' => $payload['serial_number'] ?? null,
                'acquired_date' => $this->acquiredDate($payload),
                'room' => $this->label(Location::class, $payload['location_id'] ?? null),
                'division' => $this->label(Division::class, $payload['division_id'] ?? null),
                'unit_type' => $payload['unit_type'] ?? null,
                'purchase_price' => $payload['purchase_price'] ?? null,
                'other_costs' => $payload['other_costs'] ?? null,
                'acquisition_source' => $payload['acquisition_source'] ?? null,
                'supplier' => $this->label(Partner::class, $payload['mitra_id'] ?? null),
                'donor' => $this->label(Donor::class, $payload['donor_id'] ?? null),
                'photo_count' => count($payload['photos'] ?? []),
                'number_preview' => $parent === null ? null : sprintf(
                    '%s-%s-······-%d',
                    app(TenantContext::class)->tenant()->code,
                    $parent->code,
                    $this->issuer->numberYear($year === false ? null : $year),
                ),
            ],
            'problems' => array_values(array_unique($validator->errors()->all())),
        ]);
    }

    public function store(AssetDraft $draft): RedirectResponse
    {
        $asset = $this->finalizer->finalize($draft, (string) Auth::id());

        return to_route('assets.finalized', $asset);
    }

    public function finalized(Asset $asset): Response
    {
        $asset->loadMissing(['item', 'category', 'location', 'division', 'status', 'photos']);
        $primary = $asset->photos->firstWhere('is_primary', true);

        return Inertia::render('assets/finalized', [
            'asset' => [
                'id' => $asset->id,
                'asset_number' => $asset->asset_number,
                'item_name' => $asset->item->name,
                'category' => "{$asset->category->code} · {$asset->category->name}",
                'room' => "{$asset->location->room_number} · {$asset->location->name}",
                'division' => $asset->division->name,
                'status' => $asset->status->name,
                'photo_url' => $primary === null ? null : Storage::disk('public')->url($primary->path),
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function acquiredDate(array $payload): ?string
    {
        if (! $this->rules->acquisitionDateIsValid($payload)) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $payload['acquired_year'], $payload['acquired_month'], $payload['acquired_day']);
    }

    /**
     * Label satu baris data induk untuk ringkasan, atau null bila kosong atau
     * tidak ditemukan (mis. baris tenant lain).
     *
     * @param  class-string<Location|Division|Partner|Donor>  $model
     */
    protected function label(string $model, mixed $id): ?string
    {
        if (! is_string($id) || $id === '') {
            return null;
        }

        $row = $model::query()->whereKey($id)->first();

        return match (true) {
            $row instanceof Location => "{$row->room_number} · {$row->name}",
            $row instanceof Division, $row instanceof Partner, $row instanceof Donor => $row->name,
            default => null,
        };
    }
}
