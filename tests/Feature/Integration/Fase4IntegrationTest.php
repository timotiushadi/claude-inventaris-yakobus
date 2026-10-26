<?php

namespace Tests\Feature\Integration;

use App\Enums\AcquisitionSource;
use App\Enums\AssetStatusChangeSource;
use App\Enums\ChildItemType;
use App\Models\Asset;
use App\Models\AssetChildItem;
use App\Models\AssetChildItemHistory;
use App\Models\AssetDraft;
use App\Models\AssetNumberCounter;
use App\Models\AssetStatusHistory;
use App\Models\AssetStickerPrint;
use App\Models\Division;
use App\Models\ImportBatch;
use App\Models\Location;
use App\Models\MasterCategory;
use App\Models\MasterItem;
use App\Models\MasterStatus;
use App\Models\MasterUnit;
use App\Models\Partner;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserTenantRole;
use App\Support\Assets\AssetImportTemplateBuilder;
use App\Support\Assets\AssetStatusChanger;
use App\Support\Assets\AssetWizardOptions;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Tests\Concerns\BuildsUsageWorld;
use Tests\Concerns\LoadsDeferredInertiaProps;
use Tests\TestCase;

/**
 * Checkpoint 4.7a -- Integrasi Fase 4, bagian SQLite + penjaga (ROADMAP §20B,
 * G-60). Pola checkpoint 2.13/3.9: login sungguhan -> SCR-A02 -> layar,
 * memakai matriks kewenangan yang benar-benar di-seed (`DatabaseSeeder`), bukan
 * role sintetis dan bukan `actingAs()`.
 *
 * Yang SENGAJA tidak ada di sini (rencana 4.7b, G-61/G-62): perilaku kunci
 * baris MySQL (`lockForUpdate`), permintaan bersamaan, dan migrasi di MySQL.
 * SQLite memori tidak menjalankan `lockForUpdate`, jadi uji konkurensi di sini
 * tidak akan membuktikan apa pun.
 */
class Fase4IntegrationTest extends TestCase
{
    use BuildsUsageWorld, LoadsDeferredInertiaProps, RefreshDatabase;

    private const YEAR = 2024;

    /** Sesi impor yang tidak ada: pintu sesi dijawab 404 bagi Admin, 403 bagi selain Admin. */
    private const UNKNOWN_IMPORT_SESSION = '00000000-0000-4000-8000-000000000000';

    private Tenant $sy;

    private Tenant $jp;

    private Tenant $ag;

    /** @var array<string, Location> ruangan uji per id tenant */
    private array $rooms = [];

    /** @var list<string> berkas sementara importFile(), dihapus di tearDown */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-10-08 10:00:00');
        $this->seed(DatabaseSeeder::class);

        $this->sy = $this->tenantNamed('SY');
        $this->jp = $this->tenantNamed('JP');
        $this->ag = $this->tenantNamed('AG');
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
        $this->tempFiles = [];

        Carbon::setTestNow();

