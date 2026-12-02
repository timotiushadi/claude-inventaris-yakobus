<?php

namespace App\Support\Deploy;

/**
 * Pembaca keadaan PHP untuk `deploy:preflight` (jalur D, D.3). Kelas biasa (bukan final) supaya test
 * mengganti versi dan ekstensi tanpa mengubah mesin yang menjalankan test (CI test utama memakai PHP 8.3,
 * sedangkan server tujuan memakai 8.4).
 */
class PhpRuntime
{
    public function versionId(): int
    {
        return PHP_VERSION_ID;
    }

    public function version(): string
    {
        return PHP_VERSION;
    }

    public function extensionLoaded(string $name): bool
    {
        return extension_loaded($name);
    }

    /**
     * Dukungan format gambar GD ("JPEG Support", "PNG Support", "WebP Support"); kosong bila GD tidak dimuat.
     *
     * @return array<string, bool>
     */
    public function gdFormats(): array
    {
        if (! function_exists('gd_info')) {
            return [];
        }

        $formats = [];

        foreach (gd_info() as $name => $supported) {
            $formats[(string) $name] = (bool) $supported;
        }

        return $formats;
    }

    public function iniValue(string $key): string
    {
        return (string) ini_get($key);
    }
}
