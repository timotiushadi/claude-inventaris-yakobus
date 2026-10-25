<?php

namespace App\Models\Builders;

use App\Exceptions\MaintenanceScheduleException;
use App\Models\AssetMaintenanceSchedule;
use Illuminate\Database\Eloquent\Builder;

/**
 * Builder Jadwal Pemeliharaan (DD-47, BR-169, checkpoint 6.2a). Perubahan
 * massal melewati event model, jadi penjaga kolom di
 * {@see AssetMaintenanceSchedule::booted()} diulang di sini:
 * update/increment/decrement/touch yang menyentuh `IMMUTABLE_COLUMNS` selalu
 * ditolak, dan yang menyentuh `GUARDED_COLUMNS` ditolak di luar
 * {@see AssetMaintenanceSchedule::unlocking()}. Kolom bebas (mis. `is_active`)
 * tetap boleh. Ini juga menutup jalur relasi, mis.
 * `$asset->maintenanceSchedule()->update(...)`.
 *
 * Hapus massal (`delete`, `forceDelete`) ditolak seluruhnya, dan `upsert`
 * juga, karena ia melewati event `creating` (pemeriksaan tenant).
 *
 * Tidak menutup `DB::table()`, `truncate`, `saveQuietly`/`withoutEvents`,
 * maupun jalur sisip pintas (`insert`, `insertOrIgnore`, `insertGetId`,
 * `insertUsing`, `updateOrInsert`); itu ditutup lewat review kode, bukan database.
 *
 * @template TModel of AssetMaintenanceSchedule
 *
 * @extends Builder<TModel>
 */
class AssetMaintenanceScheduleBuilder extends Builder
{
    /**
     * @param  array<string, mixed>  $values
     */
    public function update(array $values): int
    {
        $this->assertWritable(array_keys($values));

        return parent::update($values);
    }

    /**
     * @param  string  $column
     * @param  float|int  $amount
     * @param  array<string, mixed>  $extra
     */
    public function increment($column, $amount = 1, array $extra = []): int
    {
        $this->assertWritable([$column, ...array_keys($extra)]);

        return parent::increment($column, $amount, $extra);
    }

    /**
     * @param  string  $column
     * @param  float|int  $amount
     * @param  array<string, mixed>  $extra
     */
    public function decrement($column, $amount = 1, array $extra = []): int
    {
        $this->assertWritable([$column, ...array_keys($extra)]);

        return parent::decrement($column, $amount, $extra);
    }

    /**
     * @param  array<string, float|int>  $columns
     * @param  array<string, mixed>  $extra
     */
    public function incrementEach(array $columns, array $extra = []): int
    {
        $this->assertWritable([...array_keys($columns), ...array_keys($extra)]);

        return parent::incrementEach($columns, $extra);
    }

    /**
     * @param  array<string, float|int>  $columns
     * @param  array<string, mixed>  $extra
     */
    public function decrementEach(array $columns, array $extra = []): int
    {
        $this->assertWritable([...array_keys($columns), ...array_keys($extra)]);

        return parent::decrementEach($columns, $extra);
    }

    /**
     * @param  string|null  $column
     */
    public function touch($column = null): int|false
    {
        if ($column !== null) {
            $this->assertWritable([$column]);
        }

        return parent::touch($column);
    }

    /**
     * @param  array<int, array<string, mixed>>  $values
     * @param  array<int, string>|string  $uniqueBy
     * @param  array<int|string, mixed>|null  $update
     */
    public function upsert(array $values, $uniqueBy, $update = null): never
    {
        throw MaintenanceScheduleException::upsertRejected();
    }

    public function delete(): never
    {
        throw MaintenanceScheduleException::cannotDelete();
    }

    public function forceDelete(): never
    {
        throw MaintenanceScheduleException::cannotDelete();
    }

    /**
     * @param  array<int, mixed>  $columns
     */
    private function assertWritable(array $columns): void
    {
        foreach ($columns as $column) {
            $name = strtolower((string) (str_contains((string) $column, '.') ? substr((string) $column, strrpos((string) $column, '.') + 1) : $column));

            if (in_array($name, AssetMaintenanceSchedule::IMMUTABLE_COLUMNS, true)) {
                throw MaintenanceScheduleException::immutableColumn($name);
            }

            if (in_array($name, AssetMaintenanceSchedule::GUARDED_COLUMNS, true) && ! AssetMaintenanceSchedule::isUnlocked($name)) {
                throw MaintenanceScheduleException::guardedColumn($name);
            }
        }
    }
}
