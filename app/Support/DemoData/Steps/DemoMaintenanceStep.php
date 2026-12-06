<?php

namespace App\Support\DemoData\Steps;

use App\Exceptions\DemoDataException;
use App\Exceptions\MaintenanceRecordException;
use App\Exceptions\MaintenanceScheduleException;
use App\Models\AssetMaintenance;
use App\Models\AssetMaintenanceSchedule;
use App\Support\DemoData\DemoCatalog;
use App\Support\DemoData\DemoLookup;
use App\Support\DemoData\DemoResult;
use App\Support\DemoData\DemoRun;
use App\Support\DemoData\DemoTenantRun;
use App\Support\Maintenance\MaintenanceRecorder;
use App\Support\Maintenance\MaintenanceScheduleEditor;
use LogicException;

/**
 * Jadwal Pemeliharaan dan catatan pemeliharaan internal data contoh (jalur D, checkpoint D.3d, G-360), lewat
 * penulis resmi {@see MaintenanceScheduleEditor::save()} dan {@see MaintenanceRecorder::record()} (masing-masing
 * membuka transaksinya sendiri; tahap ini tidak menulis tabel apa pun langsung).
 *
 * Tanggal tenggat dihitung dari "hari ini WIB" yang dibekukan sekali per jalan ({@see DemoRun}). "Jatuh tempo
 * bulan ini" = hari jalan + {@see DemoCatalog::THIS_MONTH_DAYS_AHEAD}, paling lambat hari terakhir bulan WIB berjalan
 * ({@see DemoRun::dateWithinMonth()}), supaya di akhir bulan tidak tergeser ke bulan depan. Keadaan jatuh tempo (terlambat, bulan ini, nanti) TIDAK dihitung
 * atau disimpan di sini: ia dihitung saat dibaca oleh `MaintenanceDueTiming` dan scope `AssetMaintenanceScheduleBuilder`.
 * Catatan yang memajukan jadwal memakai `expected_next_due_at` yang dibaca dari jadwal sekarang, sama dengan dialog.
 * Tanpa foto (Q8).
 *
 * Idempotensi: jadwal = satu per aset (UNIQUE), dilewati bila ada; catatan dikenali dari `condition_note`
 * berpenanda {@see DemoCatalog::MARKER} pada aset itu. Jadwal dibuat SEBELUM catatan (catatan yang memajukan
 * jadwal menuntut jadwal aktif).
 *
 * @phpstan-import-type ScheduleSpec from DemoCatalog
 * @phpstan-import-type RecordSpec from DemoCatalog
 */
final class DemoMaintenanceStep implements DemoStep
{
    public function __construct(
        private readonly MaintenanceScheduleEditor $schedules,
        private readonly MaintenanceRecorder $records,
        private readonly DemoLookup $lookup,
    ) {}

    public function name(): string
    {
        return 'pemeliharaan';
    }

    public function run(DemoTenantRun $tenant, DemoRun $demo, DemoResult $result): void
    {
        foreach ($tenant->spec['schedules'] as $spec) {
            $this->schedule($tenant, $demo, $spec, $result);
        }

        foreach ($tenant->spec['records'] as $spec) {
            $this->record($tenant, $demo, $spec, $result);
        }
    }

    /**
     * @param  ScheduleSpec  $spec
     */
    private function schedule(DemoTenantRun $tenant, DemoRun $demo, array $spec, DemoResult $result): void
    {
        $code = $tenant->code();
        $asset = $tenant->asset($spec['asset'])->refresh();

        if (AssetMaintenanceSchedule::query()->where('asset_id', $asset->id)->exists()) {
            $result->existing($code, 'jadwal');

            return;
        }

        $data = [
            'interval_type' => $spec['type'],
            'interval_value' => $spec['value'],
            'interval_basis' => $spec['basis'],
            'next_due_at' => $this->dueDate($spec, $demo),
            'is_active' => true,
        ];

        if ($spec['last_offset'] !== null) {
            $data['last_maintained_at'] = $demo->date($spec['last_offset']);
        }

        try {
            $this->schedules->save($asset, $data, $tenant->actor);
        } catch (MaintenanceScheduleException $e) {
            throw DemoDataException::stepFailed($code, 'pemeliharaan', "jadwal {$spec['asset']}", $e->getMessage());
        }

        $result->created($code, 'jadwal');
    }

    /**
     * Tenggat jadwal dari katalog: "bulan ini" ({@see DemoCatalog::THIS_MONTH_DAYS_AHEAD} hari ke depan, paling lambat
     * hari terakhir bulan) ATAU selisih hari tetap. Spesifikasi tanpa keduanya adalah kesalahan katalog, bukan
     * "bulan ini" diam-diam.
     *
     * @param  ScheduleSpec  $spec
     */
    private function dueDate(array $spec, DemoRun $demo): string
    {
        if ($spec['due_this_month']) {
            return $demo->dateWithinMonth(DemoCatalog::THIS_MONTH_DAYS_AHEAD);
        }

        if ($spec['due_offset'] === null) {
            throw new LogicException("Jadwal {$spec['asset']} di katalog tidak punya tenggat: isi due_offset atau due_this_month.");
        }

        return $demo->date($spec['due_offset']);
    }

    /**
     * @param  RecordSpec  $spec
     */
    private function record(DemoTenantRun $tenant, DemoRun $demo, array $spec, DemoResult $result): void
    {
        $code = $tenant->code();
        $asset = $tenant->asset($spec['asset'])->refresh();

        if (AssetMaintenance::query()->where('asset_id', $asset->id)->where('condition_note', $spec['note'])->exists()) {
            $result->existing($code, 'catatan_pemeliharaan');

            return;
        }

        $workType = $this->lookup->workType($spec['work_type'])
            ?? throw DemoDataException::stepFailed($code, 'pemeliharaan', "catatan {$spec['asset']}", "Jenis Pekerjaan {$spec['work_type']} tidak ada");

        $data = [
            'master_work_type_id' => $workType->id,
            'maintenance_date' => $demo->date($spec['offset']),
            'cost' => $spec['cost'],
            'condition_note' => $spec['note'],
            'update_schedule' => $spec['advance'],
        ];

        if ($spec['advance']) {
            $current = AssetMaintenanceSchedule::query()->where('asset_id', $asset->id)->first();
            $data['expected_next_due_at'] = $current?->next_due_at?->toDateString();
        }

        try {
            $this->records->record($asset, $data, null, null, $tenant->actor);
        } catch (MaintenanceRecordException $e) {
            throw DemoDataException::stepFailed($code, 'pemeliharaan', "catatan {$spec['asset']}", $e->getMessage());
        }

        $result->created($code, 'catatan_pemeliharaan');
    }
}
