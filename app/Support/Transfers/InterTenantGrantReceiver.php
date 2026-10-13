<?php

namespace App\Support\Transfers;

use App\Enums\AcquisitionSource;
use App\Enums\InterTenantTransferStatus;
use App\Enums\InterTenantTransferType;
use App\Exceptions\GiftValuationException;
use App\Exceptions\InterTenantGrantException;
use App\Models\AssetDraft;
use App\Models\InterTenantTransfer;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Assets\AssetFinalizer;
use App\Support\Assets\FiscalCalendar;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Pengatur proses Hibah Antar Tenant SISI TUJUAN: Terima Hibah (SCR-F13 menuju SCR-C04), ADR-0012,
 * BR-145, G-171, G-176 butir 9e, checkpoint 5.6b. TenantContext = tenant TUJUAN. Ledger tetap
 * satu-satunya penulis Buku dan langkah ({@see InterTenantTransferLedger}); penulis aset baru adalah
 * {@see AssetFinalizer} (finalisasi draft hibah); kelas ini memegang pembukaan dan pembuangan draft
 * penerima serta bahan baca F13. Tujuan TIDAK membaca aset asal (BR-145): semua dari Buku dan potret nilai.
 *
 * Urutan kunci baku sisi tujuan (default arsitek, belum dikonfirmasi pemilik; menyimpang dari rencana
 * "draft -> Buku" agar tidak berlawanan dengan jalur buka draft): Buku (X lewat kunci utama; id dicari
 * dari `transfer_number` TANPA kunci, G-123) -> draft (X) -> penghitung nomor tujuan (X) -> INSERT aset
 * -> langkah -> UPDATE Buku -> DELETE draft. Buka draft: Buku -> INSERT draft. Buang draft: Buku -> draft.
 * Semua jalur sisi tujuan memegang Buku lebih dulu, jadi tidak ada siklus antar mereka.
 *
 * Draft penerima: baris `asset_drafts` ber-`grant_transfer_id`; isian nilai, tanggal perolehan, umur,
 * kelompok pajak, dan sumber perolehan di payload-nya DIABAIKAN (nilai datang dari
 * {@see GiftValuationResolver}); tanpa Jenis Barang, Ruangan, dan Divisi (petugas tujuan memilih sendiri).
 */
class InterTenantGrantReceiver
{
    /** Kunci payload draft hibah yang dijaga server dan dipertahankan di tiap simpan wizard. */
    public const PAYLOAD_MARKERS = ['acquisition_source', 'origin_asset_number', 'origin_item_description'];

    /** Isian wizard yang tidak berlaku bagi draft hibah dan dibuang saat simpan. */
    public const IGNORED_PAYLOAD_KEYS = [
        'acquired_day', 'acquired_month', 'acquired_year', 'purchase_price', 'other_costs', 'useful_life_years',
        'tax_group', 'invoice_number', 'purchase_date', 'mitra_id', 'donor_id', 'quantity', 'bulk_units',
    ];

    public function __construct(
        protected TenantContext $context,
        protected InterTenantTransferLedger $ledger,
        protected GiftValuationResolver $valuations,
    ) {}

