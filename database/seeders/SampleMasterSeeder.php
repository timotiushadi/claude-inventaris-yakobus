<?php

namespace Database\Seeders;

use Illuminate\Console\Command;
use Illuminate\Database\Seeder;

/**
 * Master bersama CONTOH (Mitra dan Donatur fiktif, lengkap dengan nomor telepon dan rekening karangan): hanya untuk
 * `local`, `testing`, dan `staging` (jalur D, checkpoint D.4b, keputusan pemilik P2 dan Q6, G-363). Production tidak
 * pernah mendapatnya, juga lewat `db:seed --class=`.
 *
 * Daftar IZIN (bukan "bukan production"), sehingga salah ketik nama lingkungan tidak membuka data contoh; dan DUA
 * sumber (`app()->environment()` dan `config('app.env')`, pola akun latihan D.2) karena `--env=staging` di server
 * produksi hanya mengubah yang pertama.
 */
class SampleMasterSeeder extends Seeder
{
    /** @var list<string> */
    public const ALLOWED_ENVIRONMENTS = ['local', 'testing', 'staging'];

    public static function allowed(): bool
    {
        return app()->environment(self::ALLOWED_ENVIRONMENTS)
            && in_array(config('app.env'), self::ALLOWED_ENVIRONMENTS, true);
    }

    /** `$command` kosong bila seeder dijalankan tanpa konsol. */
    public static function announceSkip(?Command $command): void
    {
        $command?->info('Data contoh Mitra dan Donatur dilewati: hanya untuk lingkungan local, testing, dan staging.');
    }

    public function run(): void
    {
        if (! self::allowed()) {
            self::announceSkip($this->command);

            return;
        }

        $this->call([
            PartnerSeeder::class,
            DonorSeeder::class,
        ]);
    }
}
