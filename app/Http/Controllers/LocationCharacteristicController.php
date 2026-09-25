<?php

namespace App\Http\Controllers;

use App\Http\Requests\MasterData\SaveLocationCharacteristicsRequest;
use App\Models\Location;
use App\Models\LocationCharacteristic;
use App\Models\LocationCharacteristicHistory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * SCR-E05 Kelola Karakteristik Ruangan (`room_characteristics`), checkpoint
 * 3.7. Wewenang: Admin, Inventaris, Sie Sarpras (`can:master.room-characteristic.manage`,
 * kapabilitas sudah ada di matriks sejak Fase 3 kickoff).
 *
 * Satu permintaan Simpan menulis SATU baris riwayat untuk seluruh tabel
 * karakteristik Ruangan (BR-22), bukan satu baris riwayat per baris
 * karakteristik -- lihat catatan koreksi skema di migrasi
 * `create_location_characteristic_histories_table`.
 */
class LocationCharacteristicController extends Controller
{
    public function update(SaveLocationCharacteristicsRequest $request, Location $room): RedirectResponse
    {
        abort_if(! $room->isRoom(), 404);

        DB::transaction(function () use ($request, $room): void {
            $before = $this->snapshot($room);

            /** @var array<int, array{id?: string|null, name: string, quantity: float|string, unit: string, notes?: string|null}> $rows */
            $rows = $request->validated('characteristics');

            foreach ($rows as $row) {
                $attributes = [
                    'name' => $row['name'],
                    'quantity' => $row['quantity'],
                    'unit' => $row['unit'],
                    'notes' => $row['notes'] ?? null,
                ];

                if (! empty($row['id'])) {
                    LocationCharacteristic::query()->whereKey($row['id'])->update($attributes);
                } else {
                    $room->characteristics()->create($attributes);
                }
            }

            $after = $this->snapshot($room);

            if ($before !== $after) {
                LocationCharacteristicHistory::query()->create([
                    'tenant_id' => $room->tenant_id,
                    'location_id' => $room->id,
                    'before_json' => ['characteristics' => $before],
                    'after_json' => ['characteristics' => $after],
                    'changed_by' => Auth::id(),
                ]);
            }
        });

        return to_route('locations.rooms.show', $room);
    }

    /**
     * Potret seluruh baris karakteristik Ruangan saat ini, diurutkan stabil
     * (dibuat lebih dulu tampil lebih dulu) supaya before/after dapat
     * dibandingkan per id di SCR-E06.
     *
     * @return array<int, array{id: string, name: string, quantity: string, unit: string, notes: string|null}>
     */
    private function snapshot(Location $room): array
    {
        return $room->characteristics()
            ->orderBy('created_at')
            ->get(['id', 'name', 'quantity', 'unit', 'notes'])
            ->map(fn (LocationCharacteristic $row): array => [
                'id' => $row->id,
                'name' => $row->name,
                'quantity' => (string) $row->quantity,
                'unit' => $row->unit,
                'notes' => $row->notes,
            ])
            ->all();
    }
}
