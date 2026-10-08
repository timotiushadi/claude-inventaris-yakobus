<?php

/**
 * Proses PHP kedua untuk test konkurensi MySQL (checkpoint 4.7b, G-61/G-62).
 *
 * Dijalankan oleh `Tests\Concerns\RunsConcurrentWorker` lewat proc_open
 * dengan env database yang DIKIRIM EKSPLISIT oleh proses induk. Pekerjaan
 * dibaca dari stdin sebagai JSON `{"action": "...", "params": {...}}`; hasil
 * ditulis ke stdout setelah penanda, supaya keluaran lain tidak merusak
 * penguraian di induk.
 *
 * Penjaga di sini sengaja berdiri sendiri: walau induk salah kirim env, proses
 * ini menolak berjalan di database pengembangan.
 */

use Illuminate\Contracts\Console\Kernel;
use Tests\Support\ConcurrencyActions;
use Tests\Support\MySqlTestDatabaseGuard;

$root = dirname(__DIR__, 2);

require $root.'/vendor/autoload.php';

$marker = ConcurrencyActions::RESULT_MARKER;

$emit = static function (array $result) use ($marker): void {
    echo "\n".$marker.json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR)."\n";
};

try {
    $job = json_decode((string) stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);

    $app = require $root.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();

    $connection = (string) config('database.default');

    if (config("database.connections.{$connection}.driver") !== 'mysql') {
        throw new RuntimeException('Worker konkurensi hanya boleh berjalan di MySQL; env database tidak sampai ke proses anak.');
    }

    MySqlTestDatabaseGuard::assertSafeDatabaseName(config("database.connections.{$connection}.database"));

    $emit(['ok' => true, 'data' => ConcurrencyActions::run((string) $job['action'], (array) $job['params'])]);
} catch (Throwable $e) {
    $emit(['ok' => false, 'exception' => ConcurrencyActions::describe($e)]);
}
