<?php

namespace App\Support\DemoData;

use App\Support\Users\InitialAccountProvisioner;

/**
 * Pintu data contoh staging (jalur D, checkpoint D.3d, G-360 Q2): PAKAI ULANG pintu akun latihan, supaya satu
 * saklar (`INVENTORY_DEMO_ACCOUNTS`) dan satu aturan lingkungan berlaku untuk akun latihan DAN data contoh.
 * Hasilnya benar hanya bila flag konfigurasi berupa boolean asli `true` DAN lingkungan staging atau local
 * menurut `app()->environment()` maupun `config('app.env')` (opsi `--env=` tidak dapat memintas);
 * `production` dan `testing` ditolak. `deploy:preflight` sudah menolak flag menyala di produksi (D.3).
 *
 * SATU-SATUNYA berkas di `app/Support/DemoData` yang menyebut penulis akun awal; pendaftaran sadar di
 * `InitialAccountSingleWriterGuardTest` (G4) hanya mengizinkan berkas ini, bukan seluruh direktori.
 */
final class DemoGate
{
    public static function allows(): bool
    {
        return InitialAccountProvisioner::demoAccountsAllowed();
    }
}
