<?php

namespace App\Support\Assets;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Bangun templat Impor Excel (SCR-C06, checkpoint 4.3b): satu sheet per
 * Sub-kategori aktif (G-18), kolom inti sama di setiap sheet ditambah Custom
 * Field khusus Sub-kategori itu. Dropdown dipasang untuk seluruh kolom
 * berbentuk pilihan supaya Admin tidak mengetik bebas nilai yang harus cocok
 * data induk (BR-125).
 *
 * Sumber data sama persis dengan wizard Catat Aset ({@see AssetWizardOptions}),
 * jadi daftar Ruangan/Divisi/Mitra/Donatur/Jenis Barang di templat selalu
 * sinkron dengan pilihan di Input Tunggal/Massal.
 */
class AssetImportTemplateBuilder
{
    public const MAX_ROWS = AssetImportRules::MAX_ROWS;

    /** Kolom bantu (list dropdown Jenis Barang), disembunyikan, jauh dari kolom Custom Field. */
    private const ITEM_LIST_COLUMN = 'DA';

    private const LOOKUP_SHEET = '_Lookup';

    /**
     * Nama header kolom inti, urut (harus sama persis dengan kunci
     * {@see AssetImportRules::CORE_FIELDS} untuk pencocokan otomatis saat
     * berkas diunggah kembali).
     *
     * @return list<string>
     */
    public function coreHeaders(): array
    {
        return [
            'Jenis Barang *',
            'Merek',
            'Tipe',
            'No. Seri',
            'Ruangan *',
            'Divisi Pengelola *',
            'Bentuk Barang *',
            'Sumber Perolehan *',
            'Nomor Nota (wajib bila Pembelian)',
            'Tanggal Pembelian (opsional)',
            'Mitra (wajib bila Pembelian)',
            'Donatur (isi bila Donasi)',
            'Tgl. Perolehan - Tanggal',
            'Tgl. Perolehan - Bulan',
            'Tgl. Perolehan - Tahun *',
            'Harga Barang *',
            'Biaya Lain-lain',
        ];
    }

    /**
     * @param  array<string, mixed>  $options  keluaran {@see AssetWizardOptions::toArray()}
     */
    public function build(array $options): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->removeSheetByIndex(0);

        $this->instructionSheet($spreadsheet, $options);
        $this->lookupSheet($spreadsheet, $options);

        $used = [];

        foreach ($options['categories'] as $parent) {
            foreach ($parent['subcategories'] as $sub) {
                $this->categorySheet($spreadsheet, $sub, $used);
            }
        }

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    /**
     * @param  array<string, mixed>  $options
     */
    protected function instructionSheet(Spreadsheet $spreadsheet, array $options): void
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('Petunjuk');

        $lines = [
            ['Templat Impor Aset -- Sistem Inventaris Aset Gereja St. Yakobus'],
            [''],
            ['1. Satu sheet untuk satu Sub-kategori. Isi baris data di sheet Sub-kategori yang sesuai dengan barangnya.'],
            ['2. Kolom bertanda * wajib diisi.'],
            ['3. Kolom Jenis Barang, Ruangan, Divisi Pengelola, Bentuk Barang, Sumber Perolehan, Mitra, dan Donatur berbentuk dropdown -- pilih dari daftar, jangan mengetik bebas.'],
            ['4. Tanggal Perolehan boleh diisi Tahun saja; Tanggal dan Bulan boleh dikosongkan bila tidak diketahui.'],
            ['5. Nomor Nota, Tanggal Pembelian, dan Mitra wajib diisi bila Sumber Perolehan = Pembelian.'],
            ['6. Foto tidak diisi lewat impor -- aset tanpa foto ditandai "Hasil Impor - Foto Belum Lengkap" dan dapat dilengkapi lewat layar edit aset.'],
            ['7. Maksimal '.self::MAX_ROWS.' baris data per sekali impor (gabungan seluruh sheet).'],
            ['8. Baris yang gagal validasi tidak akan tersimpan -- perbaiki lalu impor ulang.'],
            ['9. Baris ke-2 (abu-abu miring) di tiap sheet Sub-kategori adalah CONTOH pengisian, bukan data sungguhan -- hapus baris itu sebelum menambahkan data, atau timpa langsung dengan data pertama Anda.'],
            [''],
            ['Daftar Sub-kategori pada templat ini:'],
        ];

        foreach ($options['categories'] as $parent) {
            foreach ($parent['subcategories'] as $sub) {
                $lines[] = ["{$parent['code']} · {$parent['name']} › {$sub['name']}"];
            }
        }

        $sheet->fromArray($lines, null, 'A1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet->getColumnDimension('A')->setWidth(110);
        $sheet->getStyle('A1:A'.count($lines))->getAlignment()->setWrapText(false);
    }

