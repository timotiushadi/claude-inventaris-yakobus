<?php

namespace App\Support\Transfers;

use App\Enums\GiftValuationPolicy;
use App\Enums\TaxGroup;

/**
 * Hasil {@see GiftValuationResolver}: nilai, tanggal perolehan, dan umur ekonomis aset BARU hasil
 * hibah (checkpoint 5.6b, G-97). Objek nilai tak berubah; hanya dibuat resolver. Uang tetap teks
 * desimal `decimal(18,2)` (DD-18, tanpa FLOAT); null berarti tidak ada nilai (tidak pernah dijadikan 0).
 * `$policy` mencatat kebijakan yang menghasilkannya (tidak disimpan per aset, G-168 butir 5).
 */
final readonly class GiftValuation
{
    public function __construct(
        public ?string $purchasePrice,
        public ?string $otherCosts,
        public ?string $acquisitionValue,
        public ?int $acquiredDay,
        public ?int $acquiredMonth,
        public ?int $acquiredYear,
        public ?int $usefulLifeYears,
        public ?TaxGroup $taxGroup,
        public ?string $bookValueAccounting,
        public ?string $bookValueTax,
        public GiftValuationPolicy $policy,
    ) {}
}
