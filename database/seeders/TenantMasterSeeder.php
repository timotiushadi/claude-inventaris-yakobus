<?php

namespace Database\Seeders;

use App\Models\Borrower;
use App\Models\Division;
use App\Models\Tenant;
use App\Models\TransferReason;
use App\Models\WorkType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;

/**
 * Seed master bertenant sederhana (checkpoint 3.4, keputusan 3.4-A sampai
 * 3.4-C). Seluruh isi adalah **usulan yang perlu konfirmasi lapangan**
 * (K-7): dokumen hanya menyebut daftar Alasan Pemindahan (PRD-05) dan dua
 * divisi Kapel JP (BR-62); sisanya usulan pemilik proyek.
 *
 * Diisi untuk setiap tenant dengan `tenant_id` tertulis eksplisit -- seeder
 * berjalan tanpa tenant aktif. Tidak menimpa baris yang sudah ada (termasuk
 * yang dibuang), supaya seed ulang tidak menggandakan atau menghidupkan lagi
 * baris yang dibuang. Kuncinya nama, jadi baris yang diganti nama Admin akan
 * dibuat lagi bila seed diulang -- seed ini untuk database baru, bukan untuk
 * dijalankan berulang di produksi. Harus berjalan sesudah {@see TenantSeeder}.
 */
class TenantMasterSeeder extends Seeder
{
    /** @var list<string> */
    private const TRANSFER_REASONS = [
        'Kebutuhan Acara',
        'Penataan Ulang',
        'Perbaikan',
        'Peminjaman',
        'Penambahan Fasilitas Ruangan',
        'Realokasi Divisi',
        'Pengembalian ke Lokasi Asal',
        'Perubahan Fungsi Ruangan',
        'Konsolidasi Penyimpanan',
        'Lainnya',
    ];

    /** @var list<string> */
    private const DIVISIONS = ['Liturgi', 'Admin'];

    /** @var list<string> */
    private const WORK_TYPES = [
        'Servis Rutin',
        'Perbaikan',
        'Penggantian Suku Cadang',
        'Pembersihan',
        'Kalibrasi',
        'Lainnya',
    ];

    public function run(): void
    {
        $tenants = Tenant::query()->orderBy('code')->get();

        foreach ($tenants as $tenant) {
            foreach (self::TRANSFER_REASONS as $name) {
                $this->seed(TransferReason::class, $tenant, $name);
            }

            foreach (self::DIVISIONS as $name) {
                $this->seed(Division::class, $tenant, $name);
            }

            foreach (self::WORK_TYPES as $name) {
                $this->seed(WorkType::class, $tenant, $name);
            }

            // BR-155: pinjam antar tenant memakai entri internal per tenant lain.
            foreach ($tenants->where('id', '!=', $tenant->id) as $other) {
                // Sudah ada Peminjam aktif (belum dibuang) yang menunjuk tenant itu: jangan buat kedua,
                // walau Admin sudah mengganti namanya (satu Peminjam Internal aktif per sasaran, G-164).
                $alreadyPointing = Borrower::withoutGlobalScopes()
                    ->where('tenant_id', $tenant->id)
                    ->where('internal_tenant_id', $other->id)
                    ->where('is_active', true)
                    ->whereNull('deleted_at')
                    ->exists();

                if ($alreadyPointing) {
                    continue;
                }

                $this->seed(Borrower::class, $tenant, 'Internal — Tenant '.$other->code, [
                    'institution' => $other->name,
                    'internal_tenant_id' => $other->id,
                    'phone' => '-',
                    'address' => '-',
                ]);
            }
        }
    }

    /**
     * @param  class-string<Model>  $model
     * @param  array<string, string>  $extra
     */
    private function seed(string $model, Tenant $tenant, string $name, array $extra = []): void
    {
        $exists = $model::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('name', $name)
            ->exists();

        if ($exists) {
            return;
        }

        $row = new $model;
        $row->forceFill(['tenant_id' => $tenant->id, 'name' => $name, 'is_active' => true] + $extra)->save();
    }
}
