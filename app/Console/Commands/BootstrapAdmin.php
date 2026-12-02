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
 * Buat Admin PERTAMA di server (jalur D, checkpoint D.2, ADR-0015, G-356 Q1 dan Q12): sistem tidak punya
 * registrasi publik (FR-21), jadi database yang baru di-seed belum punya satu pun akun yang dapat masuk.
 *
 * Perintah ini hanya mengumpulkan masukan dan menampilkan hasil; SELURUH tulisan, kunci, dan validasi ada
 * di {@see InitialAccountProvisioner} (tanpa `User`, `Role`, atau tabel role di sini; dijaga
 * `InitialAccountSingleWriterGuardTest`). Kata sandi TIDAK PERNAH argumen atau opsi: interaktif lewat
 * `secret()` dua kali, atau `--password-stdin` (baris pertama STDIN), keduanya lewat {@see SecretInput}.
 * Kata sandi selalu diwajibkan kuat (12 karakter, huruf besar-kecil, angka, simbol, tidak bocor) apa
 * pun `APP_ENV`. Akun baru wajib mengganti kata sandi saat masuk pertama (K-4).
 *
 * Bila Admin aktif sudah ada di tenant sasaran, perintah berhenti tanpa tulis kecuali
 * `--allow-additional-admin`. Tidak menulis log; keluarannya hanya email, kode tenant, dan role.
 *
 * Catatan pemakaian (runbook WAJIB mengikutinya): Symfony 7 tidak lagi mematikan mode interaktif otomatis
 * saat STDIN bukan terminal, jadi di skrip, SSH tanpa TTY, atau CI selalu pakai `--password-stdin` dengan pipa
 * (`printf '%s\n' "$PW" | php artisan users:bootstrap-admin --password-stdin ...`); {@see SecretInput} menolak
 * jalur prompt bila STDIN bukan terminal. Prompt interaktif memangkas spasi di awal dan akhir ketikan
 * (perilaku `secret()` Laravel), sedangkan `--password-stdin` TIDAK memangkas: sandi bersepasi tepi hanya
 * dapat dibuat lewat STDIN.
 */
#[Signature('users:bootstrap-admin {--email= : Email Admin pertama} {--name= : Nama tampilan Admin} {--tenant=* : Kode tenant (bawaan: semua tenant aktif; boleh diulang)} {--password-stdin : Baca kata sandi dari baris pertama STDIN lewat pipa (di terminal tanpa pipa ketikan terlihat di layar)} {--allow-additional-admin : Izinkan Admin tambahan walau Admin aktif sudah ada}')]
#[Description('Buat Admin pertama di server (kata sandi lewat prompt atau STDIN, tidak pernah argumen)')]
class BootstrapAdmin extends Command
{
    public function handle(InitialAccountProvisioner $provisioner, SecretInput $secrets): int
    {
        $fromStdin = (bool) $this->option('password-stdin');
        $interactive = $this->input->isInteractive();

        if (! $fromStdin && ! $interactive) {
            $this->components->error(SecretInputException::nonInteractive()->getMessage());

            return self::FAILURE;
        }

        // Bertanya hanya bila terminal benar-benar interaktif DAN STDIN tidak dipakai untuk kata sandi.
        $canAsk = $interactive && ! $fromStdin;
        $email = $this->textOption('email', 'Email Admin', $canAsk);
        $name = $this->textOption('name', 'Nama tampilan Admin', $canAsk);

        if ($email === null || $name === null) {
            $this->components->error('Opsi --email dan --name wajib bila tidak ada terminal interaktif atau memakai --password-stdin.');

            return self::FAILURE;
        }

        try {
            $password = $secrets->obtain($this, $fromStdin, $interactive);
            $result = $provisioner->bootstrapAdmin(
                $email,
                $name,
                $password,
                array_values(array_map('strval', (array) $this->option('tenant'))),
                (bool) $this->option('allow-additional-admin'),
            );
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

        $this->components->info('Admin dibuat.');
        $this->components->twoColumnDetail('Email', $result['email']);
        $this->components->twoColumnDetail('Role', $result['role']);
        $this->components->twoColumnDetail('Tenant', implode(', ', $result['tenants']));
        $this->components->warn('Akun wajib mengganti kata sandi sementara ini saat masuk pertama kali.');

        return self::SUCCESS;
    }

    /**
     * Nilai opsi teks; bila kosong dan boleh bertanya, tanyakan. Null bila tetap kosong.
     */
    private function textOption(string $option, string $question, bool $canAsk): ?string
    {
        $value = $this->option($option);
        $value = is_string($value) ? trim($value) : '';

        if ($value === '' && $canAsk) {
            $value = trim((string) $this->ask($question));
        }

        return $value === '' ? null : $value;
    }
}
