<?php

namespace Database\Factories;

use App\Models\Asset;
use App\Models\AssetLoan;
use App\Models\Borrower;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Data uji, TIDAK lewat penulis; tidak mengubah `is_on_loan`. Baris dibuat
 * langsung di tenant milik asetnya dengan Peminjam aktif di tenant yang sama.
 * Test yang menguji peminjaman sungguhan memakai `AssetLoanRecorder` dan
 * `AssetLoanReturner`, bukan pabrik ini. `open_asset_id` kolom turunan database
 * dan sengaja tidak diisi.
 *
 * @extends Factory<AssetLoan>
 */
class AssetLoanFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'asset_id' => Asset::factory(),
            'tenant_id' => fn (array $attributes): string => Asset::query()
                ->withoutGlobalScopes()->whereKey($attributes['asset_id'])->valueOrFail('tenant_id'),
            'borrower_id' => fn (array $attributes): string => Borrower::factory()->create([
                'tenant_id' => $attributes['tenant_id'],
            ])->id,
            'loan_date' => '2026-10-01',
            'planned_return_date' => '2026-10-15',
            'note' => null,
            'actual_return_date' => null,
            'returned_by_name' => null,
            'return_condition_note' => null,
            'created_by' => User::factory(),
            'returned_by' => null,
        ];
    }

    /**
     * Peminjaman yang sudah dikembalikan (baris tertutup).
     */
    public function returned(): static
    {
        return $this->state(fn (array $attributes): array => [
            'actual_return_date' => '2026-10-10',
            'returned_by_name' => 'Pengembali Uji',
            'return_condition_note' => null,
            'returned_by' => User::factory(),
        ]);
    }
}
