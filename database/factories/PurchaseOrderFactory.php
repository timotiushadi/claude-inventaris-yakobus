<?php

namespace Database\Factories;

use App\Enums\PurchaseOrderStatus;
use App\Enums\PurchaseOrderType;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\Tenant;
use App\Models\User;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Data uji Draft PO, TIDAK lewat penulis (`PurchaseOrderWriter`): tidak menerbitkan nomor lewat penghitung,
 * tidak membuat baris, dan tidak menulis event. Bawaan: Draft Rutin di tenant baru dengan Mitra Vendor. Nomor
 * dan urutan dibuat unik per panggilan (`SY/PO/R/0001/2026` hanya bentuk; tenant tidak ikut diperiksa).
 *
 * Status selain Draft HANYA lewat {@see self::statusOnlyForMapTests()} dan DILARANG dipakai test larangan
 * ("aset dalam PO aktif"): state itu tidak mengklaim aset, jadi test larangan akan lulus palsu. PO aktif yang
 * sungguhan dibangun lewat inti {@see PurchaseOrderLifecycle} (subkelas test).
 *
 * @extends Factory<PurchaseOrder>
 */
class PurchaseOrderFactory extends Factory
{
    private static int $sequence = 0;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $sequence = ++self::$sequence;

        return [
            'tenant_id' => Tenant::factory(),
            'po_number' => fn (array $attributes): string => sprintf('PO/%s/%04d/%d', $attributes['po_type'] === PurchaseOrderType::Insidental ? 'I' : 'R', $sequence, 2026),
            'po_type' => PurchaseOrderType::Rutin,
            'number_year' => 2026,
            'number_sequence' => $sequence,
            'subject' => 'Perihal uji PO',
            'planned_start_date' => null,
            'planned_end_date' => null,
            'mitra_id' => fn (): string => Partner::factory()->create(['role' => Partner::ROLE_VENDOR, 'is_active' => true])->id,
            'status' => PurchaseOrderStatus::Draft,
            'problem_description' => null,
            'note' => null,
            'offer_path' => null,
            'revision' => 1,
            'created_by' => User::factory(),
            'updated_by' => null,
        ];
    }

    public function insidental(): static
    {
        return $this->state(fn (): array => [
            'po_type' => PurchaseOrderType::Insidental,
            'problem_description' => 'Kerusakan tak terjadwal pada perangkat.',
            'offer_path' => 'purchase-orders/uji/penawaran.pdf',
        ]);
    }

    /**
     * Fixture Draft Konfirmasi yang sudah diterbitkan (6.11a): mengisi kolom penerbitan lewat `unlocking`, TANPA melewati
     * pintu {@see PurchaseOrderLifecycle::issueConfirmation()} (tidak memeriksa status). HANYA untuk data uji.
     */
    public function confirmationIssued(?User $by = null, string $meName = 'Petugas M&E Uji'): static
    {
        return $this->afterCreating(function (PurchaseOrder $order) use ($by, $meName): void {
            PurchaseOrder::unlocking(PurchaseOrder::CONFIRMATION_COLUMNS, function () use ($order, $by, $meName): void {
                $order->forceFill([
                    'confirmation_issued_at' => now(),
                    'confirmation_issued_by' => ($by ?? User::factory()->create())->id,
                    'confirmation_me_name' => $meName,
                ])->save();
            });
        });
    }

    /**
     * Hanya mengubah kolom `status` (lewat `unlocking`) untuk menguji peta transisi dan enum. TIDAK mengklaim
     * aset: JANGAN dipakai untuk test larangan "aset dalam PO aktif".
     */
    public function statusOnlyForMapTests(PurchaseOrderStatus $status): static
    {
        return $this->afterCreating(function (PurchaseOrder $order) use ($status): void {
            PurchaseOrder::unlocking(['status', 'revision', 'updated_by'], function () use ($order, $status): void {
                $order->forceFill(['status' => $status])->save();
            });
        });
    }
}
