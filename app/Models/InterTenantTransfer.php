<?php

namespace App\Models;

use App\Enums\GrantBaStatus;
use App\Enums\InterTenantTransferSide;
use App\Enums\InterTenantTransferStatus;
use App\Enums\InterTenantTransferType;
use App\Exceptions\InterTenantTransferException;
use App\Models\Builders\InterTenantTransferBuilder;
use App\Models\Concerns\InvolvesTwoTenants;
use App\Support\Tenancy\TenantContext;
use App\Support\Transfers\InterTenantTransferLedger;
use App\Support\Transfers\TransferLedgerState;
use Closure;
use Database\Factories\InterTenantTransferFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;

/**
 * Catatan Buku Perpindahan Antar Tenant (BR-175, DD-50, ADR-0012, G-152..G-161),
 * checkpoint 5.5a. Transaksi DUA SISI: satu baris menyangkut tenant asal
 * (`from_tenant_id`) dan tenant tujuan (`to_tenant_id`), terlihat oleh keduanya lewat
 * {@see Scopes\TransferLedgerSideScope} (lewat trait {@see InvolvesTwoTenants}). Bukan
 * data induk bersama: satu-satunya penulis adalah {@see InterTenantTransferLedger}.
 *
 * Pinjam (peminjaman ke Peminjam "Internal", 5.5a), Hibah sisi asal (5.6a: kolom, penjaga,
 * dan penulis `InterTenantGrantor`), dan Hibah sisi tujuan (5.6b: `InterTenantGrantReceiver` lewat Ledger). Ruangan disimpan sebagai teks cuplikan saat kejadian. "Tertahan"
 * tampilan turunan ({@see TransferLedgerState}), bukan status.
 *
 * Penjaga: kolom identitas tidak pernah berubah (BR-20); kolom proses
 * ({@see self::PROCESS_COLUMNS}) hanya berubah di dalam {@see self::unlocking()}
 * DAN hanya oleh sisi pemiliknya (checkpoint 5.6a, G-171: {@see self::ORIGIN_COLUMNS},
 * {@see self::DESTINATION_COLUMNS}, peta transisi di {@see InterTenantTransferStatus}); kolom
 * hibah hanya berubah menurut tahapnya (lihat {@see self::guardUpdate()}); hapus ditolak; update/hapus massal ditolak seluruhnya oleh
 * {@see InterTenantTransferBuilder}. Yang tetap lolos: `saveQuietly`/`withoutEvents`,
 * `DB::table()`, dan `truncate`; ditutup lewat review. `from_tenant_id <> to_tenant_id`
 * ditegakkan di event `creating` (trait), BUKAN CHECK database (hasil percobaan 5.5a).
 *
 * Relasi {@see self::fromAsset()}, {@see self::toAsset()}, dan {@see self::loan()}
 * menunjuk model ber-`TenantScope`: hanya terbaca di sisi pemilik asetnya dan menghasilkan
 * null di sisi lawan. JANGAN dipakai membangun payload sisi tujuan (G-159, BR-145).
 *
 * @property string $id
 * @property string $transfer_number
 * @property InterTenantTransferType $type
 * @property InterTenantTransferStatus $status selalu sama dengan langkah terakhir
 * @property string $from_tenant_id
 * @property string $to_tenant_id
 * @property string $from_asset_id
 * @property string|null $to_asset_id
 * @property string|null $to_draft_id tanpa kunci asing (G-155)
 * @property string|null $asset_loan_id
 * @property string $from_asset_number
 * @property string|null $to_asset_number
 * @property string $from_room_text teks cuplikan saat kejadian
 * @property string|null $to_room_text kosong untuk Pinjam
 * @property string $item_description
 * @property string|null $note
 * @property string|null $ba_number nomor BA Hibah, diketik saat unggah BA final
 * @property GrantBaStatus|null $ba_status draft sejak diajukan, final sesudah unggah; kosong untuk Pinjam
 * @property string|null $document_path berkas BA final (sisi asal saja, tidak pernah ke tujuan)
 * @property string|null $cancel_reason alasan batal hibah (sisi asal saja)
 * @property-read string|null $open_grant_asset_id kolom turunan; tidak pernah ditulis
 * @property string $created_by
 * @property Carbon|null $backfilled_at terisi hanya untuk baris hasil isi mundur
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Tenant $fromTenant
 * @property-read Tenant $toTenant
 * @property-read Asset|null $fromAsset
 * @property-read Asset|null $toAsset
 * @property-read AssetLoan|null $loan
 * @property-read User $creator
 * @property-read Collection<int, InterTenantTransferStep> $steps
 * @property-read InterTenantGrantValuation|null $valuation
 */
