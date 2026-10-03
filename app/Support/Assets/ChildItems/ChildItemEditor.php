<?php

namespace App\Support\Assets\ChildItems;

use App\Enums\ChildItemType;
use App\Enums\IntervalBasis;
use App\Enums\IntervalType;
use App\Exceptions\ChildItemException;
use App\Models\Asset;
use App\Models\AssetChildItem;
use App\Models\MasterStatus;
use App\Models\MasterUnit;
use App\Models\User;
use App\Support\Assets\FiscalCalendar;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya penulis definisi Item Anak (Tipe A: BR-30, BR-31, BR-35,
 * checkpoint 4.5a; Tipe B: nama, jumlah, satuan, BR-63, checkpoint 4.5b) dan
 * satu-satunya jalur membuatnya. Status Tipe B berubah hanya lewat
 * {@see ChildItemStatusChanger}. Pembuatan dan perubahan
 * sengaja satu kelas: keduanya memakai normalisasi interval dan penurunan
 * jangkar yang sama, jadi aturan itu tidak ditulis dua kali. Penuntasan ada di
 * {@see ChildItemSettler}.
 *
 * Dalam satu transaksi, urutan kunci selalu aset lalu item (sama dengan
 * penuntasan, supaya dua penulis tidak saling menunggu): baris aset dikunci
 * dan statusnya dibaca dari baris terkunci itu. Aset berstatus milik proses
 * ({@see MasterStatus::isOwnedByProcess()}, sumber yang sama dengan Edit Aset
 * dan Ubah Status) menolak seluruh penulisan.
 *
 * Aturan:
 * - Tipe B: tanpa jadwal, tanpa riwayat awal, selalu aktif. Jumlah 1..999,
 *   satuan harus aktif dan belum dibuang, status awal bawaan "Baik" (BR-109)
 *   dan bukan status milik proses. Komponen berstatus milik proses tidak dapat
 *   diubah (`component_locked`).
 * - Interval "sekali saja": nilai dan basis dinormalkan menjadi null. Selain
 *   itu nilai 1..100 dan basis wajib.
 * - Jangkar (keputusan 4.5a K-2) diturunkan dari tenggat lewat
 *   {@see DueDateCalculator::deriveAnchor()} dan disimpan; ikut dihitung ulang
 *   hanya bila tenggat atau jenis interval berubah. Setelah penuntasan, tenggat
 *   pertama tidak dapat diubah; jenis yang berubah menurunkan jangkar baru dari
 *   periode terakhir (`due_date`), dengan hari jangkar lama dipertahankan bila
 *   jenis lama punya jangkar (D-1). Tanggal hasil hitung wajib sebelum 2100.
 * - K-4: bila interval, nilai, basis, atau jangkar berubah SETELAH ada
 *   penuntasan, `next_due_date` dihitung ulang dari tenggat periode terakhir
 *   dan tanggal bayar yang tersimpan.
 * - `type` dan `asset_id` tidak pernah berubah; tidak ada hapus (Tipe A
 *   dinonaktifkan lewat `is_active`; Tipe B tanpa penanda aktif).
 */
class ChildItemEditor
{
    public function __construct(protected DueDateCalculator $calculator) {}

