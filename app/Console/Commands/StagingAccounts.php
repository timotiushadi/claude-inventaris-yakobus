<?php

namespace App\Console\Commands;

use App\Exceptions\InitialAccountException;
use App\Exceptions\SecretInputException;
use App\Support\Concurrency\ConcurrencyFailure;
use App\Support\Console\SecretInput;
use App\Support\Users\InitialAccountProvisioner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\QueryException;

/**
 * Buat tujuh akun LATIHAN di server staging, satu per role (jalur D, checkpoint D.2, G-356 Q1-Q3):
 * admin@, inventaris@, sarpras@, bendahara@, sekretariat@, romo@, auditor@ pada domain `parokisaya.com`.
 *
 * Dijaga dua pintu sekaligus ({@see InitialAccountProvisioner::demoAccountsAllowed()}): flag
 * `INVENTORY_DEMO_ACCOUNTS` berupa boolean asli `true` DAN lingkungan staging atau local menurut
 * `app()->environment()` maupun `config('app.env')` (opsi `--env=` tidak dapat memintas); `production` dan
 * `testing` ditolak. Pintu ditutup SEBELUM kata sandi diminta. Akun latihan sengaja
 * `must_change_password = false` dan sandinya cukup `Password::default()` (minimum 8 karakter):
 * penyimpangan sadar dari K-4 khusus staging (G-356 Q2); data staging harus selalu data contoh.
 *
 * Idempoten: dijalankan ulang tanpa tulis bila ketujuhnya ada dan cocok; yang kurang dibuat; yang ada
 * tetapi role atau tenantnya berbeda menghentikan perintah (exit 1, tanpa tulis). `--reset-passwords`
 * mengganti kata sandi akun latihan yang sudah ada (sekaligus menyalakan `is_active` dan mematikan
 * `must_change_password`); akun latihan yang belum ada tetap DIBUAT lengkap dengan rolenya. `remember_token`
 * dan sesi akun yang di-reset TIDAK dikosongkan (sesi yang sudah berjalan tetap hidup sampai habis). Seluruh
 * tulisan di {@see InitialAccountProvisioner}; perintah ini hanya masukan dan keluaran. Kata sandi tidak
 * pernah argumen (lihat {@see SecretInput}) dan tidak pernah dicetak atau dicatat.
 *
 * Catatan pemakaian: di skrip, SSH tanpa TTY, atau CI selalu pakai `--password-stdin` dengan pipa
 * (`printf '%s\n' "$PW" | php artisan users:staging-accounts --password-stdin`); jalur prompt ditolak bila
 * STDIN bukan terminal, dan prompt memangkas spasi tepi sedangkan `--password-stdin` tidak.
 */
#[Signature('users:staging-accounts {--password-stdin : Baca kata sandi dari baris pertama STDIN lewat pipa (di terminal tanpa pipa ketikan terlihat di layar)} {--reset-passwords : Ganti kata sandi akun latihan yang sudah ada (yang belum ada tetap dibuat)}')]
#[Description('Buat tujuh akun latihan staging, satu per role (hanya staging; kata sandi lewat prompt atau STDIN)')]
class StagingAccounts extends Command
{
    public function handle(InitialAccountProvisioner $provisioner, SecretInput $secrets): int
    {
        if (! InitialAccountProvisioner::demoAccountsAllowed()) {
            $this->components->error(InitialAccountException::demoDisabled()->getMessage());

            return self::FAILURE;
        }

        try {
            $password = $secrets->obtain($this, (bool) $this->option('password-stdin'), $this->input->isInteractive());
            $result = $provisioner->provisionStagingAccounts($password, (bool) $this->option('reset-passwords'));
        } catch (SecretInputException|InitialAccountException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        } catch (DeadlockException|QueryException $e) {
            // Tidak dicatat ke log dan pesan aslinya TIDAK ditampilkan: pesan QueryException memuat SQL beserta nilai
            // ikatannya (hash bcrypt, email). Kegagalan non-konkurensi juga TIDAK dilempar ulang, karena penangan konsol
            // akan me-`report()` pesan itu ke log. Hanya SQLSTATE yang dicetak.
            $this->components->error(ConcurrencyFailure::detects($e)
                ? 'Gagal karena kegagalan proses basis data (deadlock atau batas tunggu kunci). Tidak ada yang ditulis; jalankan ulang.'
                : 'Gagal menulis ke basis data (SQLSTATE '.$e->getCode().'). Tidak ada yang ditulis. Pesan asli sengaja tidak ditampilkan atau dicatat karena memuat nilai ikatan kueri.');

            return self::FAILURE;
        }

        $this->components->twoColumnDetail('Dibuat', (string) count($result['created']));
        $this->components->twoColumnDetail('Sudah ada, tidak diubah', (string) count($result['unchanged']));
        $this->components->twoColumnDetail('Kata sandi diganti', (string) count($result['reset']));

        foreach (['created' => 'dibuat', 'unchanged' => 'tidak diubah', 'reset' => 'kata sandi diganti'] as $key => $label) {
            foreach ($result[$key] as $email) {
                $this->line("  {$email} ({$label})");
            }
        }

        $this->components->warn('Akun latihan hanya untuk staging: kata sandinya lemah dan tidak wajib diganti. Jangan pernah mengisi data nyata.');

        return self::SUCCESS;
    }
}