#[Fillable([
    'transfer_number', 'type', 'status', 'from_tenant_id', 'to_tenant_id', 'from_asset_id', 'to_asset_id',
    'to_draft_id', 'asset_loan_id', 'from_asset_number', 'to_asset_number', 'from_room_text', 'to_room_text',
    'item_description', 'note', 'ba_number', 'ba_status', 'document_path', 'cancel_reason', 'created_by', 'backfilled_at',
])]
class InterTenantTransfer extends Model
{
    /** @use HasFactory<InterTenantTransferFactory> */
    use HasFactory, HasUuids, InvolvesTwoTenants;

    protected $table = 'inter_tenant_transfers';

    /**
     * Peringkat langkah untuk ORDER BY; salinan literal dari InterTenantTransferStatus::sequenceRank().
     */
    public const STEP_RANK_SQL = "case step when 'diajukan' then 1 when 'berjalan' then 2 when 'dikembalikan' then 3 when 'ditutup_di_asal' then 4 when 'terbit_di_tujuan' then 5 when 'selesai' then 6 when 'dibatalkan' then 7 else 99 end";

    /**
     * Kolom yang boleh diubah SISI ASAL pada Hibah (G-171): status (ke ditutup_di_asal atau
     * dibatalkan), kolom BA, alasan batal, serta ruangan asal dan uraian yang diperbarui saat
     * BA final. Pada Pinjam sisi asal hanya boleh mengubah `status`.
     *
     * @var list<string>
     */
    public const ORIGIN_COLUMNS = ['status', 'ba_number', 'ba_status', 'document_path', 'cancel_reason', 'from_room_text', 'item_description'];

    /**
     * Kolom yang boleh diubah SISI TUJUAN pada Hibah (G-171): status (ke selesai) dan kolom
     * hasil Terima Hibah. Pinjam tidak punya penulis sisi tujuan.
     *
     * @var list<string>
     */
    public const DESTINATION_COLUMNS = ['status', 'to_asset_id', 'to_asset_number', 'to_draft_id', 'to_room_text'];

    /**
     * Kolom yang berubah sepanjang hidup catatan (gabungan kedua sisi); hanya di dalam
     * {@see self::unlocking()}. Semua kolom lain (identitas) tidak pernah berubah setelah
     * dicatat. Sisi mana yang boleh mengubah kolom mana diatur {@see self::guardUpdate()}.
     *
     * @var list<string>
     */
    public const PROCESS_COLUMNS = [
        'status', 'ba_number', 'ba_status', 'document_path', 'cancel_reason', 'from_room_text', 'item_description',
        'to_asset_id', 'to_asset_number', 'to_draft_id', 'to_room_text',
    ];

    /**
     * @var list<string>
     */
    protected static array $unlockedColumns = [];

    /**
     * Benar hanya selama {@see self::performUpdate()} berjalan untuk simpan instans.
     * Satu-satunya pengecualian {@see InterTenantTransferBuilder::update()} (pola
     * `AssetLoan`): update massal di luar simpan instans ditolak, juga di dalam
     * closure `unlocking()`.
     */
    protected static bool $performingUpdate = false;

