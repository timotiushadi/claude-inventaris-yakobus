<?php

namespace App\Support\Portal;

use App\Models\PurchaseOrder;
use App\Models\WorkSession;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use LogicException;
use SensitiveParameter;

/**
 * Kunjungan portal yang lolos validasi ulang (checkpoint 6.7b): sesi kerja dan PO-nya, dipasang `ValidatePortalSession`
 * sebagai atribut permintaan. Bukan `Authenticatable` dan tidak pernah dikirim ke klien apa adanya (payload berdaftar putih).
 *
 * Sejak 6.8b juga membawa sidik yang disodorkan sesi portal (dibandingkan lagi oleh penulis atas baris terkunci;
 * `#[SensitiveParameter]` supaya tidak muncul di jejak pengecualian) dan `$now` yang DIBEKUKAN sekali per permintaan oleh
 * middleware (penulis dan penilai memakai waktu yang sama; satu baris tidak terbelah di sekitar batas waktu).
 */
final readonly class PortalVisit
{
    /** Kunci atribut permintaan. */
    public const ATTRIBUTE = 'portal.visit';

    public function __construct(
        public WorkSession $session,
        public PurchaseOrder $order,
        #[SensitiveParameter] public string $presentedHash,
        public CarbonImmutable $now,
    ) {}

    /**
     * Kunjungan yang dipasang `ValidatePortalSession` pada permintaan ini. Rute portal berpagar wajib melewati middleware itu.
     *
     * @throws LogicException bila rute dipanggil tanpa melewati validasi sesi
     */
    public static function fromRequest(Request $request): self
    {
        $visit = $request->attributes->get(self::ATTRIBUTE);

        if (! $visit instanceof self) {
            throw new LogicException('Rute ini wajib melewati ValidatePortalSession.');
        }

        return $visit;
    }
}
