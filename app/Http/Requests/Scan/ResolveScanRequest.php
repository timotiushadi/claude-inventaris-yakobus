<?php

namespace App\Http\Requests\Scan;

use App\Support\Authorization\AbilityResolver;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Isian Scan (SCR-D01): satu teks kode, dari kamera atau ketikan manual.
 * Wewenang: kapabilitas `asset.scan-qr`. Isinya tidak dipercaya; penggolongan
 * dilakukan ScanCodeResolver.
 */
class ResolveScanRequest extends FormRequest
{
    /** Galat validasi kembali ke layar pemindai, bukan ke halaman sebelumnya. */
    protected $redirectRoute = 'scan.index';

    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && app(AbilityResolver::class)->has($user, 'asset.scan-qr');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:2048'],
        ];
    }
}
