<?php

namespace App\Rules;

use App\Models\Location;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Kode sub-lokasi Ruangan (FR-03, FR-04, SCR-E04): dua digit, dibangkitkan
 * sistem berurutan mulai 01 (sebelum 12 Desember 2026: kelipatan sepuluh)
 * tapi boleh diubah petugas ke nilai lain -- jadi hanya format dua digit dan
 * keunikan di bawah Lokasi Utama yang sama (`UNIQUE(parent_id, code)`) yang
 * diperiksa di sini, bukan pola urutannya (itu murni saran awal form).
 */
class RoomCodeIsValid implements ValidationRule
{
    public function __construct(
        private readonly ?string $mainLocationId,
        private readonly ?string $ignoreId = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $code = (string) $value;

        if (! preg_match('/^[0-9]{2}$/', $code)) {
            $fail('validation.custom.room_code.format')->translate();

            return;
        }

        if ($this->mainLocationId === null) {
            return;
        }

        $duplicate = Location::query()
            ->withoutGlobalScopes()
            ->where('level', Location::LEVEL_RUANGAN)
            ->where('parent_id', $this->mainLocationId)
            ->where('code', $code)
            ->when($this->ignoreId !== null, fn ($query) => $query->whereKeyNot($this->ignoreId))
            ->exists();

        if ($duplicate) {
            $fail('validation.custom.room_code.duplicate')->translate();
        }
    }
}
