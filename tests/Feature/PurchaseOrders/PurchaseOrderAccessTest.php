<?php

namespace Tests\Feature\PurchaseOrders;

use App\Exceptions\PurchaseOrderException;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Policies\PurchaseOrderPolicy;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsPurchaseOrders;
use Tests\Concerns\CapturesLogRecords;
use Tests\TestCase;

/**
 * Checkpoint 6.5a, S8 dan S18 -- wewenang dan isolasi rute tulis PO ({@see PurchaseOrderPolicy}: `po.create` DAN
 * `maintenance.view`, G-225), PO tenant lain 404 (TenantScope), dan perilaku jawaban: Inertia 303 + toast, JSON
 * 201/200/409/422, tolakan bisnis dicatat INFO (bukan galat), korban deadlock dijawab "coba lagi".
 */
class PurchaseOrderAccessTest extends TestCase
{
    use BuildsPurchaseOrders, CapturesLogRecords, RefreshDatabase;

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

    private function tenantSession(): array
    {
        return [TenantContext::SESSION_KEY => $this->tenant->id];
    }

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function roleOutcomes(): array
    {
        return [
            'admin' => ['admin', 303],
            'inventaris' => ['inventaris', 303],
            'sarpras' => ['sarpras', 303],
            'bendahara' => ['bendahara', 403],
            'sekretariat' => ['sekretariat', 403],
            'romo' => ['romo', 403],
            'auditor' => ['auditor', 403],
        ];
    }

    #[DataProvider('roleOutcomes')]
    public function test_s8_only_admin_inventaris_and_sarpras_can_create_and_update_a_draft(string $role, int $status): void
    {
        $user = $this->poUser($role);
        $asset = $this->poAsset();
        $order = $this->makeDraft([$this->poAsset()]);

        $created = $this->actingAs($user)->withSession($this->tenantSession())->post(route('purchase-orders.store'), $this->poPayload([$asset]));
        $updatePayload = ['expected_revision' => 1, ...array_diff_key($this->poPayload([$asset]), ['po_type' => 1])];
        $updated = $this->actingAs($user)->withSession($this->tenantSession())->put(route('purchase-orders.update', $order), $updatePayload);

        $created->assertStatus($status);
        $updated->assertStatus($status);
        $this->assertSame($status === 303 ? 2 : 1, PurchaseOrder::query()->count(), 'Role tanpa wewenang tidak boleh membuat PO.');
        $this->assertSame($status === 303 ? 2 : 1, $order->fresh()->revision);
    }

    public function test_s8_both_capabilities_are_required_and_a_guest_is_sent_to_login(): void
    {
        $asset = $this->poAsset();
        $order = $this->makeDraft([$this->poAsset()]);
        $payload = $this->poPayload([$asset]);

        $createOnly = $this->userWithRole($this->tenant, $this->roleWith('kustom_po_tanpa_lihat', ['po.create']));
        $viewOnly = $this->userWithRole($this->tenant, $this->roleWith('kustom_lihat_tanpa_po', ['maintenance.view']));
        $both = $this->userWithRole($this->tenant, $this->roleWith('kustom_keduanya', ['po.create', 'maintenance.view']));

        $this->actingAs($createOnly)->withSession($this->tenantSession())->post(route('purchase-orders.store'), $payload)->assertForbidden();
        $this->actingAs($viewOnly)->withSession($this->tenantSession())->post(route('purchase-orders.store'), $payload)->assertForbidden();
        $this->actingAs($createOnly)->withSession($this->tenantSession())->put(route('purchase-orders.update', $order), ['expected_revision' => 1, ...$payload])->assertForbidden();
        $this->assertSame(1, PurchaseOrder::query()->count());

        // Kontrol positif: memegang keduanya diterima.
        $this->actingAs($both)->withSession($this->tenantSession())->post(route('purchase-orders.store'), $payload)->assertRedirect();
        $this->assertSame(2, PurchaseOrder::query()->count());

        auth()->logout();
        $this->flushSession();
        $this->post(route('purchase-orders.store'), $payload)->assertRedirect('/login');
    }

    public function test_s8_a_purchase_order_of_another_tenant_is_a_404_and_stays_untouched(): void
    {
        $foreignAsset = $this->poAsset($this->other);
        app(TenantContext::class)->set($this->other, remember: false);
        $foreign = $this->poWriter()->create($this->poPayload([$foreignAsset]), null, $this->poUser('admin', $this->other));
        app(TenantContext::class)->set($this->tenant, remember: false);

        $mine = $this->poAsset();
        $payload = ['expected_revision' => 1, ...array_diff_key($this->poPayload([$mine]), ['po_type' => 1])];

        $this->actingAs($this->poUser())->withSession($this->tenantSession())->put(route('purchase-orders.update', $foreign->id), $payload, ['Accept' => 'application/json'])->assertNotFound();

        $this->assertSame([1, $this->other->id], [$foreign->fresh()->revision, $foreign->fresh()->tenant_id]);
        $this->assertSame([$foreignAsset->id], PurchaseOrderItem::query()->withoutGlobalScopes()->where('purchase_order_id', $foreign->id)->pluck('asset_id')->all());

        // Kontrol positif: pemilik tenant itu (konteks JP) dapat mengubahnya.
        $this->actingAs($this->poUser('admin', $this->other))->withSession([TenantContext::SESSION_KEY => $this->other->id])
            ->put(route('purchase-orders.update', $foreign->id), ['expected_revision' => 1, ...array_diff_key($this->poPayload([$foreignAsset]), ['po_type' => 1])], ['Accept' => 'application/json'])->assertOk();
    }

