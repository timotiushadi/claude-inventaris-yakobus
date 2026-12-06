<?php

namespace App\Support\DemoData;

use App\Contracts\MasterData\DonorVisibilityProvider;
use App\Models\Asset;
use App\Models\Borrower;
use App\Models\Division;
use App\Models\Location;
use App\Models\MasterCategory;
use App\Models\Partner;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserTenantRole;
use App\Support\MasterData\ItemNameChecker;

/**
 * FASE PERIKSA data contoh (jalur D, checkpoint D.3d, G-360): memeriksa SELURUH rencana tanpa menulis apa pun,
 * sebelum tulisan pertama. Satu temuan atau lebih menghentikan perintah (exit 1) dengan SEMUA temuannya, jadi
 * kegagalan karena data yang kurang atau bentrok tidak pernah datang di tengah jalan sesudah sebagian data tertulis.
 *
 * Yang diperiksa: akun pelaku ada, aktif, dan memegang role di tenantnya; tenant ada dan aktif; master yang
 * dipakai (Kategori, Status, Divisi, Alasan Pemindahan, Jenis Pekerjaan, Mitra Supplier, Donatur terlihat) ada
 * dan layak; tidak ada Sub-kategori rencana yang mewajibkan foto (data contoh tanpa foto); kode ruangan rencana
 * tidak bentrok dengan ruangan bernama lain; Jenis Barang dan Peminjam rencana tidak bentrok dengan master yang
 * sudah ada; jumlah aset berketerangan sama 0 atau persis rencana; `APP_URL` terisi dan https di staging
 * (alamat QR ruangan dibekukan dari `APP_URL` saat ruangan dibuat); dan TIDAK ADA aset tanpa penanda
 * {@see DemoCatalog::MARKER} di tenant MANA PUN, termasuk tenant di luar rencana, nonaktif, atau dihapus lunak
 * ({@see self::checkForeignAssets()}; Q6: data contoh tidak pernah dicampur dengan data nyata, tanpa opsi pintas).
 *
 * Pembacaan tenant memakai konteks tenant yang dipasang pemanggil ({@see self::checkTenant()}); tanpa
 * `withoutGlobalScope` dan tanpa `runWithout`.
 *
 * @phpstan-import-type TenantSpec from DemoCatalog
 */
final class DemoPlanChecker
{
    /** Status bawaan yang dipakai data contoh: awal (Baik) dan dua tujuan Ubah Status manual. */
    private const STATUS_CODES = ['BAIK', DemoCatalog::STATUS_RINGAN, DemoCatalog::STATUS_BERAT];

    public function __construct(
        private readonly DemoLookup $lookup,
        private readonly ItemNameChecker $names,
        private readonly DonorVisibilityProvider $donors,
    ) {}

    /**
     * Pemeriksaan yang tidak bergantung pada tenant: tenant rencana ada dan aktif, `APP_URL`.
     *
     * @return list<string>
     */
    public function checkGlobal(): array
    {
        $problems = [];
        $found = Tenant::query()->whereIn('code', DemoCatalog::tenantCodes())->get()->keyBy('code');

        foreach (DemoCatalog::tenantCodes() as $code) {
            $tenant = $found->get($code);

            if ($tenant === null || ! $tenant->is_active) {
                $problems[] = "Tenant {$code} tidak ada atau nonaktif. Jalankan db:seed lebih dulu.";
            }
        }

        $url = trim((string) config('app.url'));

        if ($url === '') {
            $problems[] = 'APP_URL kosong: alamat QR ruangan dibekukan dari APP_URL saat ruangan dibuat. Isi APP_URL lalu jalankan ulang.';
        } elseif (config('app.env') === 'staging' && ! str_starts_with($url, 'https://')) {
            $problems[] = "APP_URL di staging harus diawali https:// (sekarang {$url}): alamat QR ruangan dibekukan dari APP_URL saat ruangan dibuat.";
        }

        return $problems;
    }

    /**
     * Seluruh pemeriksaan satu tenant. Konteks tenant HARUS sudah dipasang pemanggil.
     *
     * @return list<string>
     */
    public function checkTenant(Tenant $tenant): array
    {
        $code = $tenant->code;
        $spec = DemoCatalog::forTenant($code);
        $problems = [];

        $this->checkActor($tenant, $spec['actor_email'], $problems);
        $this->checkSharedMasters($code, $spec, $problems);
        $this->checkTenantMasters($code, $spec, $problems);
        $this->checkRooms($code, $spec, $problems);
        $this->checkItems($code, $spec, $problems);
        $this->checkBorrowers($code, $spec, $problems);
        $this->checkAssets($code, $spec, $problems);

        return $problems;
    }

