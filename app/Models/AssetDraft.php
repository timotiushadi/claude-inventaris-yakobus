<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Support\Transfers\InterTenantGrantReceiver;
use Closure;
use Database\Factories\AssetDraftFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Draft aset (DD-25, BR-122, BR-123), checkpoint 4.1. Belum bernomor, tanpa QR,
 * tidak masuk statistik atau audit -- dijamin oleh strukturnya: tabel terpisah
 * dari {@see Asset}, tanpa kolom nomor.
 *
 * `payload` menyimpan isian wizard yang belum lengkap. Layar draft dan
 * finalisasi menjadi aset dibangun di checkpoint 4.2.
 *
 * Draft penerima hibah antar tenant (checkpoint 5.6b, ADR-0012) membawa `grant_transfer_id`: ia lahir
 * dari tombol Terima ({@see InterTenantGrantReceiver}), isian nilai/tanggal/
 * umur/sumber di payload-nya DIABAIKAN saat finalisasi (nilai datang dari potret nilai lewat
 * `GiftValuationResolver`), tidak boleh Input Massal, dan dibuang hanya lewat penerima supaya
 * `to_draft_id` di Buku ikut dikosongkan.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string|null $master_item_id
 * @property string|null $grant_transfer_id penanda draft penerima hibah antar tenant (checkpoint 5.6b); diisi hanya oleh InterTenantGrantReceiver, tanpa kunci asing
 * @property array<string, mixed> $payload
 * @property string $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read MasterItem|null $item
 * @property-read User|null $creator
 * @property-read InterTenantTransfer|null $grantTransfer
 */
#[Fillable(['master_item_id', 'payload', 'created_by'])]
class AssetDraft extends Model
{
    /** @use HasFactory<AssetDraftFactory> */
    use BelongsToTenant, HasFactory, HasUuids;

    protected $table = 'asset_drafts';

    /**
     * Draft dianggap menggantung sesudah sekian bulan sejak dibuat (BR-123):
     * ditandai di SCR-C02 dan muncul di Tugas Saya.
     */
    public const STALE_AFTER_MONTHS = 1;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
        ];
    }

    /** Apakah pembuangan draft hibah sedang dibuka oleh jalur resmi ({@see self::discardingGrant()}). */
    protected static bool $discardOpen = false;

    protected static function booted(): void
    {
        // Draft penerima hibah hanya boleh dibuang lewat InterTenantGrantReceiver::discardDraft(), yang juga
        // mengosongkan `to_draft_id` di Buku; hapus langsung membuat baris Buku Tertahan selamanya (5.6b).
        // Finalisasi menghapus lewat kueri massal (tanpa event) dan tidak melewati penjaga ini.
        static::deleting(function (AssetDraft $draft): void {
            if ($draft->isGrant() && ! self::$discardOpen) {
                throw new LogicException("Draft hibah [{$draft->id}] hanya boleh dibuang lewat InterTenantGrantReceiver::discardDraft().");
            }
        });
    }

    /**
     * Membuka penjaga hapus draft hibah selama `$callback` berjalan. Hanya untuk
     * {@see InterTenantGrantReceiver::discardDraft()}.
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public static function discardingGrant(Closure $callback): mixed
    {
        $previous = self::$discardOpen;
        self::$discardOpen = true;

        try {
            return $callback();
        } finally {
            self::$discardOpen = $previous;
        }
    }

    /**
     * Apakah ini draft penerima hibah antar tenant.
     */
    public function isGrant(): bool
    {
        return $this->grant_transfer_id !== null;
    }

    /**
     * Catatan Buku asal draft penerima hibah; terbaca di sisi tujuan lewat scope dua sisi.
     *
     * @return BelongsTo<InterTenantTransfer, $this>
     */
    public function grantTransfer(): BelongsTo
    {
        return $this->belongsTo(InterTenantTransfer::class, 'grant_transfer_id');
    }

    /**
     * @return BelongsTo<MasterItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(MasterItem::class, 'master_item_id')->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
