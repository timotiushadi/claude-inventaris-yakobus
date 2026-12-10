<?php

namespace App\Exceptions;

use App\Support\Deploy\PreflightEvaluator;
use RuntimeException;

/**
 * Pemeriksaan kesehatan sisi web gagal (jalur D, checkpoint D.4a, G-362): `/up` menjawab 500 dan pengecualian ini
 * dilaporkan lewat `report()`. HANYA kunci butir (mis. "10", "5") yang dibawa, di pesan dan di {@see self::context()};
 * tidak pernah pesan galat driver, nama pengguna atau host basis data, jalur, atau nilai konfigurasi. Pengecualian
 * pencetusnya (mis. galat koneksi) sengaja TIDAK dirantai sebagai `previous`: `report()` mencatat rantai itu lengkap
 * dengan pesannya.
 */
class WebHealthException extends RuntimeException
{
    /**
     * @param  list<string>  $failedItems  kunci butir {@see PreflightEvaluator} yang gagal
     */
    public function __construct(public readonly array $failedItems)
    {
        parent::__construct('Pemeriksaan kesehatan sisi web gagal (butir: '.implode(', ', $failedItems).').');
    }

    /**
     * Konteks log (dibaca penangan galat Laravel): hanya kunci butir.
     *
     * @return array{failed_items: list<string>}
     */
    public function context(): array
    {
        return ['failed_items' => $this->failedItems];
    }
}
