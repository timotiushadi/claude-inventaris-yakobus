<?php

namespace App\Support\Assets;

use App\Enums\AcquisitionSource;
use App\Models\Asset;
use App\Models\AssetCustomFieldValue;
use App\Models\AssetPhoto;
use App\Models\MasterItem;
use App\Models\MasterStatus;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Satu-satunya penulis kolom Edit Aset (SCR-C11, FR-05, BR-12, BR-19),
 * checkpoint 4.4b.
 *
 * Dalam satu transaksi: baris aset dikunci (`lockForUpdate`), lalu -- dari baris
 * terkunci itu, bukan dari instans yang dibawa pemanggil -- dibaca status
 * terkini dan `updated_at`. Data kedaluwarsa (orang lain sudah menyimpan) dan
 * bagian yang dikunci status milik proses ditolak dengan galat validasi.
 * Kolom yang ditulis dipilih lewat allowlist `Arr::only`; nomor aset, Kategori,
 * Sub-kategori, Ruangan, status, dan nilai buku tidak ada di allowlist, dan
 * kolom terjaga `Asset::GUARDED_COLUMNS` tidak pernah dibuka
 * (`Asset::unlocking()` tidak dipakai).
 *
 * Baris anak (`asset_photos`, `asset_custom_field_values`) memakai `tenant_id`
 * asetnya (ADR-0001). Berkas foto baru disimpan di dalam transaksi dan dihapus
 * bila transaksi gagal; berkas foto yang dibuang baru dihapus SESUDAH commit
 * (pola {@see AssetFinalizer}), jadi kegagalan database tidak meninggalkan
 * baris yang kehilangan berkasnya. Tidak ada riwayat perubahan per field
 * (keputusan 4.4b).
 */
class AssetEditor
{
    public function __construct(protected AssetEditRules $rules) {}

    /**
     * @param  array<string, mixed>  $data  hasil `validated()` UpdateAssetRequest
     * @param  array<int, UploadedFile>  $uploads  kunci mengikuti indeks berkas di form (`new:{indeks}` pada `primary_photo`)
     *
     * @throws ValidationException bila data kedaluwarsa, bagian dikunci status, atau foto tidak sah
     */
    public function update(Asset $asset, array $data, array $uploads, User $by): Asset
    {
        $storedNew = [];
        $removedPaths = [];

        try {
            $locked = DB::transaction(function () use ($asset, $data, $uploads, $by, &$storedNew, &$removedPaths): Asset {
                /** @var Asset $locked */
                $locked = Asset::query()->lockForUpdate()->findOrFail($asset->getKey());
                $locked->load(['item.category.parent', 'customFieldValues']);
                $data = $this->rules->complete($locked, $data);

                $this->assertNotStale($locked, $data['updated_at'] ?? null);

                $status = MasterStatus::withTrashed()->findOrFail($locked->master_status_id);

                if ($status->isOwnedByProcess()) {
                    $this->assertRestrictedFieldsUnchanged($locked, $data, $status);
                } else {
                    $this->assertGrantLockedFieldsUnchanged($locked, $data);
                    $this->applyIdentity($locked, $data);
                }

                $locked->fill(Arr::only($data, AssetEditRules::TEXT_FIELDS));

                $this->syncCustomFields($locked, (array) ($data['custom_fields'] ?? []));
                $photosAdded = $this->syncPhotos($locked, $data, $uploads, $storedNew, $removedPaths);

                if ($photosAdded) {
                    $locked->releaseImportedWithoutPhotoMark();
                }

                // Selalu naikkan updated_at, walau hanya foto/Custom Field yang berubah:
                // penanda "data kedaluwarsa" di form lain bergantung padanya.
                $locked->updated_by = $by->id;
                $locked->touch();

                return $locked;
            });
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($storedNew);

            throw $exception;
        }

        Storage::disk('public')->delete($removedPaths);

        return $locked;
    }

