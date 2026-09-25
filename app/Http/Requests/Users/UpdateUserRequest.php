<?php

namespace App\Http\Requests\Users;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Ubah nama/email/status aktif akun (SCR-M02), checkpoint 3.8. Tanpa kata
 * sandi -- mengganti kata sandi bukan wewenang Admin di layar ini (PRD-10
 * tidak mengatur reset paksa), hanya lewat SCR-A05 oleh pemiliknya sendiri.
 *
 * Perubahan nama/email dicatat ke user_identity_events oleh controller
 * (pola yang sama seperti ProfileController::update(), tapi actor_id-nya
 * Admin, bukan pemilik akun -- PRD-10 § Identitas Akun Sendiri: "Perubahan
 * yang dilakukan Admin atas akun orang lain dicatat dengan cara yang sama").
 *
 * Sengaja TANPA `is_active`: menonaktifkan lewat form ubah biasa akan
 * memotong jalan pemeriksaan jangkauan Admin "seluruh tenant pengguna itu"
 * (PRD-10 § Jangkauan Admin) yang cuma dijaga di tindakan Nonaktifkan/
 * Aktifkan Kembali tersendiri (SCR-M04, UserController::deactivate()/
 * reactivate()). Form ubah nama/email tidak boleh jadi jalan pintas ketiga.
 */
class UpdateUserRequest extends FormRequest
{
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
        $target = $this->route('user');
        $ignoreId = $target instanceof User ? $target->id : null;

        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:191', Rule::unique('users', 'email')->ignore($ignoreId)],
        ];
    }
}
