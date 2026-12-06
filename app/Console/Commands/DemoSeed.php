<?php

namespace App\Console\Commands;

use App\Exceptions\DemoDataException;
use App\Support\Concurrency\ConcurrencyFailure;
use App\Support\DemoData\DemoDataSeeder;
use App\Support\DemoData\DemoGate;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Throwable;

/**
 * Isi DATA CONTOH di server staging (jalur D, checkpoint D.3d, G-360): ruangan, jenis barang, peminjam, aset,
 * status, pemindahan, peminjaman, dan pemeliharaan untuk tiga tenant, supaya presentasi ke Romo dan staf
 * memakai data yang tampak nyata. Hanya staging: dijaga pintu yang SAMA dengan akun latihan
 * ({@see DemoGate}; flag `INVENTORY_DEMO_ACCOUNTS` DAN lingkungan staging atau local). Pintu dicek PERTAMA di
 * `handle()`, sebelum penulis dijalankan: yang mendahuluinya hanya pembangunan dependensi oleh container
 * (penulis dibangun lebih dulu sebagai argumen `handle()`); konstruktor rantai penulis hanya menyimpan
 * dependensi, jadi tidak ada kueri basis data sebelum pintu dicek.
 *
 * Perintah ini hanya membaca opsi, memanggil {@see DemoDataSeeder}, dan mencetak ringkasan; seluruh pembacaan
 * dan penulisan ada di penulis dan tahap-tahapnya. Data diberi penanda `[CONTOH]`; perintah menolak berjalan bila
 * ada aset tanpa penanda itu di tenant mana pun (tanpa opsi pintas). Idempoten: dijalankan ulang tidak
 * menggandakan apa pun dan meneruskan yang setengah jalan. Tanggal transaksi relatif terhadap hari perintah
 * dijalankan, jadi jalankan paling lama sekitar tujuh hari sebelum presentasi.
 *
 * Keluaran tidak pernah memuat rahasia atau pesan galat basis data: pada galat basis data hanya SQLSTATE yang
 * dicetak (pesan `QueryException` memuat nilai ikatan kueri).
 */
#[Signature('demo:seed')]
#[Description('Isi data contoh staging (aset, pemindahan, peminjaman, pemeliharaan) berpenanda [CONTOH]; hanya staging')]
class DemoSeed extends Command
{
    /** Label keluaran per jenis data, berurutan. */
    private const LABELS = [
        'ruangan' => 'Ruangan',
        'jenis_barang' => 'Jenis Barang',
        'peminjam' => 'Peminjam eksternal',
        'aset' => 'Aset',
        'riwayat_status' => 'Perubahan status',
        'pemindahan' => 'Pemindahan',
        'peminjaman' => 'Peminjaman',
        'pengembalian' => 'Pengembalian',
        'jadwal' => 'Jadwal pemeliharaan',
        'catatan_pemeliharaan' => 'Catatan pemeliharaan',
    ];

    public function handle(DemoDataSeeder $seeder): int
    {
        if (! DemoGate::allows()) {
            $this->components->error(DemoDataException::gateClosed()->getMessage());

            return self::FAILURE;
        }

        try {
            $result = $seeder->run();
        } catch (DemoDataException $e) {
            $this->components->error($e->getMessage());

            foreach ($e->problems as $problem) {
                $this->line('  - '.$problem);
            }

            return self::FAILURE;
        } catch (QueryException $e) {
            // Pesan asli TIDAK ditampilkan atau dicatat: pesan QueryException memuat SQL beserta nilai ikatannya.
            // Kegagalan non-konkurensi juga TIDAK dilempar ulang, karena penangan konsol akan me-`report()` pesan itu.
            $this->components->error(ConcurrencyFailure::detects($e)
                ? 'Gagal karena kegagalan proses basis data (deadlock atau batas tunggu kunci). Yang sudah tertulis tetap utuh; jalankan ulang untuk meneruskan.'
                : 'Gagal menulis ke basis data (SQLSTATE '.$e->getCode().'). Yang sudah tertulis tetap utuh; jalankan ulang setelah masalahnya dibereskan. Pesan asli sengaja tidak ditampilkan atau dicatat karena memuat nilai ikatan kueri.');

            return self::FAILURE;
        } catch (Throwable $e) {
            report($e);
            $this->components->error('Gagal tak terduga ('.$e::class.'). Yang sudah tertulis tetap utuh; jalankan ulang untuk meneruskan.');

            return self::FAILURE;
        }

        foreach ($result->all() as $tenantCode => $kinds) {
            $this->components->info("Tenant {$tenantCode}");

            foreach (self::LABELS as $kind => $label) {
                if (isset($kinds[$kind])) {
                    $this->components->twoColumnDetail($label, "dibuat {$kinds[$kind]['created']}, sudah ada {$kinds[$kind]['existing']}");
                }
            }
        }

        $this->components->warn('Data contoh bertanda [CONTOH]. Hanya untuk staging: jangan pernah dijalankan di produksi atau di database berisi data nyata.');

        return self::SUCCESS;
    }
}