    protected static function booted(): void
    {
        static::updating(function (InterTenantTransfer $transfer): void {
            $changed = array_values(array_diff(array_keys($transfer->getDirty()), ['updated_at']));

            foreach ($changed as $column) {
                if (! in_array($column, self::PROCESS_COLUMNS, true)) {
                    throw InterTenantTransferException::identityImmutable($column);
                }
            }

            foreach ($changed as $column) {
                if (! self::isUnlocked($column)) {
                    throw InterTenantTransferException::guardedColumn($column);
                }
            }

            if ($changed === []) {
                throw InterTenantTransferException::noColumnChanged();
            }

            $transfer->guardUpdate($changed);
        });

        // Catatan hanya-tambah (BR-20).
        static::deleting(function (): void {
            throw InterTenantTransferException::cannotDelete();
        });
    }

    /**
     * Hanya tenant ASAL yang membuat induk (ADR-0012 butir 5; langkah sisi tujuan ditulis
     * lewat {@see InterTenantTransferStep}, bukan induk baru).
     */
    protected function assertCreatableBy(string $activeTenantId): void
    {
        $this->assertCreatedByOriginTenant($activeTenantId);
    }

    /**
     * Penjaga `updating` yang sadar sisi dan tahap (checkpoint 5.6a, G-171). Dipanggil sesudah
     * pemeriksaan identitas dan `unlocking()`. Urutan: peta transisi dan status akhir (berlaku
     * juga saat konteks tenant dilewati), lalu, bila tidak `isBypassed()`, sisi tenant aktif
     * (kolom yang boleh diubahnya dan pemilik langkah status), lalu invarian hibah.
     * Perilaku Pinjam: sisi asal hanya `status`, maju sesuai peta.
     *
     * @param  list<string>  $changed
     *
     * @throws InterTenantTransferException
     */
    protected function guardUpdate(array $changed): void
    {
        $type = $this->type;
        $original = $this->getOriginal('status');
        $original = $original instanceof InterTenantTransferStatus ? $original : InterTenantTransferStatus::from((string) $original);
        $statusChanged = in_array('status', $changed, true);

        if ($original->isTerminal($type)) {
            throw InterTenantTransferException::terminalRecord($original);
        }

        if ($statusChanged && ! in_array($this->status, $original->allowedNext($type), true)) {
            throw InterTenantTransferException::invalidTransition($original, $this->status);
        }

        $context = app(TenantContext::class);

        if (! $context->isBypassed()) {
            $side = $this->sideOf($context->idOrNull());

            if ($side === null) {
                throw InterTenantTransferException::notAParty();
            }

            $writable = match ($side) {
                InterTenantTransferSide::Asal => $type === InterTenantTransferType::Hibah ? self::ORIGIN_COLUMNS : ['status'],
                InterTenantTransferSide::Tujuan => $type === InterTenantTransferType::Hibah ? self::DESTINATION_COLUMNS : [],
            };

            foreach ($changed as $column) {
                if (! in_array($column, $writable, true)) {
                    throw InterTenantTransferException::columnNotWritableBySide($column, $side);
                }
            }

            if ($statusChanged && $this->status->writerSide($type) !== $side) {
                throw InterTenantTransferException::statusNotWritableBySide($this->status, $side);
            }
        }

        if ($type === InterTenantTransferType::Hibah) {
            $this->guardGrantInvariants($changed, $original, $statusChanged);
        }
    }

