<?php

namespace Tests\Feature\Assets;

use App\Enums\CustomFieldType;
use App\Enums\TaxGroup;
use App\Exceptions\AssetImportException;
use App\Models\Asset;
use App\Models\AssetNumberCounter;
use App\Models\CategoryCustomField;
use App\Models\Division;
use App\Models\ImportBatch;
use App\Models\Location;
use App\Models\MasterCategory;
use App\Models\MasterItem;
use App\Models\MasterStatus;
use App\Models\Partner;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Assets\AssetImportRules;
use App\Support\Assets\AssetImportTemplateBuilder;
use App\Support\Assets\AssetWizardOptions;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Concerns\BuildsTenantRoles;
use Tests\Concerns\CapturesLogRecords;
use Tests\TestCase;

/**
 * Checkpoint 4.3b -- SCR-C06 Impor Excel (BR-124--126, G-16, G-18). Templat
 * dibangun lewat kelas produksi ({@see AssetImportTemplateBuilder}) supaya
 * kolom yang diisi di test selalu sinkron dengan yang sungguh dikirim ke
 * Admin; hanya isian barisnya yang ditulis manual di sini.
 */
class AssetImportTest extends TestCase
{
    use BuildsTenantRoles, CapturesLogRecords, RefreshDatabase;

    private Tenant $tenant;

    private User $admin;

    private MasterCategory $parent;

    private MasterCategory $sub;

    private MasterItem $item;

    private Location $room;

    private Division $division;

    private Partner $supplier;

    private CategoryCustomField $customField;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create(['code' => 'SY']);
        $this->admin = $this->userWithRole($this->tenant, $this->roleWith('admin', [
            'asset.manage', 'asset.import-excel',
        ]));

