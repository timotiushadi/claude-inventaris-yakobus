<?php

namespace App\Support\Assets;

use App\Enums\AcquisitionSource;
use App\Models\Asset;
use App\Models\CategoryCustomField;
use App\Models\MasterItem;
use App\Models\MasterStatus;
use BackedEnum;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Aturan isian Edit Aset (SCR-C11, FR-05, BR-12, BR-14, BR-19), checkpoint 4.4b.
 *
 * Prinsipnya "sama dengan yang tersimpan = lolos; baru = aturan penuh": nilai
 * yang tidak berubah tidak diperiksa ulang (rujukan lama yang sudah nonaktif
 * tetap sah, data impor yang belum lengkap tetap bisa diedit), sedangkan nilai
 * baru wajib memenuhi aturan yang sama dengan wizard. Aturan per field dipakai
 * ulang dari {@see AssetDraftRules}, bukan disalin.
 *
 * Aset hasil hibah antar tenant (`acquisition_source = hibah_antar_tenant`, checkpoint 5.6b): sumber
 * perolehan dan tanggal perolehan DIKUNCI. Nilai yang sama dengan yang tersimpan lolos tanpa efek; nilai
 * berbeda ditolak penulis ({@see AssetEditor}) dengan pesan khusus, jadi aturan bentuknya tidak
 * dijalankan untuk kelompok itu.
 *
 * Yang tidak punya aturan di sini -- nomor aset, Kategori, Sub-kategori,
 * Ruangan, status, nilai buku, harga, umur ekonomis, kelompok pajak -- tidak
 * pernah masuk `validated()`, jadi diabaikan tanpa efek walau terkirim.
 */
class AssetEditRules
{
    /** Isian keterangan: satu-satunya bagian yang tetap terbuka bagi aset berstatus milik proses. */
    public const TEXT_FIELDS = ['name_note', 'brand', 'model_type', 'serial_number'];

    /** Kelompok sumber perolehan dan data pembelian/donasi. */
    public const PURCHASE_FIELDS = ['acquisition_source', 'invoice_number', 'purchase_date', 'mitra_id', 'donor_id'];

    /** Tanggal perolehan (tanggal, bulan, tahun). */
    public const DATE_FIELDS = ['acquired_day', 'acquired_month', 'acquired_year'];

    /**
     * Isian yang dikunci bila aset berstatus milik proses
     * ({@see MasterStatus::isOwnedByProcess()}).
     *
     * @var list<string>
     */
    public const RESTRICTED_FIELDS = ['master_item_id', 'division_id', 'unit_type', ...self::DATE_FIELDS, ...self::PURCHASE_FIELDS];

    public function __construct(protected AssetDraftRules $draftRules) {}