    /**
     * Sheet tersembunyi berisi daftar Ruangan/Divisi/Mitra/Donatur, sumber
     * dropdown yang sama di semua sheet Sub-kategori.
     *
     * @param  array<string, mixed>  $options
     */
    protected function lookupSheet(Spreadsheet $spreadsheet, array $options): void
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle(self::LOOKUP_SHEET);

        $columns = [
            'A' => array_map(fn (array $room): string => $room['label'], $options['rooms']),
            'B' => array_map(fn (array $division): string => $division['label'], $options['divisions']),
            'C' => array_map(fn (array $partner): string => $partner['label'], $options['suppliers']),
            'D' => array_map(fn (array $donor): string => $donor['label'], $options['donors']),
        ];

        foreach ($columns as $column => $values) {
            $sheet->setCellValue("{$column}1", $column);

            foreach ($values as $index => $value) {
                $sheet->setCellValue("{$column}".($index + 2), $value);
            }
        }

        $sheet->setSheetState(Worksheet::SHEETSTATE_HIDDEN);
    }

    /**
     * @param  array<string, mixed>  $sub  satu entri `subcategories` dari AssetWizardOptions
     * @param  array<string, true>  $used  nama sheet yang sudah dipakai (dedup)
     */
    protected function categorySheet(Spreadsheet $spreadsheet, array $sub, array &$used): void
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle($this->sheetTitle($sub['name'], $used));

        // Kolom id Sub-kategori disembunyikan (DZ1) -- dipakai saat impor
        // untuk mencocokkan sheet ke Sub-kategori walau nama tab diubah Admin.
        $sheet->setCellValue('DZ1', $sub['id']);
        $sheet->getColumnDimension('DZ')->setVisible(false);

        $headers = $this->coreHeaders();

        foreach ($sub['custom_fields'] as $field) {
            $headers[] = $field['name'].($field['is_required'] ? ' *' : '');
        }

        $sheet->fromArray([$headers], null, 'A1');
        $lastColumn = $sheet->getHighestDataColumn(1);
        $sheet->getStyle("A1:{$lastColumn}1")->getFont()->setBold(true);
        $sheet->getStyle("A1:{$lastColumn}1")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E2E8F0');
        $sheet->getStyle("A1:{$lastColumn}1")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->freezePane('A2');

        $lastColumnIndex = Coordinate::columnIndexFromString($lastColumn);

        for ($col = 1; $col <= $lastColumnIndex; $col++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($col))->setWidth(20);
        }

        $lastRow = self::MAX_ROWS + 1;

        // Kolom bantu Jenis Barang (per Sub-kategori, disembunyikan).
        $items = array_map(fn (array $item): string => $item['name'], $sub['items']);

        foreach ($items as $index => $name) {
            $sheet->setCellValue(self::ITEM_LIST_COLUMN.($index + 2), $name);
        }

        $sheet->getColumnDimension(self::ITEM_LIST_COLUMN)->setVisible(false);

        $this->dropdown($sheet, 'A2:A'.$lastRow, count($items) > 0 ? '$'.self::ITEM_LIST_COLUMN.'$2:$'.self::ITEM_LIST_COLUMN.'$'.(count($items) + 1) : null);
        $this->dropdown($sheet, 'E2:E'.$lastRow, '_Lookup!$A$2:$A$'.$this->lookupCount($sheet, 'A'));
        $this->dropdown($sheet, 'F2:F'.$lastRow, '_Lookup!$B$2:$B$'.$this->lookupCount($sheet, 'B'));
        $this->dropdownList($sheet, 'G2:G'.$lastRow, ['Benda Sendiri', 'Wadah/Set']);
        $this->dropdownList($sheet, 'H2:H'.$lastRow, ['Pembelian', 'Donasi']);
        $this->dropdown($sheet, 'K2:K'.$lastRow, '_Lookup!$C$2:$C$'.$this->lookupCount($sheet, 'C'));
        $this->dropdown($sheet, 'L2:L'.$lastRow, '_Lookup!$D$2:$D$'.$this->lookupCount($sheet, 'D'));

        $sheet->getStyle('J2:J'.$lastRow)->getNumberFormat()->setFormatCode('dd/mm/yyyy');

        $column = 18; // kolom setelah Q (17) adalah Custom Field pertama

        foreach ($sub['custom_fields'] as $field) {
            $letter = Coordinate::stringFromColumnIndex($column);

            if ($field['data_type'] === 'boolean') {
                $this->dropdownList($sheet, "{$letter}2:{$letter}{$lastRow}", ['Ya', 'Tidak']);
            } elseif ($field['data_type'] === 'choice' && $field['options'] !== []) {
                $this->dropdownList($sheet, "{$letter}2:{$letter}{$lastRow}", $field['options']);
            } elseif ($field['data_type'] === 'date') {
                $sheet->getStyle("{$letter}2:{$letter}{$lastRow}")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
            }

            $column++;
        }

        $this->exampleRow($sheet, $sub, $lastColumn);
    }

    /**
     * Baris contoh (baris 2) -- nilainya di-hardcode (bukan diambil dari
     * baris master yang sudah ada), supaya selalu muncul di setiap sheet
     * walau Sub-kategorinya belum punya Jenis Barang/Ruangan/Divisi
     * sungguhan terdaftar; Admin tidak perlu isi 1 data asli dulu baru
     * templatnya kelihatan contohnya. Nama Jenis Barang mengikuti nama
     * Sub-kategori sheet itu supaya tetap terasa relevan. Dropdown kolom
     * tetap dari data master asli (tidak berubah) -- yang hardcode cuma
     * ISI baris contoh ini.
     *
     * Abu-abu + miring + catatan lewat komentar sel di kolom pertama
     * menandai baris ini contoh; tetap tervalidasi seperti baris biasa bila
     * lupa dihapus (BR-125 -- tidak ada pengecualian teknis untuk baris
     * ini), jadi kalau memang tidak dihapus/ditimpa, baris ini akan gagal
     * validasi (nilainya tidak cocok Ruangan/Divisi/Jenis Barang sungguhan)
     * dan tidak tersimpan.
     *
     * @param  array<string, mixed>  $sub  satu entri `subcategories` dari AssetWizardOptions
     */
    protected function exampleRow(Worksheet $sheet, array $sub, string $lastColumn): void
    {
        $values = [
            $sub['name'],
            'Chitose',
            'Standar',
            'SN-0001',
            '01 · Ruang Serbaguna',
            'Sekretariat Paroki',
            'Benda Sendiri',
            'Pembelian',
            'INV-001',
            null,
            'Toko Berkat Jaya',
            null,
            null,
            null,
            (int) date('Y'),
            1000000,
            0,
        ];

        foreach ($sub['custom_fields'] as $field) {
            $values[] = match ($field['data_type']) {
                'boolean' => 'Ya',
                'choice' => $field['options'][0] ?? null,
                'number' => 0,
                'date' => '01/01/'.date('Y'),
                default => null,
            };
        }

        $sheet->fromArray([$values], null, 'A2');

        $sheet->getComment('A2')->getText()->createTextRun(
            'Baris contoh (nilainya bukan data asli) -- hapus atau timpa baris ini sebelum menambahkan data sungguhan.'
        );

        $sheet->getStyle("A2:{$lastColumn}2")->getFont()->setItalic(true)->getColor()->setRGB('6B7280');
        $sheet->getStyle("A2:{$lastColumn}2")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F3F4F6');
    }

    protected function lookupCount(Worksheet $sheet, string $column): int
    {
        $lookup = $sheet->getParent()?->getSheetByName(self::LOOKUP_SHEET);

        if ($lookup === null) {
            return 2;
        }

        return max(2, $lookup->getHighestDataRow($column));
    }

    protected function dropdown(Worksheet $sheet, string $range, ?string $formula): void
    {
        if ($formula === null) {
            return;
        }

        $validation = new DataValidation;
        $this->applyValidation($validation, $formula);
        $sheet->setDataValidation($range, $validation);
    }

    /**
     * @param  list<string>  $values
     */
    protected function dropdownList(Worksheet $sheet, string $range, array $values): void
    {
        $validation = new DataValidation;
        $this->applyValidation($validation, '"'.implode(',', $values).'"');
        $sheet->setDataValidation($range, $validation);
    }

    protected function applyValidation(DataValidation $validation, string $formula): void
    {
        $validation->setType(DataValidation::TYPE_LIST);
        $validation->setErrorStyle(DataValidation::STYLE_STOP);
        $validation->setAllowBlank(true);
        $validation->setShowDropDown(true);
        $validation->setShowErrorMessage(true);
        $validation->setErrorTitle('Nilai tidak sesuai daftar');
        $validation->setError('Pilih salah satu nilai dari daftar dropdown.');
        $validation->setFormula1($formula);
    }

    /**
     * Nama sheet Excel maksimal 31 karakter dan tidak boleh dobel; bila
     * bentrok sesudah dipotong, tambahkan angka urut.
     *
     * @param  array<string, true>  $used
     */
    protected function sheetTitle(string $name, array &$used): string
    {
        $clean = preg_replace('/[\\[\\]:\\*\\?\\/\\\\]/', ' ', $name) ?? $name;
        $base = trim(mb_substr($clean, 0, 31));
        $base = $base === '' ? 'Kategori' : $base;
        $title = $base;
        $suffix = 2;

        while (isset($used[$title])) {
            $marker = " ({$suffix})";
            $title = mb_substr($base, 0, 31 - mb_strlen($marker)).$marker;
            $suffix++;
        }

        $used[$title] = true;

        return $title;
    }
}
