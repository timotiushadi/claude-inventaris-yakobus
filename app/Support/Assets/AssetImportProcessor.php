<?php

namespace App\Support\Assets;

use App\Enums\AcquisitionSource;
use App\Enums\TaxGroup;
use App\Exceptions\AssetImportException;
use App\Models\Asset;
use App\Models\AssetCustomFieldValue;
use App\Models\ImportBatch;
use App\Models\MasterCategory;
use App\Models\MasterStatus;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Baca, cocokkan kolom, validasi, dan simpan hasil Impor Excel (SCR-C06,
 * checkpoint 4.3b, BR-124--126, G-16, G-18).
 *
 * Validasi meniru {@see AssetDraftRules::finalize()} sedapat mungkin (BR-125:
 * "sama seperti input manual"), dengan dua pelonggaran yang diizinkan PRD:
 * foto boleh kosong (ditandai `imported_without_photo`) dan Tanggal
 * Perolehan boleh Tahun saja. Data induk (Ruangan/Divisi/Mitra/Donatur/Jenis
 * Barang) dicocokkan lewat label yang sama persis dengan dropdown templat
 * ({@see AssetWizardOptions}) supaya tidak perlu query per baris.
 */
class AssetImportProcessor
{
    private const SKIP_SHEETS = ['Petunjuk', '_Lookup'];

    /** @var array<string, mixed>|null */
    private ?array $catalogCache = null;

    public function __construct(protected AssetWizardOptions $options) {}

    /**
     * Baca seluruh sheet data (di luar Petunjuk/_Lookup) dari berkas yang
     * diunggah. Setiap sheet dicocokkan ke Sub-kategori lewat sel `DZ1`
     * (ditulis {@see AssetImportTemplateBuilder}), bukan nama tab, supaya
     * tetap kebaca walau Admin mengganti nama sheet.
     *
     * @return array{sheets: list<array<string, mixed>>, total_rows: int, exceeds_max: bool}
     */
    public function readWorkbook(string $absolutePath): array
    {
        /** @var Spreadsheet $spreadsheet */
        $spreadsheet = IOFactory::load($absolutePath);
        $catalog = $this->catalog();
        $sheets = [];
        $total = 0;

        foreach ($spreadsheet->getAllSheets() as $sheet) {
            if (in_array($sheet->getTitle(), self::SKIP_SHEETS, true)) {
                continue;
            }

            $subcategoryId = trim((string) $sheet->getCell('DZ1')->getValue());

            if ($subcategoryId === '') {
                continue;
            }

            $sub = $catalog['subcategories'][$subcategoryId] ?? null;
            $coreFields = array_values(AssetImportRules::coreFields());
            $customCount = $sub === null ? 0 : count($sub['custom_fields']);
            $headerCount = count($coreFields) + $customCount;

            $headers = [];

            for ($col = 1; $col <= $headerCount; $col++) {
                $headers[] = trim((string) $sheet->getCell(Coordinate::stringFromColumnIndex($col).'1')->getValue());
            }

            $mapping = $this->suggestMapping($headers, $sub);
            $rows = $this->readRows($sheet, $headerCount);
            $total += count($rows);

            $sheets[] = [
                'sheet_name' => $sheet->getTitle(),
                'subcategory_id' => $subcategoryId,
                'subcategory_label' => $sub['label'] ?? null,
                'subcategory_found' => $sub !== null,
                'headers' => $headers,
                'mapping' => $mapping,
                'fields' => $sub === null ? [] : $this->availableFields($sub),
                'rows' => $rows,
                'row_count' => count($rows),
            ];
        }

        return [
            'sheets' => $sheets,
            'total_rows' => $total,
            'exceeds_max' => $total > AssetImportRules::MAX_ROWS,
        ];
    }

