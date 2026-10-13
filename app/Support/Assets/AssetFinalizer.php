<?php

namespace App\Support\Assets;

use App\Enums\AcquisitionSource;
use App\Enums\TaxGroup;
use App\Exceptions\AssetDraftException;
use App\Exceptions\GiftValuationException;
use App\Models\Asset;
use App\Models\AssetCustomFieldValue;
use App\Models\AssetDraft;
use App\Models\AssetPhoto;
use App\Models\InterTenantTransfer;
use App\Models\MasterItem;
use App\Models\MasterStatus;
use App\Support\Invoice\InvoiceFiles;
use App\Support\Transfers\GiftValuation;
use App\Support\Transfers\GiftValuationResolver;
use App\Support\Transfers\InterTenantGrantReceiver;
use App\Support\Transfers\InterTenantTransferLedger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Finalisasi draft menjadi aset bernomor (SCR-C09, FR-05 tahap 8, BR-109,
 * BR-171), checkpoint 4.2a.
 *
 * Dalam satu transaksi: nomor aset terbit lewat {@see AssetNumberIssuer}
 * (penguncian baris ikut bertahan sampai transaksi selesai), baris aset dibuat
 * dengan status awal Baik, nilai Custom Field dan foto dipindah, lalu draft
 * dihapus. Bila salah satu langkah gagal, seluruhnya batal dan penghitung
 * ikut mundur -- tidak ada nomor kosong karena galat teknis. File foto baru
 * dipindah sesudah transaksi commit, supaya kegagalan database tidak
 * meninggalkan file yang sudah berpindah.
 *
 * Nilai buku sementara sama dengan nilai perolehan; penghitungnya lahir di
 * Fase 9 (batas cakupan Fase 4 butir 2).
 *
 * Draft PENERIMA HIBAH antar tenant (`AssetDraft::isGrant()`, checkpoint 5.6b, ADR-0012, G-97):
 * jalur yang sama, dengan perbedaan yang dijaga di satu tempat. Nilai, tanggal perolehan, umur
 * ekonomis, kelompok pajak, dan sumber perolehan TIDAK dibaca dari isian wizard (diabaikan) melainkan
 * dari {@see GiftValuationResolver} atas potret nilai yang dibawa tenant asal; nomor asal tersimpan di
 * `origin_asset_number`; sumber = `hibah_antar_tenant`; nota, Mitra, dan Donatur kosong; satu unit
 * (bukan Input Massal). Dalam SATU transaksi: Buku dikunci (kunci utama) -> draft dikunci -> penghitung
 * nomor tujuan -> INSERT aset -> langkah `terbit_di_tujuan` + `selesai` berpasangan dan UPDATE Buku
 * ({@see InterTenantTransferLedger::recordGrantReceived()}) -> DELETE draft. Kegagalan di mana pun
 * membatalkan seluruhnya (nomor mundur, Buku tidak berubah, draft tetap).
 */
class AssetFinalizer
{
    public const INITIAL_STATUS_CODE = 'BAIK';

    public function __construct(
        protected AssetDraftRules $rules,
        protected AssetNumberIssuer $issuer,
        protected InvoiceFiles $invoiceFiles,
        protected GiftValuationResolver $giftValuations,
        protected InterTenantTransferLedger $ledger,
        protected InterTenantGrantReceiver $receiver,
    ) {}

    /**
     * Finalisasi satu draft; untuk draft Input Massal mengembalikan aset
     * pertama (gunakan {@see finalizeMany()} untuk seluruhnya).
     *
     * @throws ValidationException bila draft belum lengkap
     */
    public function finalize(AssetDraft $draft, string $userId): Asset
    {
        return $this->finalizeMany($draft, $userId)[0];
    }

