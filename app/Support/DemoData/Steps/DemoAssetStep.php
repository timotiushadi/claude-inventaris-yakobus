<?php

namespace App\Support\DemoData\Steps;

use App\Enums\TaxGroup;
use App\Exceptions\AssetDraftException;
use App\Exceptions\AssetStatusException;
use App\Exceptions\DemoDataException;
use App\Models\Asset;
use App\Models\AssetDraft;
use App\Models\AssetStatusHistory;
use App\Models\MasterCategory;
use App\Models\MasterItem;
use App\Support\Assets\AssetFinalizer;
use App\Support\Assets\AssetStatusChanger;
use App\Support\DemoData\DemoCatalog;
use App\Support\DemoData\DemoLookup;
use App\Support\DemoData\DemoResult;
use App\Support\DemoData\DemoRun;
use App\Support\DemoData\DemoTenantRun;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Aset data contoh dan status awalnya (jalur D, checkpoint D.3d, G-360).
 *
 * Aset dibuat HANYA lewat jalur wizard: draft (`AssetDraft`, dibuat langsung seperti
 * `AssetDraftController::store`) lalu {@see AssetFinalizer::finalizeMany()}, yang membuka transaksinya sendiri,
 * memvalidasi ulang isi draft dengan aturan yang sama dengan layar, dan menerbitkan nomor lewat
 * `AssetNumberIssuer`. Tidak ada `Asset::create` di sini. Input Massal (`quantity`) = SATU draft = satu transaksi
 * dengan nomor berurutan. Aset baru berstatus Baik TANPA riwayat status; riwayat hanya lahir saat
 * {@see AssetStatusChanger::changeManually()} mengubah status. Aset tanpa foto (Q8). Nilai buku = nilai
 * perolehan (rumus penyusutan baru di Fase 9). `created_at` tidak dipalsukan; hanya tanggal perolehan yang
 * mundur.
 *
 * Idempotensi: kunci aset = `name_note` persis (berpenanda {@see DemoCatalog::MARKER}); jumlah yang ada harus
 * 0 (dibuat) atau persis jumlah rencana (dilewati). Draft yang gagal difinalkan SELALU dibuang (tidak boleh
 * tersisa di daftar Draft), lalu galatnya dilempar ulang; draft berpenanda yang tertinggal karena proses mati
 * (tidak sempat lewat jalur pengecualian) dibuang di awal tahap ({@see self::discardOrphanDrafts()}). Status diubah
 * hanya bila aset masih berstatus Baik DAN perubahan rencana itu belum pernah tercatat (catatan berpenanda yang
 * sama); aset yang sudah berstatus rencana, sudah diubah petugas, atau sudah punya catatan itu dibiarkan.
 *
 * @phpstan-import-type AssetSpec from DemoCatalog
 * @phpstan-import-type StatusSpec from DemoCatalog
 */
final class DemoAssetStep implements DemoStep
{
    public function __construct(
        private readonly AssetFinalizer $finalizer,
        private readonly AssetStatusChanger $statusChanger,
        private readonly DemoLookup $lookup,
    ) {}

    public function name(): string
    {
        return 'aset';
    }

    public function run(DemoTenantRun $tenant, DemoRun $demo, DemoResult $result): void
    {
        $this->discardOrphanDrafts($tenant);

        foreach ($tenant->spec['assets'] as $spec) {
            $this->ensureAsset($tenant, $spec, $result);
        }

        foreach ($tenant->spec['assets'] as $spec) {
            if ($spec['status'] !== null) {
                $this->ensureStatus($tenant, $spec, $spec['status'], $result);
            }
        }
    }

    /**
     * @param  AssetSpec  $spec
     */
    private function ensureAsset(DemoTenantRun $tenant, array $spec, DemoResult $result): void
    {
        $code = $tenant->code();
        $expected = $spec['quantity'] ?? 1;
        $existing = Asset::query()->where('name_note', $spec['note'])->orderBy('asset_number')->get();

        if ($existing->isNotEmpty()) {
            if ($existing->count() !== $expected) {
                throw DemoDataException::stepFailed($code, 'aset', $spec['note'], "ada {$existing->count()} aset berketerangan sama, rencana {$expected}");
            }

            $tenant->assets[$spec['key']] = array_values($existing->all());
            $result->existing($code, 'aset', $expected);

            return;
        }

        $draft = new AssetDraft([
            'master_item_id' => $this->item($tenant, $spec)->id,
            'payload' => $this->payload($tenant, $spec),
            'created_by' => $tenant->actor->id,
        ]);
        $draft->save();

        try {
            $created = $this->finalizer->finalizeMany($draft, $tenant->actor->id);
        } catch (ValidationException $e) {
            $this->discard($draft);

            throw DemoDataException::stepFailed($code, 'aset', $spec['note'], implode(' ', $e->validator->errors()->all()));
        } catch (AssetDraftException $e) {
            $this->discard($draft);

            throw DemoDataException::stepFailed($code, 'aset', $spec['note'], $e->getMessage());
        } catch (Throwable $e) {
            $this->discard($draft);

            throw $e;
        }

        $tenant->assets[$spec['key']] = $created;
        $result->created($code, 'aset', count($created));
    }

