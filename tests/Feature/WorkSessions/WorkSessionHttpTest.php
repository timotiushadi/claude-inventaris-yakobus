<?php

namespace Tests\Feature\WorkSessions;

use App\Exceptions\WorkSessionException;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Models\WorkSession;
use App\Support\Tenancy\TenantContext;
use App\Support\WorkSessions\WorkSessionManager;
use App\Support\WorkSessions\WorkSessionToken;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use Tests\Concerns\BuildsWorkSessions;
use Tests\Concerns\CapturesLogRecords;
use Tests\TestCase;

/**
 * Checkpoint 6.7a, W9, W17 sampai W21, W28 -- rute JSON Buka, Tutup, dan Terbitkan Ulang Tautan
 * (`purchase-orders.work-sessions.*`): validasi isian, isolasi tenant dan `scopeBindings()`, bentuk jawaban ber-token
 * (`no-store`, tanpa session/flash), token tidak pernah tersimpan di mana pun, matriks kapabilitas (hanya Inventaris, dan
 * wajib bersama `maintenance.view`), serta pemetaan galat (409 `{message, reason}`, 422, korban deadlock -> 409 "coba lagi").
 */
class WorkSessionHttpTest extends TestCase
{
    use BuildsWorkSessions, CapturesLogRecords, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPurchaseOrders();
    }

    protected function tearDown(): void
    {
        $this->tearDownPurchaseOrders();

        parent::tearDown();
    }

    /**
     * @return array<string, string>
     */
    private function tenantSession(?string $tenantId = null): array
    {
        return [TenantContext::SESSION_KEY => $tenantId ?? $this->tenant->id];
    }

    private function as(User $user, ?string $tenantId = null): static
    {
        return $this->actingAs($user)->withSession($this->tenantSession($tenantId));
    }

    private function officer(): User
    {
        return $this->poUser('inventaris');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function openVia(User $user, PurchaseOrder $order, array $data = ['spk_number' => 'SPK/HTTP']): TestResponse
    {
        return $this->as($user)->postJson(route('purchase-orders.work-sessions.store', $order), $data);
    }

    // W9 ------------------------------------------------------------------------------------------------------------

    public function test_w9_spk_is_required_trimmed_and_limited_to_100_characters(): void
    {
        $order = $this->issuedPo();
        $user = $this->officer();

        foreach ([[], ['spk_number' => ''], ['spk_number' => '   '], ['spk_number' => str_repeat('a', 101)], ['spk_number' => ['x']]] as $bad) {
            $this->openVia($user, $order, $bad)->assertUnprocessable()->assertJsonValidationErrors('spk_number');
        }

        $this->assertSame(0, WorkSession::query()->count());

        // Kontrol positif: 100 karakter diterima; spasi di tepi dipangkas.
        $this->openVia($user, $order, ['spk_number' => '  '.str_repeat('a', 98).'  '])->assertCreated();
        $this->assertSame(str_repeat('a', 98), WorkSession::query()->firstOrFail()->spk_number);
    }

    public function test_w9_session_date_must_be_a_real_calendar_date_between_2000_and_2099(): void
    {
        $order = $this->issuedPo();
        $user = $this->officer();

        foreach (['2026-02-30', '2026-13-01', '1999-12-31', '2100-01-01', 'besok', '2026-1-5', '20261201'] as $bad) {
            $this->openVia($user, $order, ['spk_number' => 'SPK/1', 'session_date' => $bad])->assertUnprocessable()->assertJsonValidationErrors('session_date');
        }

        $this->assertSame(0, WorkSession::query()->count());
        $this->openVia($user, $order, ['spk_number' => 'SPK/1', 'session_date' => null])->assertCreated();
        $this->assertNull(WorkSession::query()->firstOrFail()->session_date);

        $second = $this->issuedPo();
        $this->openVia($user, $second, ['spk_number' => 'SPK/2', 'session_date' => '2026-12-01'])->assertCreated();
        $this->assertSame('2026-12-01', WorkSession::query()->where('purchase_order_id', $second->id)->firstOrFail()->session_date->format('Y-m-d'));
    }

    public function test_w9_an_invalid_session_date_gets_exactly_one_error_message(): void
    {
        $order = $this->issuedPo();

        foreach (['2026-02-30', '1999-12-31', 'besok', '2100-01-01'] as $bad) {
            $response = $this->openVia($this->officer(), $order, ['spk_number' => 'SPK/1', 'session_date' => $bad])->assertUnprocessable();
            $this->assertCount(1, $response->json('errors.session_date'), $bad.': '.json_encode($response->json('errors')));
        }
    }

    public function test_w18_without_an_accept_header_the_token_never_reaches_the_session_or_a_redirect(): void
    {
        $user = $this->officer();
        $order = $this->issuedPo();

        // Gagal validasi tanpa Accept: redirect biasa; Location dan session tidak memuat apa pun dari token.
        $bad = $this->as($user)->post(route('purchase-orders.work-sessions.store', $order), ['spk_number' => '']);
        $bad->assertRedirect();
        $this->assertStringNotContainsString('SY.', (string) $bad->headers->get('Location'));
        $this->assertSame(0, WorkSession::query()->count());

        // Sukses tanpa Accept: tetap JSON 201 (bukan redirect), token hanya di badan, tidak di session.
        $ok = $this->as($user)->post(route('purchase-orders.work-sessions.store', $order), ['spk_number' => 'SPK/NOACCEPT']);
        $ok->assertCreated();
        $this->assertNull($ok->headers->get('Location'));
        $secret = WorkSessionToken::parse((string) $ok->json('token'))['secret'];
        $this->assertStringNotContainsString($secret, (string) json_encode(session()->all()));
        $this->assertStringContainsString('no-store', (string) $ok->headers->get('Cache-Control'));
    }

    public function test_w9_token_tenant_and_order_fields_in_the_body_are_ignored(): void
    {
        $order = $this->issuedPo();
        $foreign = $this->issuedPo();
        $bodyToken = 'SY.'.str_repeat('Q', 48);

        $response = $this->openVia($this->officer(), $order, [
            'spk_number' => 'SPK/IGNORE', 'token' => $bodyToken, 'token_hash' => hash('sha256', $bodyToken),
            'tenant_id' => $this->other->id, 'purchase_order_id' => $foreign->id, 'open_purchase_order_id' => $foreign->id,
        ])->assertCreated();

        $row = WorkSession::query()->firstOrFail();
        $this->assertSame($order->id, $row->purchase_order_id);
        $this->assertSame($this->tenant->id, $row->tenant_id);
        $this->assertNotSame(hash('sha256', str_repeat('Q', 48)), $row->token_hash);
        $this->assertNotSame($bodyToken, $response->json('token'));
        $this->assertSame(0, WorkSession::query()->where('purchase_order_id', $foreign->id)->count());
    }

    // W17 -----------------------------------------------------------------------------------------------------------

    public function test_w17_a_user_of_another_tenant_gets_404_on_all_three_routes_and_cannot_see_sessions(): void
    {
        $order = $this->issuedPo();
        $session = $this->openSession($order)->session;
        $outsider = $this->poUser('inventaris', $this->other);

        $this->as($outsider, $this->other->id)->postJson(route('purchase-orders.work-sessions.store', $order), ['spk_number' => 'X'])->assertNotFound();
        $this->as($outsider, $this->other->id)->postJson(route('purchase-orders.work-sessions.closure.store', [$order, $session]))->assertNotFound();
        $this->as($outsider, $this->other->id)->postJson(route('purchase-orders.work-sessions.link.store', [$order, $session]))->assertNotFound();

        $this->assertNull(WorkSession::query()->withoutGlobalScopes()->findOrFail($session->id)->closed_at);
        $this->assertSame(1, WorkSession::query()->withoutGlobalScopes()->count());

        // Konteks JP tidak melihat sesi SY walau SY punya dua.
        app(TenantContext::class)->set($this->tenant, remember: false);
        $this->openSession($this->issuedPo());
        $this->assertSame(2, WorkSession::query()->count());
        app(TenantContext::class)->set($this->other, remember: false);
        $this->assertSame(0, WorkSession::query()->count());
    }

    public function test_w17_a_session_of_another_purchase_order_in_the_url_is_404(): void
    {
        $a = $this->issuedPo();
        $b = $this->issuedPo();
        $sessionB = $this->openSession($b)->session;
        $user = $this->officer();

        $this->as($user)->postJson(route('purchase-orders.work-sessions.closure.store', [$a, $sessionB]))->assertNotFound();
        $this->as($user)->postJson(route('purchase-orders.work-sessions.link.store', [$a, $sessionB]))->assertNotFound();
        $this->assertNull(WorkSession::query()->findOrFail($sessionB->id)->closed_at);

        // Kontrol positif: pasangan yang benar diterima.
        $this->as($user)->postJson(route('purchase-orders.work-sessions.closure.store', [$b, $sessionB]))->assertOk();
    }

    // W18 -----------------------------------------------------------------------------------------------------------

    public function test_w18_the_open_answer_has_the_exact_shape_no_store_and_leaves_no_trace_in_the_session(): void
    {
        $order = $this->issuedPo();

        $response = $this->openVia($this->officer(), $order, ['spk_number' => 'SPK/SHAPE', 'session_date' => '2026-12-01'])->assertCreated();

        $keys = array_keys($response->json());
        sort($keys);
        $this->assertSame(['link', 'token', 'work_session'], $keys);
        $this->assertSame(
            ['id', 'spk_number', 'session_date', 'state', 'deadline_date', 'days_remaining', 'opened_at', 'first_work_at', 'closed_at', 'closed_reason'],
            array_keys($response->json('work_session')),
        );
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));

        $token = $response->json('token');
        $this->assertNotNull(WorkSessionToken::parse($token));
        $this->assertSame(url('portal/masuk').'#'.$token, $response->json('link'));
        $this->assertSame('open', $response->json('work_session.state'));
        $this->assertSame('SPK/SHAPE', $response->json('work_session.spk_number'));

        $dump = json_encode(session()->all());
        $this->assertStringNotContainsString(WorkSessionToken::parse($token)['secret'], (string) $dump);
        $this->assertSame([], session()->get('_flash.new', []));
        $this->assertSame([], session()->get('_flash.old', []));
    }

    public function test_w18_close_and_reissue_answers(): void
    {
        $order = $this->issuedPo();
        $user = $this->officer();
        $session = $this->openSession($order)->session;

        $reissue = $this->as($user)->postJson(route('purchase-orders.work-sessions.link.store', [$order, $session]))->assertOk();
        $keys = array_keys($reissue->json());
        sort($keys);
        $this->assertSame(['link', 'token', 'work_session'], $keys);
        $this->assertStringContainsString('no-store', (string) $reissue->headers->get('Cache-Control'));

        $close = $this->as($user)->postJson(route('purchase-orders.work-sessions.closure.store', [$order, $session]))->assertOk();
        $this->assertSame(['work_session'], array_keys($close->json()));
        $this->assertSame('closed', $close->json('work_session.state'));
        $this->assertSame('petugas', $close->json('work_session.closed_reason'));
        $this->assertNull($close->json('token'));
    }

    // W19 -----------------------------------------------------------------------------------------------------------

    public function test_w19_the_token_text_is_never_stored_logged_flashed_or_put_in_page_props(): void
    {
        $handler = $this->captureLogRecords();
        $order = $this->issuedPo();
        $user = $this->officer();

        $opened = $this->openVia($user, $order)->assertCreated();
        $first = WorkSessionToken::parse($opened->json('token'))['secret'];
        $sessionId = $opened->json('work_session.id');
        $session = WorkSession::query()->findOrFail($sessionId);

        $reissued = $this->as($user)->postJson(route('purchase-orders.work-sessions.link.store', [$order, $session]))->assertOk();
        $second = WorkSessionToken::parse($reissued->json('token'))['secret'];
        $this->assertNotSame($first, $second);

        $this->as($user)->postJson(route('purchase-orders.work-sessions.closure.store', [$order, $session]))->assertOk();
        $props = $this->as($user)->get(route('purchase-orders.show', $order))->assertOk()->getContent();

        $tables = Schema::getTables();
        $this->assertNotEmpty($tables);
        $this->assertContains('sessions', array_column($tables, 'name'));
        $this->assertContains('work_sessions', array_column($tables, 'name'));
        $dump = '';

        foreach ($tables as $table) {
            $dump .= json_encode(DB::table($table['name'])->get()->all());
        }

        $dump .= json_encode(array_map(fn ($record) => [$record['message'], $record['context']], $handler->getRecords())).json_encode(session()->all()).$props;

        foreach ([$first, $second] as $secret) {
            $this->assertStringNotContainsString($secret, $dump);
        }

        // Kontrol positif: pemindai memang membaca sidiknya (tes tidak lulus palsu karena dump kosong).
        $this->assertStringContainsString(hash('sha256', $second), $dump);
    }

    // W20 -----------------------------------------------------------------------------------------------------------

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function roles(): array
    {
        return [
            'inventaris' => ['inventaris', true],
            'admin' => ['admin', false],
            'sarpras' => ['sarpras', false],
            'bendahara' => ['bendahara', false],
            'sekretariat' => ['sekretariat', false],
            'romo' => ['romo', false],
            'auditor' => ['auditor', false],
        ];
    }

    #[DataProvider('roles')]
    public function test_w20_only_inventaris_may_open_close_and_reissue(string $role, bool $allowed): void
    {
        $order = $this->issuedPo();
        $session = $this->openSession($order)->session;
        $user = $this->poUser($role);

        $store = $this->as($user)->postJson(route('purchase-orders.work-sessions.store', $order), ['spk_number' => 'SPK/R']);
        $reissue = $this->as($user)->postJson(route('purchase-orders.work-sessions.link.store', [$order, $session]));

        if ($allowed) {
            // Sesi sudah terbuka -> Buka 409, tetapi lolos wewenang; Terbitkan Ulang 200.
            $store->assertConflict();
            $reissue->assertOk();
            $this->as($user)->postJson(route('purchase-orders.work-sessions.closure.store', [$order, $session]))->assertOk();
            $this->as($user)->postJson(route('purchase-orders.work-sessions.store', $order), ['spk_number' => 'SPK/R'])->assertCreated();

            return;
        }

        $store->assertForbidden();
        $reissue->assertForbidden();
        $this->as($user)->postJson(route('purchase-orders.work-sessions.closure.store', [$order, $session]))->assertForbidden();
        $this->assertNull(WorkSession::query()->findOrFail($session->id)->closed_at);
        $this->assertSame(1, WorkSession::query()->count());
    }

    public function test_w20_both_capabilities_are_required_and_a_guest_is_sent_to_login(): void
    {
        $order = $this->issuedPo();
        $session = $this->openSession($order)->session;
        $openOnly = $this->userWithRole($this->tenant, $this->roleWith('kustom_sesi_tanpa_lihat', ['vendor.work-session.open']));
        $viewOnly = $this->userWithRole($this->tenant, $this->roleWith('kustom_lihat_tanpa_sesi', ['maintenance.view']));

        foreach ([$openOnly, $viewOnly] as $user) {
            $this->as($user)->postJson(route('purchase-orders.work-sessions.store', $order), ['spk_number' => 'X'])->assertForbidden();
            $this->as($user)->postJson(route('purchase-orders.work-sessions.closure.store', [$order, $session]))->assertForbidden();
            $this->as($user)->postJson(route('purchase-orders.work-sessions.link.store', [$order, $session]))->assertForbidden();
        }

        $this->assertNull(WorkSession::query()->findOrFail($session->id)->closed_at);

        // Kontrol positif: keduanya diterima.
        $both = $this->userWithRole($this->tenant, $this->roleWith('kustom_sesi_lengkap', ['vendor.work-session.open', 'maintenance.view']));
        $this->as($both)->postJson(route('purchase-orders.work-sessions.link.store', [$order, $session]))->assertOk();

        auth()->logout();
        $this->post(route('purchase-orders.work-sessions.store', $order), ['spk_number' => 'X'])->assertRedirect(route('login'));
    }

    // W21 -----------------------------------------------------------------------------------------------------------

    public function test_w21_conflicts_are_409_json_with_message_and_reason(): void
    {
        $user = $this->officer();

        $draft = $this->makeDraft([$this->poAsset()]);
        $this->openVia($user, $draft)->assertConflict()->assertExactJson([
            'message' => __('ui.work_session.errors.po_status_not_allowed'), 'reason' => 'po_status_not_allowed',
        ]);

        $order = $this->issuedPo();
        $session = $this->openVia($user, $order)->assertCreated();
        $this->openVia($user, $order)->assertConflict()->assertExactJson([
            'message' => __('ui.work_session.errors.session_already_open'), 'reason' => 'session_already_open',
        ]);

        $model = WorkSession::query()->findOrFail($session->json('work_session.id'));
        $this->as($user)->postJson(route('purchase-orders.work-sessions.closure.store', [$order, $model]))->assertOk();
        $this->as($user)->postJson(route('purchase-orders.work-sessions.closure.store', [$order, $model]))->assertConflict()->assertExactJson([
            'message' => __('ui.work_session.errors.session_closed'), 'reason' => 'session_closed',
        ]);
        $this->as($user)->postJson(route('purchase-orders.work-sessions.link.store', [$order, $model]))->assertConflict()->assertJsonPath('reason', 'session_closed');
    }

    public function test_w21_an_ineligible_partner_is_422_with_errors_and_a_missing_spk_is_422(): void
    {
        $user = $this->officer();
        $order = $this->issuedPo();
        $other = $this->issuedPo();
        Partner::query()->whereKey($order->mitra_id)->update(['is_active' => false]);

        $this->openVia($user, $order)->assertUnprocessable()->assertJsonPath('errors.work_session.0', __('ui.work_session.errors.mitra_unavailable'));
        $this->openVia($user, $other, [])->assertUnprocessable()->assertJsonValidationErrors('spk_number');
        $this->assertSame(0, WorkSession::query()->count());
    }

    public function test_w21_a_deadlock_victim_is_answered_409_try_again_and_the_log_has_no_secret(): void
    {
        $handler = $this->captureLogRecords();
        $secret = '';

        $this->app->bind(WorkSessionManager::class, function () use (&$secret) {
            return new class($secret) extends WorkSessionManager
            {
                public function __construct(private string &$secret) {}

                public function open(PurchaseOrder $order, string $spkNumber, ?string $sessionDate, User $by, CarbonInterface $now): never
                {
                    $this->secret = WorkSessionToken::parse(WorkSessionToken::generate('SY')->reveal())['secret'];

                    throw new QueryException('sqlite', 'select 1', [], new PDOException('Deadlock found when trying to get lock; try restarting transaction', 40001));
                }
            };
        });

        $order = $this->issuedPo();
        $this->openVia($this->officer(), $order)->assertConflict()->assertExactJson([
            'message' => __('ui.work_session.retry'), 'reason' => 'concurrency_retry',
        ]);

        $this->assertNotSame('', $secret);
        $this->assertNotEmpty($handler->getRecords(), 'Satu WARNING dicatat.');
        $this->assertStringNotContainsString($secret, json_encode(array_map(fn ($record) => [$record['message'], $record['context']], $handler->getRecords())));
        $this->assertSame(0, WorkSession::query()->count());
    }

    // W28 -----------------------------------------------------------------------------------------------------------

    public function test_w28_every_exception_reason_has_a_user_text(): void
    {
        $reasons = collect((new ReflectionClass(WorkSessionException::class))->getConstants())
            ->filter(fn ($value, string $name): bool => str_starts_with($name, 'REASON_'))
            ->values();

        $this->assertGreaterThanOrEqual(4, $reasons->count());

        foreach ($reasons as $reason) {
            $key = "ui.work_session.errors.{$reason}";
            $this->assertNotSame($key, __($key), "Teks {$key} belum ada.");
            $this->assertNotSame('', trim(__($key)));
            $this->assertSame(__($key), WorkSessionException::messageFor($reason));
        }

        $this->assertNotSame('ui.work_session.retry', __('ui.work_session.retry'));
    }
}