    public function test_s18_an_inertia_request_gets_a_redirect_with_a_toast_and_a_json_request_gets_201_then_200(): void
    {
        $asset = $this->poAsset();
        $user = $this->poUser();

        $inertia = $this->actingAs($user)->withSession($this->tenantSession())
            ->post(route('purchase-orders.store'), $this->poPayload([$asset]), ['X-Inertia' => 'true']);
        $inertia->assertStatus(303)->assertSessionHas('inertia.flash_data.toast.message', __('ui.purchase_order.flash.created'));
        $this->assertSame('success', session('inertia.flash_data.toast.type'));

        $order = PurchaseOrder::query()->sole();
        $updated = $this->actingAs($user)->withSession($this->tenantSession())
            ->put(route('purchase-orders.update', $order), ['expected_revision' => 1, ...array_diff_key($this->poPayload([$asset]), ['po_type' => 1])], ['X-Inertia' => 'true']);
        $updated->assertStatus(303)->assertSessionHas('inertia.flash_data.toast.message', __('ui.purchase_order.flash.updated'));

        $json = $this->actingAs($user)->withSession($this->tenantSession())->postJson(route('purchase-orders.store'), $this->poPayload([$this->poAsset()]))->assertCreated();
        $this->assertSame('SY/PO/R/0002/2026', $json->json('po_number'));
    }

    public function test_s18_business_rejections_are_logged_at_info_and_never_as_errors(): void
    {
        $handler = $this->captureLogRecords();
        $claimed = $this->poAsset();
        $this->makeActivePo([$claimed]);
        $user = $this->poUser();

        // 409 (konflik) dan 422 (larangan) keduanya penolakan yang ditangani.
        $this->actingAs($user)->withSession($this->tenantSession())->postJson(route('purchase-orders.store'), $this->poPayload([$claimed]))->assertConflict();
        $this->actingAs($user)->withSession($this->tenantSession())->postJson(route('purchase-orders.store'), $this->poPayload([$this->poAsset(statusCode: 'DIHAPUS')]))->assertUnprocessable();

        $reasons = collect($handler->getRecords())
            ->filter(fn ($record): bool => array_key_exists('reason', $record->context) && array_key_exists('purchase_order_id', $record->context))
            ->map(fn ($record): string => $record->context['reason'])->values()->all();

        $this->assertSame([PurchaseOrderException::REASON_ASSET_IN_ACTIVE_PO, PurchaseOrderException::REASON_ASSET_LOCKED], $reasons);
        $this->assertFalse($handler->hasErrorRecords(), 'Tolakan bisnis tidak boleh tercatat sebagai galat.');
        $this->assertTrue($handler->hasInfoRecords());
    }

    public function test_s18_every_conflict_reason_is_answered_409_and_every_other_reason_422(): void
    {
        $request = fn () => Request::create('/purchase-orders', 'POST', server: ['HTTP_ACCEPT' => 'application/json']);
        $exceptions = [
            PurchaseOrderException::REASON_ASSET_IN_ACTIVE_PO => PurchaseOrderException::assetInActivePurchaseOrder('po', 'asset'),
            PurchaseOrderException::REASON_PO_CHANGED => PurchaseOrderException::purchaseOrderChanged('po'),
            PurchaseOrderException::REASON_STALE_REVISION => PurchaseOrderException::staleRevision('po'),
            PurchaseOrderException::REASON_NOT_DRAFT => PurchaseOrderException::notDraft('po'),
            PurchaseOrderException::REASON_SEQUENCE_EXHAUSTED => PurchaseOrderException::sequenceExhausted('rutin', 2026),
            PurchaseOrderException::REASON_TRANSITION_NOT_ALLOWED => PurchaseOrderException::transitionNotAllowed('po', 'draft', 'ditutup'),
            PurchaseOrderException::REASON_MITRA_UNAVAILABLE => PurchaseOrderException::mitraUnavailable('m'),
            PurchaseOrderException::REASON_ASSET_UNAVAILABLE => PurchaseOrderException::assetUnavailable('a'),
            PurchaseOrderException::REASON_ASSET_LOCKED => PurchaseOrderException::assetLocked('a'),
            PurchaseOrderException::REASON_INVALID_INPUT => PurchaseOrderException::invalidInput('x'),
            PurchaseOrderException::REASON_ASSET_ON_LOAN => PurchaseOrderException::assetOnLoan('po', 'a'),
            PurchaseOrderException::REASON_ASSET_GRANT_OPEN => PurchaseOrderException::assetGrantOpen('po', 'a'),
            PurchaseOrderException::REASON_SIGNED_SCAN_INVALID => PurchaseOrderException::signedScanInvalid('po'),
            PurchaseOrderException::REASON_CANCEL_REASON_REQUIRED => PurchaseOrderException::cancelReasonRequired('po'),
            PurchaseOrderException::REASON_CANCEL_REASON_TOO_LONG => PurchaseOrderException::cancelReasonTooLong('po'),
        ];

        foreach ($exceptions as $reason => $exception) {
            $expected = in_array($reason, ['asset_in_active_po', 'po_changed', 'stale_revision', 'not_draft', 'transition_not_allowed'], true) ? 409 : 422;
            $this->assertSame($reason, $exception->reason);
            $this->assertSame($expected, $exception->render($request())->getStatusCode(), $reason);
        }
    }

    public function test_s18_an_exception_without_a_reason_is_a_code_path_error_not_a_user_message(): void
    {
        $this->assertFalse(PurchaseOrderException::guardedColumn('status')->report());
        $this->assertTrue(PurchaseOrderException::staleRevision('x')->report());
    }
}
