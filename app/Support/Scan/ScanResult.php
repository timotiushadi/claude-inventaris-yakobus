<?php

namespace App\Support\Scan;

use App\Enums\ScanCodeKind;
use App\Models\Asset;
use App\Models\Location;

/**
 * Hasil {@see ScanCodeResolver}: jenis kode beserta modelnya bila ditemukan.
 * `asset` terisi hanya untuk jenis Asset, `room` hanya untuk jenis Room.
 */
final readonly class ScanResult
{
    public function __construct(
        public ScanCodeKind $kind,
        public ?Asset $asset = null,
        public ?Location $room = null,
    ) {}
}
