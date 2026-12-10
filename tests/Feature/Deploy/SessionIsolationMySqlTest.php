<?php

namespace Tests\Feature\Deploy;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PDOException;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\TestCase;

/**
 * Issue #329 (ADR-0015 butir 9, ROADMAP G-358): terhadap server sungguhan (job `concurrency (MySQL)` dan
 * `concurrency (MariaDB 12.3)`), sesi koneksi aplikasi harus REPEATABLE-READ walaupun isolasi bawaan GLOBAL server
 * READ-COMMITTED (keadaan Hostinger). Bawaan global CI sudah REPEATABLE-READ, jadi test ini sendiri MENGUBAH global
 * (`SET GLOBAL transaction_isolation`) sebentar dan memulihkannya di `finally` sekalipun test gagal; dilewati
 * (skip, dengan alasan) bila akun basis data tidak boleh `SET GLOBAL` (galat 1227, hak akses kurang).
 *
 * Kontrol negatif di test yang sama: tanpa kunci `isolation_level` sesi baru HARUS membaca READ-COMMITTED; tanpanya
 * asersi positif bisa lulus hampa (global tidak pernah benar-benar berubah). Mutasi "lepas kunci dari config"
 * merahkan asersi positif.
 *
 * Catatan operasional: `SET GLOBAL` berlaku untuk seluruh server selama jendela test (milidetik); di MySQL lokal yang
 * dipakai bersama pengembangan, sesi yang dibuka tepat di jendela itu mewarisi READ-COMMITTED. Bila proses test
 * dimatikan paksa di tengah jendela, pulihkan manual: `SET GLOBAL transaction_isolation = 'REPEATABLE-READ'`.
 */
#[Group('mysql')]
class SessionIsolationMySqlTest extends TestCase
{
    use RequiresMySqlTestDatabase;

    public function test_i4_the_application_session_is_repeatable_read_even_when_the_server_default_is_read_committed(): void
    {
        $name = (string) config('database.default');
        $key = "database.connections.{$name}.isolation_level";
        $originalConfig = config($key);

        $originalGlobal = (string) DB::connection($name)->selectOne('select @@global.transaction_isolation as g')->g;
        $this->assertMatchesRegularExpression('/^[A-Z-]+$/', $originalGlobal, 'nilai global asli dipulihkan apa adanya');

        $changed = false;

        try {
            try {
                DB::connection($name)->statement("SET GLOBAL transaction_isolation = 'READ-COMMITTED'");
                $changed = true;
            } catch (QueryException $e) {
                if ($this->driverErrorCode($e) === 1227) {
                    $this->markTestSkipped('Akun basis data uji tidak boleh SET GLOBAL (galat '.$this->driverErrorCode($e).'); bukti isolasi sesi diperiksa di CI.');
                }

                throw $e;
            }

            // Kontrol negatif: tanpa kunci, sesi baru mewarisi bawaan global yang baru saja diubah.
            config([$key => null]);
            $this->assertSame(
                'READ-COMMITTED',
                $this->freshSessionIsolation($name),
                'SET GLOBAL harus benar-benar berlaku bagi sesi baru; kalau tidak, asersi positif di bawah hampa',
            );

            // Asersi positif: dengan konfigurasi aplikasi apa adanya, sesi baru REPEATABLE-READ walau global READ-COMMITTED.
            config([$key => $originalConfig]);
            $this->assertSame(
                'REPEATABLE-READ',
                $this->freshSessionIsolation($name),
                'kunci isolation_level harus memaku sesi aplikasi walau bawaan server READ-COMMITTED',
            );
        } finally {
            config([$key => $originalConfig]);

            if ($changed) {
                // Koneksi baru (sesi bersih) supaya pemulihan tidak bergantung pada keadaan koneksi test.
                DB::purge($name);
                DB::connection($name)->statement("SET GLOBAL transaction_isolation = '{$originalGlobal}'");
            }

            DB::purge($name);
        }

        $this->assertSame($originalGlobal, (string) DB::connection($name)->selectOne('select @@global.transaction_isolation as g')->g, 'global server dipulihkan');
    }

    /** Memutus koneksi lalu menyambung ulang lewat konfigurasi aplikasi, dan membaca isolasi SESI baru. */
    private function freshSessionIsolation(string $name): string
    {
        DB::purge($name);

        return (string) DB::connection($name)->selectOne('select @@session.transaction_isolation as s')->s;
    }

    private function driverErrorCode(QueryException $e): int
    {
        $previous = $e->getPrevious();
        $info = $e->errorInfo ?? ($previous instanceof PDOException ? $previous->errorInfo : null) ?? [];

        return (int) ($info[1] ?? 0);
    }
}