    /**
     * @param  array<string, mixed>  $data  `validated()` StoreChildItemRequest
     *
     * @throws ChildItemException
     */
    public function create(Asset $asset, array $data, User $by): AssetChildItem
    {
        return DB::transaction(function () use ($asset, $data, $by): AssetChildItem {
            $locked = $this->lockAsset($asset->getKey());

            if (ChildItemRules::typeOf($data['type'] ?? null) === ChildItemType::B) {
                return $this->createComponent($locked, $data, $by);
            }

            [$type, $value, $basis] = $this->definition($data['interval_type'] ?? null, $data['interval_value'] ?? null, $data['interval_basis'] ?? null);
            $due = FiscalCalendar::parseDate((string) $data['due_date']);

            if (! ChildItemRules::withinRange($due)) {
                throw ChildItemException::dateOutOfRange('due_date');
            }

            $anchor = $this->calculator->deriveAnchor($type, $due);

            // tenant_id diisi BelongsToTenant dari konteks, lalu dicocokkan dengan tenant aset.
            return AssetChildItem::create([
                'asset_id' => $locked->id,
                'type' => ChildItemType::A,
                'name' => (string) $data['name'],
                'is_active' => (bool) ($data['is_active'] ?? true),
                'interval_type' => $type,
                'interval_value' => $value,
                'interval_basis' => $basis,
                'anchor_day' => $anchor['day'],
                'anchor_month' => $anchor['month'],
                'due_date' => $due->toDateString(),
                'created_by' => $by->id,
                'updated_by' => $by->id,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data  `validated()` UpdateChildItemRequest; kunci yang tidak dikirim berarti tidak diubah
     *
     * @throws ChildItemException
     */
    public function update(AssetChildItem $item, array $data, User $by): AssetChildItem
    {
        return DB::transaction(function () use ($item, $data, $by): AssetChildItem {
            $this->lockAsset($item->asset_id);

            /** @var AssetChildItem $locked */
            $locked = AssetChildItem::query()->lockForUpdate()->findOrFail($item->getKey());

            if ($locked->type === ChildItemType::B) {
                return $this->updateComponent($locked, $data, $by);
            }

            $settled = $locked->paid_date !== null;
            $unlock = [];

            [$type, $value, $basis] = $this->definition(
                array_key_exists('interval_type', $data) ? $data['interval_type'] : $locked->interval_type,
                array_key_exists('interval_value', $data) ? $data['interval_value'] : $locked->interval_value,
                array_key_exists('interval_basis', $data) ? $data['interval_basis'] : $locked->interval_basis,
            );

            $newDue = isset($data['due_date']) ? FiscalCalendar::parseDate((string) $data['due_date']) : null;
            $dueChanged = $newDue !== null && $newDue->toDateString() !== $locked->due_date?->toDateString();

            if ($dueChanged && $settled) {
                throw ChildItemException::dueDateLocked();
            }

            if ($dueChanged && ! ChildItemRules::withinRange($newDue)) {
                throw ChildItemException::dateOutOfRange('due_date');
            }

            $typeChanged = $type !== $locked->interval_type;
            $definitionChanged = $typeChanged || $value !== $locked->interval_value || $basis !== $locked->interval_basis;
            $anchorBefore = [$locked->anchor_day, $locked->anchor_month];

            if ($dueChanged) {
                $anchor = $this->calculator->deriveAnchor($type, $newDue);
                $locked->anchor_day = $anchor['day'];
                $locked->anchor_month = $anchor['month'];
            } elseif ($typeChanged) {
                // D-1: jenis berganti -> jangkar baru berangkat dari PERIODE TERAKHIR (`due_date`).
                // Hari jangkar lama dipertahankan bila jenis lama punya jangkar (bulanan 31 ->
                // tahunan tetap hari 31); selain itu hari diturunkan dari `due_date`. Bulan
                // selalu dari `due_date`.
                $anchor = $this->calculator->deriveAnchor($type, FiscalCalendar::parseDate($locked->due_date->toDateString()));
                $locked->anchor_day = $anchor['day'] === null ? null : ($locked->anchor_day ?? $anchor['day']);
                $locked->anchor_month = $anchor['month'];
            }

            if ($dueChanged) {
                $locked->due_date = $newDue;
                $unlock[] = 'due_date';
            }

            // K-4: definisi yang berubah sesudah ada penuntasan menggeser tenggat berikutnya.
            if ($settled && ($definitionChanged || $anchorBefore !== [$locked->anchor_day, $locked->anchor_month])) {
                $next = $this->calculator->next(
                    $type,
                    $value ?? DueDateCalculator::MIN_INTERVAL,
                    $basis ?? IntervalBasis::DueDate,
                    FiscalCalendar::parseDate($locked->due_date->toDateString()),
                    FiscalCalendar::parseDate($locked->paid_date->toDateString()),
                    $locked->anchor_day,
                    $locked->anchor_month,
                );

                if ($next !== null && ! ChildItemRules::withinRange($next)) {
                    throw ChildItemException::dateOutOfRange('interval_value');
                }

                $locked->next_due_date = $next;
                $unlock[] = 'next_due_date';
            }

            $locked->name = array_key_exists('name', $data) ? (string) $data['name'] : $locked->name;
            $locked->is_active = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $locked->is_active;
            $locked->interval_type = $type;
            $locked->interval_value = $value;
            $locked->interval_basis = $basis;
            $locked->updated_by = $by->id;

            AssetChildItem::unlocking($unlock, fn () => $locked->save());

            return $locked;
        });
    }

    /**
     * Baris aset dikunci, lalu statusnya dibaca dari baris terkunci itu.
     *
     * @throws ChildItemException bila aset berstatus milik proses
     */
    protected function lockAsset(string $assetId): Asset
    {
        /** @var Asset $locked */
        $locked = Asset::query()->lockForUpdate()->findOrFail($assetId);
        $status = MasterStatus::withTrashed()->findOrFail($locked->master_status_id);

        if ($status->isOwnedByProcess()) {
            throw ChildItemException::assetLocked($status->name);
        }

        return $locked;
    }

    /**
     * Komponen Fisik baru (BR-63). Status awal dipilih (bawaan "Baik") dan
     * tidak menulis riwayat, seperti aset baru (keputusan 4.5b). Tenant dari
     * konteks; `is_active` selalu true, masukan apa pun diabaikan di sini.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ChildItemException
     */
    protected function createComponent(Asset $locked, array $data, User $by): AssetChildItem
    {
        $quantity = $this->quantity($data['quantity'] ?? null);
        $unit = $this->availableUnit($data['master_unit_id'] ?? null);
        $status = $this->initialStatus($data['master_status_id'] ?? null);

        // Status awal hanya dipilih saat membuat; penjaga model menolak perubahannya (guard GUARDED_COLUMNS).
        return AssetChildItem::create([
            'asset_id' => $locked->id,
            'type' => ChildItemType::B,
            'name' => (string) ($data['name'] ?? ''),
            'is_active' => true,
            'quantity' => $quantity,
            'master_unit_id' => $unit->id,
            'master_status_id' => $status->id,
            'created_by' => $by->id,
            'updated_by' => $by->id,
        ]);
    }

    /**
     * Nama, jumlah, dan satuan komponen. Status dan penanda aktif tidak pernah
     * lewat sini. Komponen berstatus milik proses (mis. Dihapus, Hilang) tidak
     * dapat diubah.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ChildItemException
     */
    protected function updateComponent(AssetChildItem $locked, array $data, User $by): AssetChildItem
    {
        $status = $locked->master_status_id === null ? null : MasterStatus::withTrashed()->find($locked->master_status_id);

        if ($status !== null && $status->isOwnedByProcess()) {
            throw ChildItemException::componentLocked($status->name);
        }

        if (array_key_exists('quantity', $data)) {
            $locked->quantity = $this->quantity($data['quantity']);
        }

        // Satuan yang tidak berubah tetap sah walau sejak itu dinonaktifkan atau dibuang.
        if (array_key_exists('master_unit_id', $data) && $data['master_unit_id'] !== $locked->master_unit_id) {
            $locked->master_unit_id = $this->availableUnit($data['master_unit_id'])->id;
        }

        $locked->name = array_key_exists('name', $data) ? (string) $data['name'] : $locked->name;
        $locked->updated_by = $by->id;
        $locked->save();

        return $locked;
    }

    /**
     * @throws ChildItemException
     */
    protected function quantity(mixed $value): int
    {
        if (! is_numeric($value) || (int) $value != $value
            || (int) $value < ChildItemRules::QUANTITY_MIN || (int) $value > ChildItemRules::QUANTITY_MAX) {
            throw ChildItemException::quantityInvalid();
        }

        return (int) $value;
    }

    /**
     * Satuan Hitung yang aktif dan belum dibuang (master bersama, tanpa tenant).
     *
     * @throws ChildItemException
     */
    protected function availableUnit(mixed $id): MasterUnit
    {
        $unit = is_string($id) && $id !== '' ? MasterUnit::query()->active()->find($id) : null;

        return $unit ?? throw ChildItemException::unitUnavailable();
    }

    /**
     * Status awal komponen: yang dipilih, atau "Baik" (BR-109, sama dengan aset
     * baru). Harus aktif, belum dibuang, dan bukan status milik proses.
     *
     * @throws ChildItemException
     */
    protected function initialStatus(mixed $id): MasterStatus
    {
        $query = MasterStatus::query()->active();
        $status = $id === null || $id === ''
            ? $query->where('code', MasterStatus::INITIAL_CODE)->first()
            : (is_string($id) ? $query->find($id) : null);

        if ($status === null) {
            throw ChildItemException::statusUnavailable();
        }

        if ($status->isOwnedByProcess()) {
            throw ChildItemException::targetOwnedByProcess($status->name, 'master_status_id');
        }

        return $status;
    }

    /**
     * Interval yang dinormalkan: "sekali saja" tanpa nilai dan basis.
     *
     * @return array{0: IntervalType, 1: int|null, 2: IntervalBasis|null}
     *
     * @throws ChildItemException
     */
    protected function definition(mixed $type, mixed $value, mixed $basis): array
    {
        if ($type === null || $type === '') {
            throw ChildItemException::invalidInterval();
        }

        $type = $type instanceof IntervalType ? $type : IntervalType::from((string) $type);

        if ($type === IntervalType::Once) {
            return [$type, null, null];
        }

        if (! is_numeric($value) || (int) $value != $value
            || (int) $value < DueDateCalculator::MIN_INTERVAL || (int) $value > DueDateCalculator::MAX_INTERVAL) {
            throw ChildItemException::invalidInterval();
        }

        if ($basis === null || $basis === '') {
            throw ChildItemException::basisRequired();
        }

        return [$type, (int) $value, $basis instanceof IntervalBasis ? $basis : IntervalBasis::from((string) $basis)];
    }
}
