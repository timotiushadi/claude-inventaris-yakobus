<?php

namespace Tests\Feature\PurchaseOrders;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderPayment;
use App\Models\User;
use App\Support\PurchaseOrders\Payments\PurchaseOrderPaymentRecorder;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\DeadlockException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsPurchaseOrderPayments;
use Tests\Concerns\BuildsPurchaseOrders;
use Tests\Concerns\CapturesLogRecords;
use Tests\TestCase;

/**
 * Checkpoint 6.11c, PH1 sampai PH11 dan PY21 (SQLite) -- rute Catat dan Batalkan Pembayaran PO serta unduh invoice: gerbang wewenang per
 * peran, isolasi tenant dan `scopeBindings` (404), bentuk jawaban Inertia (303 + toast, `errors.*` di sesi) dan JSON (201/200 `{message,
 * result}`, 422 `{message, reason, errors}`, 409 `{message, reason}`), validasi berkas, korban deadlock, penyajian invoice, dan isi log.
 */
class PurchaseOrderPaymentHttpTest extends TestCase
{
    use BuildsPurchaseOrderPayments, BuildsPurchaseOrders, CapturesLogRecords, RefreshDatabase;

    private const INERTIA = ['X-Inertia' => 'true'];

    private const JSON = ['Accept' => 'application/json'];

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

