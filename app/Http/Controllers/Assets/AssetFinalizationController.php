<?php

namespace App\Http\Controllers\Assets;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetDraft;
use App\Models\CategoryCustomField;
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
                'quantity' => isset($payload['quantity']) ? (int) $payload['quantity'] : null,
                'units' => $this->unitSummaries($payload, $category === null ? [] : $category->effectiveCustomFields()),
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

    /**
     * Input Tunggal: hasil finalisasi satu aset. Input Massal: seluruh aset
     * baru dibawa ke Cetak Stiker (SCR-C10), sesuai alur UI Blueprint SCR-C05.
     */
    public function store(AssetDraft $draft): RedirectResponse
    {
        $assets = $this->finalizer->finalizeMany($draft, (string) Auth::id());

        if (count($assets) === 1) {
            return to_route('assets.finalized', $assets[0]);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('ui.asset_finalize.flash.bulk_done', ['count' => count($assets)]),
        ]);

        return redirect(route('assets.stickers.index').'?'.http_build_query(['ids' => array_map(fn (Asset $asset): string => $asset->id, $assets)]));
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
     * Ringkasan per unit Input Massal untuk SCR-C09: nomor seri, ruangan,
     * pembagian biaya (sen-persis, sisa pembulatan ke unit pertama), dan nilai
     * Custom Field akhir (nilai unit menimpa nilai umum, G-17).
     *
     * @param  array<string, mixed>  $payload
     * @param  iterable<int, array{field: CategoryCustomField, source: string}>  $fields
     * @return list<array{serial_number: string|null, room: string|null, price: string|null, other_costs: string|null, custom_fields: list<array{name: string, value: string}>}>
     */
    protected function unitSummaries(array $payload, iterable $fields): array
    {
        if (! isset($payload['quantity'])) {
            return [];
        }

        $units = $this->finalizer->units($payload);
        $shares = $this->finalizer->shares($this->cents($payload['other_costs'] ?? null), count($units));
        $rooms = [];
        $summaries = [];

        foreach ($units as $index => $unit) {
            $rooms[$unit['location_id']] ??= $this->label(Location::class, $unit['location_id']);
            $custom = [];

            foreach ($fields as $entry) {
                $value = $unit['custom_fields'][$entry['field']->id] ?? null;

                if (is_string($value) && $value !== '') {
                    $custom[] = ['name' => $entry['field']->name, 'value' => $value];
                }
            }

            $summaries[] = [
                'serial_number' => $unit['serial_number'],
                'room' => $rooms[$unit['location_id']],
                'price' => $payload['purchase_price'] ?? null,
                'other_costs' => $shares[$index] === null ? null : intdiv($shares[$index], 100).'.'.str_pad((string) ($shares[$index] % 100), 2, '0', STR_PAD_LEFT),
                'custom_fields' => $custom,
            ];
        }

        return $summaries;
    }

    protected function cents(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        [$whole, $fraction] = array_pad(explode('.', (string) $value, 2), 2, '');

        return ((int) $whole) * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');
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