    /**
     * Terapkan pemetaan kolom (hasil koreksi Admin bila ada) dan validasi
     * tiap baris. `$mappingOverrides` berbentuk `[sheet_name => [column_index => field_key]]`;
     * kolom yang tidak disebutkan memakai saran otomatis.
     *
     * @param  list<array<string, mixed>>  $sheets  hasil {@see readWorkbook()}
     * @param  array<string, array<int, string|null>>  $mappingOverrides
     * @return array{sheets: list<array<string, mixed>>, summary: array{total: int, passed: int, failed: int}}
     */
    public function validate(array $sheets, array $mappingOverrides = []): array
    {
        $catalog = $this->catalog();
        $passed = 0;
        $failed = 0;
        $result = [];

        foreach ($sheets as $sheet) {
            $mapping = $mappingOverrides[$sheet['sheet_name']] ?? $sheet['mapping'];
            $sub = $catalog['subcategories'][$sheet['subcategory_id']] ?? null;
            $rows = [];

            foreach ($sheet['rows'] as $row) {
                if ($sub === null) {
                    $reasons = ['Sub-kategori pada sheet ini tidak ditemukan atau tidak aktif lagi -- unduh templat baru.'];
                    $rows[] = ['row' => $row['row'], 'status' => 'fail', 'reasons' => $reasons, 'raw' => $row['values'], 'data' => null];
                    $failed++;

                    continue;
                }

                [$status, $reasons, $data] = $this->validateRow($row['values'], $mapping, $sheet['headers'], $sub);
                $rows[] = ['row' => $row['row'], 'status' => $status, 'reasons' => $reasons, 'raw' => $row['values'], 'data' => $data];

                $status === 'pass' ? $passed++ : $failed++;
            }

            $result[] = [...$sheet, 'mapping' => $mapping, 'rows' => $rows];
        }

        return [
            'sheets' => $result,
            'summary' => ['total' => $passed + $failed, 'passed' => $passed, 'failed' => $failed],
        ];
    }

