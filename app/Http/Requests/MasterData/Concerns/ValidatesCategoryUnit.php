<?php

namespace App\Http\Requests\MasterData\Concerns;

use Illuminate\Database\Query\Builder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * Satuan Hitung pada form kategori (SCR-L02/L03): dari daftar tertutup
 * (BR-177, DD-51), hanya satuan aktif yang belum dibuang -- kecuali satuan
 * yang sudah dipilih kategori itu, supaya menyimpan ulang tidak gagal
 * setelah satuannya dinonaktifkan.
 */
trait ValidatesCategoryUnit
{
    protected function categoryUnitRule(?string $currentUnitId): Exists
    {
        return Rule::exists('master_units', 'id')
            ->whereNull('deleted_at')
            ->where(function (Builder $query) use ($currentUnitId): void {
                $query->where('is_active', true);

                if ($currentUnitId !== null) {
                    $query->orWhere('id', $currentUnitId);
                }
            });
    }
}
