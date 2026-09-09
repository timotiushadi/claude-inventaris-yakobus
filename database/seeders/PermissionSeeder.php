<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;

/**
 * Kapabilitas domain, satu baris per baris matriks kewenangan
 * docs/prd/10-multi-tenant-user-akses.md. Pemetaan satu-lawan-satu itu
 * disengaja: bila matriks berubah, barisnya dapat ditelusuri langsung ke
 * kode permission yang bersangkutan.
 *
 * Kode berisi kapabilitas, bukan identitas screen (ADR-0003).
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
            ['code' => 'vendor.work-session.open', 'group_name' => 'Pemeliharaan', 'description' => 'Buka sesi kerja vendor'],
            ['code' => 'vendor.status-proposal.approve', 'group_name' => 'Pemeliharaan', 'description' => 'Setujui usulan perubahan status dari vendor'],

            // Audit
            ['code' => 'audit.period.open', 'group_name' => 'Audit', 'description' => 'Buka Periode Stock Opname'],
            ['code' => 'audit.execute', 'group_name' => 'Audit', 'description' => 'Jalankan sesi audit'],
            ['code' => 'audit.status.update-in-audit', 'group_name' => 'Audit', 'description' => 'Ubah status aset saat audit'],
            ['code' => 'audit.finding.manage', 'group_name' => 'Audit', 'description' => 'Tindak dan tutup Temuan Audit'],
            ['code' => 'audit.period.close', 'group_name' => 'Audit', 'description' => 'Tutup Periode Stock Opname'],
            ['code' => 'audit.recap.sign', 'group_name' => 'Audit', 'description' => 'Tanda tangan BA Rekap Audit'],

            // Penghapusan
            ['code' => 'disposal.draft.create', 'group_name' => 'Penghapusan', 'description' => 'Catat penghapusan sebagai BA draft'],
            ['code' => 'disposal.sign', 'group_name' => 'Penghapusan', 'description' => 'Tanda tangan BA Penghapusan'],
            ['code' => 'disposal.final.upload', 'group_name' => 'Penghapusan', 'description' => 'Unggah BA final'],

            // Umum
            ['code' => 'dashboard.view', 'group_name' => 'Umum', 'description' => 'Lihat Dashboard tenant aktif'],
            ['code' => 'report.export', 'group_name' => 'Umum', 'description' => 'Export laporan'],

            // Pengguna
            ['code' => 'user-role.manage', 'group_name' => 'Pengguna', 'description' => 'Kelola pengguna dan pemberian role'],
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
