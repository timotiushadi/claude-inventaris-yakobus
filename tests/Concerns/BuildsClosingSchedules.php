<?php

namespace Tests\Concerns;

use App\Enums\PurchaseOrderStatus;
use App\Enums\VendorWorkPhotoKind;
use App\Enums\WorkSessionCloseReason;
use App\Exceptions\PurchaseOrderException;
use App\Models\Asset;
use App\Models\AssetMaintenanceSchedule;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\User;
use App\Models\VendorWorkItem;
use App\Models\VendorWorkPhoto;
use App\Models\WorkSession;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Dunia uji "Perbarui jadwal aset PO ini" (checkpoint 6.11e). "Hari ini" 28 November 2026 10.00 WIB; tanggal selesai vendor
 * bawaan 20 November 2026 (berbeda dari hari ini supaya "memakai hari ini" ketahuan); jadwal bawaan bulanan interval 1 berbasis
 * tenggat, tenggat 10 Desember 2026, pemeliharaan terakhir 10 November 2026 (hasil maju: 10 Januari 2027). PO Selesai dengan
 * Draft Konfirmasi terbit; kerja vendor lewat pabrik dengan `finished_at` yang ditentukan test.
 */
trait BuildsClosingSchedules
{
    use BuildsPurchaseOrders;

    protected const VENDOR_FINISHED_UTC = '2026-11-20 03:00:00';

    protected function setUpClosingSchedules(): void
    {
        $this->setUpPurchaseOrders();
        $this->travelTo(CarbonImmutable::parse('2026-11-28 03:00:00', 'UTC'));
        Storage::fake(PurchaseOrderFiles::disk());
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function scheduleFor(Asset $asset, array $overrides = []): AssetMaintenanceSchedule
    {
        return AssetMaintenanceSchedule::factory()->create([
            'asset_id' => $asset->id,
            'interval_value' => 1,
            'anchor_day' => 10,
            'last_maintained_at' => '2026-11-10',
            'next_due_at' => '2026-12-10',
            ...$overrides,
        ]);
    }

    /**
     * PO Selesai dengan Draft Konfirmasi terbit.
     *
     * @param  list<Asset>  $assets
     * @param  array<string, array{at?: string, unrepairable?: bool}>  $work  kunci = id aset
     */
    protected function closingPo(array $assets, array $work = [], bool $issueConfirmation = true): PurchaseOrder
    {
        $order = $this->makeDraft($assets);
        $order = $this->probe()->move($order, PurchaseOrderStatus::Terbit, $this->poUser());
        $order = $this->probe()->move($order, PurchaseOrderStatus::DalamPengerjaan, $this->poUser());
        $session = WorkSession::factory()->closed(WorkSessionCloseReason::Dikirim)->create(['purchase_order_id' => $order->id]);
        $min = (int) config('inventory.vendor_photo.min_per_kind_to_finish');

        foreach (PurchaseOrderItem::query()->where('purchase_order_id', $order->id)->get() as $row) {
            $spec = $work[$row->asset_id] ?? [];
            $item = VendorWorkItem::factory()
                ->finished(unrepairable: $spec['unrepairable'] ?? false, at: CarbonImmutable::parse($spec['at'] ?? self::VENDOR_FINISHED_UTC, 'UTC'))
                ->create(['purchase_order_item_id' => $row->id, 'started_work_session_id' => $session->id]);

            foreach ([VendorWorkPhotoKind::Before, VendorWorkPhotoKind::After] as $kind) {
                for ($i = 0; $i < $min; $i++) {
                    VendorWorkPhoto::factory()->create(['vendor_work_item_id' => $item->id, 'kind' => $kind]);
                }
            }
        }

        $order = $this->probe()->move($order, PurchaseOrderStatus::Selesai, $this->poUser());

        return $issueConfirmation
            ? app(PurchaseOrderLifecycle::class)->issueConfirmation($order, $order->revision, $this->poUser(), 'Petugas M&E Uji')
            : $order;
    }

    protected function confirmationFile(): UploadedFile
    {
        return UploadedFile::fake()->create('konfirmasi.pdf', 10, 'application/pdf');
    }

    /**
     * @param  array<array-key, mixed>|null  $expected
     */
    protected function closeWithSchedules(PurchaseOrder $order, ?array $expected, ?User $by = null): PurchaseOrder
    {
        $fresh = PurchaseOrder::query()->findOrFail($order->id);

        return app(PurchaseOrderLifecycle::class)->closeWithUpload($fresh, $this->confirmationFile(), $fresh->revision, $by ?? $this->poUser(), $expected);
    }

    protected function closingRejection(callable $call): PurchaseOrderException
    {
        try {
            $call();
        } catch (PurchaseOrderException $e) {
            return $e;
        }

        $this->fail('PurchaseOrderException diharapkan, tetapi tidak dilempar.');
    }

    /**
     * Baris mentah jadwal aset dari database (termasuk `updated_at` dan `updated_by`).
     *
     * @return array<string, mixed>
     */
    protected function scheduleRow(Asset $asset): array
    {
        return (array) DB::table('asset_maintenance_schedules')->where('asset_id', $asset->id)->first();
    }

    /**
     * @return array{0: string|null, 1: string|null, 2: bool} [last_maintained_at, next_due_at, is_active] dari baris segar
     */
    protected function dates(Asset $asset): array
    {
        $schedule = AssetMaintenanceSchedule::query()->where('asset_id', $asset->id)->firstOrFail();

        return [$schedule->last_maintained_at?->toDateString(), $schedule->next_due_at?->toDateString(), $schedule->is_active];
    }

    protected function orderStatus(PurchaseOrder $order): string
    {
        return (string) DB::table('purchase_orders')->where('id', $order->id)->value('status');
    }

    /**
     * @return list<string>
     */
    protected function storedPoFiles(): array
    {
        return Storage::disk(PurchaseOrderFiles::disk())->allFiles('purchase-orders');
    }
}
