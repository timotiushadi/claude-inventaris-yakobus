<?php

namespace App\Support\DemoData;

use App\Models\Division;
use App\Models\Donor;
use App\Models\MasterCategory;
use App\Models\MasterStatus;
use App\Models\Partner;
use App\Models\TransferReason;
use App\Models\WorkType;

/**
 * Pencarian master BERSAMA dan master bertenant bernama (Divisi, Alasan Pemindahan, Jenis Pekerjaan, Mitra,
 * Donatur, Status, Sub-kategori) yang dibaca data contoh (jalur D, checkpoint D.3d, G-360). HANYA membaca,
 * lewat model ber-TenantScope bila bertenant (tanpa `withoutGlobalScope` atau `runWithout`): konteks tenant
 * dipasang pemanggil. Satu sumber bagi fase periksa ({@see DemoPlanChecker}, yang mencari tanpa melempar)
 * dan tahap tulis (yang melempar bila tidak ada, karena fase periksa seharusnya sudah menolaknya).
 *
 * Master bersama (Mitra, Donatur, Kategori, Status) hanya DIBACA di sini dan tidak pernah dibuat data contoh:
 * menulisnya meninggalkan jejak `shared_master_audit_logs` dan terlihat di ketiga tenant.
 */
final class DemoLookup
{
    public function division(string $name): ?Division
    {
        return Division::query()->where('name', $name)->first();
    }

    public function transferReason(string $name): ?TransferReason
    {
        return TransferReason::query()->where('name', $name)->first();
    }

    public function workType(string $name): ?WorkType
    {
        return WorkType::query()->where('name', $name)->first();
    }

    /**
     * Mitra bersama (tanpa tenant) bernama persis; yang dibuang tidak ikut, yang nonaktif ikut dan pemanggil memeriksa kelayakannya.
     */
    public function partner(string $name): ?Partner
    {
        return Partner::query()->where('name', $name)->first();
    }

    public function donor(string $name): ?Donor
    {
        return Donor::query()->where('name', $name)->first();
    }

    public function status(string $code): ?MasterStatus
    {
        return MasterStatus::query()->where('code', $code)->first();
    }

    /**
     * Sub-kategori bernama di bawah Kategori Induk berkode (master bersama; BR-03).
     */
    public function subcategory(string $parentCode, string $name): ?MasterCategory
    {
        return MasterCategory::query()
            ->where('name', $name)
            ->whereHas('parent', fn ($query) => $query->where('code', $parentCode))
            ->first();
    }
}