    /**
     * Data validasi utuh: isian yang tidak dikirim diisi dari nilai tersimpan,
     * jadi "tidak dikirim" sama artinya dengan "tidak diubah" dan pemeriksaan
     * kewajiban (mis. kelompok pembelian) selalu membaca nilai akhir.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function complete(Asset $asset, array $input): array
    {
        $stored = $this->storedValues($asset);

        foreach ([...self::TEXT_FIELDS, ...self::RESTRICTED_FIELDS] as $key) {
            if (! array_key_exists($key, $input)) {
                $input[$key] = $stored[$key];
            }
        }

        if (! array_key_exists('custom_fields', $input)) {
            $input['custom_fields'] = [];
        }

        if (is_array($input['custom_fields'])) {
            $storedCustom = $this->storedCustomValues($asset);

            foreach ($this->customFieldEntries($asset) as $entry) {
                $id = $entry['field']->id;

                if (! array_key_exists($id, $input['custom_fields'])) {
                    $input['custom_fields'][$id] = $storedCustom[$id] ?? null;
                }
            }
        }

        return $input;
    }

    /**
     * @param  array<string, mixed>  $data  hasil {@see complete()}
     * @return array<string, mixed>
     */
    public function rules(Asset $asset, array $data): array
    {
        $changed = fn (string $key): bool => $this->changed($asset, $data, $key);
        $grantLocked = $this->isGrantAsset($asset);
        $purchaseChanged = ! $grantLocked && $this->changedAny($asset, $data, self::PURCHASE_FIELDS);
        $isPurchase = ($data['acquisition_source'] ?? null) === AcquisitionSource::Pembelian->value;

        $rules = [
            'updated_at' => ['required', 'string'],
            'name_note' => ['nullable', 'string', 'max:255'],
            'brand' => ['nullable', 'string', 'max:100'],
            'model_type' => ['nullable', 'string', 'max:100'],
            'serial_number' => ['nullable', 'string', 'max:100'],
            'master_item_id' => ['required', 'string', ...($changed('master_item_id') ? [$this->itemRule($asset)] : [])],
            'division_id' => ['required', 'string', ...($changed('division_id') ? [$this->draftRules->divisionRule()] : [])],
            'unit_type' => ['required', Rule::in([Asset::UNIT_BENDA_SENDIRI, Asset::UNIT_WADAH_SET])],
            'acquired_day' => ['nullable', 'integer', 'between:1,31'],
            'acquired_month' => ['nullable', 'integer', 'between:1,12'],
            'acquired_year' => ['bail', 'required', 'integer', ! $grantLocked && $this->changedAny($asset, $data, self::DATE_FIELDS) ? $this->dateRule($asset, $data) : 'nullable'],
            'custom_fields' => ['nullable', 'array'],
            'photos' => ['nullable', 'array', 'max:'.AssetDraftRules::MAX_PHOTOS],
            'photos.*' => ['image', 'max:'.AssetDraftRules::MAX_PHOTO_KB],
            'remove_photos' => ['nullable', 'array'],
            'remove_photos.*' => ['string'],
            'primary_photo' => ['nullable', 'string', 'max:255'],
        ];

        // Kelompok pembelian/donasi hanya diperiksa bila ada yang berubah:
        // aset impor tanpa tanggal beli tetap dapat diedit bagian lainnya.
        if ($purchaseChanged) {
            $rules['acquisition_source'] = ['required', Rule::in(AcquisitionSource::manual())];
            $rules['invoice_number'] = [$isPurchase ? 'required' : 'nullable', 'string', 'max:100'];
            $rules['purchase_date'] = [$isPurchase ? 'required' : 'nullable', ...($changed('purchase_date') ? ['date_format:Y-m-d', 'before_or_equal:today'] : [])];
            $rules['mitra_id'] = [$isPurchase ? 'required' : 'nullable', 'string', 'max:36', ...($isPurchase && $changed('mitra_id') ? [$this->draftRules->supplierRule()] : [])];
            $rules['donor_id'] = ['nullable', 'string', 'max:36', ...(! $isPurchase && $changed('donor_id') ? [$this->draftRules->donorRule()] : [])];
        } else {
            foreach (self::PURCHASE_FIELDS as $key) {
                $rules[$key] = ['nullable'];
            }
        }

        foreach ($this->customFieldEntries($asset) as $entry) {
            $field = $entry['field'];
            $key = 'custom_fields.'.$field->id;
            $same = $this->same($data['custom_fields'][$field->id] ?? null, $this->storedCustomValues($asset)[$field->id] ?? null);

            // Wajib yang baru ditambahkan sesudah aset dibuat hanya diperiksa
            // bila diubah; mengosongkan yang berisi tetap ditolak `required`.
            $rules[$key] = $same ? ['nullable'] : $this->draftRules->customFieldRules($field);
        }

        return $rules;
    }

