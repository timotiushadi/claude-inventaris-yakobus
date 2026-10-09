<?php

namespace App\Http\Requests\Assets;

use App\Support\Assets\AssetMover;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Isian Pemindahan Aset Permanen (SCR-F02): Ruangan tujuan, Alasan Pemindahan
 * dari master, dan lokasi aset yang dilihat pengguna saat membuka form.
 * Wewenang diputuskan middleware `can:move,asset`.
 *
 * Sengaja hanya bentuk isian (uuid): keberadaan Ruangan dan Alasan, tenant,
 * aktif/dibuang, dan seluruh larangan bisnis ditegakkan {@see AssetMover}
 * terhadap baris yang terkunci, jadi tidak ada aturan `exists` yang bisa basi
 * di sini.
 */
class StoreAssetTransferRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'to_location_id' => ['required', 'string', 'uuid'],
            'master_transfer_reason_id' => ['required', 'string', 'uuid'],
            'expected_location_id' => ['required', 'string', 'uuid'],
            'audit_period_confirmed' => ['sometimes', 'boolean'],
        ];
    }
}
