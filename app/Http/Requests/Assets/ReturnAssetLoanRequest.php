<?php

namespace App\Http\Requests\Assets;

use App\Support\Assets\AssetLoanReturner;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Isian Pengembalian Aset (SCR-F05/F06, G-87): tanggal kembali, nama orang yang
 * mengembalikan (wajib, paling banyak 100 karakter sesuai kolomnya), dan catatan
 * kondisi opsional. Wewenang diputuskan middleware `can:recordLoan,asset`.
 *
 * Nama berisi spasi saja ditolak `required`: middleware TrimStrings dan
 * ConvertEmptyStringsToNull sudah mengubahnya menjadi null sebelum validasi.
 * Larangan bisnis (sudah dikembalikan, tanggal melewati hari ini atau sebelum
 * tanggal pinjam) ditegakkan {@see AssetLoanReturner} terhadap baris terkunci.
 */
class ReturnAssetLoanRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'actual_return_date' => ['required', 'date_format:Y-m-d'],
            'returned_by_name' => ['required', 'string', 'max:100'],
            'return_condition_note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
