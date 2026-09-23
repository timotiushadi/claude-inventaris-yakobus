<?php

namespace App\Exceptions;

use App\Contracts\Dashboard\DashboardDataProvider;
use RuntimeException;

/**
 * Dilempar saat resolusi {@see DashboardDataProvider}
 * gagal -- ADR-0004, fail closed bukan fail silent.
 *
 * Tidak ada fallback diam-diam ke fixture maupun ke provider kosong dalam
 * kondisi manapun: env var kosong, nilai tidak dikenal, dan `domain` yang
 * dipilih padahal implementasinya belum ada (Group C belum dibangun) sama-sama
 * melempar exception ini -- bukan mengembalikan dashboard kosong yang
 * membingungkan.
 */
class DashboardDataSourceException extends RuntimeException
{
    public static function forMissingValue(): self
    {
        return new self(
            'DASHBOARD_DATA_SOURCE belum diset. Isi dengan "fixture" atau '
            .'"domain" (ADR-0004) -- tidak ada nilai bawaan yang dipilih diam-diam.'
        );
    }

    public static function forUnknownValue(string $value): self
    {
        return new self(
            "DASHBOARD_DATA_SOURCE berisi nilai tidak dikenal: \"{$value}\". "
            .'Nilai yang sah hanya "fixture" atau "domain" (ADR-0004).'
        );
    }

    public static function forUnimplementedDomainProvider(): self
    {
        return new self(
            'DASHBOARD_DATA_SOURCE=domain dipilih, tapi implementasi domain '
            .'provider belum ada -- Group C (tabel aset, transaksi, dst.) belum '
            .'dibangun. Tetap pakai "fixture" sampai Group C berdiri (ADR-0004).'
        );
    }
}