    /**
     * Simpan seluruh baris lolos jadi aset final (tanpa lewat draft, G-18) dan
     * catat riwayat impor. Nomor aset terbit berurutan per Kategori Induk
     * dalam satu transaksi (sama seperti {@see AssetFinalizer}).
     *
     * Sesi impor diklaim secara atomik (checkpoint 4.7b, F-2): baris
     * `import_batches` dengan `session_id` unik per tenant dibuat PERTAMA di
     * dalam transaksi. Konfirmasi kedua untuk sesi yang sama menunggu yang
     * pertama selesai, lalu gagal di indeks unik dan ditolak tanpa membuat
     * aset. Baris penghitung nomor disiapkan sebelum transaksi dan dikunci
     * terurut di awal transaksi (menutup deadlock antar dua impor).
     *
     * @param  list<array<string, mixed>>  $validatedSheets  hasil {@see validate()}['sheets']
     * @return list<Asset>
     *
     * @throws AssetImportException bila sesi yang sama sudah dikonfirmasi
     */
    public function confirm(array $validatedSheets, string $filename, string $userId, string $sessionId): array
    {
        $rowsOk = 0;
        $failureReport = [];
        $subcategoryIds = [];

        foreach ($validatedSheets as $sheet) {
            foreach ($sheet['rows'] as $row) {
                if ($row['status'] !== 'pass') {
                    $failureReport[] = ['row' => $row['row'], 'sheet' => $sheet['sheet_name'], 'reasons' => $row['reasons']];

                    continue;
                }

                $rowsOk++;
                $subcategoryIds[$row['data']['master_category_id']] = true;
            }
        }

        if ($rowsOk === 0) {
            return [];
        }

        /** @var Collection<int, MasterCategory> $subcategories */
        $subcategories = MasterCategory::query()->with('parent')->findOrFail(array_keys($subcategoryIds))->keyBy('id');
        $parents = $subcategories->map(fn (MasterCategory $sub): MasterCategory => $sub->parent)->values()->all();

        $issuer = app(AssetNumberIssuer::class);
        $statusId = MasterStatus::query()->where('code', 'BAIK')->valueOrFail('id');

        // Baris penghitung dibuat di luar transaksi (autocommit) supaya
        // transaksi hanya mengunci baris yang sudah ada.
        $issuer->prepare(...$parents);

        return DB::transaction(function () use ($validatedSheets, $issuer, $statusId, $filename, $userId, $sessionId, $rowsOk, $failureReport, $subcategories, $parents): array {
            try {
                ImportBatch::query()->create([
                    'session_id' => $sessionId,
                    'filename' => $filename,
                    'executed_by' => $userId,
                    'rows_ok' => $rowsOk,
                    'rows_failed' => count($failureReport),
                    'failure_report' => $failureReport === [] ? null : $failureReport,
                ]);
            } catch (UniqueConstraintViolationException) {
                throw AssetImportException::alreadyConfirmed($sessionId);
            }

            $issuer->lockCounters(...$parents);

            $created = [];

            foreach ($validatedSheets as $sheet) {
                foreach ($sheet['rows'] as $row) {
                    if ($row['status'] !== 'pass') {
                        continue;
                    }

                    $data = $row['data'];
                    $parent = $subcategories[$data['master_category_id']]->parent;

                    $price = $data['purchase_price'];
                    $other = $data['other_costs'];
                    $acquisitionValue = $price === null ? null : $this->addDecimal($price, $other ?? '0.00');

                    $asset = Asset::query()->create([
                        'asset_number' => $issuer->issue($parent, $data['acquired_year']),
                        'master_item_id' => $data['master_item_id'],
                        'master_category_id' => $parent->id,
                        'brand' => $data['brand'],
                        'model_type' => $data['model_type'],
                        'serial_number' => $data['serial_number'],
                        'location_id' => $data['location_id'],
                        'division_id' => $data['division_id'],
                        'master_status_id' => $statusId,
                        'is_on_loan' => false,
                        'unit_type' => $data['unit_type'],
                        'acquired_day' => $data['acquired_day'],
                        'acquired_month' => $data['acquired_month'],
                        'acquired_year' => $data['acquired_year'],
                        'purchase_price' => $price,
                        'other_costs' => $other,
                        'acquisition_value' => $acquisitionValue,
                        'book_value_accounting' => $acquisitionValue,
                        'book_value_tax' => $acquisitionValue,
                        'useful_life_years' => $data['useful_life_years'],
                        'tax_group' => $data['tax_group'],
                        'useful_life_source' => Asset::SOURCE_DEFAULT_KATEGORI,
                        'tax_group_source' => Asset::SOURCE_DEFAULT_KATEGORI,
                        'acquisition_source' => $data['acquisition_source'],
                        'invoice_number' => $data['invoice_number'],
                        'purchase_date' => $data['purchase_date'],
                        'mitra_id' => $data['mitra_id'],
                        'donor_id' => $data['donor_id'],
                        'imported_without_photo' => true,
                        'created_by' => $userId,
                        'updated_by' => $userId,
                    ]);

                    foreach ($data['custom_fields'] as $fieldId => $value) {
                        AssetCustomFieldValue::query()->create([
                            'asset_id' => $asset->id,
                            'category_custom_field_id' => $fieldId,
                            'value' => (string) $value,
                        ]);
                    }

                    $created[] = $asset;
                }
            }

            return $created;
        });
    }

    /**
     * Berkas baris gagal untuk diunduh Admin: templat sama, ditambah kolom
     * "Alasan Gagal", hanya berisi baris yang gagal.
     *
     * @param  list<array<string, mixed>>  $validatedSheets  hasil {@see validate()}['sheets']
     */
    public function buildFailureWorkbook(array $validatedSheets): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->removeSheetByIndex(0);

        foreach ($validatedSheets as $sheet) {
            $failed = array_values(array_filter($sheet['rows'], fn (array $row): bool => $row['status'] !== 'pass'));

            if ($failed === []) {
                continue;
            }

            $tab = $spreadsheet->createSheet();
            $tab->setTitle(mb_substr($sheet['sheet_name'], 0, 31));
            $tab->fromArray([[...$sheet['headers'], 'Alasan Gagal']], null, 'A1');
            $tab->getStyle('A1')->getFont()->setBold(true);

            foreach ($failed as $index => $row) {
                $tab->fromArray([[...$row['raw'], implode('; ', $row['reasons'])]], null, 'A'.($index + 2));
            }
        }

