<?php

namespace App\Support\Assets;

use App\Contracts\MasterData\DonorVisibilityProvider;
use App\Enums\AcquisitionSource;
use App\Enums\CustomFieldType;
use App\Enums\TaxGroup;
use App\Models\Asset;
use App\Models\CategoryCustomField;
use App\Models\Division;
use App\Models\Donor;
use App\Models\Location;
use App\Models\MasterItem;
use App\Models\Partner;
use Closure;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Aturan isian wizard Catat Aset (SCR-C04, FR-05 tahap 5-6), checkpoint 4.2a.
 *
 * Dua tingkat, sengaja dipisah:
 *
 * - {@see draft()} -- saat Simpan sebagai Draft. Semua isian boleh kosong
 *   (draft boleh disimpan setengah jalan, PRD-03 § Mekanisme Draft); yang
 *   diperiksa hanya bentuknya, supaya payload tidak menyimpan sampah.
 * - {@see finalize()} -- saat Finalkan (SCR-C09). Kelengkapan penuh,
 *   termasuk tanggal perolehan lengkap dalam rentang 1 Januari 1950 sampai
 *   hari ini (BR-14, BR-119), data pembelian lengkap (nomor nota, tanggal
 *   beli, Mitra peran Supplier -- keputusan pemilik proyek 25 September
 *   2026), Custom Field wajib, dan foto bila kategori Wajib Foto.
 *
 * Seluruh rujukan data induk bertenant (Jenis Barang, Ruangan, Divisi) dibaca
 * lewat `TenantScope`, jadi baris tenant lain tidak pernah lolos.
 */
class AssetDraftRules
{
    public const MAX_PHOTOS = 10;

    /** Paling banyak unit dalam satu Input Massal (BR-157). */
    public const MAX_UNITS = 100;

    /** Batas satu foto sesudah dikompres di peramban, dalam KB. */
    public const MAX_PHOTO_KB = 5120;

    public function __construct(protected DonorVisibilityProvider $donorVisibility) {}

