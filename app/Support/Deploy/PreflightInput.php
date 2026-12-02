<?php

namespace App\Support\Deploy;

/**
 * Seluruh fakta yang dibutuhkan {@see PreflightEvaluator}, dikumpulkan `deploy:preflight` dari konfigurasi,
 * PHP, dan server basis data. Evaluator murni: tidak membaca apa pun sendiri, sehingga setiap butir dapat
 * diuji dengan nilai buatan.
 */
final readonly class PreflightInput
{
    /**
     * @param  array<string, bool>  $extensions  nama ekstensi => dimuat
     * @param  array<string, bool>  $gdFormats  'JPEG Support', 'PNG Support', 'WebP Support' => didukung
     * @param  string  $serverErrorCode  kode galat koneksi (tanpa pesan) bila `$server` null
     */
    public function __construct(
        public string $defaultConnection,
        public ?string $driver,
        public ?ServerFacts $server,
        public string $serverErrorCode,
        public bool $appKeyPresent,
        public bool $appDebug,
        public string $appEnv,
        public string $appUrl,
        public string $expectEnv,
        public string $expectUrl,
        public bool $demoAccountsEnabled,
        public int $phpVersionId,
        public string $phpVersion,
        public array $extensions,
        public array $gdFormats,
        public bool $ssrEnabled,
        public string $exceptionIgnoreArgs,
    ) {}
}