        if ($spreadsheet->getSheetCount() === 0) {
            $spreadsheet->createSheet()->setTitle('Tidak Ada Baris Gagal');
        }

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    /**
     * Katalog data induk untuk pencocokan label, dibangun sekali per proses
     * dari sumber yang sama dengan templat ({@see AssetWizardOptions}).
     *
     * @return array<string, mixed>
     */
    public function catalog(): array
    {
        if ($this->catalogCache !== null) {
            return $this->catalogCache;
        }

        $options = $this->options->toArray();
        $subcategories = [];

        foreach ($options['categories'] as $parent) {
            foreach ($parent['subcategories'] as $sub) {
                $items = [];

                foreach ($sub['items'] as $item) {
                    $items[mb_strtolower(trim($item['name']))] = $item['id'];
                }

                $subcategories[$sub['id']] = [
                    'id' => $sub['id'],
                    'label' => "{$parent['code']} · {$parent['name']} › {$sub['name']}",
                    'items' => $items,
                    'custom_fields' => $sub['custom_fields'],
                    'default_useful_life_years' => $sub['default_useful_life_years'],
                    'default_tax_group' => $sub['default_tax_group'],
                ];
            }
        }

        $index = fn (array $rows): array => collect($rows)->mapWithKeys(fn (array $row): array => [mb_strtolower(trim($row['label'])) => $row['id']])->all();

        return $this->catalogCache = [
            'subcategories' => $subcategories,
            'rooms' => $index($options['rooms']),
            'divisions' => $index($options['divisions']),
            'suppliers' => $index($options['suppliers']),
            'donors' => $index($options['donors']),
        ];
    }

    /**
     * Daftar field yang bisa dipilih Admin di Langkah 2 (Pemetaan Kolom),
     * kunci internal beserta label yang dilihat petugas.
     *
     * @param  array<string, mixed>|null  $sub
     * @return list<array{key: string, label: string}>
     */
    protected function availableFields(?array $sub): array
    {
        if ($sub === null) {
            return [];
        }

        $fields = [];

        foreach (AssetImportRules::coreFields() as $label => $key) {
            $fields[] = ['key' => $key, 'label' => $label];
        }

        foreach ($sub['custom_fields'] as $field) {
            $fields[] = ['key' => 'custom:'.$field['id'], 'label' => $field['name']];
        }

        return $fields;
    }

    /**
     * @param  list<string>  $headers
     * @param  array<string, mixed>|null  $sub
     * @return array<int, string|null>
     */
    protected function suggestMapping(array $headers, ?array $sub): array
    {
        $normalizedCore = [];

        foreach (AssetImportRules::coreFields() as $label => $key) {
            $normalizedCore[$this->normalizeHeader($label)] = $key;
        }

        $normalizedCustom = [];

        foreach ($sub['custom_fields'] ?? [] as $field) {
            $normalizedCustom[$this->normalizeHeader($field['name'])] = 'custom:'.$field['id'];
        }

        $mapping = [];

        foreach ($headers as $index => $header) {
            $normalized = $this->normalizeHeader($header);
            $mapping[$index] = $normalizedCore[$normalized] ?? $normalizedCustom[$normalized] ?? null;
        }

        return $mapping;
    }

    protected function normalizeHeader(string $header): string
    {
        $clean = preg_replace('/\(.*?\)/', '', $header) ?? $header;
        $clean = str_replace('*', '', $clean);

        return mb_strtolower(trim(preg_replace('/\s+/', ' ', $clean) ?? $clean));
    }