        parent::tearDown();
    }

    // -- Perkakas ----------------------------------------------------------------

    private function tenantNamed(string $code): Tenant
    {
        return Tenant::query()->where('code', $code)->firstOrFail();
    }

    /**
     * @param  list<Tenant>  $tenants
     */
    private function userWithSeededRole(string $roleCode, array $tenants): User
    {
        $role = Role::query()->where('code', $roleCode)->firstOrFail();
        $user = User::factory()->create();

        foreach ($tenants as $tenant) {
            UserTenantRole::factory()->create([
                'user_id' => $user->id,
                'tenant_id' => $tenant->id,
                'role_id' => $role->id,
                'granted_by' => $user->id,
            ]);
        }

        return $user;
    }

    /** Login sungguhan lalu pilih tenant lewat SCR-A02. */
    private function signIn(User $user, Tenant $tenant): void
    {
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('tenant.selection', absolute: false));
        $this->assertAuthenticated();
        $this->selectTenant($tenant);
    }

    private function selectTenant(Tenant $tenant): void
    {
        $this->post(route('tenant.selection.store'), ['tenant_id' => $tenant->id])
            ->assertRedirect(route('dashboard', absolute: false));
        $this->assertSame($tenant->id, session(TenantContext::SESSION_KEY));
    }

    /**
     * @return array<string, mixed>
     */
    private function props(TestResponse $response): array
    {
        return $response->viewData('page')['props'];
    }

    private function statusOf(string $code): MasterStatus
    {
        return MasterStatus::query()->where('code', $code)->firstOrFail();
    }

    private function seededSub(string $name = 'Kursi'): MasterCategory
    {
        return MasterCategory::query()->whereNotNull('parent_id')->where('name', $name)->firstOrFail();
    }

    private function roomOf(Tenant $tenant): Location
    {
        if (! isset($this->rooms[$tenant->id])) {
            $main = Location::query()->withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)->whereNull('parent_id')->where('code', '!=', Location::CODE_UNKNOWN)
                ->orderBy('code')->firstOrFail();
            $this->rooms[$tenant->id] = Location::factory()->room($main)->create();
        }

        return $this->rooms[$tenant->id];
    }

    private function itemOf(Tenant $tenant, string $name): ?MasterItem
    {
        return MasterItem::query()->withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)->where('name', $name)->first();
    }

    /** Jenis Barang lewat wizard (assets.wizard-items.store), seperti pengguna. */
    private function ensureItem(Tenant $tenant, string $name, string $subName = 'Kursi'): MasterItem
    {
        if ($this->itemOf($tenant, $name) === null) {
            $this->post(route('assets.wizard-items.store', $this->seededSub($subName)->id), ['name' => $name])
                ->assertSessionHasNoErrors();
        }

        return $this->itemOf($tenant, $name) ?? throw new \RuntimeException("Jenis Barang [{$name}] gagal dibuat.");
    }

    private function divisionOf(Tenant $tenant, string $name = 'Liturgi'): Division
    {
        return Division::query()->withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)->where('name', $name)->firstOrFail();
    }

    private function supplier(): Partner
    {
        return Partner::query()->where('name', 'Toko Sumber Rejeki')->firstOrFail();
    }

    /**
     * Isian draft lengkap untuk tenant aktif.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function draftInput(Tenant $tenant, MasterItem $item, array $overrides = []): array
    {
        return [
            'master_item_id' => $item->id,
            'brand' => 'Chitose',
            'model_type' => 'CH-200',
            'serial_number' => '',
            'acquired_day' => '12',
            'acquired_month' => '3',
            'acquired_year' => (string) self::YEAR,
            'location_id' => $this->roomOf($tenant)->id,
            'division_id' => $this->divisionOf($tenant)->id,
            'unit_type' => Asset::UNIT_BENDA_SENDIRI,
            'purchase_price' => '1500000',
            'other_costs' => '25000.50',
            'useful_life_years' => '5',
            'tax_group' => 'I',
            'acquisition_source' => AcquisitionSource::Pembelian->value,
            'invoice_number' => 'NOTA-001',
            'purchase_date' => '2024-03-12',
            'mitra_id' => $this->supplier()->id,
            ...$overrides,
        ];
    }

    private function latestDraft(Tenant $tenant): AssetDraft
    {
        return AssetDraft::query()->withoutGlobalScopes()->where('tenant_id', $tenant->id)->latest('id')->firstOrFail();
    }

    /**
     * Satu aset lewat jalur tunggal: draft -> finalisasi. Pengguna sudah masuk
     * dan tenant yang bersangkutan sudah aktif.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function recordAsset(Tenant $tenant, string $itemName = 'Kursi Lipat Besi', array $overrides = []): Asset
    {
        $item = $this->ensureItem($tenant, $itemName);

        $this->post(route('assets.drafts.store'), $this->draftInput($tenant, $item, $overrides))->assertSessionHasNoErrors();
        $draft = $this->latestDraft($tenant);

        $response = $this->post(route('assets.drafts.finalize.store', $draft->id))->assertSessionHasNoErrors();
        preg_match('~/assets/([0-9a-f-]{36})/finalized~', (string) $response->headers->get('Location'), $matches);

        return Asset::query()->withoutGlobalScopes()->findOrFail($matches[1] ?? throw new \RuntimeException('Finalisasi tidak mengarah ke assets.finalized.'));
    }

    private function assetRow(string $id): Asset
    {
        return Asset::query()->withoutGlobalScopes()->findOrFail($id);
    }

    /**
     * Empat nilai yang tidak boleh berubah oleh langkah mana pun (BR-19, BR-34).
     *
     * @return array<string, string>
     */
    private function invariantsOf(string $id): array
    {
        $asset = $this->assetRow($id);

        return [
            'asset_number' => $asset->asset_number,
            'acquisition_value' => (string) $asset->acquisition_value,
            'book_value_accounting' => (string) $asset->book_value_accounting,
            'book_value_tax' => (string) $asset->book_value_tax,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function statusHistoryOf(string $id): array
    {
        return AssetStatusHistory::query()->withoutGlobalScopes()->where('asset_id', $id)
            ->orderBy('created_at')->orderBy('id')->get()->map(fn ($row): array => $row->getAttributes())->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function childHistoryOf(string $id): array
    {
        return AssetChildItemHistory::query()->withoutGlobalScopes()->where('asset_id', $id)
            ->orderBy('created_at')->orderBy('id')->get()->map(fn ($row): array => $row->getAttributes())->all();
    }

    /**
     * Riwayat lama harus identik (hanya-tambah, BR-20): `$before` adalah awalan `$after`.
     *
     * @param  list<array<string, mixed>>  $before
     * @param  list<array<string, mixed>>  $after
     */
    private function assertAppendOnly(array $before, array $after, string $step): void
    {
        $this->assertGreaterThanOrEqual(count($before), count($after), "Baris riwayat berkurang setelah langkah [{$step}].");
        $this->assertSame($before, array_slice($after, 0, count($before)), "Baris riwayat lama berubah setelah langkah [{$step}] (BR-20).");
    }

    /**
     * Isian Edit Aset dari nilai tersimpan.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function editPayload(string $id, array $overrides = []): array
    {
        $asset = $this->assetRow($id);

        return [
            'updated_at' => $asset->updated_at->toIso8601String(),
            'master_item_id' => $asset->master_item_id,
            'name_note' => $asset->name_note,
            'brand' => $asset->brand,
            'model_type' => $asset->model_type,
            'serial_number' => $asset->serial_number,
            'acquired_day' => $asset->acquired_day,
            'acquired_month' => $asset->acquired_month,
            'acquired_year' => $asset->acquired_year,
            'division_id' => $asset->division_id,
            'unit_type' => $asset->unit_type,
            'acquisition_source' => $asset->acquisition_source->value,
            'invoice_number' => $asset->invoice_number,
            'purchase_date' => $asset->purchase_date?->toDateString(),
            'mitra_id' => $asset->mitra_id,
            'donor_id' => $asset->donor_id,
            ...$overrides,
        ];
    }

    /**
     * Pasang status milik proses lewat penulis resmi (`AssetStatusChanger`).
     * Jalur manual menolak status milik proses, jadi memanggil `change()` yang
     * dilindungi dengan penjaga dimatikan -- cara proses resmi (audit,
     * penghapusan) kelak menulisnya. Refleksi ini perkakas sementara: ganti
     * dengan method proses resmi saat Fase 7/8 lahir.
     */
    private function holdByProcess(Asset $asset, string $statusCode, User $by): void
    {
        app(TenantContext::class)->set(Tenant::query()->findOrFail($asset->tenant_id), remember: false);

        $method = new ReflectionMethod(AssetStatusChanger::class, 'change');
        $method->invoke(
            app(AssetStatusChanger::class),
            Asset::query()->findOrFail($asset->id),
            $this->statusOf($statusCode),
            $by,
            AssetStatusChangeSource::Manual,
            null,
            'Dipegang proses resmi (uji).',
            false,
        );

        app(TenantContext::class)->forget(remember: false);
    }

    /**
     * @return array<string, mixed>
     */
    private function typeADefinition(array $overrides = []): array
    {
        return [
            'name' => 'STNK',
            'interval_type' => 'year',
            'interval_value' => 1,
            'interval_basis' => 'due',
            'due_date' => '2026-03-17',
            ...$overrides,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function typeBDefinition(array $overrides = []): array
    {
        return [
            'type' => 'B',
            'name' => 'Ban Serep',
            'quantity' => 2,
            'master_unit_id' => MasterUnit::query()->orderBy('name')->firstOrFail()->id,
            ...$overrides,
        ];
    }

    // =============================================================================
    // T1 -- Alur penuh Inventaris SY
    // =============================================================================

    public function test_t1_inventaris_full_flow_from_wizard_to_scan_keeps_the_invariants_at_every_step(): void
    {
        $inventaris = $this->userWithSeededRole('inventaris', [$this->sy]);
        $this->signIn($inventaris, $this->sy);

        // 1. Jenis Barang baru lewat wizard.
        $item = $this->ensureItem($this->sy, 'Kursi Lipat Besi');
        $this->assertSame($this->seededSub()->id, $item->master_category_id);

        // 2. Draft setengah isi: belum ada aset, tidak ada nomor, tidak tampil di daftar (BR-122).
        $this->post(route('assets.drafts.store'), ['master_item_id' => $item->id, 'brand' => 'Chitose'])
            ->assertRedirect(route('assets.drafts.index'));
        $draft = $this->latestDraft($this->sy);
        $this->assertSame(0, Asset::query()->withoutGlobalScopes()->count());
        $this->getScreen(route('assets.index'))->assertInertia(fn (Assert $page) => $page
            ->component('assets/index')
            ->where('assets.total', 0)
            ->where('has_any_asset', false)
            ->where('draft_count', 1));

        // 3. Lengkapi draft (update) lalu halaman finalisasi: tanpa masalah, pratinjau nomor.
        $this->post(route('assets.drafts.update', $draft->id), $this->draftInput($this->sy, $item))
            ->assertSessionHasNoErrors();
        $kode = $this->seededSub()->parent->code;

        $this->get(route('assets.drafts.finalize.show', $draft->id))->assertInertia(fn (Assert $page) => $page
            ->component('assets/drafts/finalize')
            ->where('problems', [])
            ->where('draft.number_preview', "SY-{$kode}-······-".self::YEAR));

        // 4. Finalisasi: nomor, status awal Baik, nilai buku = nilai perolehan, draft hilang.
        $response = $this->post(route('assets.drafts.finalize.store', $draft->id))->assertSessionHasNoErrors();
        $asset = Asset::query()->withoutGlobalScopes()->sole();
        $response->assertRedirect(route('assets.finalized', $asset->id));

        $number = "SY-{$kode}-000001-".self::YEAR;
        $this->assertSame($number, $asset->asset_number);
        $this->assertSame('BAIK', $asset->status->code);
        $this->assertSame('1525000.50', $asset->acquisition_value);
        $this->assertSame($asset->acquisition_value, $asset->book_value_accounting);
        $this->assertSame($asset->acquisition_value, $asset->book_value_tax);
        $this->assertSame(0, AssetDraft::query()->withoutGlobalScopes()->count());

        $baseline = $this->invariantsOf($asset->id);
        $statusHistory = $this->statusHistoryOf($asset->id);
        $childHistory = $this->childHistoryOf($asset->id);
        $check = function (string $step) use (&$baseline, &$statusHistory, &$childHistory, $asset): void {
            $this->assertSame($baseline, $this->invariantsOf($asset->id), "Nomor/nilai berubah setelah langkah [{$step}] (BR-19, BR-34).");
            $this->assertAppendOnly($statusHistory, $this->statusHistoryOf($asset->id), $step);
            $this->assertAppendOnly($childHistory, $this->childHistoryOf($asset->id), $step);
            $statusHistory = $this->statusHistoryOf($asset->id);
            $childHistory = $this->childHistoryOf($asset->id);
        };

        $this->get(route('assets.finalized', $asset->id))->assertInertia(fn (Assert $page) => $page
            ->component('assets/finalized')
            ->where('asset.asset_number', $number)
            ->where('asset.status', 'Baik'));
        $check('finalized');

        // 5. Daftar dan Detail.
        $this->getScreen(route('assets.index'))->assertInertia(fn (Assert $page) => $page
            ->where('assets.total', 1)
            ->where('assets.data.0.asset_number', $number)
            ->where('assets.data.0.status.name', 'Baik')
            ->where('draft_count', 0));
        $detail = $this->get(route('assets.show', $asset->id))->assertOk();
        $this->assertSame($number, $this->props($detail)['asset']['asset_number']);
        $this->assertSame(['change_status' => true, 'manage_child_items' => true, 'print_sticker' => true, 'edit' => true, 'move' => true, 'lend' => true, 'return_loan' => true, 'grant' => true, 'manage_maintenance_schedule' => true, 'record_maintenance' => true], $this->props($detail)['can']);
        $check('index+show');

        // BR-122: draft massal yang menggantung tidak menambah daftar maupun hitungan per biji.
        $pieceCountBefore = $this->props($detail)['piece_count'];
        $this->post(route('assets.drafts.store'), $this->draftInput($this->sy, $item, [
            'quantity' => '5',
            'bulk_units' => array_fill(0, 5, ['serial_number' => '', 'location_id' => '']),
        ]))->assertSessionHasNoErrors();
        $this->assertSame(1, AssetDraft::query()->withoutGlobalScopes()->count());
        $this->getScreen(route('assets.index'))->assertInertia(fn (Assert $page) => $page
            ->where('assets.total', 1)->where('draft_count', 1));
        $this->assertSame($pieceCountBefore, $this->props($this->get(route('assets.show', $asset->id)))['piece_count']);
        $this->post(route('scan.resolve'), ['code' => 'SY-'.$kode.'-000002-'.self::YEAR])->assertSessionHasErrors('code');
        $check('draft menggantung');

        // 6. Edit Aset: merek dan catatan; nilai dan nomor tidak tersentuh.
        $this->get(route('assets.edit', $asset->id))->assertOk();
        $this->post(route('assets.update', $asset->id), $this->editPayload($asset->id, ['brand' => 'Chitose Baru', 'name_note' => 'Catatan lapangan']))
            ->assertSessionHasNoErrors()->assertRedirect(route('assets.show', $asset->id));
        $this->assertSame('Chitose Baru', $this->assetRow($asset->id)->brand);
        $this->assertSame('Catatan lapangan', $this->assetRow($asset->id)->name_note);
        $check('update');

        // 7. Ubah status manual: Rusak Ringan + catatan -> satu baris riwayat baru.
        $this->post(route('assets.status.store', $asset->id), [
            'status_id' => $this->statusOf('RUSAK_RINGAN')->id,
            'note' => 'Kaki kursi goyang',
        ])->assertSessionHasNoErrors()->assertRedirect(route('assets.show', $asset->id));
        $this->assertSame('RUSAK_RINGAN', $this->assetRow($asset->id)->status->code);
        $this->assertCount(count($statusHistory) + 1, $this->statusHistoryOf($asset->id));
        $check('status');
        $this->assertSame('Kaki kursi goyang', collect($this->statusHistoryOf($asset->id))->last()['note']);

        // 8. Item Anak Tipe A: tambah lalu tuntaskan.
        $this->post(route('assets.child-items.store', $asset->id), $this->typeADefinition())
            ->assertSessionHasNoErrors()->assertRedirect(route('assets.show', $asset->id));
        $itemA = AssetChildItem::query()->withoutGlobalScopes()->where('asset_id', $asset->id)->where('type', ChildItemType::A)->sole();
        $check('child A store');

        $this->getJson(route('assets.child-items.settlements.preview', [$asset->id, $itemA->id, 'paid_date' => '2026-03-25']))
            ->assertOk();
        $this->post(route('assets.child-items.settlements.store', [$asset->id, $itemA->id]), [
            'period_due_date' => '2026-03-17',
            'paid_date' => '2026-03-25',
            'cost' => '250000.50',
            'note' => 'Lunas',
        ])->assertSessionHasNoErrors();
        $this->assertSame('2027-03-17', $itemA->fresh()->next_due_date->toDateString());
        $this->assertCount(count($childHistory) + 1, $this->childHistoryOf($asset->id));
        $check('child A settle');

        // 9. Item Anak Tipe B: tambah lalu ubah status; aset tidak tersentuh sama sekali.
        $this->post(route('assets.child-items.store', $asset->id), $this->typeBDefinition())
            ->assertSessionHasNoErrors();
        $itemB = AssetChildItem::query()->withoutGlobalScopes()->where('asset_id', $asset->id)->where('type', ChildItemType::B)->sole();
        $check('child B store');

        $this->post(route('assets.child-items.status.store', [$asset->id, $itemB->id]), [
            'status_id' => $this->statusOf('RUSAK_RINGAN')->id,
            'expected_status_id' => $itemB->master_status_id,
            'note' => 'Bocor',
        ])->assertSessionHasNoErrors();
        $this->assertSame($this->statusOf('RUSAK_RINGAN')->id, $itemB->fresh()->master_status_id);
        $check('child B status');
        $this->assertSame('RUSAK_RINGAN', $this->assetRow($asset->id)->status->code, 'Status komponen tidak boleh menggeser status aset (BR-67).');

        // 10. Stiker: tampil lalu dicatat.
        $this->get(route('assets.stickers.index', ['ids' => [$asset->id]]))->assertInertia(fn (Assert $page) => $page
            ->component('assets/stickers')
            ->where('assets.0.asset_number', $number)
            ->where('assets.0.print_count', 0));
        $this->postJson(route('assets.stickers.record'), ['asset_ids' => [$asset->id], 'size_cm' => 4])
            ->assertOk()->assertJson(['recorded' => 1]);
        $this->assertSame(1, AssetStickerPrint::query()->withoutGlobalScopes()->where('asset_id', $asset->id)->count());
        $check('stiker');

        // 11. Scan: nomor huruf kecil -> kartu; URL ruangan -> halaman ruangan.
        $this->post(route('scan.resolve'), ['code' => strtolower($number)])
            ->assertRedirect(route('scan.assets.show', $asset->id));
        $this->get(route('scan.assets.show', $asset->id))->assertInertia(fn (Assert $page) => $page
            ->component('scan/index')
            ->where('result.asset_number', $number)
            ->where('result.status.name', 'Rusak Ringan')
            ->where('result.can.change_status', true));

        $room = $this->roomOf($this->sy);
        $this->post(route('scan.resolve'), ['code' => "https://contoh.test/qr/ruangan/{$room->id}"])
            ->assertRedirect(route('qr.rooms.show', $room->id));
        $this->get(route('qr.rooms.show', $room->id))->assertOk();
        $check('scan');
    }

    // =============================================================================
    // T2 -- Penomoran lintas jalur
    // =============================================================================

    public function test_t2_numbering_is_continuous_across_single_bulk_import_and_failed_finalization(): void
    {
        $admin = $this->userWithSeededRole('admin', [$this->sy]);
        $this->signIn($admin, $this->sy);
        $kode = $this->seededSub()->parent->code;
        $item = $this->ensureItem($this->sy, 'Kursi Lipat Besi');

        // Jalur tunggal -> 000001.
        $single = $this->recordAsset($this->sy);
        $this->assertSame("SY-{$kode}-000001-".self::YEAR, $single->asset_number);

        // Massal 3 unit -> 000002..000004.
        $second = Location::factory()->room($this->roomOf($this->sy)->parent)->create();
        $this->post(route('assets.drafts.store'), $this->draftInput($this->sy, $item, [
            'quantity' => '3',
            'purchase_price' => '500000',
            'other_costs' => '100000',
            'bulk_units' => [
                ['serial_number' => 'SN-A', 'location_id' => ''],
                ['serial_number' => '', 'location_id' => $second->id],
                ['serial_number' => 'SN-C', 'location_id' => ''],
            ],
        ]))->assertSessionHasNoErrors();
        $this->post(route('assets.drafts.finalize.store', $this->latestDraft($this->sy)->id))->assertSessionHasNoErrors();

        // Impor Excel: 2 baris lolos, 1 gagal -> 000005..000006.
        $file = $this->importFile($item, [
            $this->importRow($item, ['serial' => 'IMP-1']),
            $this->importRow($item, ['serial' => 'IMP-2']),
            $this->importRow($item, ['item' => 'Barang Yang Tidak Ada']),
        ]);
        $upload = $this->post(route('assets.import.upload'), ['file' => $file])->assertOk()->json();
        $summary = $this->post(route('assets.import.validate', $upload['session']), ['mapping' => []])->assertOk()->json('summary');
        $this->assertSame(['total' => 3, 'passed' => 2, 'failed' => 1], $summary);
        $this->post(route('assets.import.confirm', $upload['session']))->assertSessionHasNoErrors();

        $numbers = fn (): array => Asset::query()->withoutGlobalScopes()->where('tenant_id', $this->sy->id)
            ->orderBy('asset_number')->pluck('asset_number')->all();
        $expected = fn (int $last): array => array_map(
            fn (int $n): string => sprintf('SY-%s-%06d-%d', $kode, $n, self::YEAR),
            range(1, $last),
        );
        $this->assertSame($expected(6), $numbers(), 'Deret nomor harus utuh 1..6 tanpa ganda dan tanpa lubang.');
        $this->assertSame(1, ImportBatch::query()->withoutGlobalScopes()->count());
        $this->assertSame(
            2,
            Asset::query()->withoutGlobalScopes()->where('imported_without_photo', true)->count(),
            'Hanya dua baris impor yang menjadi aset, bertanda imported_without_photo.',
        );
        $imported = Asset::query()->withoutGlobalScopes()->where('imported_without_photo', true)->orderBy('asset_number')->pluck('asset_number')->all();
        $this->assertSame(array_slice($expected(6), 4, 2), $imported);

        // Draft yang gagal finalisasi (tahun di bawah 1950) tidak memakan nomor.
        $this->post(route('assets.drafts.store'), $this->draftInput($this->sy, $item, ['acquired_year' => '1949']))->assertSessionHasNoErrors();
        $bad = $this->latestDraft($this->sy);
        $this->postJson(route('assets.drafts.finalize.store', $bad->id))->assertUnprocessable()->assertJsonValidationErrors('acquired_year');
        $this->assertSame($expected(6), $numbers(), 'Finalisasi gagal tidak boleh memakai nomor.');
        $this->assertSame(6, $this->lastCounter($this->sy, $item));
        $this->assertSame(1, AssetDraft::query()->withoutGlobalScopes()->count(), 'Draft yang gagal tetap ada.');

        // Finalisasi sah berikutnya mendapat 000007, bukan 000008.
        $this->post(route('assets.drafts.update', $bad->id), $this->draftInput($this->sy, $item))->assertSessionHasNoErrors();
        $this->post(route('assets.drafts.finalize.store', $bad->id))->assertSessionHasNoErrors();
        $this->assertSame($expected(7), $numbers());
        $this->assertSame(7, $this->lastCounter($this->sy, $item));
    }

    private function lastCounter(Tenant $tenant, MasterItem $item): int
    {
        $parentId = $item->category->parent_id;

        return (int) AssetNumberCounter::query()->withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)->where('master_category_id', $parentId)->value('last_number');
    }

    /**
     * Baris impor sesuai kolom templat 4.3b (A..Q).
     *
     * @param  array{item?: string, serial?: string}  $overrides
     * @return list<mixed>
     */
    private function importRow(MasterItem $item, array $overrides = []): array
    {
        $room = $this->roomOf($this->sy);

        return [
            $overrides['item'] ?? $item->name, 'Chitose', 'CH-200', $overrides['serial'] ?? 'SN-001',
            "{$room->room_number} · {$room->name}", $this->divisionOf($this->sy)->name,
            'Benda Sendiri', 'Pembelian', 'NOTA-001', null, $this->supplier()->name, null,
            12, 3, self::YEAR, 1500000, 25000.5,
        ];
    }

    /**
     * Templat asli (kelas produksi) diisi baris uji lalu disimpan sebagai unggahan .xlsx.
     *
     * @param  list<list<mixed>>  $rows
     */
    private function importFile(MasterItem $item, array $rows): UploadedFile
    {
        app(TenantContext::class)->set($this->sy, remember: false);
        $spreadsheet = (new AssetImportTemplateBuilder)->build(app(AssetWizardOptions::class)->toArray());
        $sheet = $this->sheetOf($spreadsheet, $item->master_category_id);

        // Tiap sheet membawa satu baris contoh yang tetap divalidasi (4.3b); pengguna
        // menghapusnya, jadi sheet yang tidak dipakai dikosongkan di sini.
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

        $base = tempnam(sys_get_temp_dir(), 'fase4-impor-');
        $path = $base.'.xlsx';
        $this->tempFiles[] = $base;
        $this->tempFiles[] = $path;
        (new Xlsx($spreadsheet))->save($path);
        app(TenantContext::class)->forget(remember: false);

        return new UploadedFile($path, 'impor.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function sheetOf(Spreadsheet $spreadsheet, string $subcategoryId): Worksheet
    {
        foreach ($spreadsheet->getAllSheets() as $sheet) {
            if (trim((string) $sheet->getCell('DZ1')->getValue()) === $subcategoryId) {
                return $sheet;
            }
        }

        throw new \RuntimeException('Sheet Sub-kategori tidak ditemukan di templat.');
    }

    // =============================================================================
    // T3 -- Isolasi tiga tenant
    // =============================================================================

    public function test_t3_three_tenants_are_isolated_in_every_door(): void
    {
        $user = $this->userWithSeededRole('inventaris', [$this->sy, $this->jp]);
        $this->signIn($user, $this->sy);

        // SY: dua aset (deret SY sudah sampai 000002). JP: aset pertama.
        $syAsset = $this->recordAsset($this->sy);
        $this->recordAsset($this->sy, 'Kursi Tamu');
        $kode = $this->seededSub()->parent->code;

        $this->selectTenant($this->jp);
        $jpAsset = $this->recordAsset($this->jp);
        $this->post(route('assets.child-items.store', $jpAsset->id), $this->typeADefinition())->assertSessionHasNoErrors();
        $this->post(route('assets.child-items.store', $jpAsset->id), $this->typeBDefinition())->assertSessionHasNoErrors();
        $jpA = AssetChildItem::query()->withoutGlobalScopes()->where('asset_id', $jpAsset->id)->where('type', ChildItemType::A)->sole();
        $jpB = AssetChildItem::query()->withoutGlobalScopes()->where('asset_id', $jpAsset->id)->where('type', ChildItemType::B)->sole();
        $jpRoom = $this->roomOf($this->jp);

        // BR-13: deret JP mulai dari 000001 walau SY sudah dua.
        $this->assertSame("JP-{$kode}-000001-".self::YEAR, $jpAsset->asset_number);
        $this->assertSame("SY-{$kode}-000001-".self::YEAR, $syAsset->asset_number);

        // AG: aset ada, tetapi pengguna ini tidak punya role di sana.
        $agAsset = $this->assetOf($this->ag, $this->itemIn($this->ag, $this->seededSub()), ['master_status_id' => $this->statusOf('BAIK')->id]);

        // JP aktif: hanya aset JP.
        $this->getScreen(route('assets.index'))->assertInertia(fn (Assert $page) => $page
            ->where('assets.total', 1)->where('assets.data.0.asset_number', $jpAsset->asset_number));

        // Kembali ke SY: aset SY terlihat, aset JP/AG tidak.
        $this->selectTenant($this->sy);
        $this->getScreen(route('assets.index'))->assertInertia(fn (Assert $page) => $page
            ->where('assets.total', 2)
            ->where('assets.data', fn ($rows) => collect($rows)->every(fn ($row) => str_starts_with($row['asset_number'], 'SY-'))));

        foreach ([$jpAsset, $agAsset] as $foreign) {
            $this->get(route('assets.show', $foreign->id))->assertNotFound();
            $this->get(route('assets.edit', $foreign->id))->assertNotFound();
            $this->postJson(route('assets.update', $foreign->id), [])->assertNotFound();
            $this->postJson(route('assets.status.store', $foreign->id), ['status_id' => $this->statusOf('RUSAK_RINGAN')->id, 'note' => 'x'])->assertNotFound();
            $this->postJson(route('assets.child-items.store', $foreign->id), $this->typeADefinition())->assertNotFound();
            $this->get(route('scan.assets.show', $foreign->id))->assertNotFound();
            $this->getJson(route('assets.stickers.index', ['ids' => [$foreign->id]]))->assertNotFound();
            $this->postJson(route('assets.stickers.record'), ['asset_ids' => [$foreign->id], 'size_cm' => 4])->assertNotFound();
        }

        // Item Anak tenant lain: lewat aset sendiri maupun aset pemiliknya -> 404.
        foreach ([[$jpAsset->id, $jpA], [$syAsset->id, $jpA], [$jpAsset->id, $jpB]] as [$assetId, $child]) {
            $this->patchJson(route('assets.child-items.update', [$assetId, $child->id]), ['name' => 'X'])->assertNotFound();
            $this->postJson(route('assets.child-items.settlements.store', [$assetId, $child->id]), ['period_due_date' => '2026-03-17', 'paid_date' => '2026-03-25'])->assertNotFound();
            $this->getJson(route('assets.child-items.settlements.preview', [$assetId, $child->id, 'paid_date' => '2026-03-25']))->assertNotFound();
            $this->postJson(route('assets.child-items.status.store', [$assetId, $child->id]), [
                'status_id' => $this->statusOf('RUSAK_RINGAN')->id, 'expected_status_id' => $this->statusOf('BAIK')->id, 'note' => 'x',
            ])->assertNotFound();
        }

        // Scan: nomor tenant lain identik dengan nomor yang tidak ada.
        $missing = $this->post(route('scan.resolve'), ['code' => "SY-{$kode}-999999-".self::YEAR])->assertSessionHasErrors('code');
        $missingMessage = session('errors')->get('code');
        $leaky = $this->post(route('scan.resolve'), ['code' => $jpAsset->asset_number])->assertSessionHasErrors('code');
        $leakyMessage = session('errors')->get('code');

        $this->assertSame($missing->getStatusCode(), $leaky->getStatusCode());
        $this->assertSame($missing->headers->get('Location'), $leaky->headers->get('Location'));
        $this->assertSame($missingMessage, $leakyMessage);
        $this->assertSame([__('ui.asset_scan.errors.asset_not_found')], $leakyMessage);
        $leaky->assertRedirect(route('scan.index'));

        // Ruangan tenant lain: 404 langsung (keputusan pemilik, menutup C27; G-68) dan lewat scan.
        $this->get(route('qr.rooms.show', $jpRoom->id))->assertNotFound();
        $this->post(route('scan.resolve'), ['code' => "https://contoh.test/qr/ruangan/{$jpRoom->id}"])
            ->assertRedirect(route('scan.index'))
            ->assertSessionHasErrors(['code' => __('ui.asset_scan.errors.room_not_found')]);
        $this->get(route('qr.rooms.show', $this->roomOf($this->sy)->id))->assertOk();

        // Pindah ke JP: aset JP terlihat, aset SY tidak.
        $this->selectTenant($this->jp);
        $this->get(route('assets.show', $jpAsset->id))->assertOk();
        $this->get(route('assets.show', $syAsset->id))->assertNotFound();
        $this->get(route('qr.rooms.show', $jpRoom->id))->assertOk();

        // AG tanpa role: 403 dan konteks tidak berpindah.
        $this->post(route('tenant.selection.store'), ['tenant_id' => $this->ag->id])->assertForbidden();
        $this->assertSame($this->jp->id, session(TenantContext::SESSION_KEY));
        $this->get(route('assets.show', $agAsset->id))->assertNotFound();
    }

    // =============================================================================
    // T4 -- Wewenang tujuh role dari matriks seed
    // =============================================================================

    /**
     * Kelompok wewenang yang dipegang tiap role di matriks seed (PRD-10,
     * `RolePermissionSeeder`): wizard = asset.manage + asset.bulk-draft;
     * item_type = master.item-type.create; import = asset.import-excel;
     * stickers/edit = asset.manage; status = asset.status.update-outside-audit;
     * child = asset.child-item.manage; scan = asset.scan-qr; view = asset.view.
     *
     * Yang diuji adalah pintu-pintu yang terdaftar di `$probes` (Draft, Impor,
     * Stiker, Edit, Status, Item Anak, Scan, Detail), bukan setiap rute. Yang
     * sengaja tidak diuji: `assets.invoice.*` (pembaca nota, bergantung layanan
     * luar) dan `assets.wizard-partners.store` (BR-152, hanya Admin SY).
     *
     * @return array<string, array{0: list<string>}>
     */
    public static function roleMatrix(): array
    {
        $manager = ['wizard', 'stickers', 'edit', 'status', 'child', 'scan', 'view'];

        return [
            'admin' => [['admin', ...$manager, 'item_type', 'import']],
            'inventaris' => [['inventaris', ...$manager, 'item_type']],
            'sarpras' => [['sarpras', ...$manager]],
            'auditor' => [['auditor', 'scan', 'view']],
            'bendahara' => [['bendahara', 'view']],
            'sekretariat' => [['sekretariat', 'view']],
            'romo' => [['romo', 'view']],
        ];
    }

    /**
     * @param  list<string>  $spec  kode role diikuti kelompok yang diizinkan
     */
    #[DataProvider('roleMatrix')]
    public function test_t4_each_seeded_role_gets_the_probed_doors_of_its_matrix(array $spec): void
    {
        $roleCode = array_shift($spec);
        $allowed = $spec;

        $user = $this->userWithSeededRole($roleCode, [$this->sy]);
        $this->signIn($user, $this->sy);

        $asset = $this->assetOf($this->sy, $this->itemIn($this->sy, $this->seededSub()), ['master_status_id' => $this->statusOf('BAIK')->id]);
        $draft = AssetDraft::factory()->create(['tenant_id' => $this->sy->id, 'created_by' => $user->id]);
        $childA = AssetChildItem::factory()->typeA()->create(['asset_id' => $asset->id]);
        $childB = AssetChildItem::factory()->typeB()->create([
            'asset_id' => $asset->id,
            'master_unit_id' => MasterUnit::query()->firstOrFail()->id,
            'master_status_id' => $this->statusOf('BAIK')->id,
        ]);
        $sub = $this->seededSub();
        $json = ['Accept' => 'application/json'];

        /** @var list<array{0: string, 1: string, 2: string, 3: string, 4: array<string, mixed>}> $probes grup, label, metode, url, isi */
        $probes = [
            ['view', 'assets.index', 'GET', route('assets.index'), []],
            ['view', 'assets.show', 'GET', route('assets.show', $asset->id), []],
            ['wizard', 'assets.create', 'GET', route('assets.create'), []],
            ['wizard', 'assets.bulk.create', 'GET', route('assets.bulk.create'), []],
            ['wizard', 'assets.drafts.index', 'GET', route('assets.drafts.index'), []],
            ['wizard', 'assets.drafts.edit', 'GET', route('assets.drafts.edit', $draft->id), []],
            ['wizard', 'assets.drafts.finalize.show', 'GET', route('assets.drafts.finalize.show', $draft->id), []],
            ['wizard', 'assets.drafts.update', 'POST', route('assets.drafts.update', $draft->id), []],
            ['wizard', 'assets.drafts.finalize.store', 'POST', route('assets.drafts.finalize.store', $draft->id), []],
            ['wizard', 'assets.drafts.store', 'POST', route('assets.drafts.store'), []],
            ['wizard', 'assets.drafts.destroy', 'DELETE', route('assets.drafts.destroy', $draft->id), []],
            ['item_type', 'assets.wizard-items.store', 'POST', route('assets.wizard-items.store', $sub->id), ['name' => 'Jenis Uji Wewenang']],
            ['import', 'assets.import.index', 'GET', route('assets.import.index'), []],
            ['import', 'assets.import.template', 'GET', route('assets.import.template'), []],
            ['import', 'assets.import.upload', 'POST', route('assets.import.upload'), []],
            ['import', 'assets.import.validate', 'POST', route('assets.import.validate', self::UNKNOWN_IMPORT_SESSION), []],
            ['import', 'assets.import.confirm', 'POST', route('assets.import.confirm', self::UNKNOWN_IMPORT_SESSION), []],
            ['import', 'assets.import.destroy', 'DELETE', route('assets.import.destroy', self::UNKNOWN_IMPORT_SESSION), []],
            ['stickers', 'assets.stickers.index', 'GET', route('assets.stickers.index', ['ids' => [$asset->id]]), []],
            ['stickers', 'assets.stickers.record', 'POST', route('assets.stickers.record'), ['asset_ids' => [$asset->id], 'size_cm' => 4]],
            ['edit', 'assets.edit', 'GET', route('assets.edit', $asset->id), []],
            ['edit', 'assets.update', 'POST', route('assets.update', $asset->id), []],
            ['status', 'assets.status.store', 'POST', route('assets.status.store', $asset->id), ['status_id' => $this->statusOf('RUSAK_RINGAN')->id, 'note' => 'Uji']],
            ['child', 'assets.child-items.store', 'POST', route('assets.child-items.store', $asset->id), $this->typeADefinition(['name' => 'Pajak'])],
            ['child', 'assets.child-items.update', 'PATCH', route('assets.child-items.update', [$asset->id, $childA->id]), ['name' => 'STNK Baru']],
            ['child', 'assets.child-items.settlements.preview', 'GET', route('assets.child-items.settlements.preview', [$asset->id, $childA->id, 'paid_date' => '2026-03-25']), []],
            ['child', 'assets.child-items.settlements.store', 'POST', route('assets.child-items.settlements.store', [$asset->id, $childA->id]), ['period_due_date' => '2026-03-17', 'paid_date' => '2026-03-25']],
            ['child', 'assets.child-items.status.store', 'POST', route('assets.child-items.status.store', [$asset->id, $childB->id]), ['status_id' => $this->statusOf('RUSAK_RINGAN')->id, 'expected_status_id' => $this->statusOf('BAIK')->id, 'note' => 'Uji']],
            ['scan', 'scan.index', 'GET', route('scan.index'), []],
            ['scan', 'scan.resolve', 'POST', route('scan.resolve'), ['code' => $asset->asset_number]],
            ['scan', 'scan.assets.show', 'GET', route('scan.assets.show', $asset->id), []],
        ];

        $mismatches = [];

        foreach ($probes as [$group, $label, $method, $url, $payload]) {
            $response = $this->call($method, $url, $payload, [], [], $this->transformHeadersToServerVars($json));
            $status = $response->getStatusCode();
            $permitted = in_array($group, $allowed, true);
            // Pemegang kapabilitas tidak boleh ditolak (401/403) dan tidak boleh galat server (5xx).
            // 404 juga dianggap penolakan, kecuali pintu sesi impor yang sengaja diberi sesi tak dikenal.
            $notFoundIsExpected = in_array($label, ['assets.import.validate', 'assets.import.confirm', 'assets.import.destroy'], true);
            $ok = $permitted
                ? ! in_array($status, [401, 403], true) && $status < 500 && ($status !== 404 || $notFoundIsExpected)
                : $status === 403;

            if (! $ok) {
                $mismatches[] = "{$roleCode}: {$label} [{$group}] "
                    .($permitted ? 'seharusnya lolos' : 'seharusnya 403').", dapat {$status}";
            }
        }

        $this->assertSame([], $mismatches, implode("\n", $mismatches));

        // Detail: tombol hanya bagi pemegang kapabilitas; Bendahara baca saja.
        $manages = in_array('edit', $allowed, true);
        $detail = $this->get(route('assets.show', $asset->id))->assertOk();
        $this->assertSame([
            'change_status' => in_array('status', $allowed, true),
            'manage_child_items' => in_array('child', $allowed, true),
            'print_sticker' => in_array('stickers', $allowed, true),
            'edit' => $manages,
            // asset.move dipegang kelompok role yang sama dengan asset.manage (Admin, Inventaris, Sie Sarpras).
            'move' => $manages,
            // asset.loan.record: kelompok role yang sama (Admin, Inventaris, Sie Sarpras), 5.4b.
            'lend' => $manages,
            'return_loan' => $manages,
            // asset.grant.inter-tenant: hanya Admin dan Inventaris (5.6a); Sie Sarpras tidak mengajukan hibah.
            'grant' => in_array($roleCode, ['admin', 'inventaris'], true),
            // asset.manage: kelompok role yang sama (Admin, Inventaris, Sie Sarpras), 6.2a.
            'manage_maintenance_schedule' => $manages,
            // maintenance.record-without-vendor DAN maintenance.view: kelompok role yang sama, 6.3a.
            'record_maintenance' => $manages,
        ], $this->props($detail)['can'], "can.* Detail untuk role {$roleCode}");

        // Daftar: tombol Catat/Stiker mengikuti asset.manage.
        $this->getScreen(route('assets.index'))->assertInertia(fn (Assert $page) => $page
            ->where('can.create', $manages)->where('can.print_sticker', $manages)->where('can.move_bulk', $manages));

        // Menu Scan ada hanya bagi pemegang asset.scan-qr.
        $menu = array_column($this->props($this->get(route('dashboard')))['shell']['menu'], 'key');
        $this->assertSame(in_array('scan', $allowed, true), in_array('scan', $menu, true));
    }

    // =============================================================================
    // T5 -- Status milik proses mengunci semua pintu
    // =============================================================================

    public function test_t5_a_process_owned_status_locks_every_door_while_values_stay_put(): void
    {
        $admin = $this->userWithSeededRole('admin', [$this->sy]);
        $this->signIn($admin, $this->sy);

        $asset = $this->recordAsset($this->sy);
        $this->post(route('assets.child-items.store', $asset->id), $this->typeADefinition())->assertSessionHasNoErrors();
        $this->post(route('assets.child-items.store', $asset->id), $this->typeBDefinition())->assertSessionHasNoErrors();
        $itemA = AssetChildItem::query()->withoutGlobalScopes()->where('asset_id', $asset->id)->where('type', ChildItemType::A)->sole();
        $itemB = AssetChildItem::query()->withoutGlobalScopes()->where('asset_id', $asset->id)->where('type', ChildItemType::B)->sole();

        $this->holdByProcess($asset, 'DIHAPUS', $admin);
        $this->assertSame('DIHAPUS', $this->assetRow($asset->id)->status->code);

        $baseline = $this->invariantsOf($asset->id);
        $statusHistory = $this->statusHistoryOf($asset->id);
        $childHistory = $this->childHistoryOf($asset->id);
        $childRowsBefore = AssetChildItem::query()->withoutGlobalScopes()->where('asset_id', $asset->id)->count();
        $blockedItemB = $itemB->fresh()->master_status_id;

        // Ubah status manual dari aset yang dipegang proses: 422.
        $this->postJson(route('assets.status.store', $asset->id), ['status_id' => $this->statusOf('BAIK')->id, 'note' => 'Coba'])
            ->assertUnprocessable()->assertJsonValidationErrors('status_id');

        // Edit: hanya keterangan (G-24).
        $other = Division::query()->withoutGlobalScopes()->where('tenant_id', $this->sy->id)->where('name', 'Admin')->firstOrFail();
        $this->postJson(route('assets.update', $asset->id), $this->editPayload($asset->id, ['division_id' => $other->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('division_id');
        $this->postJson(route('assets.update', $asset->id), $this->editPayload($asset->id, ['acquired_year' => 2020]))
            ->assertUnprocessable()->assertJsonValidationErrors('acquired_year');
        $this->postJson(route('assets.update', $asset->id), $this->editPayload($asset->id, ['brand' => 'Hanya Keterangan']))
            ->assertRedirect(route('assets.show', $asset->id));
        $this->assertSame('Hanya Keterangan', $this->assetRow($asset->id)->brand);

        // Item Anak A dan B: tambah, tuntaskan, ubah status -> 422 (G-33).
        $this->postJson(route('assets.child-items.store', $asset->id), $this->typeADefinition(['name' => 'Pajak']))
            ->assertUnprocessable()->assertJsonValidationErrors('asset');
        $this->postJson(route('assets.child-items.store', $asset->id), $this->typeBDefinition(['name' => 'Ban Cadangan']))
            ->assertUnprocessable()->assertJsonValidationErrors('asset');
        $this->postJson(route('assets.child-items.settlements.store', [$asset->id, $itemA->id]), [
            'period_due_date' => '2026-03-17', 'paid_date' => '2026-03-25',
        ])->assertUnprocessable()->assertJsonValidationErrors('asset');
        $this->postJson(route('assets.child-items.status.store', [$asset->id, $itemB->id]), [
            'status_id' => $this->statusOf('RUSAK_RINGAN')->id, 'expected_status_id' => $blockedItemB, 'note' => 'Coba',
        ])->assertUnprocessable()->assertJsonValidationErrors('asset');

        $this->assertSame($childRowsBefore, AssetChildItem::query()->withoutGlobalScopes()->where('asset_id', $asset->id)->count());
        $this->assertSame($blockedItemB, $itemB->fresh()->master_status_id);
        $this->assertNull($itemA->fresh()->paid_date);

        // Kartu scan dan Detail menyampaikan alasan terkunci.
        $card = $this->props($this->get(route('scan.assets.show', $asset->id))->assertOk())['result'];
        $this->assertSame(__('validation.custom.status_id.owned_by_process_source'), $card['change_status_blocked_reason']);
        $this->assertSame([], $card['changeable_statuses']);

        $detail = $this->props($this->get(route('assets.show', $asset->id))->assertOk());
        $this->assertSame(__('validation.custom.status_id.owned_by_process_source'), $detail['change_status_blocked_reason']);
        $this->assertSame([], $detail['changeable_statuses']);
        $this->assertSame(__('validation.custom.child_item.asset_locked'), $detail['child_items_locked_reason']);
        $this->assertNull($detail['child_item_b_options']);

        // Nomor, nilai, dan riwayat tidak bergeser sedikit pun.
        $this->assertSame($baseline, $this->invariantsOf($asset->id));
        $this->assertSame($statusHistory, $this->statusHistoryOf($asset->id), 'Tidak ada riwayat status baru dari pintu yang terkunci.');
        $this->assertSame($childHistory, $this->childHistoryOf($asset->id));
    }

    // =============================================================================
    // T6 -- Master yang dipakai tidak bisa dibuang lewat HTTP
    // =============================================================================

    public function test_t6_used_masters_cannot_be_discarded_over_http_and_unused_ones_can(): void
    {
        $admin = $this->userWithSeededRole('admin', [$this->sy]);
        $this->signIn($admin, $this->sy);

        $asset = $this->recordAsset($this->sy);
        $room = $this->roomOf($this->sy);
        $liturgi = $this->divisionOf($this->sy, 'Liturgi');
        $kosong = $this->divisionOf($this->sy, 'Admin');
        $item = $this->itemOf($this->sy, 'Kursi Lipat Besi');
        $sub = $this->seededSub();
        $parent = $sub->parent;
        $baik = $this->statusOf('BAIK');

        $discard = fn (string $route, array $ids): TestResponse => $this->delete(route($route), ['ids' => $ids]);
        $isDiscarded = fn (string $class, string $id): bool => $class::query()->withoutGlobalScopes()->withTrashed()->findOrFail($id)->deleted_at !== null;

        // Divisi: yang dipakai tertahan, yang tidak dipakai terbuang.
        $discard('master-data.divisions.destroy', [$liturgi->id])->assertSessionHasNoErrors();
        $this->assertFalse($isDiscarded(Division::class, $liturgi->id), 'Divisi yang dipakai aset tidak boleh terbuang (BR-09).');
        $this->assertSame('warning', session('inertia.flash_data.toast.type'));

        $discard('master-data.divisions.destroy', [$kosong->id]);
        $this->assertTrue($isDiscarded(Division::class, $kosong->id));
        $this->assertSame('success', session('inertia.flash_data.toast.type'));

        // Buang massal: sebagian terbuang, sebagian tertahan.
        $spare = Division::factory()->create(['tenant_id' => $this->sy->id, 'name' => 'Cadangan']);
        $discard('master-data.divisions.destroy', [$liturgi->id, $spare->id]);
        $this->assertFalse($isDiscarded(Division::class, $liturgi->id));
        $this->assertTrue($isDiscarded(Division::class, $spare->id));
        $this->assertSame('warning', session('inertia.flash_data.toast.type'));

        // Lokasi Utama yang masih punya Ruangan tertahan oleh isUsedByOtherMasters(), bukan oleh aset.
        // Pemakaian Ruangan oleh aset diuji di tingkat provider (AssetUsageProviderTest) karena
        // belum ada rute buang Ruangan yang bisa dipanggil lewat HTTP.
        $discard('master-data.main-locations.destroy', [$room->parent_id]);
        $this->assertFalse($isDiscarded(Location::class, $room->parent_id), 'Lokasi Utama yang masih punya Ruangan tertahan (antar-master), bukan karena aset.');

        // Jenis Barang: yang dipakai tertahan; yang kosong terbuang.
        $unusedItem = $this->ensureItem($this->sy, 'Kursi Cadangan');
        $discard('master-data.items.destroy', [$item->id]);
        $this->assertFalse($isDiscarded(MasterItem::class, $item->id));
        $discard('master-data.items.destroy', [$unusedItem->id]);
        $this->assertTrue($isDiscarded(MasterItem::class, $unusedItem->id));

        // Status: Baik tertahan karena status bawaan (is_system), bukan karena dipakai aset;
        // status buatan Admin yang dipakai aset tertahan, yang menganggur terbuang.
        $discard('master-data.statuses.destroy', [$baik->id]);
        $this->assertFalse($isDiscarded(MasterStatus::class, $baik->id), 'Status bawaan tidak boleh dibuang.');

        $custom = MasterStatus::factory()->create(['code' => 'KUSTOM_UJI', 'name' => 'Perlu Cat Ulang', 'is_system' => false]);
        $idle = MasterStatus::factory()->create(['code' => 'MENGANGGUR_UJI', 'name' => 'Menganggur', 'is_system' => false]);
        $this->post(route('assets.status.store', $asset->id), ['status_id' => $custom->id, 'note' => 'Pakai status kustom'])
            ->assertSessionHasNoErrors();
        $discard('master-data.statuses.destroy', [$custom->id]);
        $this->assertFalse($isDiscarded(MasterStatus::class, $custom->id), 'Status bukan-bawaan yang dipakai aset tertahan.');
        $discard('master-data.statuses.destroy', [$idle->id]);
        $this->assertTrue($isDiscarded(MasterStatus::class, $idle->id));

        // Kategori Induk terkunci kodenya setelah ada aset (BR-03) dan terbaca di index.
        $categories = $this->props($this->get(route('master-data.categories.index')))['categories'];
        $row = collect($categories)->firstWhere('id', $parent->id);
        $this->assertTrue($row['code_locked']);
        $this->assertFalse(collect($categories)->contains(fn (array $c): bool => $c['id'] !== $parent->id && $c['code_locked']), 'Hanya Kategori Induk yang dipakai yang terkunci.');

        // Master bersama yang HANYA dipakai aset/komponen tenant lain tetap tertahan bila dibuang dari SY
        // (G-46): pemakaian dibaca lintas tenant, bukan lewat scope tenant aktif.
        // (a) Satuan yang tidak dirujuk kategori mana pun, hanya dipakai komponen Tipe B aset JP.
        // (b) Status bukan-bawaan yang hanya dipakai aset JP.
        $unit = MasterUnit::factory()->create();
        $onlyJpStatus = MasterStatus::factory()->create(['code' => 'HANYA_JP_UJI', 'name' => 'Hanya Dipakai JP', 'is_system' => false]);
        $jpAsset = $this->assetOf($this->jp, null, ['master_status_id' => $onlyJpStatus->id]);
        $this->componentOn($jpAsset, $unit, $baik);

        app(TenantContext::class)->set($this->sy, remember: false);
        $this->assertSame(1, Asset::query()->count(), 'Dari SY hanya aset SY yang tampak; aset JP di luar scope tenant.');
        app(TenantContext::class)->forget(remember: false);

        $discard('master-data.units.destroy', [$unit->id]);
        $this->assertFalse($isDiscarded(MasterUnit::class, $unit->id), 'Satuan yang hanya dipakai komponen aset JP tertahan dari SY.');
        $discard('master-data.statuses.destroy', [$onlyJpStatus->id]);
        $this->assertFalse($isDiscarded(MasterStatus::class, $onlyJpStatus->id), 'Status bukan-bawaan yang hanya dipakai aset JP tertahan dari SY.');
    }
}
