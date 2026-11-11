<?php

namespace Tests\Feature\PurchaseOrders;

use App\Enums\PurchaseOrderStatus;
use App\Enums\WorkSessionCloseReason;
use App\Exceptions\WorkSessionException;
use App\Models\PurchaseOrder;
use App\Models\WorkSession;
use App\Models\WorkSessionEvent;
use App\Support\Tenancy\TenantContext;
use App\Support\WorkSessions\WorkSessionManager;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsWorkSessions;
use Tests\TestCase;

/**
 * Checkpoint 6.7c, S1-S9 dan S11 -- bagian Sesi Kerja pada Detail PO (SCR-G09 sebagai tab): wewenang tab dan prop, bentuk baris
 * (daftar putih), isolasi PO dan tenant, keadaan dengan tanggal nyata (waktu dibekukan 2026-10-15 03:00 UTC = 10:00 WIB),
 * jumlah query, `open_work_session` untuk pemegang batal, petunjuk `open_blocked_reason`, penutupan otomatis yang gagal
 * ditelan, dan tidak adanya token di respons halaman. S10 = seluruh test 6.7a (`tests/Feature/WorkSessions`) tetap hijau.
 */
class WorkSessionScreenTest extends TestCase
{
    use BuildsWorkSessions, RefreshDatabase;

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
     * @return array<string, mixed>
     */
    private function tenantSession(): array
    {
        return [TenantContext::SESSION_KEY => $this->tenant->id];
    }

    /**
     * Props halaman Detail PO untuk satu pengguna.
     *
     * @return array<string, mixed>
     */
    private function props(string $role, PurchaseOrder $order): array
    {
        $props = [];

        $this->actingAs($this->poUser($role))->withSession($this->tenantSession())
            ->get(route('purchase-orders.show', $order))->assertOk()
            ->assertInertia(function (Assert $page) use (&$props): void {
                $props = $page->toArray()['props'];
            });

        return $props;
    }

    /**
     * Sesi terbuka yang dibuat `$ageDays` hari (WIB) sebelum "sekarang" -- lewat pabrik, bukan penulis, supaya umurnya bebas.
     *
     * @param  array<string, mixed>  $extra
     */
    private function sessionAged(PurchaseOrder $order, int $ageDays, array $extra = []): WorkSession
    {
        $at = CarbonImmutable::now('UTC')->subDays($ageDays);

        return WorkSession::factory()->create([
            'purchase_order_id' => $order->id,
            'token_issued_by' => $this->poUser('inventaris')->id,
            'created_at' => $at,
            'updated_at' => $at,
            ...$extra,
        ]);
    }

