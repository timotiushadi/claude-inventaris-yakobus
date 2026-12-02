<?php

namespace Tests\Support;

use App\Support\Deploy\PhpRuntime;

/**
 * Pengganti {@see PhpRuntime} untuk test `deploy:preflight`: versi, ekstensi, format GD, dan setelan ini
 * buatan, jadi hasil test tidak bergantung pada PHP mesin yang menjalankannya (CI test utama memakai 8.3).
 */
class FakePhpRuntime extends PhpRuntime
{
    /**
     * @param  array<string, bool>  $extensions  nama => dimuat (yang tidak disebut dianggap dimuat)
     * @param  array<string, bool>  $gdFormats  format => didukung
     */
    public function __construct(
        private readonly int $versionId = 80427,
        private readonly string $version = '8.4.27',
        private readonly array $extensions = [],
        private readonly array $gdFormats = ['JPEG Support' => true, 'PNG Support' => true, 'WebP Support' => true],
        private readonly string $exceptionIgnoreArgs = '1',
    ) {}

    public function versionId(): int
    {
        return $this->versionId;
    }

    public function version(): string
    {
        return $this->version;
    }

    public function extensionLoaded(string $name): bool
    {
        return $this->extensions[$name] ?? true;
    }

    public function gdFormats(): array
    {
        return $this->gdFormats;
    }

    public function iniValue(string $key): string
    {
        return $key === 'zend.exception_ignore_args' ? $this->exceptionIgnoreArgs : '';
    }
}
