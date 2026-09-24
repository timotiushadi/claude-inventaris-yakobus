<?php

namespace App\Http\Requests\MasterData;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Penanda Review Kelompok Pajak satu kategori (SCR-L12, DD-41). Hanya
 * mencatat sudah/belum -- tanpa jejak siapa dan kapan (U-62, D-10).
 */
class ReviewTaxGroupRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'tax_group_reviewed' => ['required', 'boolean'],
        ];
    }
}