    private function as(User $user, ?string $tenantId = null): static
    {
        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $tenantId ?? $this->tenant->id]);
    }

    /**
     * @param  array<string, mixed>|null  $body
     * @param  array<string, string>  $headers
     */
    private function store(User $user, PurchaseOrder $order, ?array $body = null, array $headers = self::JSON): TestResponse
    {
        return $this->as($user)->post(route('purchase-orders.payments.store', $order), $body ?? ['amount' => '10.00', 'paid_on' => '2026-10-15', 'expected_entry_count' => $this->entryCountOf($order)], $headers);
    }

    /**
     * @param  array<string, mixed>|null  $body
     * @param  array<string, string>  $headers
     */
    private function void(User $user, PurchaseOrder $order, PurchaseOrderPayment|string $payment, ?array $body = null, array $headers = self::JSON): TestResponse
    {
        $id = $payment instanceof PurchaseOrderPayment ? $payment->id : $payment;

        return $this->as($user)->post(route('purchase-orders.payments.void', [$order, $id]), $body ?? ['reason' => 'Salah catat', 'expected_entry_count' => $this->entryCountOf($order)], $headers);
    }

    private function invoice(User $user, PurchaseOrder $order, PurchaseOrderPayment $payment): TestResponse
    {
        return $this->as($user)->get(route('purchase-orders.payments.invoice', [$order, $payment]));
    }

    /**
     * @return list<string>
     */
    private function storedFiles(): array
    {
        return Storage::disk(PurchaseOrderFiles::disk())->allFiles('purchase-orders');
    }

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function writeRoles(): array
    {
        return ['admin' => ['admin', 303], 'inventaris' => ['inventaris', 303], 'bendahara' => ['bendahara', 303], 'sarpras' => ['sarpras', 403], 'sekretariat' => ['sekretariat', 403], 'romo' => ['romo', 403], 'auditor' => ['auditor', 403]];
    }

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function viewRoles(): array
    {
        return ['admin' => ['admin', 200], 'inventaris' => ['inventaris', 200], 'bendahara' => ['bendahara', 200], 'sarpras' => ['sarpras', 200], 'sekretariat' => ['sekretariat', 200], 'romo' => ['romo', 403], 'auditor' => ['auditor', 403]];
    }

    #[DataProvider('writeRoles')]
    public function test_ph1_recording_is_open_to_admin_inventaris_and_bendahara_only(string $role, int $status): void
    {
        $order = $this->termsOrder();

        $this->store($this->poUser($role), $order, headers: self::INERTIA)->assertStatus($status);

        $this->assertSame($status === 303 ? 1 : 0, PurchaseOrderPayment::query()->count());
    }

    public function test_ph1_an_order_of_another_tenant_is_not_found(): void
    {
        $foreign = PurchaseOrder::factory()->create(['tenant_id' => $this->other->id]);
        $user = $this->poUser('bendahara');

        $this->store($user, $foreign, ['amount' => '1.00', 'paid_on' => '2026-10-15', 'expected_entry_count' => 0])->assertNotFound();
        $this->as($user)->post(route('purchase-orders.payments.void', [$foreign, (string) Str::uuid()]), ['reason' => 'x', 'expected_entry_count' => 0], self::JSON)->assertNotFound();
        $this->as($user)->get(route('purchase-orders.payments.invoice', [$foreign, (string) Str::uuid()]))->assertNotFound();
    }

    #[DataProvider('writeRoles')]
    public function test_ph2_voiding_is_open_to_the_same_roles(string $role, int $status): void
    {
        $order = $this->termsOrder();
        $payment = $this->recordPaymentForTest($order, '10.00');

        $this->void($this->poUser($role), $order, $payment, headers: self::INERTIA)->assertStatus($status);

        $this->assertSame($status === 303 ? 2 : 1, PurchaseOrderPayment::query()->count());
    }

    public function test_ph2_a_payment_of_another_order_in_the_same_tenant_is_not_found_for_holders_and_non_holders(): void
    {
        $order = $this->termsOrder();
        $second = $this->termsOrder();
        $foreignPayment = $this->recordPaymentForTest($second, '10.00');

        foreach (['bendahara', 'sarpras'] as $role) {
            $this->void($this->poUser($role), $order, $foreignPayment)->assertNotFound();
            $this->invoice($this->poUser($role), $order, $foreignPayment)->assertNotFound();
        }

        $this->assertSame(1, PurchaseOrderPayment::query()->count());
    }

    public function test_ph3_overpayment_is_a_form_error_for_inertia_and_422_for_json_and_stale_is_a_conflict(): void
    {
        $order = $this->termsOrder();
        $user = $this->poUser('bendahara');
        $body = ['amount' => '1000.01', 'paid_on' => '2026-10-15', 'expected_entry_count' => 0];

        $this->store($user, $order, $body, self::INERTIA)->assertStatus(302)->assertSessionHasErrors('amount');
        $json = $this->store($user, $order, $body)->assertUnprocessable();
        $this->assertSame('overpayment', $json->json('reason'));
        $this->assertSame(['amount'], array_keys($json->json('errors')));
        $this->assertStringContainsString('Rp 1.000', $json->json('errors.amount.0'));

        $stale = ['amount' => '1.00', 'paid_on' => '2026-10-15', 'expected_entry_count' => 9];
        $this->store($user, $order, $stale, self::INERTIA)->assertStatus(302)->assertSessionHas('inertia.flash_data.toast.message', __('ui.purchase_order_payment.flash.stale_payments'));
        $this->assertSame('info', session('inertia.flash_data.toast.type'));
        $conflict = $this->store($user, $order, $stale)->assertStatus(409);
        $this->assertSame('stale_payments', $conflict->json('reason'));
        $this->assertSame(0, PurchaseOrderPayment::query()->count());
    }

    public function test_ph4_a_numeric_json_amount_is_refused(): void
    {
        $order = $this->termsOrder();

        $response = $this->as($this->poUser('bendahara'))->postJson(route('purchase-orders.payments.store', $order), ['amount' => 600, 'paid_on' => '2026-10-15', 'expected_entry_count' => 0]);

        $response->assertUnprocessable();
        $this->assertSame('amount_invalid', $response->json('reason'));
        $this->assertSame(0, PurchaseOrderPayment::query()->count());
    }

    public function test_ph5_an_invoice_of_the_wrong_type_or_size_is_refused_and_nothing_is_stored(): void
    {
        config(['inventory.purchase_order_signed.max_kb' => 100]);
        $order = $this->termsOrder();
        $user = $this->poUser('bendahara');
        $base = ['amount' => '1.00', 'paid_on' => '2026-10-15', 'expected_entry_count' => 0];

        foreach ([UploadedFile::fake()->create('invoice.txt', 10, 'text/plain'), UploadedFile::fake()->create('besar.pdf', 200, 'application/pdf')] as $file) {
            $this->store($user, $order, [...$base, 'invoice' => $file], self::INERTIA)->assertStatus(302)->assertSessionHasErrors('invoice');
            $json = $this->store($user, $order, [...$base, 'invoice' => $file])->assertUnprocessable();
            $this->assertSame(['invoice'], array_keys($json->json('errors')));
        }

        $this->assertSame([], $this->storedFiles());
        $this->assertSame(0, PurchaseOrderPayment::query()->count());
    }

    public function test_ph6_the_invoice_is_served_as_a_private_attachment_with_the_documented_headers(): void
    {
        $order = $this->termsOrder();
        $payment = $this->recordPaymentForTest($order, '10.00', null, '2026-10-15', UploadedFile::fake()->create('invoice.pdf', 10, 'application/pdf'));

        foreach (self::viewRoles() as [$role, $status]) {
            $response = $this->invoice($this->poUser($role), $order, $payment)->assertStatus($status);

            if ($status === 200) {
                $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
                $this->assertStringContainsString('-invoice-2026-10-15.pdf', (string) $response->headers->get('Content-Disposition'));
                $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
                $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
                $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
                $this->assertSame("default-src 'none'; sandbox", $response->headers->get('Content-Security-Policy'));
            }
        }
    }

    public function test_ph6_a_row_without_a_file_a_foreign_kind_path_or_a_missing_file_is_not_found(): void
    {
        $order = $this->termsOrder();
        $user = $this->poUser('bendahara');
        $plain = $this->recordPaymentForTest($order, '10.00');
        $withFile = $this->recordPaymentForTest($order, '10.00', null, '2026-10-15', UploadedFile::fake()->create('invoice.pdf', 10, 'application/pdf'));
        $this->invoice($user, $order, $plain)->assertNotFound();
        $this->invoice($user, $order, $withFile)->assertOk();

        // Jalur scan ber-TTD PO yang SAMA (berkas ada) tidak disajikan sebagai invoice.
        $signed = 'purchase-orders/'.$this->tenant->id.'/'.$order->id.'-'.Str::uuid().'-signed.pdf';
        Storage::disk(PurchaseOrderFiles::disk())->put($signed, 'rahasia');
        DB::table('purchase_order_payments')->where('id', $withFile->id)->update(['invoice_path' => $signed]);
        $this->invoice($user, $order, $withFile)->assertNotFound();

        // Jalur invoice milik PO lain.
        $second = $this->termsOrder();
        $secondPayment = $this->recordPaymentForTest($second, '10.00', null, '2026-10-15', UploadedFile::fake()->create('invoice.pdf', 10, 'application/pdf'));
        DB::table('purchase_order_payments')->where('id', $withFile->id)->update(['invoice_path' => $secondPayment->invoice_path]);
        $this->invoice($user, $order, $withFile)->assertNotFound();
        $this->invoice($user, $second, $secondPayment)->assertOk();

        // Berkas hilang dari disk.
        Storage::disk(PurchaseOrderFiles::disk())->delete($secondPayment->invoice_path);
        $this->invoice($user, $second, $secondPayment)->assertNotFound();
    }

    public function test_ph7_a_deadlock_victim_is_answered_retry_and_the_invoice_is_discarded(): void
    {
        $order = $this->termsOrder();
        $recorder = new class(app(PurchaseOrderFiles::class)) extends PurchaseOrderPaymentRecorder
        {
            protected function totalOf(string $orderId): string
            {
                throw new DeadlockException('Deadlock found when trying to get lock; try restarting transaction');
            }
        };
        app()->instance(PurchaseOrderPaymentRecorder::class, $recorder);
        $user = $this->poUser('bendahara');
        $body = ['amount' => '1.00', 'paid_on' => '2026-10-15', 'expected_entry_count' => 0, 'invoice' => UploadedFile::fake()->create('invoice.pdf', 10, 'application/pdf')];

        $inertia = $this->store($user, $order, $body, self::INERTIA);
        $inertia->assertStatus(303)->assertSessionHas('inertia.flash_data.toast.message', __('ui.purchase_order_payment.flash.concurrency_retry'));
        $this->assertSame('error', session('inertia.flash_data.toast.type'));

        $json = $this->store($user, $order, $body)->assertStatus(409);
        $this->assertSame('concurrency_retry', $json->json('reason'));
        $this->assertSame([], $this->storedFiles());
        $this->assertSame(0, PurchaseOrderPayment::query()->count());
    }

    public function test_ph8_a_role_holding_only_one_of_the_two_capabilities_is_forbidden_per_policy_method(): void
    {
        $order = $this->termsOrder();
        $payment = $this->recordPaymentForTest($order, '10.00', null, '2026-10-15', UploadedFile::fake()->create('invoice.pdf', 10, 'application/pdf'));

        $cases = [
            'recordPayment' => ['po.payment.record', fn (User $u) => $this->store($u, $order), 303, self::INERTIA],
            'recordPayment void' => ['po.payment.record', fn (User $u) => $this->void($u, $order, $payment), 303, self::INERTIA],
            'viewPayments' => ['po.payment.view', fn (User $u) => $this->invoice($u, $order, $payment), 200, []],
        ];

        foreach ($cases as $label => [$capability, $send, $okStatus]) {
            $only = $this->userWithRole($this->tenant, $this->roleWith('hanya_aksi_'.Str::slug($label, '_'), [$capability]));
            $viewOnly = $this->userWithRole($this->tenant, $this->roleWith('hanya_lihat_'.Str::slug($label, '_'), ['maintenance.view']));
            $both = $this->userWithRole($this->tenant, $this->roleWith('keduanya_'.Str::slug($label, '_'), [$capability, 'maintenance.view']));

            $send($only)->assertForbidden();
            $send($viewOnly)->assertForbidden();
            $this->assertNotSame(403, $send($both)->getStatusCode(), $label);
        }
    }

    public function test_ph9_the_json_answers_have_exactly_the_documented_shapes(): void
    {
        $order = $this->termsOrder();
        $user = $this->poUser('bendahara');

        $created = $this->store($user, $order, ['amount' => '100.00', 'paid_on' => '2026-10-15', 'note' => 'Uang muka', 'expected_entry_count' => 0])->assertCreated();
        $this->assertSame(['message', 'result'], array_keys($created->json()));
        $this->assertSame('recorded', $created->json('result'));
        $payment = PurchaseOrderPayment::query()->firstOrFail();
        $this->assertSame('Uang muka', $payment->note);

        $voided = $this->void($user, $order, $payment, ['reason' => 'Salah', 'expected_entry_count' => 1])->assertOk();
        $this->assertSame(['message', 'result'], array_keys($voided->json()));
        $this->assertSame('voided', $voided->json('result'));

        $cases = [
            'amount' => [fn () => $this->store($user, $order, ['amount' => 'abc', 'paid_on' => '2026-10-15', 'expected_entry_count' => 2]), 'amount_invalid'],
            'paid_on' => [fn () => $this->store($user, $order, ['amount' => '1.00', 'paid_on' => '2026-10-16', 'expected_entry_count' => 2]), 'paid_on_invalid'],
            'note' => [fn () => $this->store($user, $order, ['amount' => '1.00', 'paid_on' => '2026-10-15', 'note' => str_repeat('x', 1001), 'expected_entry_count' => 2]), 'note_too_long'],
            'reason' => [fn () => $this->void($user, $order, $payment, ['reason' => '', 'expected_entry_count' => 2]), 'void_reason_required'],
            'payment' => [fn () => $this->void($user, $order, PurchaseOrderPayment::query()->whereNotNull('voids_payment_id')->firstOrFail(), ['reason' => 'x', 'expected_entry_count' => 2]), 'not_voidable'],
        ];

        foreach ($cases as $field => [$send, $reason]) {
            $response = $send()->assertUnprocessable();
            $this->assertSame(['message', 'reason', 'errors'], array_keys($response->json()), $field);
            $this->assertSame($reason, $response->json('reason'));
            $this->assertSame([$field], array_keys($response->json('errors')));
        }

        $conflicts = [
            [fn () => $this->void($user, $order, $payment, ['reason' => 'x', 'expected_entry_count' => 2]), 'already_voided'],
            [fn () => $this->store($user, $order, ['amount' => '1.00', 'paid_on' => '2026-10-15', 'expected_entry_count' => 0]), 'stale_payments'],
        ];

        foreach ($conflicts as [$send, $reason]) {
            $response = $send()->assertStatus(409);
            $this->assertSame(['message', 'reason'], array_keys($response->json()));
            $this->assertSame($reason, $response->json('reason'));
        }

        $draft = $this->makeDraft([$this->poAsset()]);
        $this->assertSame('payment_not_allowed', $this->store($user, $draft, ['amount' => '1.00', 'paid_on' => '2026-10-15', 'expected_entry_count' => 0])->assertStatus(409)->json('reason'));
    }

    public function test_ph10_voiding_a_void_row_is_a_form_error_and_a_payment_of_another_tenant_is_not_found(): void
    {
        $order = $this->termsOrder();
        $user = $this->poUser('bendahara');
        $payment = $this->recordPaymentForTest($order, '10.00');
        $void = $this->voidPaymentForTest($order, $payment);

        $this->void($user, $order, $void, headers: self::INERTIA)->assertStatus(302)->assertSessionHasErrors('payment');
        $json = $this->void($user, $order, $void)->assertUnprocessable();
        $this->assertSame(['payment'], array_keys($json->json('errors')));

        $foreignOrder = PurchaseOrder::factory()->create(['tenant_id' => $this->other->id]);
        $foreign = (new PurchaseOrderPayment)->forceFill([
            'tenant_id' => $this->other->id, 'purchase_order_id' => $foreignOrder->id, 'paid_on' => '2026-10-15', 'amount' => '1.00', 'created_by' => $user->id,
        ]);
        $foreign->save();

        $this->void($user, $order, $foreign->id)->assertNotFound();
        $this->void($user, $foreignOrder, $foreign->id)->assertNotFound();
        $this->assertSame(2, PurchaseOrderPayment::query()->count());
    }

    public function test_ph11_a_real_jpeg_invoice_is_stored_by_the_route_and_downloadable_even_after_the_payment_is_voided(): void
    {
        $order = $this->termsOrder();
        $user = $this->poUser('bendahara');

        $this->store($user, $order, ['amount' => '10.00', 'paid_on' => '2026-10-15', 'expected_entry_count' => 0, 'invoice' => UploadedFile::fake()->image('faktur.jpg', 20, 20)])->assertCreated();

        $payment = PurchaseOrderPayment::query()->firstOrFail();
        $this->assertMatchesRegularExpression('#/payments/[0-9a-f-]{36}\.jpg$#', $payment->invoice_path);
        $download = $this->invoice($user, $order, $payment)->assertOk();
        $this->assertStringStartsWith("\xFF\xD8", $download->streamedContent(), 'Isi berkas JPEG asli.');

        $this->voidPaymentForTest($order, $payment);
        $this->invoice($user, $order, $payment)->assertOk();
    }

    public function test_py21_a_refused_payment_writes_exactly_one_info_line_with_only_the_reason(): void
    {
        $order = $this->termsOrder();
        $user = $this->poUser('bendahara');
        $handler = $this->captureLogRecords();

        $this->store($user, $order, ['amount' => '2000.00', 'paid_on' => '2026-10-15', 'note' => 'catatan-rahasia-uji', 'expected_entry_count' => 0], self::INERTIA)->assertStatus(302);
        $this->store($user, $order, ['amount' => '3000.00', 'paid_on' => '2026-10-15', 'note' => 'catatan-rahasia-uji', 'expected_entry_count' => 5], self::INERTIA)->assertStatus(302);

        $records = array_values(array_filter($handler->getRecords(), fn ($r): bool => isset($r->context['reason'])));
        $this->assertCount(2, $records);
        $this->assertSame(['overpayment', 'stale_payments'], array_map(fn ($r): string => $r->context['reason'], $records));

        foreach ($records as $record) {
            $this->assertSame(['reason'], array_keys($record->context), 'Konteks hanya {reason}.');
            $this->assertSame('INFO', $record->level->getName());
        }

        $everything = json_encode(array_map(fn ($r): array => [$r->message, $r->context], $handler->getRecords()));
        foreach (['catatan-rahasia-uji', '2000.00', '2.000', '3000.00', '3.000'] as $secret) {
            $this->assertStringNotContainsString($secret, (string) $everything);
        }
    }
}
