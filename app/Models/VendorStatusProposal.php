<?php

namespace App\Models;

use App\Enums\VendorProposalAutoRejection;
use App\Enums\VendorStatusProposalDecision;
use App\Exceptions\VendorProposalException;
use App\Models\Builders\VendorStatusProposalBuilder;
use App\Models\Concerns\BelongsToTenant;
use App\Support\Assets\AssetStatusChanger;
use App\Support\VendorWork\VendorWorkRecorder;
use Carbon\CarbonImmutable;
use Closure;
use Database\Factories\VendorStatusProposalFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Query\Builder;

/**
 * Usulan perubahan status aset oleh vendor (ADR-0013 butir 14-19, BR-43, FR-15, DA-6.9-n), checkpoint 6.9a. Status aset TIDAK
 * berubah saat diusulkan; petugas memutuskan Setujui/Tolak, dan Setujui memanggil
 * {@see AssetStatusChanger::applyVendorProposal()}. `from_status_id` = status aset saat diusulkan (DA-6.9-7).
 *
 * Penulisnya dua: {@see VendorWorkRecorder} (membuat, sisi vendor) dan `VendorProposalDecider` (memutuskan, sisi petugas;
 * dijaga `VendorProposalSingleWriterGuardTest`). Yang dijaga di event model: kolom definisi
 * ({@see self::IMMUTABLE_COLUMNS}) tidak pernah berubah; kolom keputusan ({@see self::GUARDED_COLUMNS}) hanya berubah di dalam
 * {@see self::unlocking()}, SEKALI, dan hanya dari `menunggu` ke `disetujui|ditolak` dengan pelaku, waktu, dan catatan bersama
 * serta slot dikosongkan; invarian slot: `menunggu` <=> `pending_asset_id = asset_id` (UNIQUE `vsp_pending_asset_unique`
 * menahan dua usulan menunggu per aset); hapus ditolak; update/hapus massal ditolak {@see VendorStatusProposalBuilder}.
 * `tenant_id` diisi dari konteks lalu DICOCOKKAN dengan tenant PO, aset, baris kerja, dan sesi (tidak pernah mengadopsi,
 * ADR-0001). Yang tetap lolos: `saveQuietly`/`withoutEvents`, `DB::table()`, `truncate`; ditutup lewat review dan penjaga statis.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $purchase_order_id
 * @property string $purchase_order_item_id
 * @property string $vendor_work_item_id
 * @property string $asset_id
 * @property string $work_session_id sesi pengusul
 * @property string $from_status_id status aset saat diusulkan
 * @property string $proposed_status_id
 * @property string|null $vendor_note
 * @property VendorStatusProposalDecision $decision
 * @property string|null $pending_asset_id slot: = asset_id selama menunggu, null sesudahnya
 * @property string|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property string|null $decision_note
 * @property VendorProposalAutoRejection|null $auto_rejection penanda penolakan otomatis (6.9b-1); null = diputuskan petugas atau belum diputuskan
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read PurchaseOrder $purchaseOrder
 * @property-read PurchaseOrderItem $purchaseOrderItem
 * @property-read VendorWorkItem $workItem
 * @property-read Asset $asset
 * @property-read WorkSession $workSession
 * @property-read MasterStatus $fromStatus
 * @property-read MasterStatus $proposedStatus
 * @property-read User|null $decider
 * @property-read FollowUpItem|null $followUp
 */
#[Fillable(['purchase_order_id', 'purchase_order_item_id', 'vendor_work_item_id', 'asset_id', 'work_session_id', 'from_status_id', 'proposed_status_id', 'vendor_note'])]
class VendorStatusProposal extends Model
{
    /** @use HasFactory<VendorStatusProposalFactory> */
    use BelongsToTenant, HasFactory, HasUuids;

    protected $table = 'vendor_status_proposals';

    /**
     * Nilai bawaan: usulan lahir menunggu (slot diisi hook `creating`).
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['decision' => 'menunggu'];

    /**
     * Kolom yang tidak pernah berubah sesudah baris dibuat.
     *
     * @var list<string>
     */
    public const IMMUTABLE_COLUMNS = [
        'tenant_id', 'purchase_order_id', 'purchase_order_item_id', 'vendor_work_item_id', 'asset_id', 'work_session_id',
        'from_status_id', 'proposed_status_id', 'vendor_note', 'created_at',
    ];

