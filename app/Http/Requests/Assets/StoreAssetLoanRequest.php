<?php

namespace App\Http\Requests\Assets;

use App\Support\Assets\AssetLoanRecorder;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Isian Peminjaman Aset (SCR-F04, G-87): Peminjam, tanggal pinjam, tanggal
 * rencana kembali (keduanya wajib), dan catatan opsional. Wewenang diputuskan
 * middleware `can:recordLoan,asset`.
 *
 * Sengaja hanya bentuk isian: keberadaan Peminjam, tenant, aktif/dibuang, urutan
 * dan batas tanggal, serta seluruh larangan ditegakkan {@see AssetLoanRecorder}
 * terhadap baris yang terkunci, jadi tidak ada aturan `exists` yang bisa basi di sini.
 */
class StoreAssetLoanRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('borrower_id'))) {
            $this->merge(['borrower_id' => strtolower($this->input('borrower_id'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'borrower_id' => ['required', 'string', 'uuid'],
            'loan_date' => ['required', 'date_format:Y-m-d'],
            'planned_return_date' => ['required', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
