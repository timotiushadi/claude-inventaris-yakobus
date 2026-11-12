<?php

namespace App\Support\Portal;

use App\Exceptions\VendorWorkException;
use Illuminate\Http\JsonResponse;

/**
 * Pembangun galat JSON Portal Vendor (checkpoint 6.8b, ADR-0013 butir 12, kontrak §4.3 rencana 6.8b).
 *
 * Badan SELALU `{reason}` atau `{reason:'invalid', errors:{isian:[kode]}}`. Klien tidak pernah memakai teks server:
 * teks tampil dari `portal.reason.{reason}` dan `portal.field_error.{kode}` di klien (dijaga paritas kuncinya, B17).
 * Status HTTP tiap alasan SATU tempat di sini.
 */
final class PortalJsonError
{
    public const SERVER_ERROR = 'server_error';

    public const CONCURRENCY_RETRY = 'concurrency_retry';

    public const NOT_ACCEPTABLE = 'not_acceptable';

    /**
     * Status HTTP bawaan tiap alasan. Konflik (`VendorWorkException::CONFLICT_REASONS`) 409.
     *
     * @var array<string, int>
     */
    private const STATUS = [
        VendorWorkException::REASON_NOT_IN_PO => 404,
        VendorWorkException::REASON_SESSION_ENDED => 403,
        VendorWorkException::REASON_INVALID => 422,
        self::CONCURRENCY_RETRY => 409,
        self::NOT_ACCEPTABLE => 406,
        self::SERVER_ERROR => 500,
        'not_found' => 404,
        'method_not_allowed' => 405,
        'photo_too_large' => 413,
        'csrf_mismatch' => 419,
        'rate_limited' => 429,
        'unavailable' => 503,
    ];

    /**
     * Kode galat isian yang dapat muncul di `errors.{isian}` (penulis, validasi HTTP, dan pemeriksa berkas).
     *
     * @var list<string>
     */
    private const FIELD_ERRORS = [
        'required',
        'invalid',
        'invalid_type',
        'too_long',
        'photo_too_large',
        VendorWorkException::REASON_PHOTO_TYPE,
        VendorWorkException::REASON_PHOTO_HEIC,
        VendorWorkException::REASON_PHOTO_PIXELS,
    ];

    /**
     * Semua alasan yang dapat dikirim server.
     *
     * @return list<string>
     */
    public static function reasons(): array
    {
        return array_values(array_unique([
            ...array_keys(self::STATUS),
            ...VendorWorkException::CONFLICT_REASONS,
        ]));
    }

    /**
     * @return list<string>
     */
    public static function fieldErrors(): array
    {
        return self::FIELD_ERRORS;
    }

    /**
     * Status HTTP untuk alasan (konflik = 409; tak dikenal = 500).
     */
    public static function statusFor(string $reason): int
    {
        if (in_array($reason, VendorWorkException::CONFLICT_REASONS, true)) {
            return 409;
        }

        return self::STATUS[$reason] ?? 500;
    }

    /**
     * Alasan untuk status HTTP bawaan penangan (tanpa rute, metode, besar badan, CSRF, laju, perawatan).
     */
    public static function reasonForStatus(int $status): string
    {
        return match ($status) {
            404 => 'not_found',
            405 => 'method_not_allowed',
            406 => self::NOT_ACCEPTABLE,
            413 => 'photo_too_large',
            419 => 'csrf_mismatch',
            429 => 'rate_limited',
            503 => 'unavailable',
            default => self::SERVER_ERROR,
        };
    }

    /**
     * @param  array<string, list<string>>  $errors  hanya untuk alasan `invalid`
     * @param  array<string, string>  $headers
     */
    public static function response(string $reason, array $errors = [], ?int $status = null, array $headers = []): JsonResponse
    {
        $body = ['reason' => $reason];

        if ($errors !== []) {
            $body['errors'] = $errors;
        }

        return new JsonResponse($body, $status ?? self::statusFor($reason), $headers);
    }

    /**
     * 422 `invalid` dengan kode galat per isian.
     *
     * @param  array<string, list<string>>  $errors
     */
    public static function invalid(array $errors): JsonResponse
    {
        return self::response(VendorWorkException::REASON_INVALID, $errors);
    }
}
