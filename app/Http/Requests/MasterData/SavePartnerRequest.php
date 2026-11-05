<?php

namespace App\Http\Requests\MasterData;

use App\Models\Partner;
use App\Policies\PartnerPolicy;
use App\Rules\NoExactDuplicateName;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Tambah/ubah Mitra (SCR-L09, FR-11). Kategori Pekerjaan wajib hanya bila
 * peran Vendor atau Keduanya (FR-11). Nama perusahaan yang persis sama
 * ditolak (pola 3.4-D); wewenang kelola (Admin tenant SY, BR-152) diperiksa
 * {@see PartnerPolicy} lewat middleware rute.
 */
class SavePartnerRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $tidied = [];

        foreach (['name', 'work_category', 'bank_account', 'contact_pic', 'phone', 'address'] as $field) {
            if (is_string($this->input($field))) {
                // `Str::trim` (bukan `trim()`): sama dengan TrimStrings, NBSP dan spasi lebar nol ikut terbuang.
                $tidied[$field] = Str::trim((string) preg_replace('/\s+/u', ' ', $this->input($field)));
            }
        }
        $this->merge($tidied);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $current = $this->route('partner');

        return [
            'name' => [
                'required', 'string', 'max:150',
                new NoExactDuplicateName(Partner::class, $current instanceof Partner ? $current->id : null, 'validation.custom.partner_name.duplicate'),
            ],
            'role' => ['required', Rule::in([Partner::ROLE_SUPPLIER, Partner::ROLE_VENDOR, Partner::ROLE_BOTH])],
            'work_category' => ['nullable', 'string', 'max:150', 'required_if:role,'.Partner::ROLE_VENDOR, 'required_if:role,'.Partner::ROLE_BOTH],
            'bank_account' => ['required', 'string', 'max:100'],
            'contact_pic' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['required', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
