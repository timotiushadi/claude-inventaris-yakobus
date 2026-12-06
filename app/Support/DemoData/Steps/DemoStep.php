<?php

namespace App\Support\DemoData\Steps;

use App\Exceptions\DemoDataException;
use App\Support\DemoData\DemoDataSeeder;
use App\Support\DemoData\DemoResult;
use App\Support\DemoData\DemoRun;
use App\Support\DemoData\DemoTenantRun;

/**
 * Satu tahap data contoh untuk SATU tenant (jalur D, checkpoint D.3d, G-360). Kerangka dibuat supaya tahap
 * baru (mis. Purchase Order dan pekerjaan vendor di PR-2) cukup menambah kelas yang memasang kontrak ini dan
 * mendaftarkannya di {@see DemoDataSeeder::STEPS}, tanpa mengubah kerangka.
 *
 * Aturan setiap tahap:
 *  - Konteks tenant SUDAH dipasang pemanggil; tahap hanya membaca lewat model ber-TenantScope.
 *  - Menulis HANYA lewat penulis resmi (masing-masing membuka transaksinya sendiri dan menuntut dirinya
 *    transaksi TERLUAR), jadi tahap TIDAK membungkus `DB::transaction`. Pengecualian tunggal adalah model master
 *    yang dibuat langsung di {@see DemoMasterStep} (Ruangan, Jenis Barang, Peminjam; seperti controller masternya)
 *    dan draft aset di {@see DemoAssetStep}; penjaga statis DS3 membekukan daftarnya.
 *  - Idempoten dengan pola "samakan ke keadaan tujuan": keadaan dibaca dulu, yang sudah ada dilewati
 *    (`$result->existing()`), yang setengah jalan diteruskan, yang belum ada dibuat (`$result->created()`).
 */
interface DemoStep
{
    /**
     * Nama tahap untuk pesan galat dan keluaran.
     */
    public function name(): string;

    /**
     * @throws DemoDataException bila penulis resmi menolak satu data contoh
     */
    public function run(DemoTenantRun $tenant, DemoRun $demo, DemoResult $result): void;
}