    /**
     * Batas waktu yang diharapkan, dihitung dengan Carbon polos (bukan kode produksi): tanggal WIB jangkar + 60 hari.
     */
    private function expectedDeadline(int $ageDays): string
    {
        return CarbonImmutable::now('Asia/Jakarta')->subDays($ageDays)->startOfDay()->addDays(60)->format('Y-m-d');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function nonHolderRoles(): array
    {
        return ['admin' => ['admin'], 'sarpras' => ['sarpras'], 'bendahara' => ['bendahara'], 'romo' => ['romo']];
    }

    // S1 ------------------------------------------------------------------------------------------------------------

    public function test_s1_only_inventaris_gets_the_work_sessions_tab_and_prop(): void
    {
        $order = $this->issuedPo();
        $this->sessionAged($order, 3);

        $holder = $this->props('inventaris', $order);
        $this->assertSame(['assets', 'work_sessions', 'status_proposals', 'documents', 'payments'], $holder['tabs']);
        $this->assertTrue($holder['can']['manage_work_sessions']);
        $this->assertCount(1, $holder['work_sessions']);
    }

    #[DataProvider('nonHolderRoles')]
    public function test_s1_other_roles_get_neither_the_tab_nor_the_list_nor_the_blocked_reason(string $role): void
    {
        $order = $this->issuedPo();
        $this->sessionAged($order, 3);

        $props = $this->props($role, $order);

        $this->assertNotContains('work_sessions', $props['tabs'], $role);
        $this->assertFalse($props['can']['manage_work_sessions'], $role);
        $this->assertNull($props['work_sessions'], $role);
        $this->assertNull($props['open_blocked_reason'], $role);
        $this->assertStringNotContainsString('SPK/', (string) json_encode($props['work_sessions']), $role);
    }

    // S2 ------------------------------------------------------------------------------------------------------------

    public function test_s2_a_row_carries_exactly_the_whitelist_and_nothing_identifying(): void
    {
        $order = $this->issuedPo();
        $session = $this->sessionAged($order, 5, ['spk_number' => 'SPK/S2', 'session_date' => '2026-11-01']);

        $rows = $this->props('inventaris', $order)['work_sessions'];

        $this->assertCount(1, $rows);
        $keys = array_keys($rows[0]);
        sort($keys);
        $this->assertSame(['closed_at', 'closed_reason', 'days_remaining', 'deadline_date', 'first_work_at', 'id', 'opened_at', 'session_date', 'spk_number', 'state'], $keys);
        $this->assertSame($session->id, $rows[0]['id']);
        $this->assertSame('SPK/S2', $rows[0]['spk_number']);
        $this->assertSame('2026-11-01', $rows[0]['session_date']);

        $json = (string) json_encode($rows);

        foreach ([$session->token_hash, $session->tenant_id, $order->id, $session->token_issued_by, $session->opened_by] as $secret) {
            $this->assertStringNotContainsString((string) $secret, $json);
        }
    }

    // S3 ------------------------------------------------------------------------------------------------------------

    public function test_s3_sessions_of_another_order_or_tenant_never_appear_and_a_foreign_order_is_404(): void
    {
        $order = $this->issuedPo();
        $own = $this->sessionAged($order, 2, ['spk_number' => 'SPK/OWN']);

        $sibling = $this->issuedPo();
        $this->sessionAged($sibling, 2, ['spk_number' => 'SPK/SIBLING']);

        $foreign = PurchaseOrder::factory()->create(['tenant_id' => $this->other->id]);
        WorkSession::factory()->create(['purchase_order_id' => $foreign->id, 'spk_number' => 'SPK/FOREIGN']);

        $rows = $this->props('inventaris', $order)['work_sessions'];

        $this->assertSame([$own->id], array_column($rows, 'id'));
        $this->assertSame(['SPK/OWN'], array_column($rows, 'spk_number'));

        $this->actingAs($this->poUser('inventaris'))->withSession($this->tenantSession())
            ->get(route('purchase-orders.show', $foreign->id))->assertNotFound();
    }

    // S4 ------------------------------------------------------------------------------------------------------------

    /**
     * @return array<string, array{0: int, 1: string, 2: int}>
     */
    public static function agedStates(): array
    {
        return [
            'hari 52: terbuka, sisa 8' => [52, 'open', 8],
            'hari 53: menjelang batas, sisa 7' => [53, 'expiring', 7],
            'hari 59: menjelang batas, sisa 1' => [59, 'expiring', 1],
        ];
    }

    #[DataProvider('agedStates')]
    public function test_s4_state_days_remaining_and_deadline_follow_the_real_dates(int $age, string $state, int $remaining): void
    {
        $order = $this->issuedPo();
        $this->sessionAged($order, $age);

        $props = $this->props('inventaris', $order);
        $row = $props['work_sessions'][0];

        $this->assertSame($state, $row['state']);
        $this->assertSame($remaining, $row['days_remaining']);
        $this->assertSame($this->expectedDeadline($age), $row['deadline_date']);
        $this->assertNull($row['closed_at']);
        $this->assertSame(['spk_number' => $row['spk_number'], 'state' => $state, 'deadline_date' => $row['deadline_date']], $props['open_work_session']);
        // Hanya membaca: sesi yang belum lewat batas tidak ditulis apa pun.
        $this->assertNull(WorkSession::query()->findOrFail($row['id'])->closed_at);
    }

    public function test_s4_a_session_past_its_limit_is_written_as_automatic_close_by_showing_the_screen(): void
    {
        $order = $this->issuedPo();
        $session = $this->sessionAged($order, 60);
        $this->assertNull($session->closed_at);

        $props = $this->props('inventaris', $order);
        $row = $props['work_sessions'][0];

        $this->assertSame('closed', $row['state']);
        $this->assertSame('otomatis', $row['closed_reason']);
        $this->assertNull($props['open_work_session']);
        $this->assertNull($props['open_blocked_reason']);

        // Waktu tutup = awal hari WIB batas (2026-10-15 00:00 WIB = 2026-10-14 17:00 UTC), bukan waktu permintaan.
        $fresh = $this->freshSession($session);
        $this->assertSame('2026-10-14 17:00:00', $fresh->closed_at->utc()->format('Y-m-d H:i:s'));
        $this->assertNull($fresh->open_purchase_order_id);
        $this->assertNull($fresh->closed_by);
        $this->assertSame(1, WorkSessionEvent::query()->where('work_session_id', $session->id)->where('closed_reason', 'otomatis')->count());

        // Permintaan kedua tidak menulis ulang.
        $this->props('inventaris', $order);
        $this->assertSame(1, WorkSessionEvent::query()->where('work_session_id', $session->id)->where('closed_reason', 'otomatis')->count());
    }

    public function test_s4_every_closed_reason_is_listed_newest_first(): void
    {
        $order = $this->issuedPo();
        $reasons = [WorkSessionCloseReason::Petugas, WorkSessionCloseReason::Otomatis, WorkSessionCloseReason::PoDibatalkan, WorkSessionCloseReason::Dikirim];
        $ids = [];

        foreach ($reasons as $index => $reason) {
            $at = CarbonImmutable::now('UTC')->subDays(10 - $index);
            $ids[] = WorkSession::factory()->closed($reason, $at)->create([
                'purchase_order_id' => $order->id,
                'token_issued_by' => $this->poUser('inventaris')->id,
                'created_at' => $at,
                'updated_at' => $at,
            ])->id;
        }

        $rows = $this->props('inventaris', $order)['work_sessions'];

        $this->assertSame(array_reverse($ids), array_column($rows, 'id'));
        $this->assertSame(['dikirim', 'po_dibatalkan', 'otomatis', 'petugas'], array_column($rows, 'closed_reason'));
        $this->assertSame(['closed', 'closed', 'closed', 'closed'], array_column($rows, 'state'));
        $this->assertNull($this->props('inventaris', $order)['open_work_session']);
    }

    // S5 ------------------------------------------------------------------------------------------------------------

    private function queryCount(string $role, PurchaseOrder $order): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->poUser($role))->withSession($this->tenantSession())->get(route('purchase-orders.show', $order))->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    public function test_s5_the_query_count_does_not_grow_with_the_number_of_sessions(): void
    {
        $one = $this->issuedPo();
        $this->sessionAged($one, 3);
        $many = $this->issuedPo();

        foreach (range(10, 15) as $age) {
            WorkSession::factory()->closed(WorkSessionCloseReason::Petugas)->create([
                'purchase_order_id' => $many->id,
                'token_issued_by' => $this->poUser('inventaris')->id,
                'created_at' => CarbonImmutable::now('UTC')->subDays($age),
            ]);
        }

        $this->assertCount(6, $this->props('inventaris', $many)['work_sessions']);
        $this->assertSame($this->queryCount('inventaris', $one), $this->queryCount('inventaris', $many));
    }

