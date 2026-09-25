<?php

namespace App\Rules;

use App\Models\Location;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Kode Lokasi Utama (BR-162, SCR-L15): dua digit kelipatan sepuluh, unik
 * lintas tenant -- kecuali {@see Location::CODE_UNKNOWN} (99), yang
 * dicadangkan untuk placeholder "Tidak Diketahui" dan tidak dapat dipilih
 * lewat form tambah/ubah biasa (BR-159).
 *
 * Keunikan diperiksa lintas seluruh tenant secara sengaja (bukan hanya
 * tenant aktif) -- lihat catatan di migrasi `create_locations_table`.
 */
class MainLocationCodeIsValid implements ValidationRule
{
    public function __construct(
        private readonly ?string $ignoreId = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $code = (string) $value;

        if (! preg_match('/^[0-9]{2}$/', $code) || ((int) $code) % 10 !== 0 || $code === '00') {
            $fail('validation.custom.main_location_code.format')->translate();

            return;
        }

        if ($code === Location::CODE_UNKNOWN && ! $this->isOwnUnchangedCode($code)) {
            $fail('validation.custom.main_location_code.reserved')->translate();

            return;
        }

        $duplicate = Location::query()
            ->withoutGlobalScopes()
            ->where('level', Location::LEVEL_UTAMA)
            ->where('code', $code)
            ->when($this->ignoreId !== null, fn ($query) => $query->whereKeyNot($this->ignoreId))
            ->exists();

        if ($duplicate) {
            $fail('validation.custom.main_location_code.duplicate')->translate();
        }
    }

    /**
     * Ubah (SCR-L15) baris placeholder 99 tanpa mengganti kodenya tetap
     * diperbolehkan -- yang ditolak hanya kode 99 yang **baru** dipasang.
     */
    private function isOwnUnchangedCode(string $code): bool
    {
        if ($this->ignoreId === null) {
            return false;
        }

        return Location::query()->withoutGlobalScopes()->whereKey($this->ignoreId)->value('code') === $code;
    }
}