    /**
     * Invarian hibah yang tidak bergantung pada siapa penulisnya: kolom BA hanya berubah bersama
     * status ditutup_di_asal; ruangan/uraian hanya selama Diajukan; BA hanya sekali; Ditutup di Asal
     * butuh BA final lengkap; Dibatalkan butuh alasan dan alasan hanya bersama Dibatalkan;
     * hasil Terima Hibah hanya selama Ditutup di Asal dan Selesai butuh aset tujuan; `to_asset_id` harus
     * aset milik `to_tenant_id` (S2, checkpoint 5.6b).
     *
     * @param  list<string>  $changed
     *
     * @throws InterTenantTransferException
     */
    private function guardGrantInvariants(array $changed, InterTenantTransferStatus $original, bool $statusChanged): void
    {
        $touches = fn (array $columns): bool => array_intersect($columns, $changed) !== [];

        // Kolom BA hanya berubah BERSAMA langkah BA final (status menjadi ditutup_di_asal).
        if ($touches(['ba_number', 'ba_status', 'document_path']) && ! ($statusChanged && $this->status === InterTenantTransferStatus::DitutupDiAsal)) {
            throw InterTenantTransferException::grantRuleViolated('kolom BA hanya berubah bersama status ditutup_di_asal');
        }

        // Ruangan asal dan uraian boleh diperbarui selama Diajukan (juga tanpa langkah BA final).
        if ($touches(['from_room_text', 'item_description']) && $original !== InterTenantTransferStatus::Diajukan) {
            throw InterTenantTransferException::grantRuleViolated('ruangan asal dan uraian hanya berubah selama Diajukan');
        }

        if ($touches(['to_asset_id', 'to_asset_number', 'to_draft_id', 'to_room_text']) && $original !== InterTenantTransferStatus::DitutupDiAsal) {
            throw InterTenantTransferException::grantRuleViolated('hasil Terima Hibah hanya ditulis selama Ditutup di Asal');
        }

        // S2 (G-174 butir 12): aset hasil hibah harus milik TENANT TUJUAN. Hanya kolom `tenant_id` yang dibaca
        // (tanpa scope tenant, karena tenant aktif tujuan memang pemiliknya; tenant lain tidak pernah lolos).
        if (in_array('to_asset_id', $changed, true) && $this->to_asset_id !== null
            && Asset::query()->withoutGlobalScopes()->whereKey($this->to_asset_id)->value('tenant_id') !== $this->to_tenant_id) {
            throw InterTenantTransferException::grantRuleViolated('aset hasil hibah harus milik tenant tujuan');
        }

        if (in_array('document_path', $changed, true) && $this->getOriginal('document_path') !== null) {
            throw InterTenantTransferException::grantRuleViolated('BA final hanya diunggah sekali');
        }

        if (in_array('ba_status', $changed, true) && $this->ba_status !== GrantBaStatus::Final) {
            throw InterTenantTransferException::grantRuleViolated('ba_status hanya berubah menjadi final');
        }

        if (in_array('cancel_reason', $changed, true) && $this->status !== InterTenantTransferStatus::Dibatalkan) {
            throw InterTenantTransferException::grantRuleViolated('alasan batal hanya ditulis bersama status dibatalkan');
        }

        if (! $statusChanged) {
            return;
        }

        if ($this->status === InterTenantTransferStatus::DitutupDiAsal
            && ($this->ba_status !== GrantBaStatus::Final || blank($this->ba_number) || blank($this->document_path))) {
            throw InterTenantTransferException::grantRuleViolated('Ditutup di Asal butuh BA final lengkap (status final, nomor, berkas)');
        }

        if ($this->status === InterTenantTransferStatus::Dibatalkan && blank($this->cancel_reason)) {
            throw InterTenantTransferException::grantRuleViolated('batal butuh alasan');
        }

        if ($this->status === InterTenantTransferStatus::Selesai && ($this->to_asset_id === null || blank($this->to_asset_number))) {
            throw InterTenantTransferException::grantRuleViolated('Selesai butuh aset tujuan (id dan nomor)');
        }
    }

    /**
     * Sisi tenant tertentu pada catatan ini, atau null bila bukan salah satu pihak.
     */
    public function sideOf(?string $tenantId): ?InterTenantTransferSide
    {
        return match (true) {
            $tenantId === null => null,
            $tenantId === $this->from_tenant_id => InterTenantTransferSide::Asal,
            $tenantId === $this->to_tenant_id => InterTenantTransferSide::Tujuan,
            default => null,
        };
    }

