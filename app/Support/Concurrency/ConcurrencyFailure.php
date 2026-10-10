<?php

namespace App\Support\Concurrency;

use Closure;
use Illuminate\Contracts\Database\ConcurrencyErrorDetector;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pendeteksi kegagalan proses basis data (deadlock, batas tunggu kunci) yang dipakai bersama
 * Pemindahan Massal (checkpoint 5.3) dan penulis master yang bisa menunggu kunci milik transaksi
 * massal (G-134 butir 9, hasil M23). InnoDB membatalkan transaksi korban seluruhnya, jadi tak ada
 * keadaan separuh jadi; yang perlu ditangani hanya jawabannya ke pengguna.
 */
final class ConcurrencyFailure
{
    /**
     * Benar bila `$e` deadlock / batas tunggu kunci (SQLSTATE 40001 dan sejenisnya, lewat detektor framework).
     */
    public static function detects(Throwable $e): bool
    {
        if ($e instanceof DeadlockException) {
            return true;
        }

        return $e instanceof QueryException && app(ConcurrencyErrorDetector::class)->causedByConcurrencyError($e);
    }

    /**
     * Jalankan tulisan; false bila gagal karena kegagalan proses (sudah dicatat sebagai WARNING dan
     * dibatalkan seluruhnya oleh basis data). Galat lain, termasuk QueryException non-konkurensi,
     * dilempar ulang.
     *
     * @param  array<string, mixed>  $context
     * @param  Closure(): mixed  $write
     */
    public static function attempt(string $action, array $context, Closure $write): bool
    {
        try {
            $write();
        } catch (DeadlockException|QueryException $e) {
            if (! self::detects($e)) {
                throw $e;
            }

            Log::warning('Penulisan master dibatalkan karena kegagalan proses basis data.', [
                'action' => $action,
                ...$context,
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            return false;
        }

        return true;
    }
}
