<?php

namespace App\Support\WorkSessions;

use App\Models\WorkSession;
use LogicException;
use SensitiveParameter;

/**
 * Hasil membuka sesi atau menerbitkan ulang tautan (ADR-0013 butir 4, 7, 8): sesi tersimpan DAN token yang tampil SEKALI.
 * Teks token hanya terbaca lewat {@see self::reveal()}; objek ini tidak pernah disimpan, di-flash, atau dikirim sebagai
 * prop halaman. Dump (`print_r`, `var_dump`) menyensor token; `serialize` melempar.
 */
final readonly class IssuedWorkSessionLink
{
    public function __construct(public WorkSession $session, #[SensitiveParameter] private WorkSessionToken $token) {}

    /**
     * Teks token lengkap `{KODE}.{rahasia}`: tampilkan sekali lalu buang.
     */
    public function reveal(): string
    {
        return $this->token->reveal();
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['session' => $this->session->getKey(), 'token' => '[disensor]'];
    }

    public function __serialize(): array
    {
        throw new LogicException('Tautan sesi kerja tidak boleh diserialisasi (ADR-0013 butir 4).');
    }
}
