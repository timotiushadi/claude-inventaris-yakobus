<?php

namespace Tests\Concerns;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Support\ConcurrencyActions;

/**
 * Menjalankan proses PHP kedua untuk test konkurensi MySQL (checkpoint 4.7b,
 * G-61/G-62) dan menunggu sampai ia BENAR-BENAR tertahan kunci baris.
 *
 * - Env database dikirim EKSPLISIT ke anak (APP_ENV=testing, DB_*) dari konfigurasi
 *   proses induk, jadi anak tidak pernah membaca `.env` pengembangan.
 * - "Sudah tertahan" dibaca dari `information_schema.INNODB_TRX`
 *   (`trx_state = 'LOCK WAIT'`), bukan `sleep` buta. Tanpa hak PROCESS tabel itu
 *   tidak memperlihatkan transaksi orang lain, jadi jatuh ke jeda tetap pendek
 *   ({@see self::FALLBACK_PAUSE_SECONDS}) -- lebih rapuh, tetapi tidak berhenti.
 * - Anak melaporkan hasil sebagai JSON di stdout; ada batas waktu, dan sisa
 *   proses dimatikan di tearDown walau test gagal.
 *
 * Test pemakai harus memakai {@see RequiresMySqlTestDatabase}.
 */
trait RunsConcurrentWorker
{
    /** Jeda tetap bila hak PROCESS tidak ada (detik). */
    protected const FALLBACK_PAUSE_SECONDS = 6;

    /** @var array<int, array{process: resource, stdout_file: string, stderr_file: string, out: string, err: string, exit: int|null, action: string}> */
    private array $workers = [];

    /** @var list<string> nama koneksi tambahan yang dibuat trait ini */
    private array $extraConnections = [];

    /**
     * Koneksi MySQL tambahan ke database uji yang sama (pemegang kunci, pemantau).
     */
    protected function extraConnection(string $name): ConnectionInterface
    {
        $default = (string) config('database.default');
        config(["database.connections.{$name}" => config("database.connections.{$default}")]);
        DB::purge($name);

        if (! in_array($name, $this->extraConnections, true)) {
            $this->extraConnections[] = $name;
        }

        return DB::connection($name);
    }

    /**
     * Jalankan aksi di proses PHP baru. Mengembalikan nomor pegangan untuk
     * {@see self::collectWorker()}.
     *
     * @param  array<string, mixed>  $params
     */
    protected function startWorker(string $action, array $params): int
    {
        $connection = config('database.connections.'.config('database.default'));

        $env = array_merge(array_map('strval', getenv()), [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'mysql',
            'DB_URL' => '',
            'DB_HOST' => (string) $connection['host'],
            'DB_PORT' => (string) $connection['port'],
            'DB_DATABASE' => (string) $connection['database'],
            'DB_USERNAME' => (string) $connection['username'],
            'DB_PASSWORD' => (string) $connection['password'],
        ]);

        // Keluaran anak ke berkas sementara, bukan pipa: pipa proc_open di
        // Windows tidak bisa non-blocking, jadi membacanya menggantung sampai
        // anak selesai -- persis yang mau dihindari saat menunggu kunci.
        $stdoutFile = (string) tempnam(sys_get_temp_dir(), 'conc-out-');
        $stderrFile = (string) tempnam(sys_get_temp_dir(), 'conc-err-');

        $process = proc_open(
            [PHP_BINARY, base_path('tests/Support/concurrency-worker.php')],
            [0 => ['pipe', 'r'], 1 => ['file', $stdoutFile, 'w'], 2 => ['file', $stderrFile, 'w']],
            $pipes,
            base_path(),
            $env,
        );

        if (! is_resource($process)) {
            throw new RuntimeException('Gagal memulai proses anak konkurensi.');
        }

        fwrite($pipes[0], json_encode(['action' => $action, 'params' => $params], JSON_THROW_ON_ERROR));
        fclose($pipes[0]);

        $this->workers[] = ['process' => $process, 'stdout_file' => $stdoutFile, 'stderr_file' => $stderrFile, 'out' => '', 'err' => '', 'exit' => null, 'action' => $action];

        return array_key_last($this->workers);
    }

