<?php

namespace App\Support\WorkSessions;

use Closure;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use SensitiveParameter;

/**
 * Token Sesi Kerja Vendor `{KODE_TENANT}.{rahasia}` (ADR-0013 butir 4, DA-13-2, G-198), checkpoint 6.7a. Kode tenant WAJIB
 * huruf besar (`^[A-Z]{1,8}$`; kolasi `tenants.code` tidak peka huruf, jadi bentuk huruf kecil ditolak di sini, bukan lewat
 * kolasi). Rahasia = 48 karakter `[A-Za-z0-9]` dari CSPRNG (`Str::random(48)`, sekitar 285 bit), peka huruf besar/kecil.
 * Yang tersimpan di database HANYA {@see self::hash()} (SHA-256 heksadesimal huruf kecil dari rahasia); teks token tidak
 * pernah disimpan dan hanya tampil sekali kepada pembuka sesi lewat {@see self::reveal()}.
 *
 * Pembatas kebocoran tidak sengaja: rahasia disimpan di dalam closure (tidak muncul di `var_export`, `(array)`, atau
 * `json_encode`), `__debugInfo` menyensornya (`print_r`, `var_dump`), `serialize` melempar, dan parameter berisi rahasia
 * memakai `#[SensitiveParameter]` (jejak pengecualian tidak memuat nilainya). Kelas ini murni (tanpa database); 6.7b memakai
 * {@see self::parse()} dan {@see self::hashSecret()} untuk penukaran token di Portal.
 */
final readonly class WorkSessionToken
{
    public const SECRET_LENGTH = 48;

    /** Satu-satunya regex kode tenant (bentuk `tenants.code`); `TOKEN_PATTERN` dibangun darinya. */
    private const CODE_REGEX = '[A-Z]{1,8}';

    private const CODE_PATTERN = '/\A'.self::CODE_REGEX.'\z/';

    private const SECRET_PATTERN = '/\A[A-Za-z0-9]{48}\z/';

    private const TOKEN_PATTERN = '/\A('.self::CODE_REGEX.')\.([A-Za-z0-9]{48})\z/';

    /** @var Closure(): string */
    private Closure $secret;

    private function __construct(public string $code, #[SensitiveParameter] string $secret)
    {
        $this->secret = static fn (): string => $secret;
    }

    /**
     * Token baru untuk tenant ini. `$tenantCode` WAJIB huruf besar (bentuk `tenants.code`).
     *
     * @throws LogicException kode tenant bukan `^[A-Z]{1,8}$`
     */
    public static function generate(string $tenantCode): self
    {
        if (preg_match(self::CODE_PATTERN, $tenantCode) !== 1) {
            throw new LogicException('Kode tenant token harus 1 sampai 8 huruf besar A-Z (ADR-0013 butir 4).');
        }

        return new self($tenantCode, Str::random(self::SECRET_LENGTH));
    }

    /**
     * Sidik SHA-256 heksadesimal huruf kecil (64 karakter) dari rahasia ini: satu-satunya yang disimpan.
     */
    public function hash(): string
    {
        return self::hashSecret(($this->secret)());
    }

    /**
     * Teks token lengkap `{KODE}.{rahasia}`. Hanya untuk ditampilkan SEKALI kepada pembuka sesi; jangan disimpan.
     */
    public function reveal(): string
    {
        return $this->code.'.'.($this->secret)();
    }

    /**
     * Sidik dari rahasia mentah (tanpa kode tenant). Satu-satunya fungsi sidik: dipakai {@see self::hash()} dan penukaran
     * token 6.7b.
     *
     * @throws InvalidArgumentException rahasia bukan 48 karakter alfanumerik
     */
    public static function hashSecret(#[SensitiveParameter] string $secret): string
    {
        if (preg_match(self::SECRET_PATTERN, $secret) !== 1) {
            throw new InvalidArgumentException('Rahasia token harus 48 karakter alfanumerik (ADR-0013 butir 4).');
        }

        return hash('sha256', $secret);
    }

    /**
     * Urai teks token menjadi kode tenant dan rahasia, atau null bila bentuknya salah (huruf kecil pada kode, panjang
     * rahasia bukan 48, karakter di luar `[A-Za-z0-9]`, spasi, titik ganda, Unicode). FUNGSI MURNI, tanpa query: yang
     * tidak cocok ditolak sebelum menyentuh database (ADR-0013 butir 4).
     *
     * @return array{code: string, secret: string}|null
     */
    public static function parse(#[SensitiveParameter] string $raw): ?array
    {
        if (preg_match(self::TOKEN_PATTERN, $raw, $matches) !== 1) {
            return null;
        }

        return ['code' => $matches[1], 'secret' => $matches[2]];
    }

    /**
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return ['code' => $this->code, 'secret' => '[disensor]'];
    }

    /**
     * @return never
     */
    public function __serialize(): array
    {
        throw new LogicException('Token sesi kerja tidak boleh diserialisasi (ADR-0013 butir 4).');
    }
}
