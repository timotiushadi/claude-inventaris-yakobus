<?php

namespace Database\Factories;

use App\Enums\VendorWorkPhotoKind;
use App\Models\VendorWorkItem;
use App\Models\VendorWorkPhoto;
use App\Support\VendorWork\VendorWorkRecorder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Data uji foto pekerjaan vendor, TIDAK lewat penulis ({@see VendorWorkRecorder}): tidak menulis berkas dan tidak memeriksa
 * kuota. Dibuat di tenant milik baris kerjanya, oleh sesi pelaku Mulai.
 *
 * @extends Factory<VendorWorkPhoto>
 */
class VendorWorkPhotoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'vendor_work_item_id' => VendorWorkItem::factory(),
            'tenant_id' => fn (array $attributes): string => VendorWorkItem::query()
                ->withoutGlobalScopes()->whereKey($attributes['vendor_work_item_id'])->valueOrFail('tenant_id'),
            'work_session_id' => fn (array $attributes): string => VendorWorkItem::query()
                ->withoutGlobalScopes()->whereKey($attributes['vendor_work_item_id'])->valueOrFail('started_work_session_id'),
            'kind' => VendorWorkPhotoKind::Before,
            'path' => fn (): string => 'vendor-work/uji/'.Str::uuid7().'-before.jpg',
            'byte_size' => 1024,
        ];
    }
}
