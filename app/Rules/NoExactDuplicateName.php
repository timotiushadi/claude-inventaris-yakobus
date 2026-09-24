<?php

namespace App\Rules;

use App\Support\MasterData\ItemNameChecker;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;

/**
 * Menolak nama master bertenant yang persis sama dengan baris lain di tenant
 * aktif (keputusan 3.4-D): huruf besar/kecil dan seluruh spasi diabaikan.
 * Baris yang sudah dibuang tidak dihitung, jadi namanya boleh dipakai lagi.
 *
 * Cakupan tenant datang dari global scope model, bukan dari aturan ini.
 */
class NoExactDuplicateName implements ValidationRule
{
    /**
     * @param  class-string<Model>  $modelClass
     */
    public function __construct(
        private readonly string $modelClass,
        private readonly ?string $ignoreId,
        private readonly string $messageKey,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $checker = app(ItemNameChecker::class);
        $key = $checker->exactKey((string) $value);

        $duplicate = $this->modelClass::query()
            ->when($this->ignoreId !== null, fn ($query) => $query->whereKeyNot($this->ignoreId))
            ->pluck('name')
            ->contains(fn (mixed $name): bool => $checker->exactKey((string) $name) === $key);

        if ($duplicate) {
            $fail($this->messageKey)->translate();
        }
    }
}
