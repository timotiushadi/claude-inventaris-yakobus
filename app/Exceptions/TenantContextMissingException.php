<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Dilempar saat sebuah query pada tabel bertenant dijalankan tanpa tenant aktif.
 *
 * ADR-0001 melepas jaminan isolasi tingkat infrastruktur: tidak ada lagi batas
 * koneksi database yang mencegah tenant A membaca baris tenant B. Query scope
 * menjadi baris pertahanan tunggal, dan konsekuensinya query tanpa konteks wajib
 * berhenti — bukan diam-diam mengembalikan seluruh baris lintas tenant.
 *
 * Ini menandai cacat pemrograman, bukan penolakan wewenang. Karena itu bukan
 * turunan HttpException dan tidak berakhir 403: pengguna tidak dapat
 * memperbaikinya, dan menyembunyikannya jadi halaman rapi akan menutupi bug yang
 * justru harus terlihat. Penolakan wewenang ditangani Gate/Policy (ADR-0003).
 */
class TenantContextMissingException extends RuntimeException
{
    public static function forQuery(string $model): self
    {
        return new self(
            "Query pada [{$model}] dijalankan tanpa tenant aktif. Setiap query pada tabel "
            .'bertenant wajib melewati tenant aktif (ADR-0001). Bila pembacaan lintas tenant '
            .'memang dikehendaki, nyatakan secara sadar lewat TenantContext::runWithout() (tidak berlaku untuk Buku Perpindahan Antar Tenant, ADR-0012 butir 5).'
        );
    }

    public static function forContext(): self
    {
        return new self(
            'Tenant aktif belum ditetapkan. Pakai TenantContext::has() atau idOrNull() bila '
            .'ketiadaan tenant adalah keadaan yang sah pada titik ini.'
        );
    }
}