    /**
     * Pola perlombaan baku: penahan mengunci satu baris, semua pekerjaan
     * dimulai di proses anak satu per satu, kita menunggu tiap anak tertahan kunci, lalu
     * kunci dilepas dan hasil tiap anak dikumpulkan (urutan = urutan `$jobs`).
     * Karena semua anak sudah memuat modelnya sebelum tertahan, mereka
     * berlomba dengan data yang sama -- tepat yang dimaksud "bersamaan".
     *
     * Kolom pencari baris (`$column`) menentukan indeks yang terkunci: tabel
     * dengan indeks unik yang dipakai kode produksi (penghitung nomor:
     * `tenant_id`) harus dikunci lewat indeks itu, bukan kunci utama, supaya
     * anak benar-benar menunggu di titik yang sama dengan produksi.
     *
     * @param  list<array{0: string, 1: array<string, mixed>}>  $jobs  pasangan [aksi, parameter]
     * @return list<array{ok: bool, data?: array<string, mixed>, exception?: array{class: string, message: string, reason: string|null, errors: array<string, mixed>|null, status: int|null, sql_state: string|null}}>
     */
    protected function raceBehindRowLock(string $table, string $id, array $jobs, string $column = 'id'): array
    {
        $holder = $this->extraConnection('mysql_holder');
        $holder->beginTransaction();
        $holder->table($table)->where($column, $id)->lockForUpdate()->get();

        try {
            // Dimulai satu per satu: anak berikutnya baru jalan setelah yang
            // sebelumnya tertahan, supaya urutan memperoleh kunci internal
            // (mis. kunci penghitung) deterministik dan tidak ada korban
            // deadlock acak yang menutupi hasil sebenarnya.
            $handles = [];

            foreach ($jobs as $index => $job) {
                $handles[] = $this->startWorker($job[0], $job[1]);
                $this->waitUntilBlocked($index + 1);
            }
        } finally {
            $holder->commit();
        }

        return array_map(fn (int $handle): array => $this->collectWorker($handle), $handles);
    }

    /**
     * Tunggu sampai sedikitnya `$count` transaksi sedang menunggu kunci baris
     * (milik anak, bukan penjaga) pada database uji ini. Gagal bila melewati batas waktu.
     */
    protected function waitUntilBlocked(int $count = 1, int $timeoutSeconds = 30): void
    {
        if (! $this->canObserveLockWaits()) {
            $this->drainWorkers(self::FALLBACK_PAUSE_SECONDS);

            return;
        }

        $probe = $this->extraConnection('mysql_probe');
        $deadline = microtime(true) + $timeoutSeconds;
        $database = $probe->getDatabaseName();

        do {
            // Hanya LOCK WAIT dari sesi yang memakai database UJI ini: proses lain di server MySQL yang
            // sama (G-140 butir 10) tidak ikut terhitung. `trx_mysql_thread_id` = `PROCESSLIST.ID`.
            // Catatan: `information_schema.PROCESSLIST` sudah deprecated di MySQL 8.4 (tabel masih ada;
            // hanya menaikkan penghitung `Deprecated_use_i_s_processlist_count`). Bila kelak dihapus, gantinya
            // `performance_schema.threads` (`PROCESSLIST_ID`, `PROCESSLIST_DB`).
            $waiting = (int) $probe->selectOne(
                "SELECT COUNT(*) AS c FROM information_schema.INNODB_TRX t
                 JOIN information_schema.PROCESSLIST p ON p.ID = t.trx_mysql_thread_id
                 WHERE t.trx_state = 'LOCK WAIT' AND p.DB = ?",
                [$database],
            )->c;

            if ($waiting >= $count) {
                return;
            }

            $this->drainWorkers(0.1);
            $this->failIfAnyWorkerDiedEarly();
        } while (microtime(true) < $deadline);

        throw new RuntimeException(sprintf(
            'Hanya %d dari %d proses anak yang tertahan kunci dalam %d detik. %s',
            $waiting,
            $count,
            $timeoutSeconds,
            $this->workerDiagnostics(),
        ));
    }

