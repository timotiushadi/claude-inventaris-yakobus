<?php

namespace Tests\Support;

use App\Models\Asset;
use App\Models\AssetDraft;
use App\Support\Assets\AssetDraftRules;
use App\Support\Assets\AssetFinalizer;
use App\Support\Assets\AssetNumberIssuer;
use App\Support\Invoice\InvoiceFiles;
use App\Support\Transfers\GiftValuationResolver;
use App\Support\Transfers\InterTenantGrantReceiver;
use App\Support\Transfers\InterTenantTransferLedger;
use Illuminate\Contracts\Foundation\Application;
use Throwable;

/**
 * Penulis aset uji untuk test data contoh (jalur D, checkpoint D.3d): meneruskan semua panggilan ke
 * {@see AssetFinalizer} asli KECUALI panggilan ke-`$failOn`, yang melempar `$error` SEBELUM menyentuh basis
 * data. Dipasang lewat `$app->bind(AssetFinalizer::class, fn () => FailingAssetFinalizer::make(...))` dan
 * dilepas dengan `$app->bind(AssetFinalizer::class, AssetFinalizer::class)`.
 */
final class FailingAssetFinalizer extends AssetFinalizer
{
    private int $calls = 0;

    private int $failOn = 0;

    private ?Throwable $error = null;

    public static function make(Application $app, int $failOn, Throwable $error): self
    {
        $finalizer = new self(
            $app->make(AssetDraftRules::class),
            $app->make(AssetNumberIssuer::class),
            $app->make(InvoiceFiles::class),
            $app->make(GiftValuationResolver::class),
            $app->make(InterTenantTransferLedger::class),
            $app->make(InterTenantGrantReceiver::class),
        );
        $finalizer->failOn = $failOn;
        $finalizer->error = $error;

        return $finalizer;
    }

    /**
     * @return non-empty-list<Asset>
     */
    public function finalizeMany(AssetDraft $draft, string $userId): array
    {
        $this->calls++;

        if ($this->calls === $this->failOn && $this->error !== null) {
            throw $this->error;
        }

        return parent::finalizeMany($draft, $userId);
    }
}
