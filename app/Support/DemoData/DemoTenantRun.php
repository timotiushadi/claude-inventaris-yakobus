<?php

namespace App\Support\DemoData;

use App\Models\Asset;
use App\Models\Borrower;
use App\Models\Location;
use App\Models\MasterItem;
use App\Models\Tenant;
use App\Models\User;
use LogicException;

/**
 * Keadaan satu tenant dalam satu jalan: tenant, pelaku, isi katalognya, dan data yang sudah terpetakan oleh
 * tahap-tahap sebelumnya (ruangan, Jenis Barang, Peminjam, aset). Dibuat orkestrator sesudah konteks tenant
 * dipasang; tahap berikutnya hanya MEMBACA apa yang diisi tahap sebelumnya, jadi tahap baru (mis. PO di PR-2)
 * cukup menambah pemetaannya sendiri di sini tanpa mengubah kerangka.
 *
 * @phpstan-import-type TenantSpec from DemoCatalog
 */
final class DemoTenantRun
{
    /** @var array<string, Location> "{lokasi utama}-{kode ruangan}" => ruangan */
    public array $rooms = [];

    /** @var array<string, MasterItem> nama Jenis Barang => Jenis Barang */
    public array $items = [];

    /** @var array<string, Borrower> kunci katalog => Peminjam */
    public array $borrowers = [];

    /** @var array<string, list<Asset>> kunci katalog => aset (satu untuk Input Tunggal; terurut nomor aset untuk Input Massal) */
    public array $assets = [];

    /**
     * @param  TenantSpec  $spec
     */
    public function __construct(
        public readonly Tenant $tenant,
        public readonly User $actor,
        public readonly array $spec,
    ) {}

    public function code(): string
    {
        return $this->tenant->code;
    }

    public function room(string $key): Location
    {
        return $this->rooms[$key] ?? throw new LogicException("Ruangan contoh [{$key}] belum dipetakan di tenant {$this->code()}.");
    }

    public function asset(string $key): Asset
    {
        return ($this->assets[$key] ?? [])[0] ?? throw new LogicException("Aset contoh [{$key}] belum dipetakan di tenant {$this->code()}.");
    }

    /**
     * @return list<Asset>
     */
    public function assetUnits(string $key): array
    {
        return $this->assets[$key] ?? throw new LogicException("Aset contoh [{$key}] belum dipetakan di tenant {$this->code()}.");
    }

    public function borrower(string $key): Borrower
    {
        return $this->borrowers[$key] ?? throw new LogicException("Peminjam contoh [{$key}] belum dipetakan di tenant {$this->code()}.");
    }
}
