<?php

namespace App\Support\Deploy;

/**
 * Jumlah jejak data contoh staging di basis data (jalur D, checkpoint D.4c, G-365), bahan butir 15 `deploy:preflight`.
 * HANYA angka: surel akun, nama Mitra atau Donatur, dan keterangan aset tidak pernah keluar dari {@see SampleDataProbe},
 * karena keluaran preflight dibaca di log Actions repo PUBLIK.
 */
final readonly class SampleDataFacts
{
    public function __construct(
        public int $demoAccounts,
        public int $sampleAssets,
        public int $sampleMasters,
    ) {}

    public function total(): int
    {
        return $this->demoAccounts + $this->sampleAssets + $this->sampleMasters;
    }
}