    /**
     * @return list<array{row: int, values: list<mixed>}>
     */
    protected function readRows(Worksheet $sheet, int $headerCount): array
    {
        // Baca sampai satu baris LEBIH BANYAK dari batas supaya `exceeds_max`
        // bisa terdeteksi (baris 2..MAX_ROWS+2 = MAX_ROWS+1 baris data).
        $highestRow = min($sheet->getHighestDataRow(), AssetImportRules::MAX_ROWS + 2);
        $rows = [];

        for ($r = 2; $r <= $highestRow; $r++) {
            $values = [];
            $blank = true;

            for ($col = 1; $col <= $headerCount; $col++) {
                $cell = $sheet->getCell(Coordinate::stringFromColumnIndex($col).$r);
                $value = $cell->getValue();

                if ($value !== null && $value !== '') {
                    $blank = false;
                }

                $values[] = $value;
            }

            if ($blank) {
                continue;
            }

            $rows[] = ['row' => $r, 'values' => $values];
        }

        return $rows;
    }

    /**
     * @param  list<mixed>  $values
     * @param  array<int, string|null>  $mapping
     * @param  list<string>  $headers
     * @param  array<string, mixed>  $sub
     * @return array{0: string, 1: list<string>, 2: array<string, mixed>|null}
     */
    protected function validateRow(array $values, array $mapping, array $headers, array $sub): array
    {
        $catalog = $this->catalog();
        $field = function (string $key) use ($values, $mapping): mixed {
            $index = array_search($key, $mapping, true);

            return $index === false ? null : ($values[$index] ?? null);
        };

        $reasons = [];
        $itemName = $this->text($field('item_name'));
        $itemId = $itemName === null ? null : ($sub['items'][mb_strtolower($itemName)] ?? null);

        if ($itemName === null) {
            $reasons[] = 'Jenis Barang wajib diisi.';
        } elseif ($itemId === null) {
            $reasons[] = "Jenis Barang \"{$itemName}\" tidak ditemukan di Sub-kategori ini.";
        }

        $roomLabel = $this->text($field('room_label'));
        $roomId = $roomLabel === null ? null : ($catalog['rooms'][mb_strtolower($roomLabel)] ?? null);

        if ($roomLabel === null) {
            $reasons[] = 'Ruangan wajib diisi.';
        } elseif ($roomId === null) {
            $reasons[] = "Ruangan \"{$roomLabel}\" tidak ditemukan.";
        }

        $divisionLabel = $this->text($field('division_label'));
        $divisionId = $divisionLabel === null ? null : ($catalog['divisions'][mb_strtolower($divisionLabel)] ?? null);

        if ($divisionLabel === null) {
            $reasons[] = 'Divisi Pengelola wajib diisi.';
        } elseif ($divisionId === null) {
            $reasons[] = "Divisi \"{$divisionLabel}\" tidak ditemukan.";
        }

        $unitTypeLabel = $this->text($field('unit_type_label'));
        $unitType = $unitTypeLabel === null ? null : (AssetImportRules::unitTypeLabels()[mb_strtolower($unitTypeLabel)] ?? null);

        if ($unitTypeLabel === null) {
            $reasons[] = 'Bentuk Barang wajib diisi.';
        } elseif ($unitType === null) {
            $reasons[] = "Bentuk Barang \"{$unitTypeLabel}\" tidak dikenali (pilih dari dropdown).";
        }

        $sourceLabel = $this->text($field('acquisition_source_label'));
        $source = $sourceLabel === null ? null : (AssetImportRules::acquisitionSourceLabels()[mb_strtolower($sourceLabel)] ?? null);

        if ($sourceLabel === null) {
            $reasons[] = 'Sumber Perolehan wajib diisi.';
        } elseif ($source === null) {
            $reasons[] = "Sumber Perolehan \"{$sourceLabel}\" tidak dikenali (pilih dari dropdown).";
        }

        $isPurchase = $source === AcquisitionSource::Pembelian->value;
        $invoiceNumber = $this->text($field('invoice_number'));
        $mitraLabel = $this->text($field('mitra_label'));
        $mitraId = $mitraLabel === null ? null : ($catalog['suppliers'][mb_strtolower($mitraLabel)] ?? null);
        $purchaseDate = null;

        if ($isPurchase) {
            if ($invoiceNumber === null) {
                $reasons[] = 'Nomor Nota wajib diisi karena Sumber Perolehan = Pembelian.';
            }

            if ($mitraLabel === null) {
                $reasons[] = 'Mitra wajib diisi karena Sumber Perolehan = Pembelian.';
            } elseif ($mitraId === null) {
                $reasons[] = "Mitra \"{$mitraLabel}\" tidak ditemukan.";
            }
        }

        $purchaseDateRaw = $field('purchase_date_raw');

        if ($purchaseDateRaw !== null && $purchaseDateRaw !== '') {
            $purchaseDate = $this->parseDate($purchaseDateRaw);

            if ($purchaseDate === null) {
                $reasons[] = 'Tanggal Pembelian tidak valid.';
            } elseif ($purchaseDate->gt(Carbon::today())) {
                $reasons[] = 'Tanggal Pembelian tidak boleh di masa depan.';
            }
        }

        $donorLabel = $isPurchase ? null : $this->text($field('donor_label'));
        $donorId = null;

        if ($donorLabel !== null) {
            $donorId = $catalog['donors'][mb_strtolower($donorLabel)] ?? null;

            if ($donorId === null) {
                $reasons[] = "Donatur \"{$donorLabel}\" tidak ditemukan.";
            }
        }

        [$acquiredDay, $acquiredMonth, $acquiredYear, $dateReasons] = $this->acquiredDate(
            $field('acquired_day'),
            $field('acquired_month'),
            $field('acquired_year'),
        );
        $reasons = [...$reasons, ...$dateReasons];

        $price = $this->decimalOrNull($field('purchase_price'));

        if ($field('purchase_price') === null || $field('purchase_price') === '') {
            $reasons[] = 'Harga Barang wajib diisi.';
        } elseif ($price === null) {
            $reasons[] = 'Harga Barang harus berupa angka.';
        }

        $otherRaw = $field('other_costs');
        $other = $otherRaw === null || $otherRaw === '' ? null : $this->decimalOrNull($otherRaw);

        if ($otherRaw !== null && $otherRaw !== '' && $other === null) {
            $reasons[] = 'Biaya Lain-lain harus berupa angka.';
        }

        $customValues = [];

        foreach ($sub['custom_fields'] as $customField) {
            $raw = $field('custom:'.$customField['id']);
            [$value, $fieldReasons] = $this->validateCustomField($customField, $raw);
            $reasons = [...$reasons, ...$fieldReasons];

            if ($value !== null) {
                $customValues[$customField['id']] = $value;
            }
        }

        if ($reasons !== []) {
            return ['fail', $reasons, null];
        }

        return ['pass', [], [
            'master_item_id' => $itemId,
            'master_category_id' => $sub['id'],
            'brand' => $this->text($field('brand')),
            'model_type' => $this->text($field('model_type')),
            'serial_number' => $this->text($field('serial_number')),
            'location_id' => $roomId,
            'division_id' => $divisionId,
            'unit_type' => $unitType,
            'acquisition_source' => $source,
            'invoice_number' => $isPurchase ? $invoiceNumber : null,
            'purchase_date' => $isPurchase ? $purchaseDate?->toDateString() : null,
            'mitra_id' => $isPurchase ? $mitraId : null,
            'donor_id' => $isPurchase ? null : $donorId,
            'acquired_day' => $acquiredDay,
            'acquired_month' => $acquiredMonth,
            'acquired_year' => $acquiredYear,
            'purchase_price' => $price,
            'other_costs' => $other,
            'useful_life_years' => $sub['default_useful_life_years'],
            'tax_group' => $sub['default_tax_group'] === null ? null : TaxGroup::from($sub['default_tax_group']),
            'custom_fields' => $customValues,
        ]];
    }