    /**
     * Finalisasi draft menjadi satu aset, atau N aset berurutan bila draft
     * Input Massal (SCR-C05, BR-110/111). Seluruh nomor terbit dalam SATU
     * transaksi, jadi berurutan dan tidak ada nomor kosong bila salah satu
     * langkah gagal (NFR-06).
     *
     * Draft dikunci (`FOR UPDATE`) dan dibaca ulang di awal transaksi; validasi
     * finalisasi dijalankan atas isi yang terkunci itu. Dua permintaan untuk
     * draft yang sama jadi berurutan, dan yang kedua menemukan draft sudah
     * tiada lalu ditolak tanpa membuat aset atau menghabiskan nomor. Urutan
     * kunci: draft dulu, baru penghitung nomor (penghitung sudah disiapkan
     * di luar transaksi lewat {@see AssetNumberIssuer::prepare()}).
     *
     * @return non-empty-list<Asset>
     *
     * @throws ValidationException bila draft belum lengkap
     * @throws AssetDraftException bila draft sudah difinalkan atau dihapus lebih dulu
     */
    public function finalizeMany(AssetDraft $draft, string $userId): array
    {
        $this->prepareCounter($draft);

        $copies = [];
        $payload = [];

        $assets = DB::transaction(function () use ($draft, $userId, &$copies, &$payload): array {
            $copies = [];

            // Draft penerima hibah: Buku dikunci LEBIH DULU (kunci utama; id dari kolom draft yang tidak
            // pernah berubah), lalu draft. Sama dengan jalur buka dan buang draft, jadi tak ada siklus.
            $grant = $draft->isGrant() ? $this->lockGrantLedger($draft) : null;

            /** @var AssetDraft|null $locked */
            $locked = AssetDraft::query()->whereKey($draft->getKey())->lockForUpdate()->first();

            if ($locked === null) {
                throw AssetDraftException::alreadyFinalized((string) $draft->getKey());
            }

            if ($grant !== null) {
                // Draft sudah ada (tidak hilang lebih dulu), baru keadaan Buku diperiksa dari baris terkunci.
                $this->ledger->assertAwaitingReceipt($grant);
                $this->receiver->assertReceiverActive($grant);

                if ($grant->to_draft_id !== $locked->id) {
                    // Draft yatim: Buku menunjuk draft lain.
                    throw AssetDraftException::alreadyFinalized((string) $draft->getKey());
                }
            }

            $payload = $locked->payload;
            $this->rules->finalize($payload, grant: $grant !== null)->validate();

            $gift = $grant === null ? null : $this->giftValuation($grant);

            /** @var MasterItem $item */
            $item = $this->rules->activeItem($payload['master_item_id']);
            $subcategory = $item->category;
            $parent = $subcategory->parent;
            $effective = $subcategory->effectiveValues();

            $units = $this->units($payload);
            $count = count($units);
            $price = $this->cents($payload['purchase_price'] ?? null);
            // Biaya lain-lain dibagi rata ke seluruh unit; sisa pembulatan ke unit
            // pertama supaya total tetap persis (BR-115, NFR-16).
            $totalOther = $this->cents($payload['other_costs'] ?? null);
            $shares = $this->shares($totalOther, $count);

            $defaultLife = $effective['default_useful_life_years']['value'];
            $defaultTax = $effective['default_tax_group']['value'];
            $life = $gift === null ? (int) $payload['useful_life_years'] : $gift->usefulLifeYears;
            $tax = $gift === null ? TaxGroup::from((string) $payload['tax_group']) : $gift->taxGroup;
            $isPurchase = $gift === null && $payload['acquisition_source'] === AcquisitionSource::Pembelian->value;

            $created = [];

            foreach ($units as $index => $unit) {
                $otherCosts = $shares[$index];
                $acquisitionValue = $price === null ? null : $this->decimal($price + ($otherCosts ?? 0));

                // Nilai aset: dari isian wizard, atau (hibah) dari resolver kebijakan; pemanggil tidak menulis rumus.
                $values = $gift === null
                    ? [
                        'acquired_day' => (int) $payload['acquired_day'],
                        'acquired_month' => (int) $payload['acquired_month'],
                        'acquired_year' => (int) $payload['acquired_year'],
                        'purchase_price' => $price === null ? null : $this->decimal($price),
                        'other_costs' => $otherCosts === null ? null : $this->decimal($otherCosts),
                        'acquisition_value' => $acquisitionValue,
                        'book_value_accounting' => $acquisitionValue,
                        'book_value_tax' => $acquisitionValue,
                    ]
                    : [
                        'acquired_day' => $gift->acquiredDay,
                        'acquired_month' => $gift->acquiredMonth,
                        'acquired_year' => $gift->acquiredYear,
                        'purchase_price' => $gift->purchasePrice,
                        'other_costs' => $gift->otherCosts,
                        'acquisition_value' => $gift->acquisitionValue,
                        'book_value_accounting' => $gift->bookValueAccounting,
                        'book_value_tax' => $gift->bookValueTax,
                    ];

                $asset = Asset::query()->create([
                    ...$values,
                    'asset_number' => $this->issuer->issue($parent, $values['acquired_year']),
                    'master_item_id' => $item->id,
                    'master_category_id' => $parent->id,
                    'name_note' => $payload['name_note'] ?? null,
                    'brand' => $payload['brand'] ?? null,
                    'model_type' => $payload['model_type'] ?? null,
                    'serial_number' => $unit['serial_number'],
                    'location_id' => $unit['location_id'],
                    'division_id' => $payload['division_id'],
                    'master_status_id' => MasterStatus::query()->where('code', self::INITIAL_STATUS_CODE)->valueOrFail('id'),
                    'is_on_loan' => false,
                    'unit_type' => $payload['unit_type'],
                    'useful_life_years' => $life,
                    'tax_group' => $tax,
                    'useful_life_source' => $life === null || $life === $defaultLife ? Asset::SOURCE_DEFAULT_KATEGORI : Asset::SOURCE_OVERRIDE_MANUAL,
                    'tax_group_source' => $tax === null || $tax === $defaultTax ? Asset::SOURCE_DEFAULT_KATEGORI : Asset::SOURCE_OVERRIDE_MANUAL,
                    'acquisition_source' => $gift === null ? $payload['acquisition_source'] : AcquisitionSource::HibahAntarTenant->value,
                    'origin_asset_number' => $grant?->from_asset_number,
                    'invoice_number' => $isPurchase ? $payload['invoice_number'] : null,
                    'purchase_date' => $isPurchase ? $payload['purchase_date'] : null,
                    'mitra_id' => $isPurchase ? $payload['mitra_id'] : null,
                    'donor_id' => $gift !== null || $isPurchase ? null : ($payload['donor_id'] ?? null),
                    'created_by' => $userId,
                    'updated_by' => $userId,
                ]);

                foreach ($item->category->effectiveCustomFields() as $entry) {
                    $value = $unit['custom_fields'][$entry['field']->id] ?? null;

                    if ($value === null || $value === '') {
                        continue;
                    }

                    AssetCustomFieldValue::query()->create([
                        'asset_id' => $asset->id,
                        'category_custom_field_id' => $entry['field']->id,
                        'value' => (string) $value,
                    ]);
                }

                // Foto disalin ke tiap aset (BR-112: satu foto untuk semua unit).
                foreach ($payload['photos'] ?? [] as $photo) {
                    $target = 'assets/'.$asset->id.'/'.basename($photo['path']);
                    $copies[] = [$photo['path'], $target];

                    AssetPhoto::query()->create([
                        'asset_id' => $asset->id,
                        'path' => $target,
                        'is_primary' => (bool) $photo['is_primary'],
                    ]);
                }

                $sourceInvoice = $gift === null ? ($payload['invoice_path'] ?? null) : null;

                if (is_string($sourceInvoice) && $sourceInvoice !== '' && $this->invoiceFiles->existsForTenant($sourceInvoice, $asset->tenant_id)) {
                    $copy = $this->invoiceFiles->copyForAsset($sourceInvoice, $asset->id, $asset->tenant_id);
                    $asset->update(['invoice_path' => $copy]);
                }

                $created[] = $asset;
            }

            // Hibah: langkah terbit_di_tujuan + selesai dan UPDATE Buku di transaksi yang sama dengan aset
            // baru dan penghapusan draft (kegagalan di sini membatalkan semuanya).
            if ($grant !== null) {
                $this->ledger->recordGrantReceived($grant, $created[0], $userId);
            }

            // Sabuk pengaman: draft yang terkunci harus benar-benar terhapus
            // tepat satu baris.
            if (AssetDraft::query()->whereKey($locked->getKey())->delete() !== 1) {
                throw AssetDraftException::alreadyFinalized((string) $locked->getKey());
            }

            return $created;
        });

        // File foto disalin sesudah transaksi commit, supaya kegagalan database
        // tidak meninggalkan file yang sudah berpindah. Sumbernya dibuang
        // bersama folder draft.
        $disk = Storage::disk('public');

        foreach ($copies as [$from, $to]) {
            $disk->copy($from, $to);
        }

        $disk->deleteDirectory('asset-drafts/'.$draft->id);
        $this->invoiceFiles->releaseIfUnused($payload['invoice_path'] ?? null);

        return $assets;
    }

