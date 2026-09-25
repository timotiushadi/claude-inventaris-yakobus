<?php

namespace App\Http\Requests\Users;

use App\Concerns\PasswordValidationRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Bikin akun baru (SCR-M02), checkpoint 3.8. Wewenang diperiksa middleware
 * rute (`can:user-role.manage`) -- layar ini tidak menyasar tenant tertentu,
 * jadi jangkauan Admin (AdminReach) tidak ikut campur di sini.
 *
 * Kata sandi sementara diketik Admin sendiri (K-4, bukan dibuat sistem
 * otomatis) -- aturannya sama seperti SCR-A05 lewat PasswordValidationRules.
 * Akun baru selalu `must_change_password = true`; itu bukan input pengguna,
 * jadi tidak ada di sini (lihat UserController::store()).
 */
class StoreUserRequest extends FormRequest
{
    use PasswordValidationRules;

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim((string) preg_replace('/\s+/u', ' ', $this->input('name')))]);
        }

        if (is_string($this->input('email'))) {
            $this->merge(['email' => trim(mb_strtolower($this->input('email')))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:191', 'unique:users,email'],
            'temporary_password' => $this->passwordRules(),
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
