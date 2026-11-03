<?php

namespace Tests\Feature\PurchaseOrders;

use App\Exceptions\PurchaseOrderException;
use App\Models\Asset;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Role;
use App\Models\User;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use App\Support\Scan\ScanCodeResolver;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsPurchaseOrders;
use Tests\Concerns\LoadsDeferredInertiaProps;
use Tests\TestCase;

/**
 * Checkpoint 6.5b, commit 4b -- `GET purchase-orders/scan-candidate` (S1 sampai S4): endpoint JSON baca-saja yang
 * memakai `ScanCodeResolver` apa adanya. Wewenang S2 (`po.create` + `maintenance.view` + `asset.scan-qr` +
 * `asset.view`), isolasi tenant (jawaban identik untuk tenant lain dan nomor fiktif), QR ruangan ditolak (S4), satu
 * bentuk kandidat, dan jumlah query yang tidak bergantung pada keadaan aset.
 */
class PurchaseOrderScanCandidateTest extends TestCase
{
    use BuildsPurchaseOrders, LoadsDeferredInertiaProps, RefreshDatabase;

    private const SY_NUMBER = 'SY-070-000123-2026';

    private const JP_NUMBER = 'JP-070-000001-2026';

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPurchaseOrders();
        Storage::fake(PurchaseOrderFiles::disk());
    }

    protected function tearDown(): void
    {
        $this->tearDownPurchaseOrders();

        parent::tearDown();
    }

    /**
     * @return array<string, mixed>
     */
    private function tenantSession(): array
    {
        return [TenantContext::SESSION_KEY => $this->tenant->id];
    }

    private function scan(string $code, ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? $this->poUser())->withSession($this->tenantSession())
            ->getJson(route('purchase-orders.scan-candidate', ['code' => $code]));
    }

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function scanRoleOutcomes(): array
    {
        return [
            'admin' => ['admin', 200],
            'inventaris' => ['inventaris', 200],
            'sarpras' => ['sarpras', 200],
            'bendahara' => ['bendahara', 403],
            'sekretariat' => ['sekretariat', 403],
            'romo' => ['romo', 403],
            'auditor' => ['auditor', 403],
        ];
    }

    /**
     * P29
     */
    #[DataProvider('scanRoleOutcomes')]
    public function test_p29_the_scan_endpoint_is_open_to_po_writers_with_scan_and_view_only(string $role, int $status): void
    {
        $this->poAsset(overrides: ['asset_number' => self::SY_NUMBER]);

        $this->scan(self::SY_NUMBER, $this->poUser($role))->assertStatus($status);
    }

    public function test_p29_a_custom_role_needs_every_capability_and_guests_get_401(): void
    {
        $this->poAsset(overrides: ['asset_number' => self::SY_NUMBER]);
        $noScan = $this->userWithRole($this->tenant, $this->roleWith('tanpa_scan', ['po.create', 'maintenance.view', 'asset.view']));
        $noView = $this->userWithRole($this->tenant, $this->roleWith('tanpa_lihat', ['po.create', 'maintenance.view', 'asset.scan-qr']));
        $all = $this->userWithRole($this->tenant, $this->roleWith('lengkap', ['po.create', 'maintenance.view', 'asset.view', 'asset.scan-qr']));

        $this->scan(self::SY_NUMBER, $noScan)->assertForbidden();
        $this->scan(self::SY_NUMBER, $noView)->assertForbidden();
        $this->scan(self::SY_NUMBER, $all)->assertOk();
    }

    public function test_p29_a_guest_gets_401_as_json(): void
    {
        $this->poAsset(overrides: ['asset_number' => self::SY_NUMBER]);

        $this->getJson(route('purchase-orders.scan-candidate', ['code' => self::SY_NUMBER]))->assertUnauthorized();
    }

    /**
     * P30
     */
    public function test_p30_a_free_asset_returns_the_one_candidate_shape(): void
    {
        $asset = $this->poAsset(overrides: ['asset_number' => self::SY_NUMBER]);
        $response = $this->scan(self::SY_NUMBER)->assertOk();
        $candidate = $response->json();
        $keys = array_keys($candidate);
        sort($keys);

        $this->assertSame(['asset_id', 'asset_number', 'blocked_reason', 'name', 'room'], $keys);
        $this->assertSame($asset->id, $candidate['asset_id']);
        $this->assertNull($candidate['blocked_reason']);

        // Sama persis dengan bentuk kandidat dari baris `?ids[]=` (tanpa kunci harga) dan dari kotak cari.
        $form = $this->actingAs($this->poUser())->withSession($this->tenantSession())
            ->get(route('purchase-orders.create', ['type' => 'rutin', 'ids' => [$asset->id]]))->assertOk()
            ->viewData('page')['props']['rows'][0];
        unset($form['unit_price'], $form['quantity'], $form['note']);
        $this->assertSame($candidate, $form);

        $url = route('purchase-orders.create', 'rutin');
        $page = $this->actingAs($this->poUser())->withSession($this->tenantSession())->get($url)->viewData('page');
        $search = $this->partialRequest($url.'?asset_q=SY-070-000123', $page['component'], $page['version'], ['asset_candidates'], $this->poUser(), $this->tenantSession());
        $this->assertSame([$candidate], $search->json('props.asset_candidates'));
    }

    /**
     * P31
     */
    public function test_p31_an_asset_of_another_tenant_and_a_missing_number_get_the_identical_answer(): void
    {
        $user = $this->poUser('admin');
        $this->userWithRole($this->other, Role::query()->where('code', 'admin')->firstOrFail(), $user);
        $foreign = $this->poAsset($this->other, overrides: ['asset_number' => self::JP_NUMBER]);

        $theirs = $this->scan(self::JP_NUMBER, $user);
        $missing = $this->scan('SY-070-999999-2026', $user);

        $theirs->assertStatus(422)->assertJsonPath('reason', 'not_found');
        $missing->assertStatus(422)->assertJsonPath('reason', 'not_found');
        $this->assertSame($missing->getContent(), $theirs->getContent());
        $this->assertStringNotContainsString(self::JP_NUMBER, (string) $theirs->getContent());
        $this->assertStringNotContainsString($foreign->id, (string) $theirs->getContent());
        $this->assertSame(['message' => __('ui.purchase_order.scan.errors.not_found'), 'reason' => 'not_found'], $theirs->json());

        $this->scan('halo', $user)->assertStatus(422)->assertJson(['reason' => 'unrecognized', 'message' => __('ui.purchase_order.scan.errors.unrecognized')]);
    }

    /**
     * P32
     */
    public function test_p32_room_qr_codes_are_rejected_without_telling_apart_a_real_room(): void
    {
        // `location_id`, bukan relasi: Ruangan tenant lain tersaring TenantScope pada relasi.
        $ownRoomId = $this->poAsset()->location_id;
        $foreignRoomId = $this->poAsset($this->other)->location_id;
        $ownUrl = url('/qr/ruangan/'.$ownRoomId);
        $foreignUrl = url('/qr/ruangan/'.$foreignRoomId);

        // Ruangan SY memang ada dan dikenali sebagai Ruangan oleh pembeda kode (lawan: ruangan tenant lain).
        $this->assertSame('room', app(ScanCodeResolver::class)->resolve($ownUrl)->kind->value);

        $mine = $this->scan($ownUrl)->assertStatus(422)->assertJsonPath('reason', 'room_code');
        $theirs = $this->scan($foreignUrl)->assertStatus(422)->assertJsonPath('reason', 'room_code');

        $this->assertSame($mine->getContent(), $theirs->getContent());
        $this->assertStringNotContainsString($ownRoomId, (string) $mine->getContent());
        $this->assertSame(__('ui.purchase_order.scan.errors.room_code'), $mine->json('message'));
    }

    /**
     * P33
     */
    public function test_p33_the_hint_comes_from_the_draft_blocking_rule(): void
    {
        $lost = $this->poAsset(statusCode: 'HILANG', overrides: ['asset_number' => 'SY-070-000201-2026']);
        $claimed = $this->poAsset(overrides: ['asset_number' => 'SY-070-000202-2026']);
        $draftOnly = $this->poAsset(overrides: ['asset_number' => 'SY-070-000203-2026']);
        $this->makeActivePo([$claimed]);
        $this->makeDraft([$draftOnly]);

        $this->assertSame(PurchaseOrderException::messageFor('asset_locked'), $this->scan('SY-070-000201-2026')->assertOk()->json('blocked_reason'));
        $this->assertSame(PurchaseOrderException::messageFor('asset_in_active_po'), $this->scan('SY-070-000202-2026')->assertOk()->json('blocked_reason'));
        // Aset yang hanya ada di Draft tidak terhalang (G-192).
        $this->assertNull($this->scan('SY-070-000203-2026')->assertOk()->json('blocked_reason'));
        $this->assertNotSame($lost->id, $claimed->id);
    }

    /**
     * P34
     */
    public function test_p34_the_query_count_does_not_depend_on_the_state_of_the_asset(): void
    {
        $free = $this->poAsset(overrides: ['asset_number' => 'SY-070-000301-2026']);
        $claimed = $this->poAsset(overrides: ['asset_number' => 'SY-070-000302-2026']);
        $this->makeActivePo([$claimed]);
        $this->assertNotNull($free->id);
        $user = $this->poUser();
        $count = function (string $number) use ($user): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->scan($number, $user)->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $this->scan('SY-070-000301-2026', $user)->assertOk();
        $freeCount = $count('SY-070-000301-2026');
        $claimedCount = $count('SY-070-000302-2026');

        $this->assertSame($freeCount, $claimedCount);
        // Angka terukur (catatan PR): kunci supaya penambahan kueri per permintaan terlihat.
        $this->assertSame(8, $freeCount);
    }

    /**
     * P35
     */
    public function test_p35_the_resolver_normalizes_case_nbsp_and_dashes(): void
    {
        $asset = $this->poAsset(overrides: ['asset_number' => self::SY_NUMBER]);

        $this->assertSame($asset->id, $this->scan("\u{00A0}sy\u{2013}070\u{2013}000123\u{2013}2026\u{00A0}")->assertOk()->json('asset_id'));
    }

    /**
     * P36
     */
    public function test_p36_an_empty_or_oversized_code_is_a_validation_error(): void
    {
        $this->scan('')->assertStatus(422)->assertJsonValidationErrors('code');
        $this->scan(str_repeat('A', 2049))->assertStatus(422)->assertJsonValidationErrors('code');
        $this->scan(str_repeat('A', 2048))->assertStatus(422)->assertJsonPath('reason', 'unrecognized');
    }

    /**
     * P37 (penjaga regresi, bukan bukti mutasi: endpoint ini memang tidak punya jalur tulis)
     */
    public function test_p37_a_scan_writes_nothing(): void
    {
        $asset = $this->poAsset(overrides: ['asset_number' => self::SY_NUMBER]);
        $before = [
            PurchaseOrder::query()->count(),
            PurchaseOrderItem::query()->count(),
            DB::table('assets')->where('id', $asset->id)->value('updated_at'),
        ];

        $this->scan(self::SY_NUMBER)->assertOk();
        $this->scan('SY-070-999999-2026')->assertStatus(422);

        $this->assertSame($before, [
            PurchaseOrder::query()->count(),
            PurchaseOrderItem::query()->count(),
            DB::table('assets')->where('id', $asset->id)->value('updated_at'),
        ]);
    }
}