    /**
     * Membuka kolom proses selama `$callback` berjalan. Hanya untuk
     * {@see InterTenantTransferLedger}. Aman berlapis dan saat pengecualian.
     *
     * @template TReturn
     *
     * @param  list<string>  $columns
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     *
     * @throws InterTenantTransferException
     */
    public static function unlocking(array $columns, Closure $callback): mixed
    {
        foreach ($columns as $column) {
            if (! in_array($column, self::PROCESS_COLUMNS, true)) {
                throw InterTenantTransferException::unknownUnlockColumn($column);
            }
        }

        $previous = self::$unlockedColumns;
        self::$unlockedColumns = array_values(array_unique([...$previous, ...$columns]));

        try {
            return $callback();
        } finally {
            self::$unlockedColumns = $previous;
        }
    }

    /**
     * @param  EloquentBuilder<static>  $query
     */
    protected function performUpdate(EloquentBuilder $query)
    {
        $previous = self::$performingUpdate;
        self::$performingUpdate = true;

        try {
            return parent::performUpdate($query);
        } finally {
            self::$performingUpdate = $previous;
        }
    }

    /**
     * Apakah UPDATE yang sedang berjalan berasal dari simpan instans model.
     */
    public static function isPerformingUpdate(): bool
    {
        return self::$performingUpdate;
    }

    /**
     * Apakah kolom proses sedang dibuka oleh penulis resmi.
     */
    public static function isUnlocked(string $column): bool
    {
        return in_array($column, self::$unlockedColumns, true);
    }

    /**
     * @param  Builder  $query
     * @return InterTenantTransferBuilder<InterTenantTransfer>
     */
    public function newEloquentBuilder($query): InterTenantTransferBuilder
    {
        return new InterTenantTransferBuilder($query);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => InterTenantTransferType::class,
            'status' => InterTenantTransferStatus::class,
            'ba_status' => GrantBaStatus::class,
            'backfilled_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<InterTenantTransferStep, $this>
     */
    public function steps(): HasMany
    {
        // Urutan stabil: cap waktu, lalu peringkat langkah (langkah berpasangan bercap waktu sama,
        // Diajukan harus sebelum Berjalan dan Dikembalikan sebelum Selesai). SQL peringkatnya literal
        // dan HARUS sama dengan InterTenantTransferStatus::sequenceRank(); test membandingkan keduanya.
        return $this->hasMany(InterTenantTransferStep::class)
            ->orderBy('occurred_at')
            ->orderByRaw(self::STEP_RANK_SQL)
            ->orderBy('id');
    }

    /**
     * Potret nilai hibah (hanya-tambah, ditulis tenant asal saat BA final). Terbaca kedua
     * sisi lewat scope dua sisi; kosong untuk Pinjam dan untuk hibah yang belum Ditutup di Asal.
     *
     * @return HasOne<InterTenantGrantValuation, $this>
     */
    public function valuation(): HasOne
    {
        return $this->hasOne(InterTenantGrantValuation::class, 'inter_tenant_transfer_id');
    }

    /**
     * Hanya terbaca di sisi asal (TenantScope); null di sisi tujuan. Bukan untuk payload.
     *
     * @return BelongsTo<Asset, $this>
     */
    public function fromAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'from_asset_id');
    }

    /**
     * Hanya terbaca di sisi tujuan (TenantScope); null di sisi asal. Bukan untuk payload.
     *
     * @return BelongsTo<Asset, $this>
     */
    public function toAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'to_asset_id');
    }

    /**
     * Hanya terbaca di sisi asal (TenantScope); null di sisi tujuan. Bukan untuk payload.
     *
     * @return BelongsTo<AssetLoan, $this>
     */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(AssetLoan::class, 'asset_loan_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
