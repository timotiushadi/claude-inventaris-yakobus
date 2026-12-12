<?php

namespace Tests\Support;

use App\Support\Deploy\SampleDataFacts;
use App\Support\Deploy\SampleDataProbe;
use Throwable;

/**
 * Pengganti {@see SampleDataProbe} untuk test `deploy:preflight` yang tidak menyentuh basis data (D.4c): menyajikan
 * jumlah buatan (bawaan nol = produksi bersih) atau melempar pengecualian, dan mencatat berapa kali dipanggil.
 */
class FakeSampleDataProbe extends SampleDataProbe
{
    /** Berapa kali probe dipanggil (test staging dan `/up` membuktikan nol). */
    public int $calls = 0;

    public function __construct(private readonly SampleDataFacts|Throwable $result = new SampleDataFacts(0, 0, 0)) {}

    public function probe(): SampleDataFacts
    {
        $this->calls++;

        if ($this->result instanceof Throwable) {
            throw $this->result;
        }

        return $this->result;
    }
}