        MasterStatus::factory()->create(['code' => 'BAIK', 'name' => 'Baik']);
        $this->parent = MasterCategory::factory()->create([
            'code' => '070', 'default_useful_life_years' => 5, 'default_tax_group' => TaxGroup::II, 'requires_photo' => false,
        ]);
        $this->sub = MasterCategory::factory()->sub($this->parent)->create(['name' => 'Kursi']);
        $this->item = MasterItem::factory()->create([
            'tenant_id' => $this->tenant->id, 'master_category_id' => $this->sub->id, 'name' => 'Kursi Lipat Besi',
        ]);
        $this->room = Location::factory()->room(Location::factory()->create(['tenant_id' => $this->tenant->id]))->create();
        $this->division = Division::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Rumah Tangga Paroki']);
        $this->supplier = Partner::factory()->create(['role' => Partner::ROLE_SUPPLIER]);
        $this->customField = CategoryCustomField::factory()->create([
            'master_category_id' => $this->parent->id, 'name' => 'Nomor IP', 'data_type' => CustomFieldType::Text, 'is_required' => true,
        ]);
    }

    private function asAdmin(): static
    {
        return $this->actingAs($this->admin)->withSession([TenantContext::SESSION_KEY => $this->tenant->id]);
    }

    /**
     * Templat asli (kelas produksi), diisi baris uji, disimpan jadi berkas
     * unggahan .xlsx.
     *
     * @param  list<list<mixed>>  $rows  nilai kolom A..Q + Nomor IP, urut per baris
     */
    private function fileWithRows(array $rows): UploadedFile
    {
        app(TenantContext::class)->set($this->tenant, remember: false);
        $options = app(AssetWizardOptions::class)->toArray();
        $spreadsheet = (new AssetImportTemplateBuilder)->build($options);
        $sheet = $this->findSheet($spreadsheet, $this->sub->id);

        foreach ($rows as $index => $row) {
            foreach ($row as $col => $value) {
                $sheet->setCellValue(Coordinate::stringFromColumnIndex($col + 1).($index + 2), $value);
            }
        }

        $path = tempnam(sys_get_temp_dir(), 'import-test-').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        return new UploadedFile($path, 'impor.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function findSheet(Spreadsheet $spreadsheet, string $subcategoryId): Worksheet
    {
        foreach ($spreadsheet->getAllSheets() as $sheet) {
            if (trim((string) $sheet->getCell('DZ1')->getValue()) === $subcategoryId) {
                return $sheet;
            }
        }

        throw new \RuntimeException('Sheet Sub-kategori tidak ditemukan di templat.');
    }

    /**
     * @return list<mixed>
     */
    private function passingRow(array $overrides = []): array
    {
        $row = [
            'Kursi Lipat Besi', 'Chitose', 'CH-200', 'SN-001',
            "{$this->room->room_number} · {$this->room->name}", $this->division->name,
            'Benda Sendiri', 'Pembelian', 'NOTA-001', null, $this->supplier->name, null,
            12, 3, 2024, 1500000, 25000.5, '192.168.1.1',
        ];

        foreach ($overrides as $index => $value) {
            $row[$index] = $value;
        }

        return $row;
    }

    // -- Wewenang ----------------------------------------------------------

    public function test_only_admin_capability_can_open_the_import_page(): void
    {
        $this->asAdmin()->get(route('assets.import.index'))->assertOk();

        $viewer = $this->userWithRole($this->tenant, $this->roleWith('inventaris', ['asset.manage']));
        $this->actingAs($viewer)->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->get(route('assets.import.index'))->assertForbidden();
    }

    public function test_the_template_download_has_one_sheet_per_active_subcategory(): void
    {
        $response = $this->asAdmin()->get(route('assets.import.template'));
        $response->assertOk();

        $path = tempnam(sys_get_temp_dir(), 'template-').'.xlsx';
        file_put_contents($path, $response->streamedContent());
        $spreadsheet = IOFactory::load($path);

        $this->assertNotNull($this->findSheet($spreadsheet, $this->sub->id));
    }

    // -- Unggah & pemetaan ---------------------------------------------------

    public function test_upload_reads_rows_and_suggests_the_column_mapping(): void
    {
        $file = $this->fileWithRows([$this->passingRow()]);

        $response = $this->asAdmin()->post(route('assets.import.upload'), ['file' => $file]);
        $response->assertOk();

        $data = $response->json();
        $this->assertSame(1, $data['total_rows']);
        $this->assertFalse($data['exceeds_max']);
        $sheet = $data['sheets'][0];
        $this->assertTrue($sheet['subcategory_found']);
        $this->assertSame('item_name', $sheet['mapping'][0]);
        $this->assertSame('custom:'.$this->customField->id, $sheet['mapping'][17]);
    }

    // -- Validasi -------------------------------------------------------------

    public function test_a_complete_row_passes_and_an_incomplete_row_fails_with_reasons(): void
    {
        $file = $this->fileWithRows([
            $this->passingRow(),
            $this->passingRow([0 => 'Barang Yang Tidak Ada', 15 => null, 17 => null]),
        ]);

        $upload = $this->asAdmin()->post(route('assets.import.upload'), ['file' => $file])->json();
        $session = $upload['session'];

        $response = $this->asAdmin()->post(route('assets.import.validate', $session), ['mapping' => []]);
        $response->assertOk();

        $data = $response->json();
        $this->assertSame(['total' => 2, 'passed' => 1, 'failed' => 1], $data['summary']);

        $failedRow = collect($data['sheets'][0]['rows'])->firstWhere('status', 'fail');
        $this->assertNotNull($failedRow);
        $this->assertTrue(collect($failedRow['reasons'])->contains(fn (string $reason): bool => str_contains($reason, 'tidak ditemukan')));
        $this->assertTrue(collect($failedRow['reasons'])->contains(fn (string $reason): bool => str_contains($reason, 'Harga Barang wajib diisi')));
        $this->assertTrue(collect($failedRow['reasons'])->contains('Nomor IP wajib diisi.'));

        $this->assertSame(0, Asset::query()->count());
    }

    public function test_acquisition_date_may_carry_only_the_year(): void
    {
        $file = $this->fileWithRows([$this->passingRow([12 => null, 13 => null])]);
        $upload = $this->asAdmin()->post(route('assets.import.upload'), ['file' => $file])->json();

        $data = $this->asAdmin()->post(route('assets.import.validate', $upload['session']), ['mapping' => []])->json();

        $this->assertSame(1, $data['summary']['passed']);
    }

    public function test_more_rows_than_the_limit_are_flagged_before_mapping(): void
    {
        $rows = array_fill(0, AssetImportRules::MAX_ROWS + 1, $this->passingRow());
        $file = $this->fileWithRows($rows);

        $data = $this->asAdmin()->post(route('assets.import.upload'), ['file' => $file])->json();

        $this->assertTrue($data['exceeds_max']);
        $this->assertSame(AssetImportRules::MAX_ROWS + 1, $data['total_rows']);
    }

    // -- Konfirmasi -----------------------------------------------------------

    public function test_confirming_creates_only_the_passing_rows_as_final_assets_and_logs_the_batch(): void
    {
        $file = $this->fileWithRows([
            $this->passingRow(),
            $this->passingRow([0 => 'Barang Yang Tidak Ada']),
        ]);

        $upload = $this->asAdmin()->post(route('assets.import.upload'), ['file' => $file])->json();
        $session = $upload['session'];
        $this->asAdmin()->post(route('assets.import.validate', $session), ['mapping' => []])->assertOk();

        $response = $this->asAdmin()->post(route('assets.import.confirm', $session));
        $response->assertRedirect(route('assets.finalized', Asset::query()->sole()->id));

        $asset = Asset::query()->sole();
        $this->assertSame('SY-070-000001-2024', $asset->asset_number);
        $this->assertTrue($asset->imported_without_photo);
        $this->assertSame('1525000.50', $asset->acquisition_value);
        $this->assertSame($this->item->id, $asset->master_item_id);
        $this->assertSame($this->parent->id, $asset->master_category_id);
        $this->assertSame('192.168.1.1', $asset->customFieldValues()->sole()->value);

        $batch = ImportBatch::query()->sole();
        $this->assertSame(1, $batch->rows_ok);
        $this->assertSame(1, $batch->rows_failed);
        $this->assertSame('impor.xlsx', $batch->filename);
        $this->assertSame($this->admin->id, $batch->executed_by);
        $this->assertSame($session, $batch->session_id);
        $this->assertCount(1, $batch->failure_report);
    }

    public function test_a_session_whose_batch_already_exists_is_not_imported_again(): void
    {
        $file = $this->fileWithRows([$this->passingRow(), $this->passingRow()]);
        $session = $this->asAdmin()->post(route('assets.import.upload'), ['file' => $file])->json('session');
        $this->asAdmin()->post(route('assets.import.validate', $session), ['mapping' => []])->assertOk();

        // Permintaan lain sudah mengklaim sesi ini lebih dulu.
        app(TenantContext::class)->set($this->tenant, remember: false);
        ImportBatch::query()->create([
            'session_id' => $session, 'filename' => 'impor.xlsx', 'executed_by' => $this->admin->id,
            'rows_ok' => 2, 'rows_failed' => 0, 'failure_report' => null,
        ]);
        $folder = 'asset-imports/'.$this->tenant->id.'/'.$session;
        $this->assertTrue(Storage::disk('local')->exists($folder));

        $this->asAdmin()->post(route('assets.import.confirm', $session))
            ->assertRedirect(route('assets.import.index'))
            ->assertSessionHas('inertia.flash_data.toast.type', 'info')
            ->assertSessionHas('inertia.flash_data.toast.message', __('ui.asset_import.flash.already_confirmed'));

        $this->assertSame(0, Asset::query()->count());
        $this->assertSame(1, ImportBatch::query()->count());
        $this->assertSame(0, (int) AssetNumberCounter::query()->sum('last_number'));
        $this->assertFalse(Storage::disk('local')->exists($folder));
    }

    public function test_an_already_confirmed_session_is_logged_as_info_and_never_as_an_error(): void
    {
        $file = $this->fileWithRows([$this->passingRow(), $this->passingRow()]);
        $session = $this->asAdmin()->post(route('assets.import.upload'), ['file' => $file])->json('session');
        $this->asAdmin()->post(route('assets.import.validate', $session), ['mapping' => []])->assertOk();

        app(TenantContext::class)->set($this->tenant, remember: false);
        ImportBatch::query()->create([
            'session_id' => $session, 'filename' => 'impor.xlsx', 'executed_by' => $this->admin->id,
            'rows_ok' => 2, 'rows_failed' => 0, 'failure_report' => null,
        ]);

        $logs = $this->captureLogRecords();

        $this->asAdmin()->post(route('assets.import.confirm', $session))
            ->assertRedirect(route('assets.import.index'));

        $this->assertFalse($logs->hasErrorRecords());
        $this->assertFalse($logs->hasCriticalRecords());
        $this->assertFalse($logs->hasEmergencyRecords());
        $this->assertCount(1, $logs->getRecords());
        $this->assertTrue($logs->hasInfoThatContains($session));
        $this->assertSame(AssetImportException::REASON_ALREADY_CONFIRMED, $logs->getRecords()[0]->context['reason']);
    }

    public function test_confirming_with_nothing_passed_is_refused_and_creates_no_batch(): void
    {
        $file = $this->fileWithRows([$this->passingRow([0 => 'Barang Yang Tidak Ada'])]);
        $upload = $this->asAdmin()->post(route('assets.import.upload'), ['file' => $file])->json();
        $session = $upload['session'];
        $this->asAdmin()->post(route('assets.import.validate', $session), ['mapping' => []])->assertOk();

        $this->asAdmin()->post(route('assets.import.confirm', $session))->assertStatus(422);

        $this->assertSame(0, Asset::query()->count());
        $this->assertSame(0, ImportBatch::query()->count());
    }

    public function test_a_session_started_by_another_user_cannot_be_used(): void
    {
        $file = $this->fileWithRows([$this->passingRow()]);
        $session = $this->asAdmin()->post(route('assets.import.upload'), ['file' => $file])->json('session');

        $other = $this->userWithRole($this->tenant, $this->roleWith('admin2', ['asset.manage', 'asset.import-excel']));
        $this->actingAs($other)->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->post(route('assets.import.validate', $session), ['mapping' => []])
            ->assertNotFound();
    }
}
