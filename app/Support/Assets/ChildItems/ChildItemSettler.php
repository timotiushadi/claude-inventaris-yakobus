<?php

namespace App\Support\Assets\ChildItems;

use App\Enums\ChildItemType;
use App\Enums\IntervalBasis;
use App\Enums\IntervalType;
use App\Exceptions\ChildItemException;
use App\Models\Asset;
use App\Models\AssetChildItem;
use App\Models\AssetChildItemHistory;
use App\Models\MasterStatus;
use App\Models\User;
use App\Support\Assets\FiscalCalendar;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya penulis penuntasan Item Anak Tipe A (BR-34, BR-35, BR-65),
 * checkpoint 4.5a. Penuntasan langsung, tidak lewat PO.
 *
 * Model data: baris item menyimpan periode TERAKHIR yang dituntaskan, tiga
 * tanggal seperti PRD-06: `due_date` (tenggat periode itu), `paid_date`
 * (tanggal bayarnya), `next_due_date` (tenggat berikutnya, dihitung otomatis).
 * Sebelum penuntasan pertama baris hanya punya `due_date` (tenggat pertama).
 * Tenggat aktif -- periode yang akan dituntaskan -- selalu
 * {@see DueStatus::activeDueDate()}: `due_date` bila belum pernah dibayar,
 * selain itu `next_due_date`. Penuntasan berikutnya memajukan `due_date` ke
 * tenggat aktif itu, mencatat `paid_date` baru, dan menghitung `next_due_date`
 * baru; tidak dimajukan lebih awal, jadi layar selalu menampilkan satu periode
 * yang utuh. Interval "sekali saja": `next_due_date` null, tenggat aktif null,
 * dan penuntasan kedua ditolak.
 *
 * Dalam satu transaksi: baris aset lalu baris item dikunci (urutan sama dengan
 * {@see ChildItemEditor}), status aset dibaca dari baris terkunci (milik proses
 * menolak), lalu tenggat aktif dibaca dari baris terkunci -- bukan dari instans
 * pemanggil. Pemanggil menyertakan periode yang dilihatnya
 * (`period_due_date`); bila beda dari tenggat aktif terkini, penuntasan ditolak,
 * jadi dua permintaan serentak untuk periode yang sama tidak menggandakan
 * riwayat (yang kedua melihat tenggat sudah maju). Uji konkurensi MySQL nyata
 * ditunda ke 4.7.
 *
 * Biaya hanya masuk riwayat dan tidak pernah menyentuh nilai buku aset
 * (BR-34): kelas ini tidak menulis `assets` sama sekali. Tanggal bayar tidak
 * boleh melewati hari ini WIB; `fiscal_year` riwayat adalah tahun saat dicatat
 * menurut WIB.
 */
class ChildItemSettler
{
    public function __construct(
        protected DueDateCalculator $calculator,
        protected DueStatus $dueStatus,
    ) {}

    /**
     * Peringatan lunak (D-2): tanggal bayar lebih awal daripada tanggal bayar
     * periode sebelumnya. Tidak menggagalkan penuntasan; pemanggil menahan
     * penulisan sampai pengguna mengonfirmasi (pola `confirm_name` Jenis Barang).
     * Dibaca dari instans pemanggil karena hanya saran; penulisan memakai baris terkunci.
     *
     * @return array{code: string, name: string, previous_paid_date: string, paid_date: string}|null
     */
    public function warningFor(AssetChildItem $item, string $paidDate): ?array
    {
        $previous = $item->paid_date?->toDateString();

        if ($previous === null || $paidDate >= $previous) {
            return null;
        }

        return [
            'code' => 'paid_before_previous',
            'name' => $item->name,
            'previous_paid_date' => $previous,
            'paid_date' => $paidDate,
        ];
    }

    /**
     * @param  array<string, mixed>  $data  `validated()` SettleChildItemRequest: period_due_date, paid_date (Y-m-d), cost, note
     *
     * @throws ChildItemException
     */
    public function settle(AssetChildItem $item, array $data, User $by): AssetChildItemHistory
    {
        return DB::transaction(function () use ($item, $data, $by): AssetChildItemHistory {
            /** @var Asset $asset */
            $asset = Asset::query()->lockForUpdate()->findOrFail($item->asset_id);
            $status = MasterStatus::withTrashed()->findOrFail($asset->master_status_id);

            if ($status->isOwnedByProcess()) {
                throw ChildItemException::assetLocked($status->name);
            }

            /** @var AssetChildItem $locked */
            $locked = AssetChildItem::query()->lockForUpdate()->findOrFail($item->getKey());

            if ($locked->type !== ChildItemType::A) {
                throw ChildItemException::typeUnsupported($locked->type->value);
            }

            if (! $locked->is_active) {
                throw ChildItemException::inactive();
            }

            // Data rusak (mis. diubah di luar aplikasi): ditolak jelas, bukan galat 500.
            if ($locked->interval_type === null) {
                throw ChildItemException::invalidInterval();
            }

            if ($locked->interval_type !== IntervalType::Once) {
                if ($locked->interval_value === null) {
                    throw ChildItemException::invalidInterval();
                }

                if ($locked->interval_basis === null) {
                    throw ChildItemException::basisRequired();
                }
            }

            $paid = FiscalCalendar::parseDate((string) $data['paid_date']);

            if ($paid->greaterThan(FiscalCalendar::today())) {
                throw ChildItemException::paidInFuture();
            }

            $active = $this->dueStatus->activeDueDate($locked->due_date, $locked->paid_date, $locked->next_due_date);

            if ($active === null) {
                throw ChildItemException::alreadySettled();
            }

            if ($active->toDateString() !== (string) $data['period_due_date']) {
                throw ChildItemException::stalePeriod((string) $data['period_due_date'], $active->toDateString());
            }

            $period = FiscalCalendar::parseDate($active->toDateString());
            $next = $this->calculator->next(
                $locked->interval_type,
                $locked->interval_type === IntervalType::Once ? DueDateCalculator::MIN_INTERVAL : (int) $locked->interval_value,
                $locked->interval_basis ?? IntervalBasis::DueDate,
                $period,
                $paid,
                $locked->anchor_day,
                $locked->anchor_month,
            );

            if ($next !== null && ! ChildItemRules::withinRange($next)) {
                throw ChildItemException::dateOutOfRange('paid_date');
            }

            AssetChildItem::unlocking(['due_date', 'paid_date', 'next_due_date'], function () use ($locked, $period, $paid, $next, $by): void {
                $locked->due_date = $period;
                $locked->paid_date = $paid;
                $locked->next_due_date = $next;
                $locked->updated_by = $by->id;
                $locked->save();
            });

            $cost = $data['cost'] ?? null;

            $history = new AssetChildItemHistory([
                'asset_child_item_id' => $locked->id,
                'asset_id' => $locked->asset_id,
                'type' => ChildItemType::A,
                'period_due_date' => $period->toDateString(),
                'paid_date' => $paid->toDateString(),
                'next_due_date' => $next?->toDateString(),
                'cost' => $cost === null || $cost === '' ? null : (string) $cost,
                'note' => isset($data['note']) ? (string) $data['note'] : null,
                'fiscal_year' => FiscalCalendar::now()->year,
                'created_by' => $by->id,
            ]);
            // Tenant riwayat selalu tenant itemnya (ADR-0001), bukan tebakan konteks.
            $history->tenant_id = $locked->tenant_id;
            $history->save();

            return $history;
        });
    }
}
