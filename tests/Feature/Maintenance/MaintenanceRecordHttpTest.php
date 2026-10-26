<?php

namespace Tests\Feature\Maintenance;

use App\Exceptions\MaintenanceRecordException;
use App\Http\Requests\Assets\StoreMaintenanceRecordRequest;
use App\Models\Asset;
use App\Models\AssetMaintenance;
use App\Models\AssetMaintenanceSchedule;
use App\Models\MasterStatus;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkType;
use App\Support\Maintenance\MaintenancePhotoFiles;
use App\Support\Maintenance\MaintenanceRecorder;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Concerns\PreparesChildItemTests;
use Tests\TestCase;

/**
 * Checkpoint 6.3a -- `POST assets/{asset}/maintenances` (R1-R7, R20, R21): pencatatan pemeliharaan
 * internal, aturan isian, status milik proses, kapabilitas, isolasi tenant, foto privat, dan
 * penyajian foto lewat controller (FR-12 Jalur A, BR-06, BR-49, BR-54).
 */
class MaintenanceRecordHttpTest extends TestCase
{
    use PreparesChildItemTests, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedChildItemWorld();
        app(TenantContext::class)->set($this->tenant);
        // 26 Oktober 2026, 10:00 WIB.
        $this->travelTo(Carbon::parse('2026-10-26 10:00:00', 'Asia/Jakarta'));
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        $this->travelBack();

