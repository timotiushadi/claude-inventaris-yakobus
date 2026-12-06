<?php

namespace App\Support\DemoData\Steps;

use App\Exceptions\DemoDataException;
use App\Models\Borrower;
use App\Models\Location;
use App\Models\MasterItem;
use App\Support\DemoData\DemoLookup;
use App\Support\DemoData\DemoResult;
use App\Support\DemoData\DemoRun;
use App\Support\DemoData\DemoTenantRun;
use App\Support\MasterData\ItemNameChecker;

/**
 * Master bertenant data contoh: Ruangan, Jenis Barang, dan Peminjam EKSTERNAL (jalur D, checkpoint D.3d, G-360).
 *
 * SATU-SATUNYA tahap yang membuat model master langsung, meniru controller masternya (`RoomController::store`,
 * `ItemController::create`, `BorrowerController::store`): tidak ada penulis tunggal untuk master ini, dan
 * aturan yang dibagi dipakai apa adanya ({@see ItemNameChecker::findExact()} untuk nama persis sama). Peringatan
 * lunak "nama mirip" dan "kata kunci habis pakai" milik layar Jenis Barang sengaja tidak diterapkan: data contoh
 * adalah daftar tetap yang sudah ditinjau, bukan isian petugas. Tidak ada foto (Q8). Peminjam INTERNAL tidak
 * dibuat: ia menulis Buku Perpindahan Antar Tenant dan bukan data contoh (`internal_tenant_id` selalu null).
 *
 * Master yang sudah ada dipakai ulang, tidak digandakan dan tidak diubah. Mitra, Donatur, Kategori, dan Status
 * (master bersama) tidak pernah ditulis di sini ({@see DemoLookup}).
 */
final class DemoMasterStep implements DemoStep
{
    public function __construct(
        private readonly DemoLookup $lookup,
        private readonly ItemNameChecker $names,
    ) {}

    public function name(): string
    {
        return 'master';
    }

    public function run(DemoTenantRun $tenant, DemoRun $demo, DemoResult $result): void
    {
        $this->rooms($tenant, $result);
        $this->items($tenant, $result);
        $this->borrowers($tenant, $result);
    }

    private function rooms(DemoTenantRun $tenant, DemoResult $result): void
    {
        $code = $tenant->code();

        foreach ($tenant->spec['rooms'] as $spec) {
            $main = Location::query()
                ->where('level', Location::LEVEL_UTAMA)
                ->where('code', $spec['main'])
                ->first();

            if ($main === null) {
                throw DemoDataException::stepFailed($code, 'master', "Ruangan {$spec['name']}", "Lokasi Utama kode {$spec['main']} tidak ada");
            }

            $existing = Location::query()
                ->where('level', Location::LEVEL_RUANGAN)
                ->where('parent_id', $main->id)
                ->where('code', $spec['code'])
                ->first();

            if ($existing !== null) {
                if ($existing->name !== $spec['name'] || ! $existing->is_active) {
                    throw DemoDataException::stepFailed($code, 'master', "Ruangan {$spec['name']}", "kode {$spec['main']}-{$spec['code']} sudah dipakai ruangan lain atau nonaktif");
                }

                $tenant->rooms["{$spec['main']}-{$spec['code']}"] = $existing;
                $result->existing($code, 'ruangan');

                continue;
            }

            $room = Location::query()->create([
                'parent_id' => $main->id,
                'code' => $spec['code'],
                'name' => $spec['name'],
                'photo_path' => null,
                'is_active' => true,
            ]);

            $tenant->rooms["{$spec['main']}-{$spec['code']}"] = $room;
            $result->created($code, 'ruangan');
        }
    }

    private function items(DemoTenantRun $tenant, DemoResult $result): void
    {
        $code = $tenant->code();

        foreach ($tenant->spec['items'] as $spec) {
            $subcategory = $this->lookup->subcategory($spec['parent'], $spec['sub']);

            if ($subcategory === null) {
                throw DemoDataException::stepFailed($code, 'master', "Jenis Barang {$spec['name']}", "Sub-kategori {$spec['sub']} di bawah kode {$spec['parent']} tidak ada");
            }

            $existing = $this->names->findExact($spec['name'], $subcategory->id);

            if ($existing !== null) {
                if (! $existing->is_active) {
                    throw DemoDataException::stepFailed($code, 'master', "Jenis Barang {$spec['name']}", 'sudah ada tetapi nonaktif');
                }

                $tenant->items[$spec['name']] = $existing;
                $result->existing($code, 'jenis_barang');

                continue;
            }

            $item = MasterItem::query()->create([
                'master_category_id' => $subcategory->id,
                'name' => $spec['name'],
                'is_active' => true,
            ]);

            $tenant->items[$spec['name']] = $item;
            $result->created($code, 'jenis_barang');
        }
    }

    private function borrowers(DemoTenantRun $tenant, DemoResult $result): void
    {
        $code = $tenant->code();
        $current = Borrower::query()->get();

        foreach ($tenant->spec['borrowers'] as $spec) {
            $key = $this->names->exactKey($spec['name']);
            $existing = $current->first(fn (Borrower $borrower): bool => $this->names->exactKey($borrower->name) === $key);

            if ($existing !== null) {
                if ($existing->internal_tenant_id !== null || ! $existing->is_active) {
                    throw DemoDataException::stepFailed($code, 'master', "Peminjam {$spec['name']}", 'nama itu sudah dipakai Peminjam Internal atau nonaktif');
                }

                $tenant->borrowers[$spec['key']] = $existing;
                $result->existing($code, 'peminjam');

                continue;
            }

            $borrower = Borrower::query()->create([
                'name' => $spec['name'],
                'institution' => $spec['institution'],
                'phone' => $spec['phone'],
                'address' => $spec['address'],
                'is_active' => true,
                'internal_tenant_id' => null,
            ]);

            $tenant->borrowers[$spec['key']] = $borrower;
            $result->created($code, 'peminjam');
        }
    }
}
