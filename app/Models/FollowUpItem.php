<?php

namespace App\Models;

use App\Enums\FollowUpStatus;
use App\Enums\VendorStatusProposalDecision;
use App\Exceptions\VendorProposalException;
use App\Models\Builders\FollowUpItemBuilder;
use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Closure;
use Database\Factories\FollowUpItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder;

/**
 * Baris Daftar Tindak Lanjut (BR-45, FR-15, UF-10), checkpoint 6.9a: Setujui DAN Tolak sebuah usulan status vendor masing-masing
 * menerbitkan SATU baris (UNIQUE `fui_proposal_unique`). Asal baris (disetujui/ditolak) DITURUNKAN dari `decision` usulan
 * (DA-6.9-6), tidak disalin. Pembuatnya satu: `VendorProposalDecider` (dijaga `VendorProposalSingleWriterGuardTest`); penutupnya
 * `FollowUpCloser` (6.10a; isi-sekali, catatan penutupan wajib).
 *
 * Yang dijaga di event model: `creating` mensyaratkan usulan SUDAH diputuskan, aset dan tenant sama dengan usulan, status
 * `terbuka`, kolom penutupan kosong; kolom definisi tidak pernah berubah; kolom penutupan ({@see self::GUARDED_COLUMNS})
 * hanya berubah di dalam {@see self::unlocking()}, sekali, dari `terbuka` ke `ditutup` dengan pelaku, waktu, dan catatan penutupan
 * (tidak kosong setelah trim) bersama; hapus
 * ditolak; update/hapus massal ditolak {@see FollowUpItemBuilder}. `tenant_id` diisi dari konteks lalu DICOCOKKAN dengan tenant
 * usulan dan aset (tidak pernah mengadopsi, ADR-0001).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $vendor_status_proposal_id
 * @property string $asset_id
 * @property FollowUpStatus $status
 * @property string|null $closed_by
 * @property CarbonImmutable|null $closed_at
 * @property string|null $closed_note
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read VendorStatusProposal $proposal
 * @property-read Asset $asset
 * @property-read User|null $closer
 */
#[Fillable(['vendor_status_proposal_id', 'asset_id'])]
class FollowUpItem extends Model
{
    /** @use HasFactory<FollowUpItemFactory> */
    use BelongsToTenant, HasFactory, HasUuids;

    protected $table = 'follow_up_items';

    /**
     * Nilai bawaan: Tindak Lanjut lahir terbuka.
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['status' => 'terbuka'];

    /**
     * Kolom yang tidak pernah berubah sesudah baris dibuat.
     *
     * @var list<string>
     */
    public const IMMUTABLE_COLUMNS = ['tenant_id', 'vendor_status_proposal_id', 'asset_id', 'created_at'];

    /**
     * Kolom penutupan: hanya berubah di dalam {@see self::unlocking()} (penulis resmi: `FollowUpCloser`).
     *
     * @var list<string>
     */
    public const GUARDED_COLUMNS = ['status', 'closed_by', 'closed_at', 'closed_note'];

    /**
     * @var list<string>
     */
    protected static array $unlockedColumns = [];

    protected static bool $performingUpdate = false;

    protected static function booted(): void
    {
        static::creating(function (FollowUpItem $item): void {
            $tenantId = $item->getAttribute('tenant_id');
            $proposal = VendorStatusProposal::query()->withoutGlobalScopes()->whereKey($item->getAttribute('vendor_status_proposal_id'))
                ->first(['id', 'tenant_id', 'asset_id', 'decision']);
            $assetTenantId = Asset::query()->withoutGlobalScopes()->whereKey($item->getAttribute('asset_id'))->value('tenant_id');

            foreach ([$proposal?->tenant_id, $assetTenantId] as $other) {
                if ($other !== null && $tenantId !== $other) {
                    throw VendorProposalException::tenantMismatch();
                }
            }

            if ($proposal !== null && $proposal->asset_id !== $item->getAttribute('asset_id')) {
                throw VendorProposalException::followUpAssetMismatch();
            }

            if ($proposal !== null && $proposal->decision === VendorStatusProposalDecision::Menunggu) {
                throw VendorProposalException::proposalNotDecided();
            }

            if ($item->status !== FollowUpStatus::Terbuka || $item->getAttribute('closed_by') !== null
                || $item->getAttribute('closed_at') !== null || $item->getAttribute('closed_note') !== null) {
                throw VendorProposalException::followUpNotOpen();
            }
        });

        static::updating(function (FollowUpItem $item): void {
            $changed = array_values(array_diff(array_keys($item->getDirty()), ['updated_at']));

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

            $original = $item->getOriginal('status');
            $wasOpen = ($original instanceof FollowUpStatus ? $original : FollowUpStatus::tryFrom((string) $original)) === FollowUpStatus::Terbuka;

            if (! $wasOpen || $item->status !== FollowUpStatus::Ditutup
                || $item->getAttribute('closed_by') === null || $item->getAttribute('closed_at') === null
                || trim((string) $item->getAttribute('closed_note')) === '') {
                // Catatan penutupan wajib (G-206, DA-6.10-3): model menolak `ditutup` tanpa catatan terisi.
                throw VendorProposalException::followUpInvalidClose();
            }
        });

        // Tindak Lanjut tidak dihapus (S-04).
        static::deleting(function (): void {
            throw VendorProposalException::cannotDelete();
        });
    }

    /**
     * Membuka kolom penutupan selama `$callback` berjalan. Hanya untuk `FollowUpCloser`. Aman berlapis dan saat pengecualian.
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

    public static function isPerformingUpdate(): bool
    {
        return self::$performingUpdate;
    }

    public static function isUnlocked(string $column): bool
    {
        return in_array($column, self::$unlockedColumns, true);
    }

    /**
     * @param  Builder  $query
     * @return FollowUpItemBuilder<FollowUpItem>
     */
    public function newEloquentBuilder($query): FollowUpItemBuilder
    {
        return new FollowUpItemBuilder($query);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => FollowUpStatus::class,
            'closed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<VendorStatusProposal, $this>
     */
    public function proposal(): BelongsTo
    {
        return $this->belongsTo(VendorStatusProposal::class, 'vendor_status_proposal_id');
    }

    /**
     * @return BelongsTo<Asset, $this>
     */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}
