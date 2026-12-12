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
     * @param  bool  $sessionSecure  `config('session.secure') === true`
     * @param  array<string, string>  $logLevels  nama kanal log yang dipakai => levelnya (anggota stack sudah diurai)
     * @param  array<string, string|null>  $dataSources  label => null (provider dapat dibentuk) atau nama kelas pengecualian
     * @param  array<string, array{name: string, defined: bool, driver: string|null, visibility: mixed, root: string|null}>  $privateDisks  label berkas privat => disknya (`root` sudah dikanonkan)
     * @param  string  $publicPath  `public_path()` yang sudah dikanonkan
     * @param  string  $publicStorageRoot  `storage_path('app/public')` yang sudah dikanonkan
     * @param  SampleDataFacts|null  $sampleData  jumlah jejak data contoh (butir 15, D.4c); null = tidak dikumpulkan atau tidak terbaca
     * @param  string  $sampleDataErrorCode  kode galat (tanpa pesan) bila pembacaan jejak gagal; kosong bila tidak dikumpulkan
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
        public bool $sessionSecure,
        public array $logLevels,
        public array $dataSources,
        public array $privateDisks,
        public string $publicPath,
        public string $publicStorageRoot,
        public ?SampleDataFacts $sampleData = null,
        public string $sampleDataErrorCode = '',
    ) {}
}
