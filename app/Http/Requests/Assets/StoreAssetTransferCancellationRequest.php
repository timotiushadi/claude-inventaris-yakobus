<?php

namespace App\Http\Requests\Assets;

use App\Support\Assets\AssetMover;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Isian Koreksi Pemindahan (SCR-F09, BR-143, G-84): Alasan dari Master Alasan
 * Pemindahan dan, bila Periode Stock Opname berjalan, konfirmasinya (BR-142).
 * Wewenang diputuskan middleware `can:move,asset`.
 *
 * Sengaja hanya bentuk isian (uuid): keberadaan Alasan, tenant, aktif/dibuang,
 * dan seluruh larangan koreksi ditegakkan {@see AssetMover::cancelTransfer()}
 * terhadap baris yang terkunci, jadi tidak ada aturan `exists` yang bisa basi di sini.
 */
class StoreAssetTransferCancellationRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'master_transfer_reason_id' => ['required', 'string', 'uuid'],
            'audit_period_confirmed' => ['sometimes', 'boolean'],
        ];
    }
}
