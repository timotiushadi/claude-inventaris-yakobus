<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\Log;
use Monolog\Handler\TestHandler;

/**
 * Menangkap catatan log milik handler pengecualian lewat channel Monolog
 * dalam memori. `Log::spy()` tidak cukup: handler memakai logger terikat di
 * kontainer, jadi channel bawaan dialihkan ke `TestHandler`.
 */
trait CapturesLogRecords
{
    protected function captureLogRecords(): TestHandler
    {
        config([
            'logging.default' => 'memory',
            'logging.channels.memory' => ['driver' => 'monolog', 'handler' => TestHandler::class],
        ]);
        Log::forgetChannel('memory');

        /** @var TestHandler $handler */
        $handler = Log::channel('memory')->getLogger()->getHandlers()[0];

        return $handler;
    }
}