    /**
     * Kunci baris Buku draft penerima hibah lewat kunci utama (id dari kolom draft, tanpa kunci rentang
     * indeks, G-123). Dipanggil di awal transaksi, SEBELUM draft dan penghitung nomor dikunci; keadaan
     * Buku diperiksa pemanggil sesudah draft terkunci.
     *
     * @throws AssetDraftException bila Buku tidak terlihat (draft yatim)
     */
    protected function lockGrantLedger(AssetDraft $draft): InterTenantTransfer
    {
        /** @var InterTenantTransfer|null $grant */
        $grant = InterTenantTransfer::query()->whereKey($draft->grant_transfer_id)->lockForUpdate()->first();

        if ($grant === null) {
            throw AssetDraftException::alreadyFinalized((string) $draft->getKey());
        }

        return $grant;
    }

    /**
     * Nilai aset baru dari resolver tunggal atas potret nilai catatan Buku; tanggal terima = hari ini WIB
     * saat finalisasi (hanya dipakai opsi B). Tidak berlaku surut.
     *
     * @throws GiftValuationException
     */
    protected function giftValuation(InterTenantTransfer $grant): GiftValuation
    {
        $snapshot = $grant->valuation ?? throw GiftValuationException::forMissingSnapshot($grant->id);

        return $this->giftValuations->resolve($snapshot, FiscalCalendar::today());
    }

