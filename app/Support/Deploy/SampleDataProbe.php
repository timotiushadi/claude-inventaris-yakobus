<?php

namespace App\Support\Deploy;

use App\Models\Asset;
use App\Models\Donor;
use App\Models\Partner;
use App\Models\Tenant;
use App\Models\User;
use App\Support\DemoData\DemoCatalog;
use App\Support\Tenancy\TenantContext;
use App\Support\Users\InitialAccountProvisioner;
use Closure;
use Database\Seeders\DonorSeeder;
use Database\Seeders\PartnerSeeder;
use Illuminate\Support\Facades\Schema;

/**
 * Pembaca BACA-SAJA jejak data contoh staging untuk butir 15 `deploy:preflight` (jalur D, checkpoint D.4c, G-365,
 * keputusan pemilik Q2 = B): di produksi tidak boleh ada akun latihan, aset berpenanda, maupun Mitra dan Donatur contoh.
 * Penangkapnya penting karena `shared/.env` produksi yang salah menunjuk basis data staging akan membuat produksi
 * berjalan di atas akun bersandi lemah yang sudah dipublikasikan (R8).
 *
 * SATU SUMBER, tidak ada rumus yang disalin: surel akun dari {@see InitialAccountProvisioner::demoEmails()}, penanda
 * dari {@see DemoCatalog::MARKER} (aset yang `name_note`-nya diawali penanda itu, sama dengan penjaga data nyata
 * `demo:seed`), nama dari {@see PartnerSeeder::sampleNames()} dan {@see DonorSeeder::sampleNames()}. Berkas ini
 * didaftarkan SADAR di penjaga `InitialAccountSingleWriterGuardTest` (G4) dan `DemoDataGuardTest` (DS2): ia hanya
 * MEMBACA, tidak pernah memanggil penulis akun atau penulis data contoh.
 *
 * Tabel yang belum ada = 0 (preflight berjalan sebelum migrasi pertama); keberadaannya diperiksa lewat
 * `Schema::hasTable()` sehingga HANYA "tabel tidak ada" yang ditoleransi: galat lain (koneksi putus, hak akses) dilempar
 * dan ditangani pemanggil sebagai "tidak terbaca". Aset dihitung per tenant dengan konteks tenantnya sendiri (termasuk
 * tenant dihapus lunak; tanpa `withoutGlobalScope` dan tanpa `runWithout`), konteks semula dipulihkan di `finally`.
 * Dilarang menulis apa pun di sini (dijaga penjaga statis).
 *
 * Kelas biasa (bukan final) supaya test menggantinya; hasilnya HANYA angka ({@see SampleDataFacts}).
 */
class SampleDataProbe
{
    public function __construct(private readonly TenantContext $context) {}

    public function probe(): SampleDataFacts
    {
        return new SampleDataFacts(
            demoAccounts: $this->demoAccounts(),
            sampleAssets: $this->sampleAssets(),
            sampleMasters: $this->sampleMasters(),
        );
    }

    private function demoAccounts(): int
    {
        if (! Schema::hasTable((new User)->getTable())) {
            return 0;
        }

        return User::query()->withTrashed()->whereIn('email', InitialAccountProvisioner::demoEmails())->count();
    }

    private function sampleAssets(): int
    {
        if (! Schema::hasTable((new Tenant)->getTable()) || ! Schema::hasTable((new Asset)->getTable())) {
            return 0;
        }

        $count = 0;

        foreach (Tenant::query()->withTrashed()->orderBy('code')->get() as $tenant) {
            $count += $this->inTenant($tenant, fn (): int => Asset::query()->where('name_note', 'like', DemoCatalog::MARKER.'%')->count());
        }

        return $count;
    }

    private function sampleMasters(): int
    {
        $count = 0;

        if (Schema::hasTable((new Partner)->getTable())) {
            $count += Partner::query()->withTrashed()->whereIn('name', PartnerSeeder::sampleNames())->count();
        }

        if (Schema::hasTable((new Donor)->getTable())) {
            $count += Donor::query()->withTrashed()->whereIn('name', DonorSeeder::sampleNames())->count();
        }

        return $count;
    }

    /**
     * Pasang tenant sebagai konteks selama `$callback`, lalu pulihkan konteks semula (juga bila semula kosong).
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    private function inTenant(Tenant $tenant, Closure $callback): mixed
    {
        $previousTenantId = $this->context->idOrNull();
        $this->context->set($tenant, false);

        try {
            return $callback();
        } finally {
            $previousTenantId === null ? $this->context->forget(false) : $this->context->set($previousTenantId, false);
        }
    }
}