    /**
     * Hibah yang menunggu diterima tenant aktif (SCR-F13): jenis Hibah, tujuan = tenant aktif, status
     * Ditutup di Asal. Tertua di atas. Langkah dimuat sekali (bukan N+1) untuk tanggal Ditutup di Asal.
     *
     * @return Collection<int, InterTenantTransfer>
     */
    public function listIncoming(): Collection
    {
        return InterTenantTransfer::query()
            ->where('type', InterTenantTransferType::Hibah->value)
            ->where('to_tenant_id', $this->context->id())
            ->where('status', InterTenantTransferStatus::DitutupDiAsal->value)
            ->with(['steps' => fn ($steps) => $steps->select(['id', 'inter_tenant_transfer_id', 'step', 'occurred_at'])])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * Catatan Buku hibah yang MENUJU tenant aktif menurut nomor perpindahannya, atau null (asal, tenant
     * ketiga, Pinjam, atau tidak ada). Dibaca TANPA kunci; dipakai pengikat rute `{incoming}`.
     */
    public function findIncoming(string $transferNumber): ?InterTenantTransfer
    {
        return InterTenantTransfer::query()
            ->where('type', InterTenantTransferType::Hibah->value)
            ->where('to_tenant_id', $this->context->id())
            ->where('transfer_number', $transferNumber)
            ->first();
    }

    /**
     * Tombol Terima: buka draft Input Tunggal untuk hibah ini. Idempoten: bila draft penerimaan sudah
     * ada, draft yang SAMA dikembalikan (dua penerima bersamaan mendapat satu draft); bila draft
     * sebelumnya dibuang, draft baru dibuat dan `to_draft_id` ditimpa. Tenant penerima harus aktif.
     *
     * @throws InterTenantGrantException
     * @throws GiftValuationException konfigurasi kebijakan nilai salah (gagal sebelum petugas mengisi wizard)
     */
    public function openDraft(InterTenantTransfer $transfer, User $by): AssetDraft
    {
        $this->valuations->policy();

        return DB::transaction(function () use ($transfer, $by): AssetDraft {
            /** @var InterTenantTransfer $locked */
            $locked = InterTenantTransfer::query()->whereKey($transfer->getKey())->lockForUpdate()->firstOrFail();

            $this->ledger->assertAwaitingReceipt($locked);
            $this->assertReceiverActive($locked);

            $existing = AssetDraft::query()->where('grant_transfer_id', $locked->id)->first();

            if ($existing !== null) {
                $this->ledger->recordGrantDraftOpened($locked, $existing);

                return $existing;
            }

            // Gagal SEBELUM petugas mengisi wizard bila nilai hibah tidak dapat dihitung (potret hilang,
            // tanggal tidak lengkap, kelompok pajak tak dikenal): bukan di tombol Finalkan.
            $this->previewValuation($locked);

            $draft = new AssetDraft([
                'payload' => [
                    'acquisition_source' => AcquisitionSource::HibahAntarTenant->value,
                    'origin_asset_number' => $locked->from_asset_number,
                    'origin_item_description' => $locked->item_description,
                ],
                'created_by' => $by->id,
            ]);
            $draft->grant_transfer_id = $locked->id;

            try {
                $draft->save();
            } catch (UniqueConstraintViolationException) {
                // Lapis terakhir (UNIQUE `asset_drafts_grant_transfer_unique`): draft untuk hibah ini sudah ada,
                // jadi yang ada dikembalikan; tanpa baris yang terbaca, hibah dianggap tidak lagi menunggu (409).
                $existing = AssetDraft::query()->where('grant_transfer_id', $locked->id)->first()
                    ?? throw InterTenantGrantException::notAwaitingReceipt($locked->id);
                $this->ledger->recordGrantDraftOpened($locked, $existing);

                return $existing;
            }

            $this->ledger->recordGrantDraftOpened($locked, $draft);

            return $draft;
        }, 1);
    }

    /**
     * Buang draft penerima TANPA finalisasi dan kosongkan `to_draft_id` di Buku (satu transaksi), supaya
     * baris tidak Tertahan selamanya. Draft yang sudah tidak ada (difinalkan atau dibuang lebih dulu) dibiarkan
     * (idempoten). Berkas foto draft dibuang pemanggil, HANYA bila hasilnya true (draft benar-benar dihapus
     * di sini); false berarti folder fotonya mungkin sudah dipindah ke aset oleh finalisasi.
     */
    public function discardDraft(AssetDraft $draft): bool
    {
        if (! $draft->isGrant()) {
            return (bool) $draft->delete();
        }

        return DB::transaction(function () use ($draft): bool {
            // Buku lebih dulu, lalu draft: urutan yang sama dengan buka draft dan finalisasi.
            $locked = InterTenantTransfer::query()->whereKey($draft->grant_transfer_id)->lockForUpdate()->first();
            $lockedDraft = AssetDraft::query()->whereKey($draft->getKey())->lockForUpdate()->first();

            if ($lockedDraft === null) {
                return false;
            }

            AssetDraft::discardingGrant(fn () => $lockedDraft->delete());

            if ($locked !== null && $locked->to_draft_id === $lockedDraft->id) {
                $this->ledger->recordGrantDraftDiscarded($locked);
            }

            return true;
        }, 1);
    }

    /**
     * Nilai aset baru menurut kebijakan yang berlaku, untuk pratinjau layar (baca-saja, tanpa menulis).
     * Pemanggil tidak menulis rumus (G-97). Tanggal terima = hari ini WIB.
     *
     * @throws GiftValuationException
     */
    public function previewValuation(InterTenantTransfer $transfer): GiftValuation
    {
        $snapshot = $transfer->valuation ?? throw GiftValuationException::forMissingSnapshot($transfer->id);

        return $this->valuations->resolve($snapshot, FiscalCalendar::today());
    }

    /**
     * Tenant penerima (tenant aktif = tujuan) harus aktif: tenant nonaktif menunggu (G-171 butir 9).
     *
     * @throws InterTenantGrantException
     */
    public function assertReceiverActive(InterTenantTransfer $transfer): void
    {
        $active = Tenant::query()->whereKey($transfer->to_tenant_id)->where('is_active', true)->exists();

        if (! $active) {
            throw InterTenantGrantException::receiverTenantInactive($transfer->id);
        }
    }
}