    /**
     * Kolom keputusan: hanya berubah di dalam {@see self::unlocking()}, sekali.
     *
     * @var list<string>
     */
    public const GUARDED_COLUMNS = ['decision', 'pending_asset_id', 'decided_by', 'decided_at', 'decision_note', 'auto_rejection'];

    /**
     * Kolom terjaga yang sedang dibuka oleh penulis resmi.
     *
     * @var list<string>
     */
    protected static array $unlockedColumns = [];

    /**
     * Benar hanya selama {@see self::performUpdate()} berjalan untuk simpan instans model ini (pola AssetLoan).
     */
    protected static bool $performingUpdate = false;

    protected static function booted(): void
    {
        // Berjalan sesudah BelongsToTenant mengisi `tenant_id`. Tenant PO/aset/baris kerja/sesi hanya DIBANDINGKAN, tidak diadopsi.
        static::creating(function (VendorStatusProposal $proposal): void {
            $tenantId = $proposal->getAttribute('tenant_id');
            $assetId = $proposal->getAttribute('asset_id');
            $orderId = $proposal->getAttribute('purchase_order_id');

            $orderTenantId = PurchaseOrder::query()->withoutGlobalScopes()->whereKey($orderId)->value('tenant_id');
            $assetTenantId = Asset::query()->withoutGlobalScopes()->whereKey($assetId)->value('tenant_id');
            $work = VendorWorkItem::query()->withoutGlobalScopes()->whereKey($proposal->getAttribute('vendor_work_item_id'))
                ->first(['id', 'tenant_id', 'purchase_order_id', 'purchase_order_item_id', 'asset_id']);
            $session = WorkSession::query()->withoutGlobalScopes()->whereKey($proposal->getAttribute('work_session_id'))->first(['id', 'tenant_id', 'purchase_order_id']);

            foreach ([$orderTenantId, $assetTenantId, $work?->tenant_id, $session?->tenant_id] as $other) {
                if ($other !== null && $tenantId !== $other) {
                    throw VendorProposalException::tenantMismatch();
                }
            }

            // Baris kerja harus milik PO, baris PO, dan aset yang sama; sesi pengusul harus sesi PO ini.
            if ($work !== null && ($work->purchase_order_id !== $orderId
                || $work->purchase_order_item_id !== $proposal->getAttribute('purchase_order_item_id')
                || $work->asset_id !== $assetId)) {
                throw VendorProposalException::relationMismatch();
            }

            if ($session !== null && $session->purchase_order_id !== $orderId) {
                throw VendorProposalException::relationMismatch();
            }

            // Usulan lahir menunggu, slot = asset_id (diisi bila kosong), kolom keputusan kosong.
            if ($proposal->decision !== VendorStatusProposalDecision::Menunggu
                || $proposal->getAttribute('decided_by') !== null
                || $proposal->getAttribute('decided_at') !== null
                || $proposal->getAttribute('decision_note') !== null
                || $proposal->getAttribute('auto_rejection') !== null) {
                throw VendorProposalException::notPending();
            }

            $slot = $proposal->getAttribute('pending_asset_id');

            if ($slot === null) {
                $proposal->setAttribute('pending_asset_id', $assetId);
            } elseif ($slot !== $assetId) {
                throw VendorProposalException::notPending();
            }
        });

        static::updating(function (VendorStatusProposal $proposal): void {
            $changed = array_values(array_diff(array_keys($proposal->getDirty()), ['updated_at']));

            foreach ($changed as $column) {
                if (in_array($column, self::IMMUTABLE_COLUMNS, true)) {
                    throw VendorProposalException::definitionImmutable($column);
                }
            }

            foreach ($changed as $column) {
                if (! in_array($column, self::GUARDED_COLUMNS, true) || ! self::isUnlocked($column)) {
                    throw VendorProposalException::guardedColumn($column);
                }
            }

            if ($changed === []) {
                throw VendorProposalException::guardedColumn('updated_at');
            }

            // Isi-sekali: hanya dari menunggu; sesudah diputuskan tidak ada kolom yang boleh berubah.
            if (self::originalDecision($proposal) !== VendorStatusProposalDecision::Menunggu) {
                throw VendorProposalException::invalidTransition('usulan sudah diputuskan');
            }

            if (! $proposal->decision->isFinal()) {
                throw VendorProposalException::invalidTransition('keputusan baru harus disetujui atau ditolak');
            }

            $note = $proposal->getAttribute('decision_note');

            if ($proposal->getAttribute('decided_by') === null || $proposal->getAttribute('decided_at') === null
                || ! is_string($note) || trim($note) === '') {
                throw VendorProposalException::invalidTransition('pelaku, waktu, dan catatan keputusan wajib bersama');
            }

            // Penanda otomatis (6.9b-1): terisi hanya bersama keputusan `ditolak`; sekali, karena sesudah final tak ada yang berubah.
            if ($proposal->getAttribute('auto_rejection') !== null && $proposal->decision !== VendorStatusProposalDecision::Ditolak) {
                throw VendorProposalException::invalidTransition('penanda penolakan otomatis hanya bersama keputusan ditolak');
            }

            // Invarian slot: menunggu <=> pending_asset_id = asset_id; sesudah diputuskan slot dikosongkan.
            if ($proposal->getAttribute('pending_asset_id') !== null) {
                throw VendorProposalException::invalidTransition('slot pending_asset_id wajib dikosongkan');
            }
        });

        // Usulan tidak dihapus (S-04).
        static::deleting(function (): void {
            throw VendorProposalException::cannotDelete();
        });
    }

