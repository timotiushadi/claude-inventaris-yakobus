<?php

namespace App\Support\MasterData;

use App\Models\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu jalur pemakaian master oleh data aset: model pemakai, kolom kunci
 * asing yang menunjuk baris master, dan -- bila tidak langsung -- satu tabel
 * perantara (misalnya aset menunjuk Jenis Barang, Jenis Barang menunjuk
 * Sub-kategori). Daftar jalur per master ada di
 * {@see EloquentAssetUsageProvider}.
 *
 * `whereNull` menyebut kolom pemakai yang harus kosong agar baris dihitung sebagai
 * pemakaian (mis. peminjaman yang masih terbuka: `actual_return_date` kosong, G-73).
 *
 * `onScreen = false` berarti jalur itu menahan buang/kunci tetapi tidak
 * menambah angka di layar (mis. penghitung nomor aset, komponen untuk Status).
 */
final readonly class UsageSource
{
    /**
     * @param  class-string<Model>  $model
     * @param  list<string>  $whereNull
     */
    private function __construct(
        public string $model,
        public string $foreignKey,
        public ?string $viaTable,
        public ?string $viaColumn,
        public bool $onScreen,
        public array $whereNull = [],
    ) {}

    /**
     * Model pemakai menunjuk baris master langsung lewat `$foreignKey`.
     *
     * @param  class-string<Model>  $model
     * @param  list<string>  $whereNull  kolom model pemakai yang harus kosong agar dihitung
     */
    public static function direct(string $model, string $foreignKey, bool $onScreen = true, array $whereNull = []): self
    {
        return new self($model, $foreignKey, null, null, $onScreen, $whereNull);
    }

    /**
     * Model pemakai menunjuk `$viaTable` lewat `$foreignKey`; baris master
     * ditunjuk oleh `$viaColumn` milik tabel perantara itu.
     *
     * @param  class-string<Model>  $model
     * @param  list<string>  $whereNull  kolom model pemakai yang harus kosong agar dihitung
     */
    public static function through(string $model, string $foreignKey, string $viaTable, string $viaColumn, bool $onScreen = true, array $whereNull = []): self
    {
        return new self($model, $foreignKey, $viaTable, $viaColumn, $onScreen, $whereNull);
    }

    /**
     * Kueri dasar jalur ini. Tenant aktif mengikuti TenantScope model
     * pemakai; `$anyTenant` melepas scope itu -- hanya untuk pertanyaan ya/tidak
     * (ADR-0001), tidak pernah untuk angka.
     *
     * @return Builder<Model>
     */
    public function query(bool $anyTenant): Builder
    {
        $query = $this->model::query();

        if ($anyTenant) {
            $query->withoutGlobalScope(TenantScope::class);
        }

        $own = $query->getModel()->getTable();

        if ($this->viaTable !== null) {
            $query->join($this->viaTable, "{$this->viaTable}.id", '=', "{$own}.{$this->foreignKey}");
        }

        foreach ($this->whereNull as $column) {
            $query->whereNull("{$own}.{$column}");
        }

        return $query;
    }

    /**
     * Kolom (sudah berkualifikasi tabel) yang berisi id baris master.
     */
    public function keyColumn(): string
    {
        if ($this->viaTable !== null) {
            return "{$this->viaTable}.{$this->viaColumn}";
        }

        return (new $this->model)->getTable().".{$this->foreignKey}";
    }
}
