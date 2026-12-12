<?php

namespace App\Console\Commands;

use App\Support\Deploy\PreflightEvaluator;
use App\Support\Deploy\PreflightFactsGatherer;
use App\Support\Deploy\PreflightStatus;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Pemeriksaan prasyarat deploy (jalur D, checkpoint D.3, ADR-0015 "Syarat sebelum go-live", G-357). Dijalankan
 * `scripts/deploy/remote.sh prepare` pada rilis BARU sebelum `optimize` dan `migrate`: gagal (exit 1) berarti
 * deploy berhenti tanpa menyentuh basis data. Aturannya satu-satunya ada di {@see PreflightEvaluator} dan fakta
 * dikumpulkan {@see PreflightFactsGatherer} (juga dipakai pemeriksaan kesehatan web `/up`, D.4a); perintah ini hanya
 * mencetak hasilnya.
 *
 * Keluaran dibaca di log Actions repo PUBLIK: hanya status per butir, nomor, label, dan nilai yang aman
 * (versi server, nama koneksi, setelan). Tidak pernah kata sandi basis data, `APP_KEY`, atau pesan galat
 * driver (pesan pengecualian koneksi dapat memuat nama pengguna dan host); kegagalan koneksi hanya melaporkan
 * kode galat. Sumber data (butir 13) hanya menyebut label dan nama kelas pengecualian, dan disk (butir 14) tidak
 * pernah menyebut jalur. Berjalan sebelum migrasi pertama, jadi tidak butuh tabel; satu-satunya pembacaan tabel adalah
 * butir 15 (jejak data contoh, hanya bila menuju production, D.4c) dan ia menganggap tabel yang belum ada sebagai OK.
 */
#[Signature('deploy:preflight {--expect-env= : Nilai APP_ENV yang diharapkan (staging atau production)} {--expect-url= : Nilai APP_URL yang diharapkan}')]
#[Description('Periksa prasyarat server sebelum migrasi: basis data, konfigurasi, dan PHP (jalur D)')]
class DeployPreflight extends Command
{
    public function handle(PreflightEvaluator $evaluator, PreflightFactsGatherer $facts): int
    {
        $expectEnv = trim((string) $this->option('expect-env'));
        $expectUrl = trim((string) $this->option('expect-url'));

        if ($expectEnv === '' || $expectUrl === '') {
            $this->components->error('Opsi --expect-env dan --expect-url wajib diisi.');

            return self::FAILURE;
        }

        $checks = $evaluator->evaluate($facts->gather($expectEnv, $expectUrl, includeSampleData: true));

        foreach ($checks as $check) {
            $this->line(sprintf(
                '[%s] %s %s%s',
                $check->status->value,
                $check->key,
                $check->label,
                $check->detail === '' ? '' : ' ('.$check->detail.')',
            ));
        }

        $failed = array_values(array_filter($checks, fn ($check): bool => $check->status === PreflightStatus::Fail));

        if ($failed !== []) {
            $this->components->error(sprintf('Preflight GAGAL: %d butir (%s). Migrasi tidak dijalankan.', count($failed), implode(', ', array_map(fn ($check): string => $check->key, $failed))));

            return self::FAILURE;
        }

        $this->components->info('Preflight lulus.');

        return self::SUCCESS;
    }
}