    /**
     * @throws ValidationException
     */
    protected function assertNotStale(Asset $locked, mixed $sent): void
    {
        try {
            $sameMoment = is_string($sent) && Carbon::parse($sent)->getTimestamp() === $locked->updated_at?->getTimestamp();
        } catch (Throwable) {
            $sameMoment = false;
        }

        if (! $sameMoment) {
            throw ValidationException::withMessages(['updated_at' => __('validation.custom.asset.stale')]);
        }
    }

    /**
     * Aset berstatus milik proses: hanya keterangan yang terbuka. Nilai
     * berbeda dari yang tersimpan ditolak; nilai sama lolos tanpa efek.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    protected function assertRestrictedFieldsUnchanged(Asset $locked, array $data, MasterStatus $status): void
    {
        $changed = $this->rules->changedFields($locked, $data, AssetEditRules::RESTRICTED_FIELDS);

        if ($changed === []) {
            return;
        }

        $message = __('validation.custom.asset.restricted_by_status', ['status' => $status->name]);

        throw ValidationException::withMessages(array_fill_keys($changed, $message));
    }

    /**
     * Aset hasil hibah antar tenant (checkpoint 5.6b): sumber perolehan dan tanggal perolehan terkunci
     * (nilai dan tanggalnya datang dari kebijakan nilai hibah, G-97). Nilai sama lolos tanpa efek; nilai
     * berbeda ditolak. Aset bersumber lain tidak terpengaruh.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    protected function assertGrantLockedFieldsUnchanged(Asset $locked, array $data): void
    {
        if (! $this->rules->isGrantAsset($locked)) {
            return;
        }

        $changed = $this->rules->changedFields($locked, $data, [...AssetEditRules::DATE_FIELDS, ...AssetEditRules::PURCHASE_FIELDS]);

        if ($changed === []) {
            return;
        }

        throw ValidationException::withMessages(array_fill_keys($changed, __('validation.custom.asset.restricted_by_grant')));
    }

    /**
     * Jenis Barang, tanggal perolehan, Divisi, bentuk barang, dan kelompok
     * sumber perolehan. Kelompok pembelian/donasi hanya ditulis bila berubah;
     * berganti sumber mengosongkan data sumber lama seperti finalisasi.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    protected function applyIdentity(Asset $locked, array $data): void
    {
        if ($this->rules->changed($locked, $data, 'master_item_id')) {
            // Penjaga kedua: editor dapat dipanggil dari luar request ini.
            $sameSubcategory = MasterItem::query()
                ->where('master_category_id', $locked->item->master_category_id)
                ->whereKey($data['master_item_id'])->exists();

            if (! $sameSubcategory) {
                throw ValidationException::withMessages(['master_item_id' => __('validation.custom.asset.item_other_subcategory')]);
            }

            $locked->master_item_id = (string) $data['master_item_id'];
        }

        $locked->division_id = (string) $data['division_id'];
        $locked->unit_type = (string) $data['unit_type'];

        foreach (AssetEditRules::DATE_FIELDS as $key) {
            $value = $this->rules->same($data[$key] ?? null, null) ? null : (int) $data[$key];
            $locked->setAttribute($key, $value);
        }

        if (! $this->rules->changedAny($locked, $data, AssetEditRules::PURCHASE_FIELDS)) {
            return;
        }

        $isPurchase = $data['acquisition_source'] === AcquisitionSource::Pembelian->value;
        $blank = fn (mixed $value): ?string => $this->rules->same($value, null) ? null : (string) $value;

        $locked->fill([
            'acquisition_source' => (string) $data['acquisition_source'],
            'invoice_number' => $isPurchase ? $blank($data['invoice_number'] ?? null) : null,
            'purchase_date' => $isPurchase ? $blank($data['purchase_date'] ?? null) : null,
            'mitra_id' => $isPurchase ? $blank($data['mitra_id'] ?? null) : null,
            'donor_id' => $isPurchase ? null : $blank($data['donor_id'] ?? null),
        ]);
    }

    /**
     * Nilai Custom Field: hanya id milik Sub-kategori aset yang ditulis. Nilai
     * kosong membuang barisnya; field nonaktif tidak ada di daftar, jadi
     * nilainya tidak tersentuh.
     *
     * @param  array<string, mixed>  $sent
     */
    protected function syncCustomFields(Asset $locked, array $sent): void
    {
        $existing = $locked->customFieldValues->keyBy('category_custom_field_id');

        foreach ($this->rules->customFieldEntries($locked) as $entry) {
            $id = $entry['field']->id;

            if (! array_key_exists($id, $sent)) {
                continue;
            }

            $value = $this->rules->same($sent[$id], null) ? null : trim((string) $sent[$id]);
            $row = $existing->get($id);

            if ($value === null) {
                $row?->delete();

                continue;
            }

            if ($row === null) {
                $row = new AssetCustomFieldValue(['asset_id' => $locked->id, 'category_custom_field_id' => $id]);
                // Tenant baris anak selalu tenant asetnya (ADR-0001), bukan tebakan konteks.
                $row->tenant_id = $locked->tenant_id;
            }

            $row->value = $value;
            $row->save();
        }
    }

