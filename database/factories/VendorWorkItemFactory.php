<?php

namespace Database\Factories;

use App\Models\PurchaseOrderItem;
use App\Models\VendorWorkItem;
use App\Models\WorkSession;
use App\Support\VendorWork\VendorWorkRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Data uji baris kerja vendor, TIDAK lewat penulis ({@see VendorWorkRecorder}): tidak mengubah PO, tidak menulis `first_work_at`,
 * tidak memeriksa sesi. Dibuat BELUM selesai di tenant milik baris PO-nya; baris PO dan sesi bawaan dibuat baru (PO Draft;
 * pilih baris PO/sesi sendiri bila perlu). State {@see self::finished()} mengisi kolom isi-sekali lewat `unlocking()`. Test
 * perilaku penulis memakai VendorWorkRecorder, bukan pabrik ini.
 *
 * @extends Factory<VendorWorkItem>
 */
class VendorWorkItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'purchase_order_item_id' => PurchaseOrderItem::factory(),
            'purchase_order_id' => fn (array $attributes): string => PurchaseOrderItem::query()
                ->withoutGlobalScopes()->whereKey($attributes['purchase_order_item_id'])->valueOrFail('purchase_order_id'),
            'asset_id' => fn (array $attributes): string => PurchaseOrderItem::query()
                ->withoutGlobalScopes()->whereKey($attributes['purchase_order_item_id'])->valueOrFail('asset_id'),
            'tenant_id' => fn (array $attributes): string => PurchaseOrderItem::query()
                ->withoutGlobalScopes()->whereKey($attributes['purchase_order_item_id'])->valueOrFail('tenant_id'),
            'started_at' => fn (): CarbonImmutable => CarbonImmutable::now('UTC'),
            'started_work_session_id' => fn (array $attributes): string => WorkSession::factory()->create([
                'purchase_order_id' => $attributes['purchase_order_id'],
            ])->id,
        ];
    }

    /**
     * Baris yang sudah selesai: kolom isi-sekali diisi lewat `unlocking()` sesudah dibuat.
     */
    public function finished(?string $workNote = null, bool $unrepairable = false, ?string $urgentNote = null, ?CarbonImmutable $at = null): static
    {
        return $this->afterCreating(function (VendorWorkItem $item) use ($workNote, $unrepairable, $urgentNote, $at): void {
            VendorWorkItem::unlocking(VendorWorkItem::GUARDED_COLUMNS, function () use ($item, $workNote, $unrepairable, $urgentNote, $at): void {
                $item->forceFill([
                    'finished_at' => $at ?? CarbonImmutable::now('UTC'),
                    'finished_work_session_id' => $item->started_work_session_id,
                    'work_note' => $workNote,
                    'is_unrepairable' => $unrepairable,
                    'urgent_note' => $unrepairable ? ($urgentNote ?? 'Perlu penanganan segera') : null,
                ])->save();
            });
        });
    }
}