    /**
     * Tunggu proses anak selesai dan kembalikan hasilnya:
     * `['ok' => true, 'data' => [...]]` atau
     * `['ok' => false, 'exception' => ['class' => ..., 'message' => ..., 'reason' => ...]]`.
     *
     * @return array{ok: bool, data?: array<string, mixed>, exception?: array{class: string, message: string, reason: string|null, errors: array<string, mixed>|null, status: int|null, sql_state: string|null}}
     */
    protected function collectWorker(int $handle, int $timeoutSeconds = 60): array
    {
        $deadline = microtime(true) + $timeoutSeconds;

        while ($this->isRunning($handle) && microtime(true) < $deadline) {
            $this->drainWorkers(0.05);
        }

        if ($this->isRunning($handle)) {
            $this->terminate($handle);

            throw new RuntimeException("Proses anak [{$this->workers[$handle]['action']}] melewati batas {$timeoutSeconds} detik dan dimatikan. ".$this->workerDiagnostics());
        }

        $this->drainWorkers(0);
        $worker = $this->workers[$handle];
        $position = strrpos($worker['out'], ConcurrencyActions::RESULT_MARKER);

        if ($position === false) {
            throw new RuntimeException("Proses anak [{$worker['action']}] tidak melaporkan hasil (exit {$worker['exit']}). ".$this->workerDiagnostics());
        }

        $json = substr($worker['out'], $position + strlen(ConcurrencyActions::RESULT_MARKER));
        $result = json_decode(trim($json), true);

        if (! is_array($result) || ! array_key_exists('ok', $result)) {
            throw new RuntimeException("Hasil proses anak [{$worker['action']}] tidak dapat dibaca: {$json}");
        }

        return $result;
    }

    /**
     * Matikan seluruh sisa proses anak dan lepas koneksi tambahan. Dipanggil
     * otomatis oleh Laravel di tearDown (konvensi `tearDown<NamaTrait>`).
     */
    protected function tearDownRunsConcurrentWorker(): void
    {
        foreach (array_keys($this->workers) as $handle) {
            $this->terminate($handle);
            @unlink($this->workers[$handle]['stdout_file']);
            @unlink($this->workers[$handle]['stderr_file']);
        }

        $this->workers = [];

        foreach ($this->extraConnections as $name) {
            DB::purge($name);
        }

        $this->extraConnections = [];
    }

    protected function canObserveLockWaits(): bool
    {
        $probe = $this->extraConnection('mysql_probe');

        $row = $probe->selectOne(
            "SELECT COUNT(*) AS c FROM information_schema.USER_PRIVILEGES WHERE PRIVILEGE_TYPE = 'PROCESS' AND GRANTEE = CONCAT(\"'\", SUBSTRING_INDEX(CURRENT_USER(), '@', 1), \"'@'\", SUBSTRING_INDEX(CURRENT_USER(), '@', -1), \"'\")"
        );

        return (int) $row->c > 0;
    }

    private function isRunning(int $handle): bool
    {
        $worker = &$this->workers[$handle];

        if ($worker['exit'] !== null) {
            return false;
        }

        $status = proc_get_status($worker['process']);

        if ($status['running']) {
            return true;
        }

        $worker['exit'] = $status['exitcode'];

        return false;
    }

    /**
     * Baca stdout/stderr semua anak (tanpa memblokir) selama `$seconds`.
     */
    private function drainWorkers(float $seconds): void
    {
        $until = microtime(true) + $seconds;

        do {
            foreach ($this->workers as &$worker) {
                $worker['out'] = (string) @file_get_contents($worker['stdout_file']);
                $worker['err'] = (string) @file_get_contents($worker['stderr_file']);
            }
            unset($worker);

            if ($seconds > 0) {
                usleep(20_000);
            }
        } while (microtime(true) < $until);
    }

    private function failIfAnyWorkerDiedEarly(): void
    {
        foreach (array_keys($this->workers) as $handle) {
            if (! $this->isRunning($handle) && ! str_contains($this->workers[$handle]['out'], ConcurrencyActions::RESULT_MARKER)) {
                throw new RuntimeException("Proses anak [{$this->workers[$handle]['action']}] berhenti sebelum melapor (exit {$this->workers[$handle]['exit']}). ".$this->workerDiagnostics());
            }
        }
    }

    private function terminate(int $handle): void
    {
        $worker = &$this->workers[$handle];

        if (! is_resource($worker['process'])) {
            return;
        }

        if (($status = proc_get_status($worker['process']))['running']) {
            proc_terminate($worker['process']);
            usleep(200_000);
        }

        @proc_close($worker['process']);
    }

    private function workerDiagnostics(): string
    {
        $lines = [];

        foreach ($this->workers as $handle => $worker) {
            $lines[] = sprintf('[anak %d %s] stdout=%s stderr=%s', $handle, $worker['action'], substr(trim($worker['out']), -600), substr(trim($worker['err']), -600));
        }

        return implode(' | ', $lines);
    }
}