    // S6 ------------------------------------------------------------------------------------------------------------

    /**
     * @return list<string> SQL kueri `work_sessions` selama satu permintaan
     */
    private function sessionQueries(string $role, PurchaseOrder $order): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->poUser($role))->withSession($this->tenantSession())->get(route('purchase-orders.show', $order))->assertOk();
        DB::disableQueryLog();

        return array_values(array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $sql): bool => str_contains($sql, 'work_sessions')));
    }

    public function test_s6_a_cancel_holder_without_the_session_capability_gets_only_the_running_session_not_the_list(): void
    {
        $order = $this->issuedPo();
        $this->sessionAged($order, 53, ['spk_number' => 'SPK/BATAL']);
        $this->sessionAged($this->issuedPo(), 1);

        foreach (['admin', 'sarpras'] as $role) {
            $props = $this->props($role, $order);

            $this->assertTrue($props['can']['cancel'], $role);
            $this->assertFalse($props['can']['manage_work_sessions'], $role);
            $this->assertNull($props['work_sessions'], $role);
            $this->assertNull($props['open_blocked_reason'], $role);
            $this->assertSame(['spk_number' => 'SPK/BATAL', 'state' => 'expiring', 'deadline_date' => $this->expectedDeadline(53)], $props['open_work_session'], $role);
        }
    }

    public function test_s6_a_holder_of_neither_gets_nulls_and_no_session_query_at_all(): void
    {
        $order = $this->issuedPo();
        // Sesi lewat batas yang belum tertulis: pemegang tanpa wewenang tidak boleh memicu penulisan (maupun kueri).
        $stale = $this->sessionAged($order, 60);

        foreach (['bendahara', 'romo'] as $role) {
            $props = $this->props($role, $order);

            $this->assertFalse($props['can']['cancel'], $role);
            $this->assertNull($props['open_work_session'], $role);
            $this->assertNull($props['work_sessions'], $role);
            $this->assertSame([], $this->sessionQueries($role, $order), $role);
        }

        $this->assertNull($this->freshSession($stale)->closed_at);
    }

    public function test_s6_a_cancel_holder_on_an_order_that_can_no_longer_be_cancelled_gets_null_without_a_query(): void
    {
        $order = $this->issuedPo(PurchaseOrderStatus::Selesai);
        $this->sessionAged($order, 2);

        $props = $this->props('sarpras', $order);

        $this->assertFalse($props['can']['cancel']);
        $this->assertNull($props['open_work_session']);
        $this->assertSame([], $this->sessionQueries('sarpras', $order));
    }

    // S7 ------------------------------------------------------------------------------------------------------------

    public function test_s7_open_blocked_reason_follows_the_order_status_and_a_running_session(): void
    {
        $statusReason = WorkSessionException::messageFor(WorkSessionException::REASON_PO_STATUS_NOT_ALLOWED);
        $openReason = WorkSessionException::messageFor(WorkSessionException::REASON_SESSION_ALREADY_OPEN);
        $this->assertNotSame($statusReason, $openReason);

        $this->assertNull($this->props('inventaris', $this->issuedPo(PurchaseOrderStatus::Terbit))['open_blocked_reason']);
        $this->assertNull($this->props('inventaris', $this->issuedPo(PurchaseOrderStatus::DalamPengerjaan))['open_blocked_reason']);
        $this->assertSame($statusReason, $this->props('inventaris', $this->issuedPo(PurchaseOrderStatus::Selesai))['open_blocked_reason']);
        $this->assertSame($statusReason, $this->props('inventaris', $this->makeDraft([$this->poAsset()]))['open_blocked_reason']);

        $running = $this->issuedPo();
        $this->sessionAged($running, 10);
        $this->assertSame($openReason, $this->props('inventaris', $running)['open_blocked_reason']);

        $expiring = $this->issuedPo();
        $this->sessionAged($expiring, 55);
        $this->assertSame($openReason, $this->props('inventaris', $expiring)['open_blocked_reason']);

        // Hanya sesi tertutup: Buka boleh lagi (SPK yang sama dapat dipakai ulang, Q8).
        $closedOnly = $this->issuedPo();
        WorkSession::factory()->closed()->create(['purchase_order_id' => $closedOnly->id, 'token_issued_by' => $this->poUser('inventaris')->id]);
        $this->assertNull($this->props('inventaris', $closedOnly)['open_blocked_reason']);
    }

    public function test_s7_the_reason_texts_exist(): void
    {
        foreach (['po_status_not_allowed', 'session_already_open', 'session_closed', 'mitra_unavailable'] as $reason) {
            $this->assertTrue(Lang::has("ui.work_session.errors.{$reason}"), $reason);
        }
    }

    // S8 ------------------------------------------------------------------------------------------------------------

    public function test_s8_a_failing_automatic_close_is_swallowed_reported_and_the_row_shows_expired(): void
    {
        $order = $this->issuedPo();
        $session = $this->sessionAged($order, 60);

        $this->app->instance(WorkSessionManager::class, new class extends WorkSessionManager
        {
            public function closeIfExpired(WorkSession $session, CarbonInterface $now): bool
            {
                throw new QueryException('sqlite', 'update work_sessions set closed_at = ?', [], new \Exception('simulasi kegagalan basis data'));
            }
        });
        Exceptions::fake();

        $props = $this->props('inventaris', $order);

        $this->assertSame('expired', $props['work_sessions'][0]['state']);
        $this->assertNull($props['work_sessions'][0]['closed_at']);
        $this->assertNull($props['open_work_session']);
        $this->assertNull($this->freshSession($session)->closed_at);
        Exceptions::assertReported(QueryException::class);
    }

    public function test_s8b_a_lock_conflict_in_the_automatic_close_is_a_warning_not_a_full_error_report(): void
    {
        $order = $this->issuedPo();
        $this->sessionAged($order, 60);

        $this->app->instance(WorkSessionManager::class, new class extends WorkSessionManager
        {
            public function closeIfExpired(WorkSession $session, CarbonInterface $now): bool
            {
                throw new QueryException('mysql', 'select * from work_sessions where id = ? for update', [], new \Exception('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction'));
            }
        });
        Exceptions::fake();
        Log::spy();

        $props = $this->props('inventaris', $order);

        $this->assertSame('expired', $props['work_sessions'][0]['state']);
        Exceptions::assertNotReported(QueryException::class);
        Log::shouldHaveReceived('warning')->once();
    }

    // S9 ------------------------------------------------------------------------------------------------------------

    public function test_s9_the_screen_response_never_carries_the_token_or_the_link(): void
    {
        $order = $this->issuedPo();
        $user = $this->poUser('inventaris');

        $viaWriter = $this->openSession($order, $user, 'SPK/S9-A');
        $viaWriterToken = $viaWriter->reveal();

        $body = $this->actingAs($user)->withSession($this->tenantSession())
            ->get(route('purchase-orders.show', $order))->assertOk()->getContent();

        $this->assertStringNotContainsString($viaWriterToken, $body);
        $this->assertStringNotContainsString(explode('.', $viaWriterToken)[1], $body);
        $storedHash = (string) WorkSession::query()->where('purchase_order_id', $order->id)->value('token_hash');
        $this->assertSame(64, strlen($storedHash));
        $this->assertStringNotContainsString($storedHash, $body);
        $this->assertStringNotContainsString('portal/masuk', $body);

        // Sesudah Buka lewat rute JSON: tokennya hanya di jawaban Buka, tidak di halaman sesudahnya.
        $second = $this->issuedPo();
        $open = $this->actingAs($user)->withSession($this->tenantSession())
            ->postJson(route('purchase-orders.work-sessions.store', $second), ['spk_number' => 'SPK/S9-B'])->assertCreated();
        $token = (string) $open->json('token');
        $this->assertNotSame('', $token);

        $page = $this->actingAs($user)->withSession($this->tenantSession())
            ->get(route('purchase-orders.show', $second))->assertOk()->getContent();

        $this->assertStringNotContainsString($token, $page);
        $this->assertStringNotContainsString(explode('.', $token)[1], $page);
        $this->assertStringNotContainsString((string) WorkSession::query()->where('purchase_order_id', $second->id)->value('token_hash'), $page);
        $this->assertStringNotContainsString('portal/masuk', $page);
        $this->assertStringContainsString('SPK\/S9-B', $page);
    }

    // S11 -----------------------------------------------------------------------------------------------------------

    public function test_s11_one_status_rule_serves_the_writer_and_the_screen(): void
    {
        foreach (PurchaseOrderStatus::cases() as $status) {
            $expected = in_array($status, [PurchaseOrderStatus::Terbit, PurchaseOrderStatus::DalamPengerjaan], true);
            $this->assertSame($expected, WorkSessionManager::statusAllowsSessions($status), $status->value);
        }

        $this->assertFalse(WorkSessionManager::statusAllowsSessions(null));
        $this->assertFalse(WorkSessionManager::statusAllowsSessions('terbit'));
    }

    public function test_s11_every_screen_text_key_exists(): void
    {
        $keys = [
            'client_errors.network', 'client_errors.session_expired', 'client_errors.forbidden', 'client_errors.unknown',
            'panel.title', 'panel.intro', 'panel.open', 'panel.empty', 'panel.list_label', 'panel.warning_title', 'panel.warning', 'panel.spk',
            'panel.session_date', 'panel.opened_at', 'panel.first_work_at', 'panel.deadline', 'panel.deadline_value', 'panel.closed_at',
            'panel.empty_value', 'panel.actions_label', 'panel.close', 'panel.reissue', 'panel.expired_reason',
            'panel.states.open', 'panel.states.expiring', 'panel.states.expired', 'panel.states.closed',
            'panel.closed_reasons.petugas', 'panel.closed_reasons.otomatis', 'panel.closed_reasons.po_dibatalkan', 'panel.closed_reasons.dikirim',
            'dialog.open_title', 'dialog.open_description', 'dialog.open_error_title', 'dialog.spk_label', 'dialog.spk_hint', 'dialog.date_label',
            'dialog.date_hint', 'dialog.open_submit', 'dialog.open_submitting', 'dialog.result_title_open', 'dialog.result_title_reissue',
            'dialog.result_warning', 'dialog.link_label', 'dialog.token_label', 'dialog.copy', 'dialog.copied', 'dialog.copy_fallback', 'dialog.done',
            'dialog.close_title', 'dialog.close_body', 'dialog.close_error_title', 'dialog.close_confirm', 'dialog.close_working',
            'dialog.reissue_title', 'dialog.reissue_body', 'dialog.reissue_error_title', 'dialog.reissue_confirm', 'dialog.reissue_working', 'dialog.back',
        ];

        foreach ($keys as $key) {
            $this->assertTrue(Lang::has("ui.work_session.{$key}"), $key);
        }

        $this->assertFalse(Lang::has('ui.purchase_order.detail.placeholder.work_sessions'));
    }
}