    /**
     * Aturan bentuk untuk Simpan sebagai Draft.
     *
     * @return array<string, mixed>
     */
    public function draft(): array
    {
        return [
            'master_item_id' => ['nullable', 'string', 'max:36'],
            'name_note' => ['nullable', 'string', 'max:255'],
            'brand' => ['nullable', 'string', 'max:100'],
            'model_type' => ['nullable', 'string', 'max:100'],
            'serial_number' => ['nullable', 'string', 'max:100'],
            'quantity' => ['nullable', 'integer', 'between:1,'.self::MAX_UNITS],
            'bulk_units' => ['nullable', 'array', 'max:'.self::MAX_UNITS],
            'bulk_units.*.serial_number' => ['nullable', 'string', 'max:100'],
            'bulk_units.*.location_id' => ['nullable', 'string', 'max:36'],
            'bulk_units.*.custom_fields' => ['nullable', 'array'],
            'bulk_units.*.custom_fields.*' => ['nullable', 'string', 'max:255'],
            'acquired_day' => ['nullable', 'integer', 'between:1,31'],
            'acquired_month' => ['nullable', 'integer', 'between:1,12'],
            'acquired_year' => ['nullable', 'integer', 'between:1900,2999'],
            'location_id' => ['nullable', 'string', 'max:36'],
            'division_id' => ['nullable', 'string', 'max:36'],
            'unit_type' => ['nullable', Rule::in([Asset::UNIT_BENDA_SENDIRI, Asset::UNIT_WADAH_SET])],
            'custom_fields' => ['nullable', 'array'],
            'custom_fields.*' => ['nullable', 'string', 'max:255'],
            'purchase_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999999999', 'decimal:0,2'],
            'other_costs' => ['nullable', 'numeric', 'min:0', 'max:9999999999999999', 'decimal:0,2'],
            'useful_life_years' => ['nullable', 'integer', 'between:1,100'],
            'tax_group' => ['nullable', Rule::enum(TaxGroup::class)],
            'acquisition_source' => ['nullable', Rule::in(AcquisitionSource::manual())],
            'invoice_number' => ['nullable', 'string', 'max:100'],
            'purchase_date' => ['nullable', 'date_format:Y-m-d'],
            'mitra_id' => ['nullable', 'string', 'max:36'],
            'donor_id' => ['nullable', 'string', 'max:36'],
            'photos' => ['nullable', 'array', 'max:'.self::MAX_PHOTOS],
            'photos.*' => ['image', 'max:'.self::MAX_PHOTO_KB],
            'remove_photos' => ['nullable', 'array'],
            'remove_photos.*' => ['string'],
            'primary_photo' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Validator kelengkapan penuh atas payload draft (SCR-C09).
     *
     * `$grant` = draft penerima hibah antar tenant (checkpoint 5.6b): tanggal perolehan, harga, biaya,
     * umur ekonomis, kelompok pajak, sumber perolehan, nota, Mitra, dan Donatur TIDAK diperiksa karena
     * DIABAIKAN (nilai datang dari `GiftValuationResolver`), dan Input Massal dilarang. Jenis Barang,
     * Ruangan, Divisi, bentuk barang, Custom Field, dan foto wajib tetap diperiksa.
     *
     * @param  array<string, mixed>  $payload
     */
    public function finalize(array $payload, bool $grant = false): ValidatorContract
    {
        $item = $this->activeItem($payload['master_item_id'] ?? null);
        $category = $item?->category;
        $effective = $category?->effectiveValues();
        $requiresPhoto = (bool) ($effective['requires_photo']['value'] ?? false);
        $isPurchase = ($payload['acquisition_source'] ?? null) === AcquisitionSource::Pembelian->value;

        $rules = [
            'master_item_id' => ['required', function (string $attribute, mixed $value, Closure $fail) use ($item): void {
                if ($item === null) {
                    $fail('validation.custom.asset.item_unavailable')->translate();
                }
            }],
            'name_note' => ['nullable', 'string', 'max:255'],
            'brand' => ['nullable', 'string', 'max:100'],
            'model_type' => ['nullable', 'string', 'max:100'],
            'serial_number' => ['nullable', 'string', 'max:100'],
            'quantity' => ['nullable', 'integer', 'between:1,'.self::MAX_UNITS],
            'bulk_units' => ['nullable', 'array', 'max:'.self::MAX_UNITS],
            'bulk_units.*.serial_number' => ['nullable', 'string', 'max:100'],
            'bulk_units.*.custom_fields' => ['nullable', 'array'],
            'bulk_units.*.custom_fields.*' => ['nullable', 'string', 'max:255'],
            'bulk_units.*.location_id' => ['nullable', function (string $attribute, mixed $value, Closure $fail): void {
                if ($value === null || $value === '') {
                    return;
                }

                $exists = Location::query()->where('level', Location::LEVEL_RUANGAN)->where('is_active', true)->whereKey($value)->exists();

                if (! $exists) {
                    $fail('validation.custom.asset.room_unavailable')->translate();
                }
            }],
            'acquired_day' => ['required', 'integer', 'between:1,31'],
            'acquired_month' => ['required', 'integer', 'between:1,12'],
            'acquired_year' => ['required', 'integer', function (string $attribute, mixed $value, Closure $fail) use ($payload): void {
                if (! $this->acquisitionDateIsValid($payload)) {
                    $fail('validation.custom.asset.acquisition_date')->translate();
                }
            }],
            'location_id' => ['required', function (string $attribute, mixed $value, Closure $fail): void {
                $exists = Location::query()->where('level', Location::LEVEL_RUANGAN)->where('is_active', true)->whereKey($value)->exists();

                if (! $exists) {
                    $fail('validation.custom.asset.room_unavailable')->translate();
                }
            }],
            'division_id' => ['required', $this->divisionRule()],
            'unit_type' => ['required', Rule::in([Asset::UNIT_BENDA_SENDIRI, Asset::UNIT_WADAH_SET])],
            'purchase_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999999999', 'decimal:0,2'],
            'other_costs' => ['nullable', 'numeric', 'min:0', 'max:9999999999999999', 'decimal:0,2'],
            'useful_life_years' => ['required', 'integer', 'between:1,100'],
            'tax_group' => ['required', Rule::enum(TaxGroup::class)],
            'acquisition_source' => ['required', Rule::in(AcquisitionSource::manual())],
            'invoice_number' => [$isPurchase ? 'required' : 'nullable', 'string', 'max:100'],
            'purchase_date' => [$isPurchase ? 'required' : 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'mitra_id' => [$isPurchase ? 'required' : 'nullable', $this->supplierRule()],
            'donor_id' => ['nullable', $this->donorRule()],
            'photos' => [$requiresPhoto ? 'required' : 'nullable', 'array', $requiresPhoto ? 'min:1' : 'min:0'],
        ];

        if ($grant) {
            foreach (['acquired_day', 'acquired_month', 'acquired_year', 'purchase_price', 'other_costs', 'useful_life_years', 'tax_group', 'acquisition_source', 'invoice_number', 'purchase_date', 'mitra_id', 'donor_id'] as $ignored) {
                unset($rules[$ignored]);
            }

            $rules['quantity'] = ['prohibited'];
            $rules['bulk_units'] = ['prohibited'];
        }

        if ($category !== null) {
            foreach ($category->effectiveCustomFields() as $entry) {
                // Input Massal: nilai umum boleh kosong bila setiap unit
                // mengisinya sendiri; kewajiban diperiksa per unit di bawah.
                $rules['custom_fields.'.$entry['field']->id] = $this->customFieldRules($entry['field'], allowEmpty: isset($payload['quantity']));
            }
        }

        $validator = Validator::make($payload, $rules, [
            'photos.required' => __('validation.custom.asset.photo_required'),
            'photos.min' => __('validation.custom.asset.photo_required'),
        ], $this->customFieldAttributes($category === null ? [] : $category->effectiveCustomFields()->all()));

        if ($category !== null && isset($payload['quantity'])) {
            $validator->after(function (ValidatorContract $validator) use ($payload, $category): void {
                $this->validateUnitCustomFields($validator, $payload, $category->effectiveCustomFields()->all());
            });
        }

        return $validator;
    }

    /**
     * Nilai Custom Field akhir tiap unit Input Massal: nilai unit bila terisi,
     * kalau tidak nilai umum. Kewajiban dan tipe data diperiksa pada nilai
     * akhir itu (SCR-C05, G-17).
     *
     * @param  array<string, mixed>  $payload
     * @param  array<int, array{field: CategoryCustomField, source: string}>  $entries
     */
    protected function validateUnitCustomFields(ValidatorContract $validator, array $payload, array $entries): void
    {
        $count = max(1, (int) $payload['quantity']);
        $units = array_values((array) ($payload['bulk_units'] ?? []));

        for ($i = 0; $i < $count; $i++) {
            $unit = is_array($units[$i] ?? null) ? $units[$i] : [];

            foreach ($entries as $entry) {
                $field = $entry['field'];
                $own = $unit['custom_fields'][$field->id] ?? null;
                $value = is_string($own) && $own !== '' ? $own : ($payload['custom_fields'][$field->id] ?? null);
                $attribute = $field->name.' ('.__('ui.asset_create.bulk.unit_label', ['number' => $i + 1]).')';
                $key = 'bulk_units.'.$i.'.custom_fields.'.$field->id;

                if ($value === null || $value === '') {
                    if ($field->is_required) {
                        $validator->errors()->add($key, __('validation.required', ['attribute' => $attribute]));
                    }

                    continue;
                }

                if (! is_string($own) || $own === '') {
                    continue; // nilai umum sudah diperiksa oleh aturan biasa
                }

                $rules = array_values(array_filter($this->customFieldRules($field, allowEmpty: true), fn (mixed $rule): bool => $rule !== 'nullable'));
                $check = Validator::make(['value' => $own], ['value' => ['nullable', ...$rules]], [], ['value' => $attribute]);

                foreach ($check->errors()->all() as $message) {
                    $validator->errors()->add($key, $message);
                }
            }
        }
    }

    /**
     * Jenis Barang aktif di tenant aktif, beserta Sub-kategori aktif yang
     * induknya berkode (BR-03). Null bila salah satunya tidak terpenuhi.
     */
    public function activeItem(mixed $itemId): ?MasterItem
    {
        if (! is_string($itemId) || $itemId === '') {
            return null;
        }

        $item = MasterItem::query()->where('is_active', true)->whereKey($itemId)->with('category.parent')->first();
        $category = $item?->category;

        if ($item === null || $category === null || $category->trashed() || ! $category->is_active) {
            return null;
        }

        $parent = $category->parent;

        if ($parent === null || $parent->trashed() || ! $parent->is_active || $parent->code === null) {
            return null;
        }

        return $item;
    }

    /**
     * Tanggal perolehan lengkap dan dalam rentang 1 Januari 1950 sampai hari
     * ini (BR-14, BR-119). Definisi "masuk akal" hanya satu di seluruh sistem.
     *
     * @param  array<string, mixed>  $payload
     */
    public function acquisitionDateIsValid(array $payload): bool
    {
        $day = filter_var($payload['acquired_day'] ?? null, FILTER_VALIDATE_INT);
        $month = filter_var($payload['acquired_month'] ?? null, FILTER_VALIDATE_INT);
        $year = filter_var($payload['acquired_year'] ?? null, FILTER_VALIDATE_INT);

        if ($day === false || $month === false || $year === false || ! checkdate($month, $day, $year)) {
            return false;
        }

        // Tahun dalam rentang 1950..tahun ini sudah berarti tanggal tidak
        // sebelum 1 Januari 1950; sisanya memastikan tanggal tidak di masa depan.
        return $this->acquisitionYearIsValid($year)
            && Carbon::create($year, $month, $day)->startOfDay()->lte(now()->startOfDay());
    }

    /**
     * Tahun perolehan masuk akal: 1950 sampai tahun berjalan (BR-14, BR-119).
     * Dipakai bersama finalisasi, Impor Excel, dan Edit Aset supaya batas tahun
     * hanya didefinisikan di satu tempat.
     */
    public function acquisitionYearIsValid(int $year): bool
    {
        return $year >= AssetNumberIssuer::EARLIEST_YEAR && $year <= (int) now()->format('Y');
    }

    /**
     * Aturan Divisi Pengelola: aktif di tenant aktif (BR-08). Satu field satu
     * method supaya Edit Aset dapat membungkusnya tanpa menyalin aturan.
     */
    public function divisionRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! Division::query()->where('is_active', true)->whereKey($value)->exists()) {
                $fail('validation.custom.asset.division_unavailable')->translate();
            }
        };
    }

    /**
     * Aturan Mitra: aktif dan berperan Supplier atau Keduanya (BR-152).
     */
    public function supplierRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $exists = Partner::query()->active()
                ->whereIn('role', [Partner::ROLE_SUPPLIER, Partner::ROLE_BOTH])
                ->whereKey($value)->exists();

            if (! $exists) {
                $fail('validation.custom.asset.supplier_unavailable')->translate();
            }
        };
    }

    /**
     * Aturan Donatur: aktif dan terlihat di tenant aktif (BR-151).
     */
    public function donorRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $donor = Donor::query()->active()->whereKey($value)->first();

            if ($donor === null || ! $this->donorVisibility->isVisibleInActiveTenant($donor->name)) {
                $fail('validation.custom.asset.donor_unavailable')->translate();
            }
        };
    }

    /**
     * @return list<mixed>
     */
    public function customFieldRules(CategoryCustomField $field, bool $allowEmpty = false): array
    {
        $rules = [$field->is_required && ! $allowEmpty ? 'required' : 'nullable'];

        return [...$rules, ...match ($field->data_type) {
            CustomFieldType::Text => ['string', 'max:255'],
            CustomFieldType::Number => ['numeric'],
            CustomFieldType::Date => ['date_format:Y-m-d'],
            CustomFieldType::Boolean => [Rule::in(['0', '1'])],
            CustomFieldType::Choice => [Rule::in($field->options ?? [])],
        }];
    }

    /**
     * Nama field di pesan galat mengikuti nama Custom Field yang dilihat petugas.
     *
     * @param  array<int, array{field: CategoryCustomField, source: string}>  $entries
     * @return array<string, string>
     */
    public function customFieldAttributes(array $entries): array
    {
        $attributes = [];

        foreach ($entries as $entry) {
            $attributes['custom_fields.'.$entry['field']->id] = $entry['field']->name;
        }

        return $attributes;
    }
}