        parent::tearDown();
    }

    private function url(Asset $asset): string
    {
        return route('assets.maintenances.store', $asset);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function workType(?Tenant $tenant = null, array $attributes = []): WorkType
    {
        return WorkType::factory()->create(['tenant_id' => ($tenant ?? $this->tenant)->id, ...$attributes]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(WorkType $workType, array $overrides = []): array
    {
        return [
            'maintenance_date' => '2026-10-20',
            'master_work_type_id' => $workType->id,
            'cost' => '150000.50',
            'condition_note' => 'Filter diganti.',
            ...$overrides,
        ];
    }

    private function rowCount(): int
    {
        return AssetMaintenance::query()->withoutGlobalScopes()->count();
    }

    private function jpg(string $name = 'foto.jpg'): UploadedFile
    {
        return UploadedFile::fake()->create($name, 100, 'image/jpeg');
    }

    private function userWith(string $code, array $capabilities): User
    {
        return $this->userWithRole($this->tenant, $this->roleWith($code, $capabilities));
    }

    private function actingAsUser(User $user): static
    {
        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->tenant->id]);
    }

    // R1
    public function test_an_admin_records_maintenance_and_the_asset_row_is_untouched(): void
    {
        $asset = $this->asset();
        $workType = $this->workType();
        $before = $asset->fresh()->getAttributes();
        // Waktu bergeser: bila pencatat menyentuh `assets`, updated_at ikut berubah.
        $this->travelTo(Carbon::parse('2026-10-26 12:00:00', 'Asia/Jakarta'));

        $response = $this->actingAsRole('admin')->post($this->url($asset), $this->payload($workType));

        $response->assertRedirect(route('assets.show', $asset))->assertSessionHasNoErrors()
            ->assertInertiaFlash('toast.type', 'success');
        $this->assertSame(1, $this->rowCount());

        $row = AssetMaintenance::query()->firstOrFail()->fresh();
        $this->assertSame($this->tenant->id, $row->tenant_id);
        $this->assertSame($asset->id, $row->asset_id);
        $this->assertSame($workType->id, $row->master_work_type_id);
        $this->assertSame('2026-10-20', $row->maintenance_date->toDateString());
        $this->assertSame('150000.50', $row->cost);
        $this->assertSame('Filter diganti.', $row->condition_note);
        $this->assertNotNull($row->created_by);
        $this->assertSame($before, $asset->fresh()->getAttributes());
    }

    // R2
    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidCosts(): array
    {
        return [
            'tiga desimal' => ['1.234'],
            'negatif' => ['-5'],
            'notasi ilmiah' => ['1e3'],
            '17 digit' => ['12345678901234567'],
        ];
    }

    #[DataProvider('invalidCosts')]
    public function test_an_invalid_cost_is_refused_without_a_row(string $cost): void
    {
        $asset = $this->asset();

        $this->actingAsRole('admin')->post($this->url($asset), $this->payload($this->workType(), ['cost' => $cost]))
            ->assertSessionHasErrors('cost');

        $this->assertSame(0, $this->rowCount());
    }

    public function test_zero_cost_is_stored_with_two_decimals_and_empty_cost_is_null(): void
    {
        $asset = $this->asset();
        $workType = $this->workType();
        $admin = $this->actingAsRole('admin');

        $admin->post($this->url($asset), $this->payload($workType, ['cost' => '0']))->assertSessionHasNoErrors();
        $admin->post($this->url($asset), $this->payload($workType, ['cost' => '']))->assertSessionHasNoErrors();

        $costs = AssetMaintenance::query()->orderBy('id')->get()->map(fn (AssetMaintenance $row): ?string => $row->fresh()->cost)->all();
        sort($costs);
        $this->assertSame([null, '0.00'], $costs);
    }

    // R3
    public function test_the_date_is_checked_against_today_in_wib_as_a_string(): void
    {
        // 26 Okt 2026 18:00 UTC = 27 Okt 2026 01:00 WIB.
        $this->travelTo(Carbon::parse('2026-10-26 18:00:00', 'UTC'));
        $asset = $this->asset();
        $workType = $this->workType();
        $admin = $this->actingAsRole('admin');

        $admin->post($this->url($asset), $this->payload($workType, ['maintenance_date' => '2026-10-27']))->assertSessionHasNoErrors();
        $this->assertSame(1, $this->rowCount());

        foreach (['2026-10-28', '2026-02-30', '1999-12-31'] as $date) {
            $admin->post($this->url($asset), $this->payload($workType, ['maintenance_date' => $date]))
                ->assertSessionHasErrors('maintenance_date');
        }

        $this->assertSame(1, $this->rowCount());
    }

    // R4
    public function test_an_unusable_work_type_is_refused_in_both_tenants(): void
    {
        $asset = $this->asset();
        $inactive = $this->workType(attributes: ['is_active' => false]);
        $discarded = $this->workType();
        $discarded->delete();
        $foreign = $this->workType($this->other);
        $admin = $this->actingAsRole('admin');

        foreach ([$inactive->id, $discarded->id, $foreign->id, '', 'bukan-uuid'] as $id) {
            $admin->post($this->url($asset), $this->payload($inactive, ['master_work_type_id' => $id]))
                ->assertSessionHasErrors('master_work_type_id');
        }

        $this->assertSame(0, $this->rowCount());
    }

    // R5
    /**
     * @return array<string, array{0: string}>
     */
    public static function lockedStatuses(): array
    {
        return ['Dihapus' => ['DIHAPUS'], 'Hilang' => ['HILANG'], 'Dihibahkan' => ['DIHIBAHKAN']];
    }

    #[DataProvider('lockedStatuses')]
    public function test_an_asset_held_by_a_process_refuses_maintenance_and_leaves_the_schedule(string $statusCode): void
    {
        $asset = $this->asset(statusCode: $statusCode);
        $schedule = AssetMaintenanceSchedule::factory()->create(['asset_id' => $asset->id, 'next_due_at' => '2026-11-30']);
        $this->assertTrue($schedule->fresh()->is_active);
        $scheduleBefore = $schedule->fresh()->getAttributes();

        $this->actingAsRole('admin')->post($this->url($asset), $this->payload($this->workType(), [
            'update_schedule' => true, 'expected_next_due_at' => '2026-11-30',
        ]))->assertSessionHasErrors('asset');

        $this->assertSame(0, $this->rowCount());
        $this->assertSame($scheduleBefore, $schedule->fresh()->getAttributes());

        // Tanpa kotak jadwal: penolakan harus datang dari pencatat sendiri, bukan dari penulis jadwal.
        $this->actingAsRole('admin')->post($this->url($asset), $this->payload($this->workType()))
            ->assertSessionHasErrors('asset');
        $this->assertSame(0, $this->rowCount());
    }

    public function test_a_custom_locking_status_is_not_owned_by_a_process_and_is_allowed(): void
    {
        $custom = MasterStatus::factory()->create(['mengunci_transaksi' => true, 'is_system' => false]);
        $asset = $this->asset(['master_status_id' => $custom->id]);

        $this->actingAsRole('admin')->post($this->url($asset), $this->payload($this->workType()))
            ->assertRedirect(route('assets.show', $asset))->assertSessionHasNoErrors();

        $this->assertSame(1, $this->rowCount());
    }

    // R6
    public function test_only_holders_of_both_record_and_view_capabilities_can_record(): void
    {
        $asset = $this->asset();
        $workType = $this->workType();

        foreach (['bendahara', 'auditor'] as $role) {
            $this->actingAsRole($role)->post($this->url($asset), $this->payload($workType))->assertForbidden();
        }

        $recordOnly = $this->userWith('kustom_tulis', ['asset.view', 'maintenance.record-without-vendor']);
        $this->actingAsUser($recordOnly)->post($this->url($asset), $this->payload($workType))->assertForbidden();
        $this->assertSame(0, $this->rowCount());

        // Kontrol positif: kedua kapabilitas membuka rute.
        $both = $this->userWith('kustom_penuh', ['asset.view', 'maintenance.record-without-vendor', 'maintenance.view']);
        $this->actingAsUser($both)->post($this->url($asset), $this->payload($workType))
            ->assertRedirect(route('assets.show', $asset));
        $this->assertSame(1, $this->rowCount());
    }

    // R7
    public function test_an_asset_of_another_tenant_is_not_found_and_nothing_is_written(): void
    {
        $theirs = $this->asset([], $this->other);

        $this->actingAsRole('admin')->post($this->url($theirs), $this->payload($this->workType()))->assertNotFound();

        $this->assertSame(0, $this->rowCount());
    }

    // R20
    public function test_before_and_after_photos_are_stored_privately_under_the_tenant_and_asset_path(): void
    {
        $asset = $this->asset();

        $this->actingAsRole('admin')->post($this->url($asset), [
            ...$this->payload($this->workType()),
            'photo_before' => $this->jpg('a.jpg'),
            'photo_after' => $this->jpg('b.jpg'),
        ])->assertSessionHasNoErrors();

        $row = AssetMaintenance::query()->firstOrFail();
        $this->assertTrue(MaintenancePhotoFiles::belongsToAsset($row->photo_before_path, $this->tenant->id, $asset->id));
        $this->assertTrue(MaintenancePhotoFiles::belongsToAsset($row->photo_after_path, $this->tenant->id, $asset->id));
        $this->assertStringContainsString('-before.', $row->photo_before_path);
        $this->assertStringContainsString('-after.', $row->photo_after_path);
        $this->assertStringStartsWith("maintenances/{$this->tenant->id}/{$asset->id}/", $row->photo_before_path);
        Storage::disk('local')->assertExists($row->photo_before_path);
        Storage::disk('local')->assertExists($row->photo_after_path);
        $this->assertCount(2, Storage::disk('local')->allFiles());
    }

    public function test_a_non_image_photo_is_refused_without_row_or_file(): void
    {
        $asset = $this->asset();

        $this->actingAsRole('admin')->post($this->url($asset), [
            ...$this->payload($this->workType()),
            'photo_before' => UploadedFile::fake()->create('a.pdf', 100, 'application/pdf'),
        ])->assertSessionHasErrors('photo_before');

        $this->assertSame(0, $this->rowCount());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_photos_are_discarded_when_the_asset_is_held_by_a_process(): void
    {
        $asset = $this->asset(statusCode: 'DIHAPUS');

        $this->actingAsRole('admin')->post($this->url($asset), [
            ...$this->payload($this->workType()),
            'photo_before' => $this->jpg(),
            'photo_after' => $this->jpg(),
        ])->assertSessionHasErrors('asset');

        $this->assertSame(0, $this->rowCount());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_photos_are_discarded_when_the_failure_happens_inside_the_transaction(): void
    {
        $asset = $this->asset();
        $foreign = $this->workType($this->other);

        $this->actingAsRole('admin')->post($this->url($asset), [
            ...$this->payload($foreign),
            'photo_before' => $this->jpg(),
            'photo_after' => $this->jpg(),
        ])->assertSessionHasErrors('master_work_type_id');

        $this->assertSame(0, $this->rowCount());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_the_photo_disk_comes_only_from_configuration(): void
    {
        Storage::fake('lain');
        config(['inventory.maintenance_photo_disk' => 'lain']);
        $asset = $this->asset();

        $this->actingAsRole('admin')->post($this->url($asset), [
            ...$this->payload($this->workType()),
            'photo_before' => $this->jpg(),
        ])->assertSessionHasNoErrors();

        $row = AssetMaintenance::query()->firstOrFail();
        Storage::disk('lain')->assertExists($row->photo_before_path);
        $this->assertSame([], Storage::disk('local')->allFiles());

        // Disajikan dari disk yang sama.
        $this->actingAsRole('auditor')
            ->get(route('assets.maintenances.photo', [$asset, $row, 'before']))
            ->assertOk();
    }

    // R21
    /**
     * @param  Asset|null  $pathAsset  aset yang folder berkasnya dipakai pada jalur (bawaan: aset catatan itu sendiri);
     *                                 diisi aset lain untuk data rekaan yang menguji lapis pengaman controller
     */
    private function recordWithPhoto(Asset $asset, string $kind = 'before', ?Asset $pathAsset = null): AssetMaintenance
    {
        $folder = $pathAsset ?? $asset;
        $path = "maintenances/{$folder->tenant_id}/{$folder->id}/".fake()->uuid()."-{$kind}.jpg";
        Storage::disk('local')->put($path, 'isi-foto');

        return AssetMaintenance::factory()->create([
            'asset_id' => $asset->id,
            "photo_{$kind}_path" => $path,
        ]);
    }

    public function test_the_photo_is_served_through_the_controller_to_asset_view_holders_only(): void
    {
        $asset = $this->asset();
        $record = $this->recordWithPhoto($asset);
        $url = route('assets.maintenances.photo', [$asset, $record, 'before']);

        $response = $this->actingAsRole('auditor')->get($url);
        $response->assertOk();
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('sandbox', (string) $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("default-src 'none'", (string) $response->headers->get('Content-Security-Policy'));

        $noView = $this->userWith('kustom_tanpa_lihat', ['maintenance.view']);
        $this->actingAsUser($noView)->get($url)->assertForbidden();
    }

    public function test_a_photo_url_never_resolves_a_record_of_another_tenant_or_asset(): void
    {
        $asset = $this->asset();
        $mine = $this->recordWithPhoto($asset);

        $theirAsset = $this->asset([], $this->other);
        app(TenantContext::class)->set($this->other);
        $theirs = $this->recordWithPhoto($theirAsset);
        app(TenantContext::class)->set($this->tenant);

        $siblingAsset = $this->asset();
        $sibling = $this->recordWithPhoto($siblingAsset);

        $admin = $this->actingAsRole('admin');
        $admin->get(route('assets.maintenances.photo', [$asset, $theirs, 'before']))->assertNotFound();
        $admin->get(route('assets.maintenances.photo', [$asset, $sibling, 'before']))->assertNotFound();
        $admin->get(route('assets.maintenances.photo', [$asset, $mine, 'before']))->assertOk();
    }

    /**
     * Lapis 1 (pengikatan rute): catatan milik aset SAUDARA yang jalur fotonya (rekaan) menunjuk folder aset
     * di URL dan berkasnya ada. Hanya `scopeBindings` yang menolaknya; cek jalur akan meloloskannya.
     */
    public function test_scoped_bindings_alone_refuse_a_sibling_record_whose_path_points_at_the_url_asset(): void
    {
        $asset = $this->asset();
        $sibling = $this->asset();
        $record = $this->recordWithPhoto($sibling, 'before', $asset);
        Storage::disk('local')->assertExists($record->photo_before_path);

        $this->actingAsRole('admin')->get(route('assets.maintenances.photo', [$asset, $record, 'before']))->assertNotFound();
        $this->assertTrue(Route::getRoutes()->getByName('assets.maintenances.photo')->enforcesScopedBindings());
    }

    /**
     * Lapis 2 (cek jalur berkas): catatan milik aset INI, tetapi jalurnya (rekaan) menunjuk folder aset lain dan
     * berkasnya ada. Pengikatan rute meloloskannya; hanya `belongsToAsset` yang menolak.
     */
    public function test_the_path_check_alone_refuses_a_record_whose_file_lives_in_another_assets_folder(): void
    {
        $asset = $this->asset();
        $other = $this->asset();
        $record = $this->recordWithPhoto($asset, 'before', $other);
        Storage::disk('local')->assertExists($record->photo_before_path);

        $this->actingAsRole('admin')->get(route('assets.maintenances.photo', [$asset, $record, 'before']))->assertNotFound();
    }

    // R2, lapis request: aturan FormRequest sendiri menolak biaya tak sah (tanpa recorder).
    #[DataProvider('invalidCosts')]
    public function test_the_request_rules_alone_refuse_an_invalid_cost(string $cost): void
    {
        $rules = (new StoreMaintenanceRecordRequest)->rules();

        $this->assertTrue(Validator::make(['cost' => $cost], ['cost' => $rules['cost']])->fails());
        $this->assertFalse(Validator::make(['cost' => '150000.50'], ['cost' => $rules['cost']])->fails());
    }

    // R2, lapis recorder: dipanggil langsung (melewati request), recorder sendiri menolak biaya tak sah.
    #[DataProvider('invalidCosts')]
    public function test_the_recorder_alone_refuses_an_invalid_cost(string $cost): void
    {
        $asset = $this->asset();
        $workType = $this->workType();

        try {
            app(MaintenanceRecorder::class)->record($asset, $this->payload($workType, ['cost' => $cost]), null, null, User::factory()->create());
            $this->fail('Biaya tak sah seharusnya ditolak recorder.');
        } catch (MaintenanceRecordException $e) {
            $this->assertSame(MaintenanceRecordException::REASON_COST_INVALID, $e->reason);
        }

        $this->assertSame(0, $this->rowCount());
    }

    // S4: kegagalan tulis foto tidak ditelan; foto pertama yang sudah tersimpan dibuang.
    public function test_a_failed_photo_write_raises_and_discards_the_photo_already_stored(): void
    {
        $asset = $this->asset();
        $workType = $this->workType();
        config(['inventory.maintenance_photo_disk' => 'gagal']);

        $stored = [];
        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('putFileAs')->twice()->andReturnUsing(function ($path, $file, $name) use (&$stored) {
            if ($stored === []) {
                return $stored[] = $path.'/'.$name;
            }

            return false;
        });
        $disk->shouldReceive('delete')->once()->with(Mockery::on(function ($path) use (&$stored): bool {
            return $stored !== [] && $path === $stored[0];
        }))->andReturn(true);
        Storage::shouldReceive('disk')->with('gagal')->andReturn($disk);

        try {
            app(MaintenanceRecorder::class)->record($asset, $this->payload($workType), $this->jpg('a.jpg'), $this->jpg('b.jpg'), User::factory()->create());
            $this->fail('Kegagalan tulis foto seharusnya melempar pengecualian.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('gagal disimpan', $e->getMessage());
        }

        $this->assertSame(0, $this->rowCount());
    }

    // C6: tautan foto di payload relatif ke controller, tidak memuat jalur berkas.
    public function test_the_payload_photo_url_is_the_relative_controller_route_without_the_file_path(): void
    {
        $asset = $this->asset();
        $record = $this->recordWithPhoto($asset);
        $props = [];
        $this->actingAsRole('admin')->get(route('assets.show', $asset))->assertOk()
            ->assertInertia(function (Assert $page) use (&$props): void {
                $props = $page->toArray()['props'];
            });

        $url = $props['maintenance_records'][0]['photo_before_url'];
        $this->assertSame(route('assets.maintenances.photo', [$asset, $record, 'before'], absolute: false), $url);
        $this->assertStringStartsWith('/assets/', $url);
        $this->assertStringNotContainsString('maintenances/'.$asset->tenant_id, $url);
        $this->assertStringNotContainsString(basename((string) $record->photo_before_path), $url);
        $this->assertNull($props['maintenance_records'][0]['photo_after_url']);
    }

    // C11: batas di bawah 1 MB tampil dalam KB, bukan "0 MB".
    public function test_the_photo_size_message_uses_kb_below_one_megabyte(): void
    {
        $request = new StoreMaintenanceRecordRequest;

        config(['inventory.maintenance_photo.max_kb' => 512]);
        $this->assertStringContainsString('512 KB', $request->photoSizeMessage());
        $this->assertStringNotContainsString('0 MB', $request->photoSizeMessage());

        config(['inventory.maintenance_photo.max_kb' => 5120]);
        $this->assertStringContainsString('5 MB', $request->photoSizeMessage());
    }

    public function test_an_unknown_kind_or_missing_photo_is_not_found(): void
    {
        $asset = $this->asset();
        $record = $this->recordWithPhoto($asset);
        $admin = $this->actingAsRole('admin');

        $admin->get($this->url($asset).'/'.$record->id.'/photo/x')->assertNotFound();
        $admin->get(route('assets.maintenances.photo', [$asset, $record, 'after']))->assertNotFound();
    }
}
