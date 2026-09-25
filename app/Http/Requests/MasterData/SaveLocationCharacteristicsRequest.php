<?php

namespace App\Http\Requests\MasterData;

use App\Http\Controllers\LocationCharacteristicController;
use App\Models\Location;
use App\Models\LocationCharacteristic;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Simpan seluruh tabel Karakteristik Ruangan sekaligus (SCR-E05, BR-15,
 * BR-22, checkpoint 3.7). Satu permintaan = satu baris riwayat di
 * {@see LocationCharacteristicController} -- bukan per
 * baris karakteristik (lihat catatan di `create_location_characteristic_histories_table`).
 *
 * Baris tanpa `id` = baris baru (dari tombol Tambah Baris). Baris dengan
 * `id` wajib sudah milik Ruangan ini -- SCR-E05 tidak punya tombol hapus,
 * jadi baris lama yang tidak disertakan tetap dibiarkan apa adanya, tidak
 * dibuang (BR-22 hanya mensyaratkan riwayat perubahan, bukan penghapusan).
 */
class SaveLocationCharacteristicsRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string|Closure>
     */
    public function rules(): array
    {
        $room = $this->route('room');
        $roomId = $room instanceof Location ? $room->id : null;

        return [
            'characteristics' => ['present', 'array'],
            'characteristics.*.id' => [
                'nullable', 'string',
                function (string $attribute, mixed $value, Closure $fail) use ($roomId): void {
                    $belongsToRoom = LocationCharacteristic::query()
                        ->where('location_id', $roomId)
                        ->whereKey($value)
                        ->exists();

                    if (! $belongsToRoom) {
                        $fail('validation.custom.location_characteristic.invalid')->translate();
                    }
                },
            ],
            'characteristics.*.name' => ['required', 'string', 'max:100'],
            'characteristics.*.quantity' => ['required', 'numeric', 'min:0'],
            'characteristics.*.unit' => ['required', 'string', 'max:30'],
            'characteristics.*.notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
