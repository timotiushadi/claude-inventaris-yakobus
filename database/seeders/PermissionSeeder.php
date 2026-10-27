<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;

/**
 * Kapabilitas domain, satu baris per baris matriks kewenangan
 * docs/prd/10-multi-tenant-user-akses.md: baris matriks tindakan, lalu baris
 * tabel Kapabilitas Lihat per Modul. Pemetaan satu-lawan-satu itu disengaja:
 * bila matriks berubah, barisnya dapat ditelusuri langsung ke kode permission
 * yang bersangkutan.
 *
 * Kode berisi kapabilitas, bukan identitas screen (ADR-0003). Kode berakhiran
 * `.view` membuka layar baca sebuah modul; penyusun menu memakainya untuk
 * membedakan layar baca-saja dari layar yang disembunyikan (ADR-0003
 * §Klarifikasi 16 September 2026).
 */
class PermissionSeeder extends Seeder
{
    /**
     * Kapabilitas sistem: kode, kelompok untuk UI kelola role, dan keterangan
     * yang mengikuti bunyi baris matriks aslinya.
     *
     * @return array<int, array{code: string, group_name: string, description: string}>
     */
    public static function definitions(): array
    {
        return [
            // Aset
            ['code' => 'asset.manage', 'group_name' => 'Aset', 'description' => 'Input dan edit aset'],
            ['code' => 'asset.bulk-draft', 'group_name' => 'Aset', 'description' => 'Input massal dan draft aset'],
            ['code' => 'asset.import-excel', 'group_name' => 'Aset', 'description' => 'Impor data aset dari Excel'],
            ['code' => 'asset.reclassify-financial', 'group_name' => 'Aset', 'description' => 'Terapkan ulang klasifikasi finansial (BR-172)'],
            ['code' => 'asset.child-item.manage', 'group_name' => 'Aset', 'description' => 'Kelola Item Anak Tipe A dan B'],
            ['code' => 'asset.move', 'group_name' => 'Aset', 'description' => 'Pemindahan aset permanen dan massal'],
            ['code' => 'asset.loan.record', 'group_name' => 'Aset', 'description' => 'Catat peminjaman dan pengembalian'],
            ['code' => 'asset.grant.inter-tenant', 'group_name' => 'Aset', 'description' => 'Hibah aset antar tenant'],
            ['code' => 'asset.grant.sign', 'group_name' => 'Aset', 'description' => 'Tanda tangan BA Hibah Antar Tenant'],
            ['code' => 'asset.grant.final.upload', 'group_name' => 'Aset', 'description' => 'Unggah BA Hibah Antar Tenant final'],
            ['code' => 'asset.replace', 'group_name' => 'Aset', 'description' => 'Penggantian aset'],
            ['code' => 'asset.scan-qr', 'group_name' => 'Aset', 'description' => 'Scan QR untuk aksi operasional'],
            ['code' => 'asset.status.update-outside-audit', 'group_name' => 'Aset', 'description' => 'Ubah status aset di luar audit'],

            // Data induk
            ['code' => 'master.item-type.create', 'group_name' => 'Data Induk', 'description' => 'Tambah master Jenis Barang'],
            ['code' => 'master.partner.manage', 'group_name' => 'Data Induk', 'description' => 'Kelola master Mitra'],
            ['code' => 'master.donor.manage', 'group_name' => 'Data Induk', 'description' => 'Kelola master Donatur'],
            ['code' => 'master.room-characteristic.manage', 'group_name' => 'Data Induk', 'description' => 'Kelola karakteristik ruangan'],
            ['code' => 'master.other.manage', 'group_name' => 'Data Induk', 'description' => 'Kelola data induk lainnya'],

            // Pemeliharaan
            ['code' => 'maintenance.record-without-vendor', 'group_name' => 'Pemeliharaan', 'description' => 'Catat pemeliharaan tanpa vendor'],
            ['code' => 'maintenance.followup.manage', 'group_name' => 'Pemeliharaan', 'description' => 'Kelola Daftar Tindak Lanjut'],
            ['code' => 'po.create', 'group_name' => 'Pemeliharaan', 'description' => 'Buat PO rutin dan insidental'],
            ['code' => 'po.sign-physical', 'group_name' => 'Pemeliharaan', 'description' => 'Tanda tangan PO fisik'],
            ['code' => 'po.upload-signed', 'group_name' => 'Pemeliharaan', 'description' => 'Unggah PO bertanda tangan'],
            ['code' => 'po.cancel', 'group_name' => 'Pemeliharaan', 'description' => 'Batalkan PO dengan alasan'],
            ['code' => 'po.payment.record', 'group_name' => 'Pemeliharaan', 'description' => 'Catat pembayaran PO dan unggah invoice vendor'],
            ['code' => 'vendor.work-session.open', 'group_name' => 'Pemeliharaan', 'description' => 'Buka sesi kerja vendor'],
            ['code' => 'vendor.status-proposal.approve', 'group_name' => 'Pemeliharaan', 'description' => 'Setujui usulan perubahan status dari vendor'],
            ['code' => 'maintenance.confirmation.issue', 'group_name' => 'Pemeliharaan', 'description' => 'Terbitkan Draft Konfirmasi dari hasil crosscheck'],
            ['code' => 'maintenance.confirmation.upload', 'group_name' => 'Pemeliharaan', 'description' => 'Unggah Draft Konfirmasi Pemeliharaan final'],

            // Audit
            ['code' => 'audit.period.open', 'group_name' => 'Audit', 'description' => 'Buka Periode Stock Opname'],
            ['code' => 'audit.execute', 'group_name' => 'Audit', 'description' => 'Jalankan sesi audit'],
            ['code' => 'audit.status.update-in-audit', 'group_name' => 'Audit', 'description' => 'Ubah status aset saat audit'],
            ['code' => 'audit.finding.manage', 'group_name' => 'Audit', 'description' => 'Tindak dan tutup Temuan Audit'],
            ['code' => 'audit.period.close', 'group_name' => 'Audit', 'description' => 'Tutup Periode Stock Opname'],
            ['code' => 'audit.recap.sign', 'group_name' => 'Audit', 'description' => 'Tanda tangan BA Rekap Audit'],
            ['code' => 'audit.recap.upload', 'group_name' => 'Audit', 'description' => 'Unggah BA Rekap Audit final'],

            // Penghapusan
            ['code' => 'disposal.draft.create', 'group_name' => 'Penghapusan', 'description' => 'Catat penghapusan sebagai BA draft'],
            ['code' => 'disposal.sign', 'group_name' => 'Penghapusan', 'description' => 'Tanda tangan BA Penghapusan'],
            ['code' => 'disposal.final.upload', 'group_name' => 'Penghapusan', 'description' => 'Unggah BA final'],

            // Penyusutan
            ['code' => 'depreciation.run', 'group_name' => 'Penyusutan', 'description' => 'Jalankan penyusutan tahunan secara manual'],

            // Umum
            ['code' => 'dashboard.view', 'group_name' => 'Umum', 'description' => 'Lihat Dashboard tenant aktif'],
            ['code' => 'report.export', 'group_name' => 'Umum', 'description' => 'Export laporan'],

            // Pengguna
            ['code' => 'user-role.manage', 'group_name' => 'Pengguna', 'description' => 'Kelola pengguna dan pemberian role'],

            // Kapabilitas lihat per modul
            ['code' => 'asset.view', 'group_name' => 'Lihat', 'description' => 'Lihat daftar dan detail aset, Item Anak, dan riwayat status'],
            ['code' => 'location.view', 'group_name' => 'Lihat', 'description' => 'Lihat lokasi, ruangan, dan QR ruangan'],
            ['code' => 'movement.view', 'group_name' => 'Lihat', 'description' => 'Lihat riwayat pemindahan dan peminjaman aktif'],
            ['code' => 'maintenance.view', 'group_name' => 'Lihat', 'description' => 'Lihat jadwal pemeliharaan, rekomendasi, PO, dan Draft Konfirmasi'],
            ['code' => 'po.payment.view', 'group_name' => 'Lihat', 'description' => 'Lihat pembayaran dan invoice PO'],
            ['code' => 'vendor.crosscheck.view', 'group_name' => 'Lihat', 'description' => 'Lihat hasil crosscheck sesi vendor'],
            ['code' => 'audit.view', 'group_name' => 'Lihat', 'description' => 'Lihat periode stock opname, daftar temuan, dan BA Rekap Audit'],
            ['code' => 'audit.finding.view', 'group_name' => 'Lihat', 'description' => 'Lihat detail temuan audit'],
            ['code' => 'disposal.view', 'group_name' => 'Lihat', 'description' => 'Lihat daftar proses penghapusan'],
            ['code' => 'depreciation.view', 'group_name' => 'Lihat', 'description' => 'Lihat ringkasan dan riwayat penyusutan'],
            ['code' => 'master.category.view', 'group_name' => 'Lihat', 'description' => 'Lihat pohon master kategori'],
            ['code' => 'master.status.view', 'group_name' => 'Lihat', 'description' => 'Lihat master status aset'],
            ['code' => 'master.reference.view', 'group_name' => 'Lihat', 'description' => 'Lihat master Mitra, Donatur, dan referensi Kelompok Pajak'],
            ['code' => 'master.borrower.view', 'group_name' => 'Lihat', 'description' => 'Lihat master Peminjam'],
            ['code' => 'task.view', 'group_name' => 'Lihat', 'description' => 'Lihat Tugas Saya'],
        ];
    }

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        foreach (self::definitions() as $permission) {
            Permission::updateOrCreate(
                ['code' => $permission['code']],
                $permission,
            );
        }
    }
}