    /**
     * Aset ini lahir dari Terima Hibah antar tenant: sumber dan tanggal perolehannya terkunci.
     */
    public function isGrantAsset(Asset $asset): bool
    {
        return $asset->acquisition_source === AcquisitionSource::HibahAntarTenant;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'updated_at.required' => __('validation.custom.asset.stale'),
            'photos.max' => __('validation.custom.asset.photo_limit', ['max' => AssetDraftRules::MAX_PHOTOS]),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(Asset $asset): array
    {
        return $this->draftRules->customFieldAttributes($this->customFieldEntries($asset)->all());
    }

    /**
     * Custom Field yang berlaku untuk Sub-kategori aset ini; hanya id di sini
     * yang boleh ditulis Edit Aset (nilai field nonaktif tidak disentuh).
     *
     * @return Collection<int, array{field: CategoryCustomField, source: string}>
     */
    public function customFieldEntries(Asset $asset): Collection
    {
        return $asset->item->category->effectiveCustomFields();
    }

    /**
     * Isian dari daftar `$keys` yang nilainya berbeda dari yang tersimpan.
     *
     * @param  array<string, mixed>  $data
     * @param  list<string>  $keys
     * @return list<string>
     */
    public function changedFields(Asset $asset, array $data, array $keys): array
    {
        return array_values(array_filter($keys, fn (string $key): bool => $this->changed($asset, $data, $key)));
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $keys
     */
    public function changedAny(Asset $asset, array $data, array $keys): bool
    {
        return $this->changedFields($asset, $data, $keys) !== [];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function changed(Asset $asset, array $data, string $key): bool
    {
        return ! $this->same($data[$key] ?? null, $this->storedValues($asset)[$key] ?? null);
    }

    /**
     * Nilai tersimpan yang dapat dibandingkan langsung dengan isian form.
     *
     * @return array<string, string|int|null>
     */
    public function storedValues(Asset $asset): array
    {
        $values = [];

        foreach ([...self::TEXT_FIELDS, ...self::RESTRICTED_FIELDS] as $key) {
            $value = $asset->getAttribute($key);
            $values[$key] = match (true) {
                $value instanceof CarbonInterface => $value->toDateString(),
                $value instanceof BackedEnum => $value->value,
                default => $value,
            };
        }

        return $values;
    }

    /**
     * Sama menurut form: kosong ('' atau null) sama dengan kosong, angka sama
     * dengan teks angkanya.
     */
    public function same(mixed $sent, mixed $stored): bool
    {
        return $this->comparable($sent) === $this->comparable($stored);
    }

    protected function comparable(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_scalar($value)) {
            $text = trim((string) $value);

            return $text === '' ? null : $text;
        }

        return json_encode($value) ?: null;
    }

    /**
     * @return array<string, string|null>
     */
    protected function storedCustomValues(Asset $asset): array
    {
        return $asset->customFieldValues->pluck('value', 'category_custom_field_id')->all();
    }

    /**
     * Jenis Barang baru: aktif dan dalam Sub-kategori yang sama dengan aset.
     */
    protected function itemRule(Asset $asset): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($asset): void {
            $item = MasterItem::query()->where('is_active', true)->whereKey($value)->first();

            if ($item === null) {
                $fail('validation.custom.asset.item_unavailable')->translate();

                return;
            }

            if ($item->master_category_id !== $asset->item->master_category_id) {
                $fail('validation.custom.asset.item_other_subcategory')->translate();
            }
        };
    }

    /**
     * Tanggal perolehan hanya boleh tahun saja, atau tanggal + bulan + tahun
     * lengkap dan sah (PRD-03, BR-14, NFR-02). Aset yang sudah bertanggal
     * lengkap tidak boleh dikosongkan menjadi sebagian.
     *
     * @param  array<string, mixed>  $data
     */
    protected function dateRule(Asset $asset, array $data): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($asset, $data): void {
            $day = $this->comparable($data['acquired_day'] ?? null);
            $month = $this->comparable($data['acquired_month'] ?? null);

            if (($day === null) !== ($month === null)) {
                $fail('validation.custom.asset.acquisition_partial')->translate();

                return;
            }

            if ($day === null) {
                if ($asset->acquired_day !== null && $asset->acquired_month !== null) {
                    $fail('validation.custom.asset.acquisition_incomplete')->translate();
                } elseif (! $this->draftRules->acquisitionYearIsValid((int) $value)) {
                    $fail('validation.custom.asset.acquisition_year')->translate();
                }

                return;
            }

            if (! $this->draftRules->acquisitionDateIsValid($data)) {
                $fail('validation.custom.asset.acquisition_date_invalid')->translate();
            }
        };
    }
}
