<?php

namespace App\Models\Concerns;

use App\Contracts\MasterData\AssetUsageProvider;
use App\Contracts\MasterData\MasterRecord;
use App\Exceptions\MasterDataDeletionException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Pola dasar seluruh tabel master (checkpoint 3.1): soft delete dua lapis
 * (BR-08, DD-05, database-schema.md §1.3).
 *
 * - `is_active = false` -- dinonaktifkan: tidak muncul sebagai pilihan baru,
 *   data lama tetap tampil normal. Saklar yang bisa dibalik.
 * - `deleted_at` terisi -- dibuang: hilang dari daftar, relasi lama tetap
 *   terbaca lewat `withTrashed()`. Tombol "Hapus" di layar master berarti ini.
 *
 * Dua penjagaan dipasang di event model, bukan di controller, supaya jalur
 * hapus mana pun ikut tertahan:
 *
 * - baris yang masih dipakai ditolak dibuang (BR-09) -- lihat {@see isInUse()};
 * - hapus permanen selalu ditolak (BR-08).
 *
 * Model pemakai wajib punya kolom `is_active` dan `deleted_at`, memasang
 * {@see MasterRecord}, dan menyebut kunci alaminya lewat {@see assetUsageKey()}.
 *
 * @phpstan-require-extends Model
 *
 * @phpstan-require-implements MasterRecord
 */
trait IsMasterData
{
    use SoftDeletes;

    public static function bootIsMasterData(): void
    {
        static::forceDeleting(function (Model $model): void {
            throw MasterDataDeletionException::permanentDeleteForbidden($model->getTable());
        });

        static::deleting(function (Model $model): void {
            if ($model instanceof MasterRecord && $model->isInUse()) {
                throw MasterDataDeletionException::inUse($model->getTable(), (string) $model->getKey());
            }
        });
    }

    public function initializeIsMasterData(): void
    {
        $this->mergeCasts(['is_active' => 'boolean']);
    }

    /**
     * Kunci alami baris ini untuk {@see AssetUsageProvider} -- kode atau nama
     * yang stabil lintas database, bukan UUID.
     */
    abstract public function assetUsageKey(): string;

    /**
     * Hanya baris yang boleh dipilih untuk data baru.
     *
     * @param  Builder<static>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where($this->qualifyColumn('is_active'), true);
    }

    public function deactivate(): void
    {
        $this->setAttribute('is_active', false);
        $this->save();
    }

    public function reactivate(): void
    {
        $this->setAttribute('is_active', true);
        $this->save();
    }

    /**
     * Buang baris (isi `deleted_at`). Ditolak bila masih dipakai.
     *
     * @throws MasterDataDeletionException
     */
    public function discard(): void
    {
        $this->delete();
    }

    /**
     * Apakah baris masih dipakai aset atau master lain -- penentu boleh
     * tidaknya dibuang (BR-09).
     */
    public function isInUse(): bool
    {
        return $this->isUsedByAssets() || $this->isUsedByOtherMasters();
    }

    /**
     * Pemakaian oleh aset, lewat {@see AssetUsageProvider} (keputusan K-2).
     *
     * Master bersama diperiksa di seluruh tenant: satuan yang dipakai aset
     * Kapel tidak boleh dibuang dari tenant Paroki. Master bertenant cukup
     * tenant aktif -- barisnya sendiri hanya terbaca di tenant pemiliknya,
     * dan nama yang sama di tenant lain adalah baris lain.
     */
    protected function isUsedByAssets(): bool
    {
        $provider = app(AssetUsageProvider::class);

        if (in_array(BelongsToTenant::class, class_uses_recursive(static::class), true)) {
            return $provider->countInActiveTenant($this->getTable(), $this->assetUsageKey()) > 0;
        }

        return $provider->isUsedInAnyTenant($this->getTable(), $this->assetUsageKey());
    }

    /**
     * Pemakaian oleh master lain (misalnya satuan dipakai kategori). Datanya
     * sudah ada di Fase 3, jadi model yang punya pemakai menimpa method ini
     * dengan pemeriksaan sungguhan.
     */
    protected function isUsedByOtherMasters(): bool
    {
        return false;
    }
}
