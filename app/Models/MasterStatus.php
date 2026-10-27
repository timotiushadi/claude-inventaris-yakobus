<?php

namespace App\Models;

use App\Contracts\MasterData\MasterRecord;
use App\Exceptions\BuiltInStatusException;
use App\Models\Concerns\HasStableCode;
use App\Models\Concerns\IsMasterData;
use App\Models\Concerns\RecordsSharedMasterWrites;
use Database\Factories\MasterStatusFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Status Aset (FR-20, PRD-02), SCR-L07. Delapan status bawaan + status
 * tambahan buatan Admin (BR-164). Perilaku sistem digerakkan tiga penanda,
 * bukan nama status (BR-165).
 *
 * Status bawaan (`is_system`, keputusan 3.2-D1):
 *
 * - penandanya dikunci dan statusnya selalu aktif -- ditolak di event model;
 * - tidak pernah dapat dibuang, karena dipakai alur sistem (PRD-02, BR-09);
 * - namanya tetap boleh diubah (BR-09). Alur sistem mencarinya lewat `code`.
 *
 * @property string $id
 * @property string $code
 * @property string $name
 * @property bool $dihitung_aset_aktif
 * @property bool $wajib_diaudit
 * @property bool $mengunci_transaksi
 * @property bool $is_system
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['code', 'name', 'dihitung_aset_aktif', 'wajib_diaudit', 'mengunci_transaksi', 'is_system', 'is_active'])]
class MasterStatus extends Model implements MasterRecord
{
    /** @use HasFactory<MasterStatusFactory> */
    use HasFactory, HasStableCode, HasUuids, IsMasterData, RecordsSharedMasterWrites;

    /**
     * Tiga penanda perilaku (DD-46).
     *
     * @var list<string>
     */
    public const FLAGS = ['dihitung_aset_aktif', 'wajib_diaudit', 'mengunci_transaksi'];

    /**
     * Kode status awal aset baru (BR-109).
     */
    public const INITIAL_CODE = 'BAIK';

    /**
     * Kode status bawaan yang dikenali alur hibah (checkpoint 5.6a, G-172). Ketiga penanda
     * perilaku TIDAK dapat membedakan Dihapus, Dihibahkan, dan Nonaktif (Diganti) -- ketiganya
     * (tidak dihitung, tidak diaudit, mengunci) -- jadi status ini dikenali lewat kode tetapnya
     * pada baris bawaan (`is_system`), bukan lewat nama (nama boleh diubah Admin, BR-09).
     */
    public const CODE_REMOVED = 'DIHAPUS';

    public const CODE_GRANTED = 'DIHIBAHKAN';

    public const CODE_REPLACED = 'NONAKTIF_DIGANTI';

    public const CODE_REMOVAL_IN_PROGRESS = 'DALAM_PROSES_PENGHAPUSAN';

    /**
     * Kode status bawaan yang membuat aset TIDAK boleh dihibahkan: sudah keluar pembukuan atau
     * sedang dalam proses keluar (keputusan pemilik 12 Okt 2026, G-171).
     *
     * @var list<string>
     */
    public const UNGRANTABLE_CODES = [self::CODE_REMOVED, self::CODE_REPLACED, self::CODE_REMOVAL_IN_PROGRESS];

    protected static function booted(): void
    {
        static::updating(function (MasterStatus $status): void {
            if (! $status->getOriginal('is_system')) {
                return;
            }

            if ($status->isDirty('is_system') || $status->isDirty(self::FLAGS)) {
                throw BuiltInStatusException::flagsLocked($status->code);
            }

            if ($status->isDirty('is_active') && ! $status->is_active) {
                throw BuiltInStatusException::alwaysActive($status->code);
            }
        });
    }

    /**
     * Status yang hanya dipasang oleh proses resminya (audit, penghapusan,
     * hibah, penggantian) dan tidak dapat dipilih maupun dilepas manual di
     * SCR-C16 (keputusan 4.4a). Ditentukan dari penanda, bukan nama (BR-165):
     * status bawaan (`is_system`, penandanya dikunci) yang `mengunci_transaksi`
     * -- Hilang, Dalam Proses Penghapusan, Dihapus, Dihibahkan, Nonaktif.
     * Status tambahan Admin yang mengunci transaksi tetap dapat dipilih manual.
     */
    public function isOwnedByProcess(): bool
    {
        return $this->is_system && $this->mengunci_transaksi;
    }

    /**
     * Kembaran kueri {@see self::isOwnedByProcess()} (checkpoint 6.4a): status bawaan yang mengunci
     * transaksi. Termasuk status yang sudah dibuang (`withTrashed`, supaya subkueri saringan tidak
     * kehilangan baris). Penanda, bukan nama (BR-165); kesepakatannya diuji.
     *
     * @param  Builder<static>  $query
     */
    public function scopeOwnedByProcess(Builder $query): void
    {
        $query->withTrashed()->where('is_system', true)->where('mengunci_transaksi', true);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'dihitung_aset_aktif' => 'boolean',
            'wajib_diaudit' => 'boolean',
            'mengunci_transaksi' => 'boolean',
            'is_system' => 'boolean',
        ];
    }

    /**
     * Status bawaan selalu dianggap dipakai alur sistem (PRD-02: "Status yang
     * sedang dipakai alur sistem/data aset tidak dapat dihapus").
     */
    protected function isUsedByOtherMasters(): bool
    {
        return $this->is_system;
    }
}