    /**
     * Hanya pemeriksaan "tidak ada aset tanpa penanda" untuk tenant yang BUKAN bagian rencana yang diperiksa penuh
     * (tenant keempat, tenant nonaktif, atau yang dihapus lunak): data nyata di tenant mana pun menghentikan
     * perintah (Q6), bukan hanya di SY, JP, dan AG. Konteks tenant HARUS sudah dipasang pemanggil.
     *
     * @return list<string>
     */
    public function checkForeignAssets(Tenant $tenant): array
    {
        $problems = [];
        $label = $tenant->trashed() ? "{$tenant->code} (dihapus lunak)" : $tenant->code;

        $this->checkNoForeignAssets($label, $problems);

        return $problems;
    }

    /**
     * @param  list<string>  $problems
     */
    private function checkActor(Tenant $tenant, string $email, array &$problems): void
    {
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $problems[] = "Tenant {$tenant->code}: akun pelaku {$email} tidak ada. Jalankan users:staging-accounts lebih dulu.";

            return;
        }

        if (! $user->is_active) {
            $problems[] = "Tenant {$tenant->code}: akun pelaku {$email} nonaktif. Jalankan users:staging-accounts --reset-passwords atau aktifkan akunnya.";
        }

        if (! UserTenantRole::query()->where('user_id', $user->id)->where('tenant_id', $tenant->id)->exists()) {
            $problems[] = "Tenant {$tenant->code}: akun pelaku {$email} tidak memegang role di tenant ini. Jalankan users:staging-accounts lebih dulu.";
        }
    }

    /**
     * Master bersama: Status, Sub-kategori (tanpa foto wajib, dengan umur ekonomis dan Kelompok Pajak bawaan),
     * Mitra Supplier, dan Donatur yang terlihat di tenant ini.
     *
     * @param  TenantSpec  $spec
     * @param  list<string>  $problems
     */
    private function checkSharedMasters(string $code, array $spec, array &$problems): void
    {
        foreach (self::STATUS_CODES as $statusCode) {
            $status = $this->lookup->status($statusCode);

            if ($status === null || ! $status->is_active || $status->isOwnedByProcess()) {
                $problems[] = "Tenant {$code}: status {$statusCode} tidak ada, nonaktif, atau milik proses.";
            }
        }

        $checked = [];

        foreach ($spec['items'] as $item) {
            $key = $item['parent'].'/'.$item['sub'];

            if (isset($checked[$key])) {
                continue;
            }

            $checked[$key] = true;
            $subcategory = $this->lookup->subcategory($item['parent'], $item['sub']);

            if ($subcategory === null || ! $subcategory->is_active) {
                $problems[] = "Tenant {$code}: Sub-kategori {$item['sub']} (induk {$item['parent']}) tidak ada atau nonaktif.";

                continue;
            }

            $effective = $subcategory->effectiveValues();

            if ((bool) $effective['requires_photo']['value']) {
                $problems[] = "Tenant {$code}: Sub-kategori {$item['sub']} mewajibkan foto; data contoh tanpa foto. Matikan Wajib Foto atau keluarkan jenis barang itu dari rencana.";
            }

            if ($effective['default_useful_life_years']['value'] === null || $effective['default_tax_group']['value'] === null) {
                $problems[] = "Tenant {$code}: Sub-kategori {$item['sub']} tidak punya umur ekonomis atau Kelompok Pajak bawaan.";
            }
        }

        $supplier = $this->lookup->partner(DemoCatalog::SUPPLIER_NAME);

        if (! $supplier instanceof Partner || ! $supplier->is_active || ! in_array($supplier->role, [Partner::ROLE_SUPPLIER, Partner::ROLE_BOTH], true)) {
            $problems[] = 'Tenant '.$code.': Mitra Supplier '.DemoCatalog::SUPPLIER_NAME.' tidak ada, nonaktif, atau bukan Supplier.';
        }

        $donorNames = [];

        foreach ($spec['assets'] as $asset) {
            if ($asset['donor'] !== null) {
                $donorNames[$asset['donor']] = true;
            }
        }

        foreach (array_keys($donorNames) as $name) {
            $donor = $this->lookup->donor($name);

            if ($donor === null || ! $donor->is_active || ! $this->donors->isVisibleInActiveTenant($donor->name)) {
                $problems[] = "Tenant {$code}: Donatur {$name} tidak ada, nonaktif, atau tidak terlihat di tenant ini.";
            }
        }
    }

    /**
     * Master bertenant bernama: Divisi, Alasan Pemindahan, Jenis Pekerjaan.
     *
     * @param  TenantSpec  $spec
     * @param  list<string>  $problems
     */
    private function checkTenantMasters(string $code, array $spec, array &$problems): void
    {
        $divisions = [];
        $reasons = [];
        $workTypes = [];

        foreach ($spec['assets'] as $asset) {
            $divisions[$asset['division']] = true;
        }

        foreach ($spec['moves'] as $move) {
            $reasons[$move['reason']] = true;

            if ($move['cancel_reason'] !== null) {
                $reasons[$move['cancel_reason']] = true;
            }
        }

        foreach ($spec['bulk_moves'] as $move) {
            $reasons[$move['reason']] = true;
        }

        foreach ($spec['records'] as $record) {
            $workTypes[$record['work_type']] = true;
        }

        foreach (array_keys($divisions) as $name) {
            $row = $this->lookup->division($name);

            if (! $row instanceof Division || ! $row->is_active) {
                $problems[] = "Tenant {$code}: Divisi {$name} tidak ada atau nonaktif.";
            }
        }

        foreach (array_keys($reasons) as $name) {
            $row = $this->lookup->transferReason($name);

            if ($row === null || ! $row->is_active) {
                $problems[] = "Tenant {$code}: Alasan Pemindahan {$name} tidak ada atau nonaktif.";
            }
        }

        foreach (array_keys($workTypes) as $name) {
            $row = $this->lookup->workType($name);

            if ($row === null || ! $row->is_active) {
                $problems[] = "Tenant {$code}: Jenis Pekerjaan {$name} tidak ada atau nonaktif.";
            }
        }
    }

    /**
     * @param  TenantSpec  $spec
     * @param  list<string>  $problems
     */
    private function checkRooms(string $code, array $spec, array &$problems): void
    {
        foreach ($spec['rooms'] as $room) {
            $main = Location::query()->where('level', Location::LEVEL_UTAMA)->where('code', $room['main'])->first();

            if ($main === null || ! $main->is_active) {
                $problems[] = "Tenant {$code}: Lokasi Utama kode {$room['main']} tidak ada atau nonaktif (ruangan {$room['name']}).";

                continue;
            }

            // Termasuk yang dibuang lunak: UNIQUE(parent_id, code) tetap memegang kodenya.
            $existing = Location::withTrashed()
                ->where('level', Location::LEVEL_RUANGAN)
                ->where('parent_id', $main->id)
                ->where('code', $room['code'])
                ->first();

            if ($existing !== null && ($existing->trashed() || ! $existing->is_active || $existing->name !== $room['name'])) {
                $problems[] = "Tenant {$code}: kode ruangan {$room['main']}-{$room['code']} sudah dipakai ruangan lain ({$existing->name}), nonaktif, atau dibuang; rencana memakainya untuk {$room['name']}.";
            }
        }
    }

    /**
     * @param  TenantSpec  $spec
     * @param  list<string>  $problems
     */
    private function checkItems(string $code, array $spec, array &$problems): void
    {
        foreach ($spec['items'] as $item) {
            $subcategory = $this->lookup->subcategory($item['parent'], $item['sub']);

            if (! $subcategory instanceof MasterCategory) {
                continue;
            }

            $existing = $this->names->findExact($item['name'], $subcategory->id);

            if ($existing !== null && ! $existing->is_active) {
                $problems[] = "Tenant {$code}: Jenis Barang {$item['name']} sudah ada tetapi nonaktif.";
            }
        }
    }

    /**
     * @param  TenantSpec  $spec
     * @param  list<string>  $problems
     */
    private function checkBorrowers(string $code, array $spec, array &$problems): void
    {
        $current = Borrower::query()->get();

        foreach ($spec['borrowers'] as $borrower) {
            $key = $this->names->exactKey($borrower['name']);
            $existing = $current->first(fn (Borrower $row): bool => $this->names->exactKey($row->name) === $key);

            if ($existing !== null && ($existing->internal_tenant_id !== null || ! $existing->is_active)) {
                $problems[] = "Tenant {$code}: nama Peminjam {$borrower['name']} sudah dipakai Peminjam Internal atau Peminjam nonaktif.";
            }
        }
    }

    /**
     * @param  TenantSpec  $spec
     * @param  list<string>  $problems
     */
    private function checkAssets(string $code, array $spec, array &$problems): void
    {
        $this->checkNoForeignAssets($code, $problems);

        foreach ($spec['assets'] as $asset) {
            $expected = $asset['quantity'] ?? 1;
            $count = Asset::query()->where('name_note', $asset['note'])->count();

            if ($count !== 0 && $count !== $expected) {
                $problems[] = "Tenant {$code}: ada {$count} aset berketerangan \"{$asset['note']}\", rencana {$expected}.";
            }
        }
    }

    /**
     * Aset tanpa penanda {@see DemoCatalog::MARKER} di tenant yang sedang terpasang = data nyata (Q6).
     *
     * @param  list<string>  $problems
     */
    private function checkNoForeignAssets(string $label, array &$problems): void
    {
        $foreign = Asset::query()
            ->where(fn ($query) => $query->whereNull('name_note')->orWhere('name_note', 'not like', DemoCatalog::MARKER.'%'))
            ->count();

        if ($foreign > 0) {
            $problems[] = "Tenant {$label}: ada {$foreign} aset tanpa penanda ".DemoCatalog::MARKER.'. demo:seed menolak berjalan di database yang berisi data nyata (tanpa opsi pintas).';
        }
    }
}
