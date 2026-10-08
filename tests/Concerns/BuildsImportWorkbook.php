<?php

namespace Tests\Concerns;

use App\Models\Location;
use App\Models\MasterItem;
use App\Support\Assets\AssetImportTemplateBuilder;
use App\Support\Assets\AssetWizardOptions;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;

/**
 * Berkas .xlsx impor aset dari templat asli (kelas produksi) untuk test yang
 * butuh sesi impor sungguhan (checkpoint 4.7b). Bentuk baris mengikuti kolom
 * templat 4.3b (A..Q), sama dengan `Fase4IntegrationTest`. Butuh
 * {@see BuildsConcurrencyWorld} (tenant SY aktif, Divisi, Mitra).
 */
trait BuildsImportWorkbook
{
    /** @var list<string> berkas sementara, dihapus di tearDown */
    private array $importTempFiles = [];

    protected function tearDownBuildsImportWorkbook(): void
    {
        foreach ($this->importTempFiles as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }

        $this->importTempFiles = [];
    }

    /**
     * @return list<mixed>
     */
    protected function importRow(MasterItem $item, Location $room, string $serial): array
    {
        return [
            $item->name, 'Chitose', 'CH-200', $serial,
            "{$room->room_number} · {$room->name}", $this->division()->name,
            'Benda Sendiri', 'Pembelian', 'NOTA-001', null, $this->supplier()->name, null,
            12, 3, 2024, 1500000, 25000.5,
        ];
    }

    /**
     * Simpan templat yang diisi `$rows` dan kembalikan jalur mutlaknya.
     *
     * @param  list<list<mixed>>  $rows
     */
    protected function writeImportWorkbook(MasterItem $item, array $rows): string
    {
        $spreadsheet = (new AssetImportTemplateBuilder)->build(app(AssetWizardOptions::class)->toArray());
        $sheet = $this->importSheetOf($spreadsheet, $item->master_category_id);

        // Tiap sheet membawa satu baris contoh yang tetap divalidasi; sheet yang
        // tidak dipakai dikosongkan.
        foreach ($spreadsheet->getAllSheets() as $other) {
            if ($other !== $sheet && trim((string) $other->getCell('DZ1')->getValue()) !== '') {
                foreach (range(1, 40) as $column) {
                    $other->setCellValue(Coordinate::stringFromColumnIndex($column).'2', null);
                }
            }
        }

        foreach ($rows as $index => $row) {
            foreach ($row as $col => $value) {
                $sheet->setCellValue(Coordinate::stringFromColumnIndex($col + 1).($index + 2), $value);
            }
        }

        $base = tempnam(sys_get_temp_dir(), 'conc-impor-');
        $path = $base.'.xlsx';
        $this->importTempFiles[] = $base;
        $this->importTempFiles[] = $path;
        (new Xlsx($spreadsheet))->save($path);

        return $path;
    }

    private function importSheetOf(Spreadsheet $spreadsheet, string $subcategoryId): Worksheet
    {
        foreach ($spreadsheet->getAllSheets() as $sheet) {
            if (trim((string) $sheet->getCell('DZ1')->getValue()) === $subcategoryId) {
                return $sheet;
            }
        }

        throw new RuntimeException('Sheet Sub-kategori tidak ditemukan di templat.');
    }
}