    /**
     * @return array{0: int|null, 1: int|null, 2: int|null, 3: list<string>}
     */
    protected function acquiredDate(mixed $dayRaw, mixed $monthRaw, mixed $yearRaw): array
    {
        $reasons = [];
        $day = $this->intOrNull($dayRaw);
        $month = $this->intOrNull($monthRaw);
        $year = $this->intOrNull($yearRaw);

        if ($year === null) {
            $reasons[] = 'Tahun Perolehan wajib diisi.';

            return [null, null, null, $reasons];
        }

        if (! app(AssetDraftRules::class)->acquisitionYearIsValid($year)) {
            $reasons[] = 'Tahun Perolehan tidak masuk akal (antara 1950 dan tahun ini).';

            return [null, null, null, $reasons];
        }

        if (($day === null) !== ($month === null)) {
            $reasons[] = 'Tanggal dan Bulan Perolehan harus diisi bersama, atau dikosongkan bersama (boleh Tahun saja).';

            return [null, null, $year, $reasons];
        }

        if ($day === null && $month === null) {
            return [null, null, $year, $reasons];
        }

        if (! checkdate($month, $day, $year) || Carbon::create($year, $month, $day)->gt(Carbon::today())) {
            $reasons[] = 'Tanggal Perolehan tidak valid atau di masa depan.';

            return [null, null, $year, $reasons];
        }

        return [$day, $month, $year, $reasons];
    }

