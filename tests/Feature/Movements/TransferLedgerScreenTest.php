<?php

namespace Tests\Feature\Movements;

use App\Enums\InterTenantTransferStatus;
use App\Enums\InterTenantTransferType;
use App\Models\Asset;
use App\Models\AssetLoan;
use App\Models\InterTenantTransfer;
use App\Models\InterTenantTransferStep;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterStatusSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsTenantRoles;
use Tests\Concerns\LoadsDeferredInertiaProps;
use Tests\TestCase;

/**
 * Checkpoint 5.5b (tahap A) -- SCR-F11 Buku Perpindahan Antar Tenant (`transfer-ledger.index`):
 * wewenang `movement.view`, isolasi dua sisi (ADR-0012 butir 5), daftar putih payload sisi
 * tujuan (G-159, G-168 butir 2), filter, Tertahan turunan (G-157), dan jumlah query tetap.
 */
class TransferLedgerScreenTest extends TestCase
{
    use BuildsTenantRoles, LoadsDeferredInertiaProps, RefreshDatabase;

    private Tenant $sy;

    private Tenant $jp;

    private Tenant $ag;

    /** @var array<string, Asset> aset bersama per tenant asal: pabrik Aset menghabiskan kode Lokasi unik yang sempit. */
    private array $sharedAssets = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([TenantSeeder::class, RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class, MasterStatusSeeder::class]);
        $this->sy = Tenant::query()->where('code', 'SY')->firstOrFail();
        $this->jp = Tenant::query()->where('code', 'JP')->firstOrFail();
        $this->ag = Tenant::query()->where('code', 'AG')->firstOrFail();
        app(TenantContext::class)->set($this->sy, remember: false);
        $this->travelTo('2026-10-12 03:00:00');
        $this->deferredScreenKeys = ['transfers'];
    }

    protected function tearDown(): void
    {
        $this->travelBack();

        parent::tearDown();
    }

    private function actingAsRole(string $roleCode, ?Tenant $tenant = null): static
    {
        $tenant ??= $this->sy;
        $user = $this->userWithRole($tenant, Role::query()->where('code', $roleCode)->firstOrFail());

        $session = [TenantContext::SESSION_KEY => $tenant->id];
        $this->rememberActor($user, $session);

        return $this->actingAs($user)->withSession($session);
    }

    /**
     * Catatan Buku bertenant asal `$from`, TANPA lewat Ledger (pabrik), dengan langkah.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<array{0: InterTenantTransferStatus, 1: string, 2?: User}>  $steps  [langkah, waktu UTC, pelaku]
     */
    private function transfer(Tenant $from, Tenant $to, array $attributes = [], array $steps = []): InterTenantTransfer
    {
        $context = app(TenantContext::class);
        $context->set($from, remember: false);

        $transfer = InterTenantTransfer::factory()->create([
            'from_tenant_id' => $from->id,
            'to_tenant_id' => $to->id,
            'from_asset_id' => ($this->sharedAssets[$from->id] ??= Asset::factory()->create(['tenant_id' => $from->id]))->id,
            ...$attributes,
        ]);

        foreach ($steps as $spec) {
            InterTenantTransferStep::factory()->create([
                'inter_tenant_transfer_id' => $transfer->id,
                'step' => $spec[0],
                'occurred_at' => $spec[1],
                ...(isset($spec[2]) ? ['actor_id' => $spec[2]->id] : []),
            ]);
        }

        $context->set($this->sy, remember: false);

        return $transfer;
    }

    /**
     * Catatan Pinjam yang menunjuk peminjaman nyata (terbuka atau sudah kembali) di tenant asal.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function loanTransfer(InterTenantTransferStatus $status, bool $loanReturned, array $attributes = []): InterTenantTransfer
    {
        app(TenantContext::class)->set($this->sy, remember: false);
        $asset = Asset::factory()->create(['tenant_id' => $this->sy->id]);
        $factory = AssetLoan::factory();
        $loan = ($loanReturned ? $factory->returned() : $factory)->create(['asset_id' => $asset->id]);

        return $this->transfer($this->sy, $this->jp, [
            'status' => $status,
            'from_asset_id' => $asset->id,
            'asset_loan_id' => $loan->id,
            ...$attributes,
        ]);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function props(array $query = [], string $role = 'admin', ?Tenant $tenant = null): array
    {
        return $this->actingAsRole($role, $tenant)->getScreen(route('transfer-ledger.index', $query))->assertOk()->viewData('page')['props'];
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<string>
     */
    private function ids(array $query = [], string $role = 'admin', ?Tenant $tenant = null): array
    {
        // Sisi tujuan tidak menerima `id`; kunci baris = nomor perpindahan, dipetakan kembali ke id untuk pembanding.
        $numbers = collect($this->props($query, $role, $tenant)['transfers']['data'])->pluck('transfer_number')->all();

        return InterTenantTransfer::query()->withoutGlobalScopes()->whereIn('transfer_number', $numbers)->pluck('id')->all();
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function roles(): array
    {
        return array_combine(
            ['admin', 'inventaris', 'sarpras', 'bendahara', 'sekretariat', 'romo', 'auditor'],
            array_map(fn (string $role): array => [$role], ['admin', 'inventaris', 'sarpras', 'bendahara', 'sekretariat', 'romo', 'auditor']),
        );
    }

    #[DataProvider('roles')]
    public function test_every_role_with_movement_view_opens_the_screen(string $role): void
    {
        $this->actingAsRole($role)->getScreen(route('transfer-ledger.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('transfer-ledger/index')
            ->has('transfers.data')
            ->has('filters')
            ->where('has_any', false)
            ->where('held_count', 0)
            ->has('can.view_asset'));
    }

    public function test_a_role_without_movement_view_is_forbidden_and_guests_go_to_login(): void
    {
        $user = $this->userWithRole($this->sy, $this->roleWith('uji-tanpa-pemindahan', ['asset.view', 'asset.loan.record']));

        $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->sy->id])
            ->get(route('transfer-ledger.index'))->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->get(route('transfer-ledger.index'))->assertRedirect(route('login'));
    }

    public function test_origin_sees_out_destination_sees_in_and_a_third_tenant_sees_nothing(): void
    {
        $transfer = $this->transfer($this->sy, $this->jp, [], [[InterTenantTransferStatus::Berjalan, '2026-10-09 03:00:00']]);

        $origin = $this->props();
        $this->assertSame([$transfer->id], collect($origin['transfers']['data'])->pluck('id')->all());
        $this->assertSame('out', $origin['transfers']['data'][0]['direction']);
        $this->assertSame('JP', $origin['transfers']['data'][0]['counterparty_code']);

        $destination = $this->props(role: 'admin', tenant: $this->jp);
        $this->assertSame([$transfer->transfer_number], collect($destination['transfers']['data'])->pluck('transfer_number')->all());
        $this->assertSame('in', $destination['transfers']['data'][0]['direction']);
        $this->assertSame('SY', $destination['transfers']['data'][0]['counterparty_code']);

        $third = $this->props(role: 'admin', tenant: $this->ag);
        $this->assertSame([], $third['transfers']['data']);
        $this->assertSame(0, $third['transfers']['total']);
        $this->assertFalse($third['has_any']);
        $this->assertSame(0, $third['held_count']);
    }

    public function test_the_third_tenant_does_not_see_held_counts_of_others(): void
    {
        $this->loanTransfer(InterTenantTransferStatus::Berjalan, loanReturned: true);

        $this->assertSame(1, $this->props()['held_count']);
        $this->assertSame(1, $this->props(role: 'admin', tenant: $this->jp)['held_count']);
        $this->assertSame(0, $this->props(role: 'admin', tenant: $this->ag)['held_count']);
    }

    public function test_the_destination_row_and_steps_are_exactly_the_whitelist(): void
    {
        $this->transfer($this->sy, $this->jp, [], [
            [InterTenantTransferStatus::Diajukan, '2026-10-09 17:30:00'],
            [InterTenantTransferStatus::Berjalan, '2026-10-09 17:30:00'],
        ]);

        $row = $this->props(role: 'admin', tenant: $this->jp)['transfers']['data'][0];

        $keys = array_keys($row);
        sort($keys);
        $this->assertSame([
            'asset_number', 'counterparty_code', 'direction', 'held', 'held_step', 'item_description',
            'status', 'steps', 'transfer_number', 'type',
        ], $keys);

        foreach ($row['steps'] as $step) {
            $stepKeys = array_keys($step);
            sort($stepKeys);
            $this->assertSame(['occurred_at', 'step'], $stepKeys);
            // TANGGAL saja, WIB: 17.30 UTC tanggal 9 = 00.30 WIB tanggal 10.
            $this->assertSame('2026-10-10', $step['occurred_at']);
        }

        $this->assertSame(['diajukan', 'berjalan'], array_column($row['steps'], 'step'));
        $this->assertSame('pinjam', $row['type']);
        $this->assertSame('berjalan', $row['status']);
    }

    public function test_the_origin_row_carries_its_extra_fields_and_full_step_detail(): void
    {
        $actor = User::factory()->create(['name' => 'Petugas Sisi Asal']);
        $transfer = $this->transfer($this->sy, $this->jp, ['from_room_text' => '30-10 · Ruang Rapat', 'note' => 'Untuk bazar', 'backfilled_at' => now()], [
            [InterTenantTransferStatus::Berjalan, '2026-10-09 17:30:00', $actor],
        ]);

        $row = $this->props()['transfers']['data'][0];

        $keys = array_keys($row);
        sort($keys);
        $this->assertSame([
            'asset_href', 'asset_number', 'backfilled', 'counterparty_code', 'direction', 'from_room_text', 'held', 'held_step',
            'id', 'item_description', 'note', 'status', 'steps', 'transfer_number', 'type',
        ], $keys);
        $this->assertSame('30-10 · Ruang Rapat', $row['from_room_text']);
        $this->assertSame('Untuk bazar', $row['note']);
        $this->assertTrue($row['backfilled']);
        $this->assertSame(route('assets.show', $transfer->from_asset_id, absolute: false), $row['asset_href']);
        $this->assertSame('Petugas Sisi Asal', $row['steps'][0]['actor']);
        $this->assertSame(['actor', 'occurred_at', 'step'], collect(array_keys($row['steps'][0]))->sort()->values()->all());
        $this->assertStringContainsString('2026-10-09T17:30:00', $row['steps'][0]['occurred_at']);
    }

    public function test_planted_origin_only_values_never_appear_anywhere_in_the_destination_page(): void
    {
        $actor = User::factory()->create(['name' => 'Pelaku Rahasia Qwerty']);
        $creator = User::factory()->create(['name' => 'Pembuat Rahasia Asdfg']);
        app(TenantContext::class)->set($this->sy, remember: false);
        $asset = Asset::factory()->create(['tenant_id' => $this->sy->id]);
        $loan = AssetLoan::factory()->create(['asset_id' => $asset->id]);
        $transfer = $this->transfer($this->sy, $this->jp, [
            'from_asset_id' => $asset->id,
            'asset_loan_id' => $loan->id,
            'created_by' => $creator->id,
            'from_room_text' => 'RUANG-RAHASIA-ZZ9',
            'note' => 'CATATAN-RAHASIA-ZZ9',
            'to_asset_number' => 'NOMOR-TUJUAN-ZZ9',
            'to_room_text' => 'RUANG-TUJUAN-ZZ9',
            'to_draft_id' => '7b7a3f40-0000-4000-8000-000000000001',
        ], [[InterTenantTransferStatus::Berjalan, '2026-10-09 03:00:00', $actor]]);
        $stepId = $transfer->steps()->value('id');

        $props = $this->props(role: 'admin', tenant: $this->jp);
        $json = json_encode($props, JSON_THROW_ON_ERROR);

        foreach (['RUANG-RAHASIA-ZZ9', 'CATATAN-RAHASIA-ZZ9', 'Pelaku Rahasia Qwerty', 'Pembuat Rahasia Asdfg', 'NOMOR-TUJUAN-ZZ9', 'RUANG-TUJUAN-ZZ9',
            $asset->id, $loan->id, $creator->id, $actor->id, $stepId, '7b7a3f40-0000-4000-8000-000000000001', $transfer->id, '/assets/'.$asset->id] as $secret) {
            $this->assertStringNotContainsString($secret, $json, "Nilai [{$secret}] bocor ke sisi tujuan.");
        }

        // Kontrol positif: sisi asal memang menerima nilai yang dapat ditampilkan.
        $originJson = json_encode($this->props(), JSON_THROW_ON_ERROR);
        $this->assertStringContainsString('RUANG-RAHASIA-ZZ9', $originJson);
        $this->assertStringContainsString('Pelaku Rahasia Qwerty', $originJson);
        // Tetap tidak pernah dikirim ke sisi mana pun.
        foreach ([$loan->id, $creator->id, $actor->id, $stepId, 'NOMOR-TUJUAN-ZZ9', 'RUANG-TUJUAN-ZZ9'] as $neverSent) {
            $this->assertStringNotContainsString($neverSent, $originJson, "Nilai [{$neverSent}] terkirim ke sisi asal.");
        }
    }

    public function test_a_user_in_both_tenants_active_in_the_destination_gets_only_the_destination_payload(): void
    {
        $this->transfer($this->sy, $this->jp, ['from_room_text' => 'RUANG-RAHASIA-QQ1', 'note' => 'CATATAN-QQ1']);

        $user = $this->userWithRole($this->sy, Role::query()->where('code', 'admin')->firstOrFail());
        $this->userWithRole($this->jp, Role::query()->where('code', 'admin')->firstOrFail(), $user);

        $session = [TenantContext::SESSION_KEY => $this->jp->id];
        $this->rememberActor($user, $session);
        $response = $this->actingAs($user)->withSession($session)
            ->getScreen(route('transfer-ledger.index'))->assertOk();
        $json = json_encode($response->viewData('page')['props'], JSON_THROW_ON_ERROR);

        $this->assertStringNotContainsString('RUANG-RAHASIA-QQ1', $json);
        $this->assertStringNotContainsString('CATATAN-QQ1', $json);
        // Kontrol positif: baris tujuan memang ada di respons tertunda, dan sisi asal (sesi SY) memuat nilai itu.
        $this->assertSame('in', $response->viewData('page')['props']['transfers']['data'][0]['direction']);
        $this->assertStringContainsString('"direction":"in"', $this->lastDeferredPartial->getContent());
        $this->assertStringNotContainsString('RUANG-RAHASIA-QQ1', $this->lastDeferredPartial->getContent());
        $this->rememberActor($user, [TenantContext::SESSION_KEY => $this->sy->id]);
        $originJson = json_encode($this->getScreen(route('transfer-ledger.index'))->viewData('page')['props'], JSON_THROW_ON_ERROR);
        $this->assertStringContainsString('RUANG-RAHASIA-QQ1', $originJson);
        $this->assertSame('in', $response->viewData('page')['props']['transfers']['data'][0]['direction']);
    }

    public function test_the_asset_link_is_origin_only_and_follows_asset_view(): void
    {
        $this->transfer($this->sy, $this->jp);

        // Tujuan punya asset.view (Admin) tetapi tidak pernah menerima tautan (BR-145).
        $destinationRow = $this->props(role: 'admin', tenant: $this->jp)['transfers']['data'][0];
        $this->assertArrayNotHasKey('asset_href', $destinationRow);

        // Asal tanpa asset.view: kunci ada tetapi null.
        $user = $this->userWithRole($this->sy, $this->roleWith('uji-lihat-buku', ['movement.view']));
        $session = [TenantContext::SESSION_KEY => $this->sy->id];
        $this->rememberActor($user, $session);
        $response = $this->actingAs($user)->withSession($session)
            ->getScreen(route('transfer-ledger.index'))->assertOk();
        $this->assertNull($response->viewData('page')['props']['transfers']['data'][0]['asset_href']);
        $this->assertFalse($response->viewData('page')['props']['can']['view_asset']);
    }

    public function test_the_type_and_direction_filters_apply_and_a_hibah_row_is_never_held(): void
    {
        $out = $this->transfer($this->sy, $this->jp);
        $in = $this->transfer($this->jp, $this->sy);
        $hibah = $this->transfer($this->sy, $this->jp, ['type' => InterTenantTransferType::Hibah, 'status' => InterTenantTransferStatus::Diajukan]);

        $this->assertEqualsCanonicalizing([$out->id, $in->id, $hibah->id], $this->ids());
        $this->assertSame([$hibah->id], $this->ids(['type' => 'hibah']));
        $this->assertEqualsCanonicalizing([$out->id, $in->id], $this->ids(['type' => 'pinjam']));
        $this->assertEqualsCanonicalizing([$out->id, $hibah->id], $this->ids(['direction' => 'out']));
        $this->assertSame([$in->id], $this->ids(['direction' => 'in']));
        // Id tenant dari klien tidak pernah diterima.
        $this->assertEqualsCanonicalizing([$out->id, $in->id, $hibah->id], $this->ids(['from_tenant_id' => $this->ag->id, 'to_tenant_id' => $this->ag->id]));
        $this->assertSame([], $this->props(['direction' => 'in'], 'admin', $this->ag)['transfers']['data']);
    }

    public function test_the_status_filter_accepts_enum_values_and_held_matches_the_held_scope(): void
    {
        $running = $this->loanTransfer(InterTenantTransferStatus::Berjalan, loanReturned: false);
        $stuckOpen = $this->loanTransfer(InterTenantTransferStatus::Berjalan, loanReturned: true);
        $stuckDone = $this->loanTransfer(InterTenantTransferStatus::Selesai, loanReturned: false);
        $done = $this->loanTransfer(InterTenantTransferStatus::Selesai, loanReturned: true);

        $this->assertEqualsCanonicalizing([$running->id, $stuckOpen->id], $this->ids(['status' => 'berjalan']));
        $this->assertEqualsCanonicalizing([$stuckDone->id, $done->id], $this->ids(['status' => 'selesai']));

        $heldFromScope = InterTenantTransfer::query()->held()->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$stuckOpen->id, $stuckDone->id], $heldFromScope);
        $this->assertEqualsCanonicalizing($heldFromScope, $this->ids(['status' => 'tertahan']));

        $props = $this->props();
        $this->assertSame(2, $props['held_count']);
        $flags = collect($props['transfers']['data'])->pluck('held', 'id')->all();
        $this->assertEquals([$running->id => false, $stuckOpen->id => true, $stuckDone->id => true, $done->id => false], array_intersect_key($flags, array_flip([$running->id, $stuckOpen->id, $stuckDone->id, $done->id])));
        // Penanda Tertahan tampil di kedua sisi (default arsitek).
        $byNumber = [];
        foreach ([$running, $stuckOpen, $stuckDone, $done] as $row) {
            $byNumber[$row->transfer_number] = $flags[$row->id];
        }
        $destination = $this->props(role: 'admin', tenant: $this->jp);
        $destinationFlags = collect($destination['transfers']['data'])->pluck('held', 'transfer_number')->all();
        $this->assertEquals($byNumber, $destinationFlags);
        // Sisi tujuan: filter Tertahan bekerja dan jumlah pita benar.
        $this->assertSame(2, $destination['held_count']);
        $heldNumbers = [$stuckOpen->transfer_number, $stuckDone->transfer_number];
        $this->assertEqualsCanonicalizing($heldNumbers, collect($this->props(['status' => 'tertahan'], 'admin', $this->jp)['transfers']['data'])->pluck('transfer_number')->all());
        // held_step: nilai enum langkah yang belum selesai, di kedua sisi; null bila tidak Tertahan.
        $steps = fn (array $props): array => collect($props['transfers']['data'])->pluck('held_step', 'transfer_number')->all();
        $expected = [$running->transfer_number => null, $stuckOpen->transfer_number => 'dikembalikan', $stuckDone->transfer_number => 'berjalan', $done->transfer_number => null];
        $this->assertEquals($expected, $steps($destination));
        $this->assertEquals($expected, $steps($props));
        foreach (array_filter($expected) as $value) {
            $this->assertNotSame('', __('ui.transfer_ledger.status.'.$value));
        }
        // Keterlambatan BUKAN Tertahan.
        $this->assertFalse($flags[$running->id]);
    }

    public function test_array_filter_values_are_ignored_not_errors(): void
    {
        $row = $this->transfer($this->sy, $this->jp);

        $props = $this->actingAsRole('admin')->getScreen('/transfer-ledger?type[]=hibah&status[]=tertahan&direction[]=in')->assertOk()->viewData('page')['props'];

        $this->assertSame([$row->id], collect($props['transfers']['data'])->pluck('id')->all());
        $this->assertSame([], $props['filters']);
    }

    public function test_the_date_filters_use_wib_calendar_days_with_inclusive_bounds(): void
    {
        // 16.59.59 UTC = 23.59.59 WIB tanggal 9; 17.00.00 UTC = 00.00.00 WIB tanggal 10.
        $lateOnNinth = $this->transfer($this->sy, $this->jp, ['created_at' => '2026-10-09 16:59:59']);
        $earlyOnTenth = $this->transfer($this->sy, $this->jp, ['created_at' => '2026-10-09 17:00:00']);
        $earlyOnNinth = $this->transfer($this->sy, $this->jp, ['created_at' => '2026-10-08 17:00:00']);

        $this->assertEqualsCanonicalizing([$lateOnNinth->id, $earlyOnNinth->id], $this->ids(['from' => '2026-10-09', 'to' => '2026-10-09']));
        $this->assertSame([$earlyOnTenth->id], $this->ids(['from' => '2026-10-10', 'to' => '2026-10-10']));
        $this->assertSame([$earlyOnTenth->id], $this->ids(['from' => '2026-10-10']));
        $this->assertEqualsCanonicalizing([$lateOnNinth->id, $earlyOnNinth->id], $this->ids(['to' => '2026-10-09']));
    }

    public function test_invalid_filter_values_are_ignored_not_errors(): void
    {
        $row = $this->transfer($this->sy, $this->jp);

        $props = $this->props(['type' => 'sementara', 'direction' => 'samping', 'status' => 'tertunda', 'from' => 'bukan-tanggal', 'to' => '2026-02-31', 'page' => 'x']);

        $this->assertSame([$row->id], collect($props['transfers']['data'])->pluck('id')->all());
        $this->assertSame([], $props['filters']);
    }

    public function test_the_two_empty_states_are_distinguishable(): void
    {
        $empty = $this->props();
        $this->assertFalse($empty['has_any']);
        $this->assertSame(0, $empty['transfers']['total']);

        $this->transfer($this->sy, $this->jp);
        $filtered = $this->props(['type' => 'hibah']);
        $this->assertTrue($filtered['has_any']);
        $this->assertSame(0, $filtered['transfers']['total']);
        $this->assertSame(['type' => 'hibah'], $filtered['filters']);
    }

    public function test_a_page_beyond_the_last_redirects_to_the_last_page(): void
    {
        $this->transfer($this->sy, $this->jp);

        $this->actingAsRole('admin')->get(route('transfer-ledger.index', ['page' => 99]))
            ->assertRedirect(route('transfer-ledger.index', ['page' => 1]));
    }

    public function test_rows_are_newest_first_and_paginated_at_25(): void
    {
        $oldest = $this->transfer($this->sy, $this->jp, ['created_at' => '2026-09-01 03:00:00']);
        $newest = $this->transfer($this->sy, $this->jp, ['created_at' => '2026-10-01 03:00:00']);
        for ($i = 0; $i < 25; $i++) {
            $this->transfer($this->sy, $this->jp, ['created_at' => '2026-09-15 03:00:00']);
        }

        $first = $this->props()['transfers'];
        $this->assertSame(27, $first['total']);
        $this->assertCount(25, $first['data']);
        $this->assertSame($newest->id, $first['data'][0]['id']);

        $second = $this->props(['page' => 2])['transfers'];
        $this->assertCount(2, $second['data']);
        $this->assertSame($oldest->id, $second['data'][1]['id']);
    }

    public function test_the_query_count_does_not_grow_with_the_number_of_rows(): void
    {
        $this->loanTransfer(InterTenantTransferStatus::Berjalan, loanReturned: true);
        $actor = User::factory()->create();
        $this->transfer($this->sy, $this->jp, [], [[InterTenantTransferStatus::Diajukan, '2026-10-09 03:00:00', $actor], [InterTenantTransferStatus::Berjalan, '2026-10-09 03:00:00', $actor]]);

        // Data campuran: tenant aktif sebagai ASAL (SY -> JP) dan sebagai TUJUAN (JP -> SY).
        $this->transfer($this->jp, $this->sy, [], [[InterTenantTransferStatus::Berjalan, '2026-10-09 03:00:00']]);

        // Diukur pada permintaan TERTUNDA; jumlah baris diverifikasi (rescue membuat gagal tetap 200).
        $countFor = function (string $role, Tenant $tenant, int $rows): int {
            $this->actingAsRole($role, $tenant);

            return count($this->deferredQueries(route('transfer-ledger.index'), ['transfers'], $this->deferredActor, $this->deferredSession, 'transfers.data', $rows));
        };

        $originSmall = $countFor('admin', $this->sy, 3);
        $destinationSmall = $countFor('admin', $this->jp, 3);

        for ($i = 0; $i < 8; $i++) {
            if ($i < 1) {
                $this->loanTransfer(InterTenantTransferStatus::Selesai, loanReturned: false);
            }

            if ($i < 4) {
                $this->transfer($this->jp, $this->sy, [], [[InterTenantTransferStatus::Berjalan, '2026-10-09 03:00:00']]);
            }

            $this->transfer($this->sy, $this->jp, [], [[InterTenantTransferStatus::Diajukan, '2026-10-09 03:00:00', User::factory()->create()], [InterTenantTransferStatus::Berjalan, '2026-10-09 03:00:00']]);
        }

        // 3 awal + 8 transfer + 1 pinjam + 4 arah balik = 16 baris, di kedua sisi (kode Lokasi pabrik hanya 10 nilai: sedikit aset).
        $this->assertSame($originSmall, $countFor('admin', $this->sy, 16));
        $this->assertSame($destinationSmall, $countFor('admin', $this->jp, 16));
    }

    public function test_there_is_no_write_route_under_the_screen_uri(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route): bool => str_starts_with($route->uri(), 'transfer-ledger'));

        $this->assertCount(1, $routes);
        $this->assertSame(['GET', 'HEAD'], $routes->first()->methods());
        $this->assertSame('transfer-ledger.index', $routes->first()->getName());
    }

    public function test_a_soft_deleted_counterparty_tenant_does_not_break_the_screen(): void
    {
        $this->transfer($this->sy, $this->ag);
        $this->ag->delete();

        $row = $this->props()['transfers']['data'][0];

        $this->assertSame('AG', $row['counterparty_code']);
    }
}
