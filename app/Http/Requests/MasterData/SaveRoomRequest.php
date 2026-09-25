<?php

namespace App\Http\Requests\MasterData;

use App\Models\Location;
use App\Rules\RoomCodeIsValid;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Tambah/ubah Ruangan (SCR-E04, FR-03, FR-04). Wewenang diperiksa
 * middleware rute (`can:master.other.manage`) -- hanya Admin (UI Blueprint
 * §7, baris SCR-E04).
 */
class SaveRoomRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $tidied = [];

        foreach (['name', 'code'] as $field) {
            if (is_string($this->input($field))) {
                $tidied[$field] = trim((string) preg_replace('/\s+/u', ' ', $this->input($field)));
            }
        }

        $this->merge($tidied);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string|Closure>
     */
    public function rules(): array
    {
        $current = $this->route('room');
        $ignoreId = $current instanceof Location ? $current->id : null;
        $mainLocationId = is_string($this->input('main_location_id')) ? $this->input('main_location_id') : null;

        return [
            'main_location_id' => [
                'required', 'string',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $exists = Location::query()->where('level', Location::LEVEL_UTAMA)->whereKey($value)->exists();

                    if (! $exists) {
                        $fail('validation.custom.room_main_location.invalid')->translate();
                    }
                },
            ],
            'name' => ['required', 'string', 'max:64'],
            'code' => ['required', 'string', new RoomCodeIsValid($mainLocationId, $ignoreId)],
            'photo' => ['nullable', 'image', 'max:5120'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