    /**
     * @param  array{id: string, name: string, data_type: string, options: list<string>, is_required: bool}  $customField
     * @return array{0: string|null, 1: list<string>}
     */
    protected function validateCustomField(array $customField, mixed $raw): array
    {
        $text = $this->text($raw);

        if ($text === null) {
            return $customField['is_required']
                ? [null, ["{$customField['name']} wajib diisi."]]
                : [null, []];
        }

        return match ($customField['data_type']) {
            'text' => mb_strlen($text) > 255 ? [null, ["{$customField['name']} maksimal 255 karakter."]] : [$text, []],
            'number' => is_numeric($text) ? [$text, []] : [null, ["{$customField['name']} harus berupa angka."]],
            'date' => ($date = $this->parseDate($raw)) !== null ? [$date->toDateString(), []] : [null, ["{$customField['name']} bukan tanggal yang valid."]],
            'boolean' => array_key_exists(mb_strtolower($text), AssetImportRules::booleanLabels())
                ? [AssetImportRules::booleanLabels()[mb_strtolower($text)], []]
                : [null, ["{$customField['name']} harus \"Ya\" atau \"Tidak\"."]],
            'choice' => $this->matchOption($text, $customField['options']) !== null
                ? [$this->matchOption($text, $customField['options']), []]
                : [null, ["{$customField['name']} harus salah satu dari pilihan yang tersedia."]],
            default => [$text, []],
        };
    }

    /**
     * @param  list<string>  $options
     */
    protected function matchOption(string $value, array $options): ?string
    {
        foreach ($options as $option) {
            if (mb_strtolower(trim($option)) === mb_strtolower($value)) {
                return $option;
            }
        }

        return null;
    }

    protected function text(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $clean = trim((string) $value);

        return $clean === '' ? null : $clean;
    }

    protected function intOrNull(mixed $value): ?int
    {
        $text = $this->text($value);

        if ($text === null || ! is_numeric($text)) {
            return null;
        }

        return (int) round((float) $text);
    }

    /**
     * Angka (harga, biaya) sebagai string desimal 2 digit, tanpa FLOAT
     * (DD-18) -- sel Excel bisa berupa angka atau teks berkoma.
     */
    protected function decimalOrNull(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $normalized = is_string($value) ? str_replace(',', '.', trim($value)) : $value;

        if (! is_numeric($normalized) || (float) $normalized < 0) {
            return null;
        }

        return number_format((float) $normalized, 2, '.', '');
    }

    protected function addDecimal(string $a, string $b): string
    {
        $cents = fn (string $value): int => (int) round(((float) $value) * 100);

        return number_format(($cents($a) + $cents($b)) / 100, 2, '.', '');
    }

    /**
     * Sel tanggal Excel (serial angka) atau teks "dd/mm/yyyy" / "yyyy-mm-dd".
     */
    protected function parseDate(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            try {
                return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value))->startOfDay();
            } catch (\Throwable) {
                return null;
            }
        }

        $text = trim((string) $value);

        foreach (['d/m/Y', 'Y-m-d', 'd-m-Y'] as $format) {
            try {
                $date = Carbon::createFromFormat($format, $text);

                if ($date->format($format) === $text) {
                    return $date->startOfDay();
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return null;
    }
}
