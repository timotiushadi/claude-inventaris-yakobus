<?php

namespace App\Support\Deploy;

use App\Exceptions\WebHealthException;
use Illuminate\Foundation\Events\DiagnosingHealth;

/**
 * Pemeriksaan kesehatan SISI WEB pada `/up` (jalur D, checkpoint D.4a, G-362; keputusan pemilik P11): pendengar event
 * `DiagnosingHealth`. `deploy:preflight` hanya melihat PHP CLI dan koneksi CLI, sedangkan PHP web (FPM) dapat memakai
 * `php.ini` lain; pemeriksaan ini membaca keadaan yang SAMA dari proses web yang sedang melayani permintaan.
 *
 * Aturannya SATU sumber: {@see PreflightEvaluator::evaluateWeb()} (butir 1, 3, 5, 8a, 10 mode ketat) atas fakta dari
 * {@see PreflightFactsGatherer}; tidak ada aturan yang disalin ke sini. Tidak aktif di lingkungan `local` dan
 * `testing` (pengembangan memakai SQLite/MySQL lokal dan php.ini bebas). Gagal = {@see WebHealthException} dengan HANYA
 * kunci butir; framework me-`report()`-nya dan `/up` menjawab 500 (halaman kesehatan bawaan tidak menampilkan pesan).
 *
 * Probe server dan runtime PHP diambil dari container (test menggantinya). Probe melempar = butir 3 dan 5 gagal, dan
 * pesan galat probe tidak pernah ikut keluar (lihat {@see PreflightFactsGatherer}).
 */
class WebHealthCheck
{
    /** Lingkungan tempat pemeriksaan ini tidak berjalan. */
    public const SKIPPED_ENVIRONMENTS = ['local', 'testing'];

    public function __construct(
        private readonly PreflightEvaluator $evaluator,
        private readonly PreflightFactsGatherer $facts,
    ) {}

    public function handle(DiagnosingHealth $event): void
    {
        if (app()->environment(self::SKIPPED_ENVIRONMENTS)) {
            return;
        }

        $input = $this->facts->gather((string) config('app.env'), (string) config('app.url'));
        $failed = [];

        foreach ($this->evaluator->evaluateWeb($input) as $check) {
            if ($check->status === PreflightStatus::Fail) {
                $failed[] = $check->key;
            }
        }

        if ($failed !== []) {
            throw new WebHealthException($failed);
        }
    }
}
