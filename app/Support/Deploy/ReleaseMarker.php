<?php

namespace App\Support\Deploy;

/**
 * Pembaca penanda rilis (jalur D, checkpoint D.4a, ROADMAP G-362, ADR-0015). `scripts/deploy/remote.sh prepare` menulis
 * nonce acak per deploy (32 heksadesimal huruf kecil, BUKAN id rilis) ke `releases/<id>/RELEASE_MARKER`, di LUAR `public/`
 * (tidak pernah dilayani web server), izin 640. Rute `GET /up/release` menyajikan isinya sehingga runner dapat memastikan
 * bahwa permintaan sungguh dijawab KODE rilis yang baru diaktifkan: PHP menyimpan cache jalur (realpath cache) beberapa
 * menit sesudah tautan `current` berganti, dan rilis lama menjawab `/up` dengan 200 yang sama.
 *
 * Kelas biasa (bukan final) dengan jalur yang dapat diganti lewat container, supaya test tidak menulis ke akar repo.
 * Isi yang tidak sah (bukan persis 32 heksadesimal huruf kecil, boleh diakhiri satu baris baru) dianggap tidak ada:
 * isi berkas TIDAK PERNAH dipantulkan ke pembaca.
 */
class ReleaseMarker
{
    /** Modifier `D`: tanpa itu `$` juga cocok sebelum baris baru terakhir dan "<penanda>\n\n" lolos. */
    public const PATTERN = '/^[0-9a-f]{32}$/D';

    /** Berkas penanda paling banyak 33 byte (32 heksa + baris baru); dibaca sedikit lebih dari itu agar isi panjang terdeteksi. */
    private const READ_LIMIT = 65;

    public function __construct(private readonly ?string $path = null) {}

    public function path(): string
    {
        return $this->path ?? base_path('RELEASE_MARKER');
    }

    /** Penanda sah, atau null bila berkas tidak ada, tidak terbaca, atau isinya tidak sah. */
    public function read(): ?string
    {
        $path = $this->path();

        if (! is_file($path) || is_link($path)) {
            return null;
        }

        $content = @file_get_contents($path, false, null, 0, self::READ_LIMIT);

        if (! is_string($content)) {
            return null;
        }

        $marker = str_ends_with($content, "\n") ? substr($content, 0, -1) : $content;

        return preg_match(self::PATTERN, $marker) === 1 ? $marker : null;
    }
}
