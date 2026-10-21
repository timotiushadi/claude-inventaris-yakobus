<?php

namespace Tests\Feature\Transfers;

use App\Enums\InterTenantTransferStatus as S;
use App\Models\Asset;
use App\Models\InterTenantTransfer;
use App\Models\MasterStatus;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use App\Support\Transfers\GrantDocumentFiles;
use App\Support\Transfers\InterTenantGrantor;
use Database\Seeders\MasterStatusSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsTenantRoles;
use Tests\Concerns\LoadsDeferredInertiaProps;
use Tests\TestCase;

/**
 * Payload Hibah di Daftar Aset, Detail Aset, kartu scan, dan Buku SCR-F11 (checkpoint 5.6a tahap A3):
 * kondisi "Dalam Proses Hibah" dan "Tertahan" dari rumus tunggal dengan jumlah query konstan, dan daftar
 * putih persis kedua sisi Buku (sisi tujuan tidak pernah menerima BA, alasan batal, ruangan asal, pelaku, id).
 */
class GrantPayloadsTest extends TestCase
{
    use BuildsTenantRoles, LoadsDeferredInertiaProps, RefreshDatabase;

    private Tenant $sy;

    private Tenant $jp;

    private Tenant $ag;

    private User $actor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([TenantSeeder::class, RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class, MasterStatusSeeder::class]);
        $this->sy = Tenant::query()->where('code', 'SY')->firstOrFail();
        $this->jp = Tenant::query()->where('code', 'JP')->firstOrFail();
        $this->ag = Tenant::query()->where('code', 'AG')->firstOrFail();
        app(TenantContext::class)->set($this->sy, remember: false);
        Storage::fake(GrantDocumentFiles::DISK);
        $this->actor = User::factory()->create(['name' => 'Pelaku Rahasia']);
    }

    private function actingAsRole(string $roleCode, ?Tenant $tenant = null): static
    {
        $tenant ??= $this->sy;
        $user = $this->userWithRole($tenant, Role::query()->where('code', $roleCode)->firstOrFail());

        $session = [TenantContext::SESSION_KEY => $tenant->id];
        $this->rememberActor($user, $session);

        return $this->actingAs($user)->withSession($session);
    }

    private function asset(): Asset
    {
        return Asset::factory()->create([
            'tenant_id' => $this->sy->id,
            'master_status_id' => MasterStatus::query()->where('code', 'BAIK')->firstOrFail()->id,
        ]);
    }

    private function request(Asset $asset): InterTenantTransfer
    {
        app(TenantContext::class)->set($this->sy, remember: false);

        return app(InterTenantGrantor::class)->request($asset, $this->jp, $this->actor);
    }

    private function close(InterTenantTransfer $grant): InterTenantTransfer
    {
        return app(InterTenantGrantor::class)->closeAtOriginWithUpload($grant, 'BA/RAHASIA/2026', UploadedFile::fake()->create('ba.pdf', 50, 'application/pdf'), $this->actor);
    }

    private function queries(callable $request): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $request();

        return count(DB::getQueryLog());
    }

    /**
     * @return array<string, array<string, mixed>> kondisi per nomor aset
     */
    private function listConditions(string $role = 'admin', array $query = []): array
    {
        $props = $this->actingAsRole($role)->getScreen(route('assets.index', $query))->assertOk()->viewData('page')['props'];

        return collect($props['assets']['data'])->mapWithKeys(fn (array $row): array => [$row['asset_number'] => $row['conditions']])->all();
    }

    // ---- kondisi ----

    public function test_the_list_marks_the_conditions_from_the_single_formula(): void
    {
        $plain = $this->asset();
        $requested = $this->asset();
        $closed = $this->asset();
        $this->request($requested);
        $closedGrant = $this->close($this->request($closed));

        $conditions = $this->listConditions();

        $this->assertSame(['grant_in_process' => false, 'held' => false], $conditions[$plain->asset_number]);
        $this->assertSame(['grant_in_process' => true, 'held' => false], $conditions[$requested->asset_number]);
        $this->assertSame(['grant_in_process' => true, 'held' => false], $conditions[$closed->asset_number]);

        // Ditutup di Asal + draf penerima terbuka = Tertahan (C37); selesai/dibatalkan melepas kondisi.
        DB::table('inter_tenant_transfers')->where('id', $closedGrant->id)->update(['to_draft_id' => (string) fake()->uuid()]);
        $this->assertSame(['grant_in_process' => true, 'held' => true], $this->listConditions()[$closed->asset_number]);

        DB::table('inter_tenant_transfers')->where('id', $closedGrant->id)->update(['status' => S::Selesai->value]);
        $this->assertSame(['grant_in_process' => false, 'held' => false], $this->listConditions()[$closed->asset_number]);
    }

    public function test_a_cancelled_grant_releases_the_condition(): void
    {
        $asset = $this->asset();
        $grant = $this->request($asset);
        $this->assertTrue($this->listConditions()[$asset->asset_number]['grant_in_process']);

        app(InterTenantGrantor::class)->cancel($grant, 'Salah aset', $this->actor);

        $this->assertSame(['grant_in_process' => false, 'held' => false], $this->listConditions()[$asset->asset_number]);
    }

    public function test_the_list_filter_returns_only_assets_in_grant_process(): void
    {
        $plain = $this->asset();
        $granted = $this->asset();
        $this->request($granted);

        $numbers = collect($this->actingAsRole('admin')->getScreen(route('assets.index', ['condition' => 'grant_in_process']))->assertOk()->viewData('page')['props']['assets']['data'])->pluck('asset_number')->all();

        $this->assertSame([$granted->asset_number], $numbers);
        $this->assertNotContains($plain->asset_number, $numbers);
    }

    public function test_the_list_query_count_does_not_grow_with_the_number_of_grants(): void
    {
        $assets = [$this->asset(), $this->asset(), $this->asset()];

        // Diukur pada permintaan TERTUNDA (kondisi hibah dihitung di dalam closure), 3 baris diverifikasi.
        $measure = function (): int {
            $this->actingAsRole('admin');

            return count($this->deferredQueries(route('assets.index'), ['assets'], $this->deferredActor, $this->deferredSession, 'assets.data', 3));
        };

        $without = $measure();

        foreach ($assets as $asset) {
            $this->request($asset);
        }

        $with = $measure();

        $this->assertSame($without, $with);
    }

    public function test_the_detail_carries_conditions_the_grant_block_and_the_capability(): void
    {
        $asset = $this->asset();
        $grant = $this->request($asset);

        $this->actingAsRole('admin')->get(route('assets.show', $asset))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('conditions', ['grant_in_process' => true, 'held' => false])
            ->where('grant.status', 'diajukan')
            ->where('grant.ba_status', 'draft')
            ->where('grant.to_tenant_code', 'JP')
            ->where('grant.transfer_id', $grant->id)
            ->where('grant.href', route('grants.show', $grant, absolute: false))
            ->where('can.grant', true));

        // Tanpa kapabilitas BA: kondisi tetap terlihat, tetapi id dan tautan F12 tidak.
        $this->actingAsRole('bendahara')->get(route('assets.show', $asset))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('conditions.grant_in_process', true)
            ->where('grant.transfer_id', null)
            ->where('grant.href', null)
            ->where('can.grant', false));

        // Sie Sarpras boleh melihat BA tetapi tidak mengajukan.
        $this->actingAsRole('sarpras')->get(route('assets.show', $asset))->assertInertia(fn (Assert $page) => $page
            ->where('grant.href', route('grants.show', $grant, absolute: false))
            ->where('can.grant', false));
    }

    public function test_the_detail_still_reads_the_target_code_after_the_target_tenant_is_soft_deleted(): void
    {
        $asset = $this->asset();
        $this->request($asset);
        $this->jp->delete();

        $this->actingAsRole('admin')->get(route('assets.show', $asset))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('grant.status', 'diajukan')
            ->where('grant.to_tenant_code', 'JP'));
    }

    public function test_the_detail_of_an_asset_without_a_grant_has_no_grant_block(): void
    {
        $asset = $this->asset();

        $this->actingAsRole('admin')->get(route('assets.show', $asset))->assertInertia(fn (Assert $page) => $page
            ->where('conditions', ['grant_in_process' => false, 'held' => false])
            ->where('grant', null)
            ->where('can.grant', true));
    }

    public function test_the_detail_query_count_grows_by_at_most_the_target_eager_load(): void
    {
        $asset = $this->asset();
        $other = $this->asset();
        $this->actingAsRole('admin');
        $without = $this->queries(fn () => $this->get(route('assets.show', $asset))->assertOk());

        $this->request($other);
        $this->actingAsRole('admin');
        $with = $this->queries(fn () => $this->get(route('assets.show', $other))->assertOk());

        $this->assertLessThanOrEqual($without + 1, $with);
    }

    public function test_the_scan_card_carries_the_conditions(): void
    {
        $asset = $this->asset();
        $this->request($asset);

        $this->actingAsRole('admin')->get(route('scan.assets.show', $asset))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('result.conditions', ['grant_in_process' => true, 'held' => false]));

        $other = $this->asset();
        $this->actingAsRole('admin')->get(route('scan.assets.show', $other))->assertInertia(fn (Assert $page) => $page
            ->where('result.conditions', ['grant_in_process' => false, 'held' => false]));
    }

    public function test_another_tenants_grant_never_marks_an_asset(): void
    {
        $asset = $this->asset();
        $grant = $this->request($asset);

        // Tenant tujuan melihat Buku, tetapi aset asal bukan miliknya: tidak ada penanda di daftar JP.
        app(TenantContext::class)->set($this->jp, remember: false);
        $jpAsset = Asset::factory()->create(['tenant_id' => $this->jp->id, 'master_status_id' => MasterStatus::query()->where('code', 'BAIK')->firstOrFail()->id]);
        app(TenantContext::class)->set($this->sy, remember: false);

        $props = $this->actingAsRole('admin', $this->jp)->getScreen(route('assets.index', ['condition' => 'grant_in_process']))->assertOk()->viewData('page')['props'];
        $this->assertSame([], $props['assets']['data']);
        $this->assertNotNull($grant);
        $this->assertNotNull($jpAsset);
    }

    // ---- Buku SCR-F11 ----

    private const PINJAM_DESTINATION_KEYS = ['counterparty_code', 'asset_number', 'direction', 'held', 'held_step', 'item_description', 'status', 'steps', 'transfer_number', 'type'];

    /** Kunci sisi tujuan Hibah = kunci Pinjam tujuan + tiga kunci Terima Hibah (5.6b). */
    private const HIBAH_DESTINATION_KEYS = [...self::PINJAM_DESTINATION_KEYS, 'receive_href', 'to_asset_number', 'to_asset_href'];

    public function test_the_destination_grant_row_is_exactly_the_loan_destination_whitelist_plus_receive_keys_and_leaks_no_bait(): void
    {
        $grant = $this->close($this->request($this->asset()));
        DB::table('inter_tenant_transfers')->where('id', $grant->id)->update(['note' => 'CATATAN-RAHASIA', 'cancel_reason' => 'ALASAN-RAHASIA']);

        $response = $this->actingAsRole('admin', $this->jp)->getScreen(route('transfer-ledger.index'))->assertOk();
        $props = $response->viewData('page')['props'];
        $row = $props['transfers']['data'][0];

        $this->assertSame('in', $row['direction']);
        $this->assertSame('hibah', $row['type']);
        $this->assertSame(collect(self::HIBAH_DESTINATION_KEYS)->sort()->values()->all(), collect(array_keys($row))->sort()->values()->all());
        $this->assertSame(['occurred_at', 'step'], collect(array_keys($row['steps'][0]))->sort()->values()->all());

        // Ditutup di Asal: tombol Terima ada (POST berdasar nomor perpindahan, bukan id); aset baru belum ada.
        $this->assertSame(route('grants.incoming.receive', $grant->transfer_number, absolute: false), $row['receive_href']);
        $this->assertNull($row['to_asset_number']);
        $this->assertNull($row['to_asset_href']);

        // Umpan: tidak satu pun nilai rahasia muncul di prop halaman Buku tujuan.
        $json = (string) json_encode($props['transfers']);
        foreach ([$grant->id, 'BA\/RAHASIA', 'BA/RAHASIA', 'ALASAN-RAHASIA', 'CATATAN-RAHASIA', 'Pelaku Rahasia', trim((string) json_encode($grant->document_path), '"'), $grant->from_room_text, $grant->from_asset_id] as $bait) {
            $this->assertStringNotContainsString($bait, $json, $bait);
        }
        foreach (['"id"', 'document_path', 'ba_number', 'ba_status', 'cancel_reason', 'from_room_text', 'grant_href', '"asset_href"', 'actor', 'note'] as $key) {
            $this->assertStringNotContainsString($key, $json, $key);
        }
    }

    public function test_the_origin_grant_row_adds_only_the_grant_keys(): void
    {
        $asset = $this->asset();
        $grant = $this->close($this->request($asset));

        $row = $this->actingAsRole('admin')->getScreen(route('transfer-ledger.index'))->assertOk()->viewData('page')['props']['transfers']['data'][0];

        $this->assertSame(
            collect(['id', 'direction', 'type', 'status', 'held', 'held_step', 'transfer_number', 'asset_number', 'item_description', 'counterparty_code', 'from_room_text', 'note', 'backfilled', 'asset_href', 'steps', 'ba_status', 'ba_number', 'cancel_reason', 'to_asset_number', 'grant_href'])->sort()->values()->all(),
            collect(array_keys($row))->sort()->values()->all(),
        );
        $this->assertSame('final', $row['ba_status']);
        $this->assertSame('BA/RAHASIA/2026', $row['ba_number']);
        $this->assertNull($row['cancel_reason']);
        $this->assertNull($row['to_asset_number']);
        $this->assertSame(route('grants.show', $grant, absolute: false), $row['grant_href']);
        $this->assertSame('Pelaku Rahasia', $row['steps'][0]['actor']);
        $this->assertArrayNotHasKey('document_path', $row);
        $this->assertSame(route('assets.show', $asset, absolute: false), $row['asset_href']);
    }

    public function test_the_origin_row_has_no_grant_link_without_the_capability_and_shows_the_cancel_reason(): void
    {
        $grant = $this->request($this->asset());
        app(InterTenantGrantor::class)->cancel($grant, 'Salah aset', $this->actor);

        $row = $this->actingAsRole('auditor')->getScreen(route('transfer-ledger.index'))->assertOk()->viewData('page')['props']['transfers']['data'][0];

        $this->assertNull($row['grant_href']);
        $this->assertSame('dibatalkan', $row['status']);
        $this->assertSame('Salah aset', $row['cancel_reason']);

        $destination = $this->actingAsRole('admin', $this->jp)->getScreen(route('transfer-ledger.index'))->viewData('page')['props']['transfers']['data'][0];
        $this->assertSame('dibatalkan', $destination['status']);
        $this->assertStringNotContainsString('Salah aset', (string) json_encode($destination));
    }

    public function test_the_ledger_marks_a_held_grant_on_both_sides_with_the_arrival_step(): void
    {
        $grant = $this->close($this->request($this->asset()));
        DB::table('inter_tenant_transfers')->where('id', $grant->id)->update(['to_draft_id' => (string) fake()->uuid()]);

        $origin = $this->actingAsRole('admin')->getScreen(route('transfer-ledger.index'))->viewData('page')['props'];
        $destination = $this->actingAsRole('admin', $this->jp)->getScreen(route('transfer-ledger.index'))->viewData('page')['props'];

        $this->assertTrue($origin['transfers']['data'][0]['held']);
        $this->assertSame('terbit_di_tujuan', $origin['transfers']['data'][0]['held_step']);
        $this->assertTrue($destination['transfers']['data'][0]['held']);
        $this->assertSame('terbit_di_tujuan', $destination['transfers']['data'][0]['held_step']);
        $this->assertSame(1, $origin['held_count']);
    }

    public function test_a_third_tenant_sees_no_grant_row(): void
    {
        $this->close($this->request($this->asset()));

        $props = $this->actingAsRole('admin', $this->ag)->getScreen(route('transfer-ledger.index'))->assertOk()->viewData('page')['props'];

        $this->assertSame([], $props['transfers']['data']);
    }

    public function test_the_ledger_status_filter_accepts_the_cancelled_status(): void
    {
        $grant = $this->request($this->asset());
        app(InterTenantGrantor::class)->cancel($grant, 'Salah aset', $this->actor);

        $rows = $this->actingAsRole('admin')->getScreen(route('transfer-ledger.index', ['status' => 'dibatalkan']))->assertOk()->viewData('page')['props']['transfers']['data'];

        $this->assertCount(1, $rows);
        $this->assertSame('dibatalkan', $rows[0]['status']);
    }
}