    /**
     * @param  StatusSpec  $plan
     * @param  AssetSpec  $spec
     */
    private function ensureStatus(DemoTenantRun $tenant, array $spec, array $plan, DemoResult $result): void
    {
        $code = $tenant->code();
        $asset = $tenant->asset($spec['key'])->refresh();
        $target = $this->lookup->status($plan['code']) ?? throw DemoDataException::stepFailed($code, 'status', $spec['note'], "status {$plan['code']} tidak ada");
        $initial = $this->lookup->status(AssetFinalizer::INITIAL_STATUS_CODE);

        // Perubahan status rencana yang SUDAH tercatat (catatan berpenanda yang sama pada aset ini) tidak diulang,
        // juga bila petugas kemudian mengembalikan aset itu ke Baik.
        if (AssetStatusHistory::query()->where('asset_id', $asset->id)->where('note', $plan['note'])->exists()) {
            $result->existing($code, 'riwayat_status');

            return;
        }

        // Hanya aset yang masih di status awal diubah; yang sudah berstatus rencana atau diubah petugas dibiarkan.
        if ($asset->master_status_id !== $initial?->id) {
            $result->existing($code, 'riwayat_status');

            return;
        }

        try {
            $this->statusChanger->changeManually($asset, $target, $tenant->actor, $plan['note']);
        } catch (AssetStatusException $e) {
            throw DemoDataException::stepFailed($code, 'status', $spec['note'], $e->getMessage());
        }

        $result->created($code, 'riwayat_status');
    }

    /**
     * @param  AssetSpec  $spec
     */
    private function item(DemoTenantRun $tenant, array $spec): MasterItem
    {
        return $tenant->items[$spec['item']] ?? throw DemoDataException::stepFailed($tenant->code(), 'aset', $spec['note'], "Jenis Barang {$spec['item']} belum dipetakan");
    }

    /**
     * Isi draft SAMA bentuknya dengan hasil wizard (kunci di `AssetDraftRules::finalize()`). Umur ekonomis dan
     * Kelompok Pajak diambil dari nilai berlaku kategori ({@see MasterCategory::effectiveValues()}),
     * jadi aset berstatus "bawaan kategori" seperti isian petugas yang tidak diubah.
     *
     * @param  AssetSpec  $spec
     * @return array<string, mixed>
     */
    private function payload(DemoTenantRun $tenant, array $spec): array
    {
        $code = $tenant->code();
        $note = $spec['note'];
        $item = $this->item($tenant, $spec);
        $effective = $item->category->effectiveValues();
        $life = $effective['default_useful_life_years']['value'];
        $tax = $effective['default_tax_group']['value'];

        if (! is_int($life) || ! $tax instanceof TaxGroup) {
            throw DemoDataException::stepFailed($code, 'aset', $note, 'kategori tanpa umur ekonomis atau Kelompok Pajak bawaan');
        }

        $room = $tenant->room($spec['room']);
        $division = $this->lookup->division($spec['division']) ?? throw DemoDataException::stepFailed($code, 'aset', $note, "Divisi {$spec['division']} tidak ada");
        $date = (string) $spec['date'];
        $isPurchase = $spec['source'] === 'pembelian';

        $supplier = null;
        $donor = null;

        if ($isPurchase) {
            $supplier = $this->lookup->partner(DemoCatalog::SUPPLIER_NAME) ?? throw DemoDataException::stepFailed($code, 'aset', $note, 'Mitra Supplier '.DemoCatalog::SUPPLIER_NAME.' tidak ada');
        } else {
            $donor = $this->lookup->donor($spec['donor']) ?? throw DemoDataException::stepFailed($code, 'aset', $note, "Donatur {$spec['donor']} tidak ada");
        }

        $payload = [
            'master_item_id' => $item->id,
            'name_note' => $note,
            'brand' => $spec['brand'],
            'model_type' => $spec['model'],
            'serial_number' => null,
            'acquired_day' => (int) substr($date, 8, 2),
            'acquired_month' => (int) substr($date, 5, 2),
            'acquired_year' => (int) substr($date, 0, 4),
            'location_id' => $room->id,
            'division_id' => $division->id,
            'unit_type' => $spec['unit'],
            'purchase_price' => $spec['price'],
            'other_costs' => $spec['other_costs'],
            'useful_life_years' => $life,
            'tax_group' => $tax->value,
            'acquisition_source' => $spec['source'],
            'invoice_number' => $isPurchase ? $spec['invoice'] : null,
            'purchase_date' => $isPurchase ? $date : null,
            'mitra_id' => $supplier?->id,
            'donor_id' => $donor?->id,
            'custom_fields' => [],
        ];

        if ($spec['quantity'] !== null) {
            $payload['quantity'] = $spec['quantity'];
        }

        return $payload;
    }

    /**
     * Buang draft data contoh yang tertinggal bila jalan sebelumnya mati di antara menyimpan draft dan finalisasi
     * (jalur pengecualian di {@see self::ensureAsset()} tidak sempat berjalan). Yang dibuang HANYA draft milik pelaku
     * ini yang keterangan asetnya berpenanda {@see DemoCatalog::MARKER}: draft biasa pelaku, draft orang lain, dan
     * draft hibah tidak pernah disentuh. Dijalankan SEBELUM draft baru dibuat; tanpa yatim tidak ada tulisan.
     */
    private function discardOrphanDrafts(DemoTenantRun $tenant): void
    {
        $orphans = AssetDraft::query()
            ->where('created_by', $tenant->actor->id)
            ->whereNull('grant_transfer_id')
            ->get()
            ->filter(fn (AssetDraft $draft): bool => str_starts_with((string) ($draft->payload['name_note'] ?? ''), DemoCatalog::MARKER));

        foreach ($orphans as $orphan) {
            $this->discard($orphan);
        }
    }

    /**
     * Buang draft yang gagal difinalkan supaya tidak tersisa di daftar Draft. Kegagalan membuang tidak
     * boleh menutupi galat aslinya.
     */
    private function discard(AssetDraft $draft): void
    {
        try {
            $draft->delete();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
