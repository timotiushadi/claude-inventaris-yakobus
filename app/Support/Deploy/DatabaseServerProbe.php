<?php

namespace App\Support\Deploy;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Pembaca keadaan server basis data untuk `deploy:preflight` (jalur D, D.3, ADR-0015). Dibuat sebagai kelas
 * biasa (bukan final) supaya test mengganti hasilnya tanpa server sungguhan (P1-P11); P12 memakai kelas
 * ini apa adanya terhadap MySQL 8.4 dan MariaDB 12.3 di CI.
 *
 * Memakai koneksi APLIKASI, jadi `@@session.innodb_snapshot_isolation` yang terbaca adalah nilai sesudah init
 * command koneksi `mysql` (`config/database.php`). Melempar bila server tidak dapat dihubungi; pemanggil
 * (perintah) tidak boleh mencetak pesan pengecualiannya.
 */
class DatabaseServerProbe
{
    public function probe(?string $connection = null): ServerFacts
    {
        $db = DB::connection($connection);

        $row = $db->selectOne('select version() as v, @@transaction_isolation as i, @@innodb_default_row_format as f');
        $version = (string) $row->v;

        $session = null;
        $global = null;

        // Variabel ini hanya ada di MariaDB >= 11.6.2; di MySQL pembacaannya galat 1193.
        if (stripos($version, 'mariadb') !== false) {
            try {
                $snapshot = $db->selectOne('select @@session.innodb_snapshot_isolation as s, @@global.innodb_snapshot_isolation as g');
                $session = (int) $snapshot->s;
                $global = (int) $snapshot->g;
            } catch (Throwable) {
                // Dibiarkan null: butir 3 melaporkannya sebagai tidak terbaca.
            }
        }

        $pad = null;

        try {
            $collation = $db->selectOne("select PAD_ATTRIBUTE as p from information_schema.COLLATIONS where COLLATION_NAME = 'utf8mb4_0900_ai_ci'");
            $pad = $collation === null ? null : (string) $collation->p;
        } catch (Throwable) {
            // Hanya informasi.
        }

        return new ServerFacts(
            version: $version,
            sessionSnapshotIsolation: $session,
            globalSnapshotIsolation: $global,
            defaultRowFormat: $row->f === null ? null : (string) $row->f,
            transactionIsolation: $row->i === null ? null : (string) $row->i,
            padAttribute: $pad,
        );
    }
}
