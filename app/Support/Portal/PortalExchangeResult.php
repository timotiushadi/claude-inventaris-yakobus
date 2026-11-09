<?php

namespace App\Support\Portal;

/**
 * Hasil penukaran token ({@see PortalTokenExchange}): sukses membawa tiga nilai yang BOLEH masuk sesi portal
 * (id sesi kerja, id tenant, sidik); selain itu hanya varian halaman berakhir. Tidak pernah memuat token maupun rahasia.
 */
final readonly class PortalExchangeResult
{
    private function __construct(
        public ?string $workSessionId,
        public ?string $tenantId,
        public ?string $tokenHash,
        public ?PortalEndedVariant $variant,
    ) {}

    public static function signedIn(string $workSessionId, string $tenantId, string $tokenHash): self
    {
        return new self($workSessionId, $tenantId, $tokenHash, null);
    }

    public static function rejected(PortalEndedVariant $variant): self
    {
        return new self(null, null, null, $variant);
    }

    public function isSignedIn(): bool
    {
        return $this->variant === null;
    }
}