    private static function originalDecision(VendorStatusProposal $proposal): ?VendorStatusProposalDecision
    {
        $original = $proposal->getOriginal('decision');

        return $original instanceof VendorStatusProposalDecision ? $original : VendorStatusProposalDecision::tryFrom((string) $original);
    }

    /**
     * Membuka kolom keputusan selama `$callback` berjalan. Hanya untuk `VendorProposalDecider`. Aman berlapis dan saat
     * pengecualian: keadaan terkunci dipulihkan di `finally`.
     *
     * @template TReturn
     *
     * @param  list<string>  $columns
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     *
     * @throws VendorProposalException
     */
    public static function unlocking(array $columns, Closure $callback): mixed
    {
        foreach ($columns as $column) {
            if (! in_array($column, self::GUARDED_COLUMNS, true)) {
                throw VendorProposalException::unknownUnlockColumn($column);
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
     * Apakah kolom keputusan sedang dibuka oleh penulis resmi.
     */
    public static function isUnlocked(string $column): bool
    {
        return in_array($column, self::$unlockedColumns, true);
    }

    /**
     * @param  Builder  $query
     * @return VendorStatusProposalBuilder<VendorStatusProposal>
     */
    public function newEloquentBuilder($query): VendorStatusProposalBuilder
    {
        return new VendorStatusProposalBuilder($query);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'decision' => VendorStatusProposalDecision::class,
            'auto_rejection' => VendorProposalAutoRejection::class,
            'decided_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /**
     * @return BelongsTo<PurchaseOrderItem, $this>
     */
    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class);
    }

    /**
     * @return BelongsTo<VendorWorkItem, $this>
     */
    public function workItem(): BelongsTo
    {
        return $this->belongsTo(VendorWorkItem::class, 'vendor_work_item_id');
    }

    /**
     * @return BelongsTo<Asset, $this>
     */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    /**
     * @return BelongsTo<WorkSession, $this>
     */
    public function workSession(): BelongsTo
    {
        return $this->belongsTo(WorkSession::class);
    }

    /**
     * @return BelongsTo<MasterStatus, $this>
     */
    public function fromStatus(): BelongsTo
    {
        return $this->belongsTo(MasterStatus::class, 'from_status_id')->withTrashed();
    }

    /**
     * @return BelongsTo<MasterStatus, $this>
     */
    public function proposedStatus(): BelongsTo
    {
        return $this->belongsTo(MasterStatus::class, 'proposed_status_id')->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /**
     * @return HasOne<FollowUpItem, $this>
     */
    public function followUp(): HasOne
    {
        return $this->hasOne(FollowUpItem::class);
    }
}