    /**
     * Buat baris penghitung Kategori Induk draft (bila belum ada) SEBELUM
     * transaksi, supaya transaksi hanya mengunci baris yang sudah ada (F-3).
     * Draft yang belum lengkap diabaikan di sini; validasi menolaknya nanti.
     */
    protected function prepareCounter(AssetDraft $draft): void
    {
        $itemId = $draft->payload['master_item_id'] ?? null;
        $parent = is_string($itemId) && $itemId !== '' ? $this->rules->activeItem($itemId)?->category?->parent : null;

        if ($parent !== null) {
            $this->issuer->prepare($parent);
        }
    }

    /**
     * Unit yang akan dibuat: satu untuk Input Tunggal, `quantity` untuk Input
     * Massal. Nomor seri dan ruangan per unit dari rincian; ruangan kosong
     * mengikuti ruangan utama draft.
     *
     * @param  array<string, mixed>  $payload
     * @return non-empty-list<array{serial_number: string|null, location_id: string, custom_fields: array<string, string>}>
     */
    public function units(array $payload): array
    {
        if (! isset($payload['quantity'])) {
            return [['serial_number' => $payload['serial_number'] ?? null, 'location_id' => (string) $payload['location_id'], 'custom_fields' => (array) ($payload['custom_fields'] ?? [])]];
        }

        $rows = array_values((array) ($payload['bulk_units'] ?? []));
        $units = [];

        for ($i = 0; $i < max(1, (int) $payload['quantity']); $i++) {
            $row = is_array($rows[$i] ?? null) ? $rows[$i] : [];
            $serial = $row['serial_number'] ?? null;
            $room = $row['location_id'] ?? null;

            $own = array_filter(
                is_array($row['custom_fields'] ?? null) ? $row['custom_fields'] : [],
                fn (mixed $value): bool => is_string($value) && $value !== '',
            );

            $units[] = [
                'serial_number' => is_string($serial) && $serial !== '' ? $serial : null,
                'location_id' => is_string($room) && $room !== '' ? $room : (string) $payload['location_id'],
                // Nilai unit menimpa nilai umum; kosong berarti ikut nilai umum (G-17).
                'custom_fields' => [...(array) ($payload['custom_fields'] ?? []), ...$own],
            ];
        }

        return $units;
    }

    /**
     * Pembagian biaya lain-lain (sen) ke `$count` unit: dibagi rata, sisa
     * pembulatan ke unit pertama. Null bila biaya tidak diisi.
     *
     * @return list<int|null>
     */
    public function shares(?int $total, int $count): array
    {
        if ($total === null) {
            return array_fill(0, $count, null);
        }

        $each = intdiv($total, $count);
        $shares = array_fill(0, $count, $each);
        $shares[0] += $total % $count;

        return $shares;
    }

    /**
     * Nilai uang dalam sen, supaya penjumlahan tidak memakai bilangan pecahan
     * (DD-18: uang tidak pernah FLOAT).
     */
    protected function cents(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        [$whole, $fraction] = array_pad(explode('.', (string) $value, 2), 2, '');

        return ((int) $whole) * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }

    protected function decimal(int $cents): string
    {
        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