    /**
     * Tambah, hapus, dan jadikan utama. Aset tanpa foto boleh disimpan, tetapi
     * foto TERAKHIR pada kategori Wajib Foto tidak boleh dibuang.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, UploadedFile>  $uploads
     * @param  list<string>  $storedNew  diisi: berkas baru yang harus dibuang bila transaksi gagal
     * @param  list<string>  $removedPaths  diisi: berkas yang dibuang sesudah commit
     * @return bool apakah ada foto ditambahkan
     *
     * @throws ValidationException
     */
    protected function syncPhotos(Asset $locked, array $data, array $uploads, array &$storedNew, array &$removedPaths): bool
    {
        $removeIds = array_values(array_filter((array) ($data['remove_photos'] ?? []), 'is_string'));
        $primary = $data['primary_photo'] ?? null;

        if ($uploads === [] && $removeIds === [] && ! is_string($primary)) {
            return false;
        }

        $current = AssetPhoto::query()->where('asset_id', $locked->id)->orderBy('created_at')->orderBy('id')->get();
        $removed = $current->whereIn('id', $removeIds)->values();
        $kept = $current->reject(fn (AssetPhoto $photo): bool => $removed->contains('id', $photo->id))->values();

        if ($kept->count() + count($uploads) > AssetDraftRules::MAX_PHOTOS) {
            throw ValidationException::withMessages(['photos' => __('validation.custom.asset.photo_limit', ['max' => AssetDraftRules::MAX_PHOTOS])]);
        }

        $requiresPhoto = (bool) ($locked->item->category->effectiveValues()['requires_photo']['value'] ?? false);

        if ($requiresPhoto && $removed->isNotEmpty() && $kept->isEmpty() && $uploads === []) {
            throw ValidationException::withMessages(['remove_photos' => __('validation.custom.asset.photo_last_required')]);
        }

        foreach ($removed as $photo) {
            $removedPaths[] = $photo->path;
            $photo->delete();
        }

        $created = [];

        foreach ($uploads as $index => $file) {
            $path = $file->store('assets/'.$locked->id, 'public');

            if ($path === false) {
                continue;
            }

            $storedNew[] = $path;

            $photo = new AssetPhoto(['asset_id' => $locked->id, 'path' => $path, 'is_primary' => false]);
            $photo->tenant_id = $locked->tenant_id;
            $photo->save();
            $created['new:'.$index] = $photo;
        }

        // Tepat satu foto utama: pilihan petugas bila ada, selain itu yang
        // lama bila masih ada, selain itu foto pertama.
        $all = $kept->concat(array_values($created));
        $chosen = is_string($primary) ? ($created[$primary] ?? $all->firstWhere('id', $primary)) : null;
        $chosen ??= $kept->firstWhere('is_primary', true) ?? $all->first();

        foreach ($all as $photo) {
            $shouldBePrimary = $chosen !== null && $photo->id === $chosen->id;

            if ($photo->is_primary !== $shouldBePrimary) {
                $photo->is_primary = $shouldBePrimary;
                $photo->save();
            }
        }

        return $created !== [];
    }
}
