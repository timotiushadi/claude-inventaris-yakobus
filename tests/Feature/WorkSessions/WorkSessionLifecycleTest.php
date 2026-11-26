<?php

namespace Tests\Feature\WorkSessions;

use App\Enums\PurchaseOrderStatus;
use App\Enums\WorkSessionCloseReason;
use App\Exceptions\WorkSessionException;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\WorkSession;
use App\Support\WorkSessions\WorkSessionManager;
use App\Support\WorkSessions\WorkSessionToken;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\Concerns\BuildsWorkSessions;
use Tests\TestCase;

/**
 * Checkpoint 6.7a, W10 sampai W13 -- Tutup, Terbitkan Ulang, `closeIfExpired`, dan `recordFirstWork` pada
 * {@see WorkSessionManager}. Sesi yang sudah lewat batas yang disentuh jalur mana pun ditulis
 * `otomatis` (Q-2) dan jawabannya tetap penolakan; barisnya diperiksa SESUDAH pengecualian (bukan hanya kodenya).
 */
class WorkSessionLifecycleTest extends TestCase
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

    private function rejection(callable $call): WorkSessionException
    {
        try {
            $call();
        } catch (WorkSessionException $e) {
            return $e;
        }

        $this->fail('WorkSessionException diharapkan.');
    }

    private function now(): CarbonImmutable
    {
        return CarbonImmutable::now('UTC');
    }

    /**
     * Sesi yang dibuat 2026-08-01 10:00 WIB (batas 2026-09-30 00:00 WIB), terbuka di database walau sudah habis pada
     * "sekarang" uji (2026-10-15).
     */
    private function expiredSession(PurchaseOrder $order): WorkSession
    {
        return WorkSession::factory()->create([
            'purchase_order_id' => $order->id,
            'created_at' => CarbonImmutable::parse('2026-08-01 03:00:00', 'UTC'),
            'updated_at' => CarbonImmutable::parse('2026-08-01 03:00:00', 'UTC'),
        ]);
    }

    private function row(WorkSession $session): object
    {
        return DB::table('work_sessions')->where('id', $session->id)->first();
    }

    public function test_w10_closing_by_an_officer_writes_reason_actor_event_and_empties_the_slot(): void
    {
        $order = $this->issuedPo();
        $opener = $this->poUser('inventaris');
        $closer = $this->poUser('admin');
        $session = $this->openSession($order, $opener)->session;

        $result = $this->manager()->close($session, $closer, $this->now());

        $row = $this->row($session);
        $this->assertSame($session->id, $result->id);
        $this->assertSame('petugas', $row->closed_reason);
        $this->assertSame($closer->id, $row->closed_by);
        $this->assertNull($row->open_purchase_order_id);
        $this->assertNotNull($row->closed_at);
        $event = DB::table('work_session_events')->where('type', 'closed')->get();
        $this->assertCount(1, $event);
        $this->assertSame('petugas', $event[0]->closed_reason);
        $this->assertSame($closer->id, $event[0]->actor_user_id);
        $this->assertSame(PurchaseOrderStatus::Terbit, $order->fresh()->status, 'Menutup sesi tidak menyentuh PO.');
    }

    public function test_w10_a_second_close_is_session_closed_and_changes_nothing(): void
    {
        $session = $this->openSession($this->issuedPo())->session;
        $user = $this->poUser('inventaris');
        $this->manager()->close($session, $user, $this->now());
        $before = [DB::table('work_session_events')->count(), $this->row($session)->closed_at];

        $e = $this->rejection(fn () => $this->manager()->close($session, $user, $this->now()));

        $this->assertSame(WorkSessionException::REASON_SESSION_CLOSED, $e->reason);
        $this->assertSame($before, [DB::table('work_session_events')->count(), $this->row($session)->closed_at]);
    }

    public function test_w10_an_expired_session_is_written_otomatis_and_still_refuses_with_session_closed(): void
    {
        $order = $this->issuedPo();
        $session = $this->expiredSession($order);

        $e = $this->rejection(fn () => $this->manager()->close($session, $this->poUser('inventaris'), $this->now()));

        $this->assertSame(WorkSessionException::REASON_SESSION_CLOSED, $e->reason);
        // BARIS diperiksa sesudah pengecualian: penutupan otomatis TERSIMPAN walau jawabannya penolakan.
        $row = $this->row($session);
        $this->assertSame('otomatis', $row->closed_reason);
        $this->assertSame('2026-09-29 17:00:00', substr((string) $row->closed_at, 0, 19));
        $this->assertNull($row->closed_by);
        $this->assertNull($row->open_purchase_order_id);
        $this->assertSame(1, DB::table('work_session_events')->where('work_session_id', $session->id)->where('closed_reason', 'otomatis')->count());
    }

    public function test_w10_closing_is_allowed_even_when_the_purchase_order_is_finished(): void
    {
        $order = $this->issuedPo(PurchaseOrderStatus::DalamPengerjaan);
        $session = $this->openSession($order)->session;
        // 6.11a: Selesai dengan sesi terbuka tak terjangkau lewat pintu resmi (DA-6.11-1); penjaga dilepas (menutup sesi tetap boleh).
        $this->unguardedProbe()->move($order, PurchaseOrderStatus::Selesai, $this->poUser());

        $this->manager()->close($session, $this->poUser('inventaris'), $this->now());

        $this->assertSame('petugas', $this->row($session)->closed_reason);
    }

    public function test_w11_reissuing_replaces_the_token_and_keeps_everything_else(): void
    {
        $order = $this->issuedPo();
        $opener = $this->poUser('inventaris');
        $issuer = $this->poUser('admin');
        $link = $this->openSession($order, $opener, 'SPK/55', '2026-10-20');
        $before = $this->row($link->session);
        $oldSecret = WorkSessionToken::parse($link->reveal())['secret'];

        $this->travel(5)->minutes();
        $newLink = $this->manager()->reissueLink($link->session, $issuer, $this->now());

        $after = $this->row($link->session);
        $newSecret = WorkSessionToken::parse($newLink->reveal())['secret'];
        $this->assertNotSame($oldSecret, $newSecret);
        $this->assertSame(hash('sha256', $newSecret), $after->token_hash);
        $this->assertSame(0, DB::table('work_sessions')->where('token_hash', hash('sha256', $oldSecret))->count(), 'Hash lama tak ada di tabel.');
        $this->assertSame($issuer->id, $after->token_issued_by);
        $this->assertNotSame($before->token_issued_at, $after->token_issued_at);

        foreach (['created_at', 'first_work_at', 'spk_number', 'session_date', 'open_purchase_order_id', 'opened_by', 'closed_at'] as $column) {
            $this->assertSame($before->{$column}, $after->{$column}, "{$column} tak berubah");
        }

        $events = DB::table('work_session_events')->where('type', 'link_reissued')->get();
        $this->assertCount(1, $events);
        $this->assertSame($issuer->id, $events[0]->actor_user_id);
    }

    public function test_w11_a_closed_session_refuses_and_an_expired_one_is_written_otomatis_then_refuses(): void
    {
        $order = $this->issuedPo();
        $user = $this->poUser('inventaris');
        $closed = $this->openSession($order, $user)->session;
        $this->manager()->close($closed, $user, $this->now());
        $hash = $this->row($closed)->token_hash;

        $e = $this->rejection(fn () => $this->manager()->reissueLink($closed, $user, $this->now()));
        $this->assertSame(WorkSessionException::REASON_SESSION_CLOSED, $e->reason);
        $this->assertSame($hash, $this->row($closed)->token_hash);

        $other = $this->issuedPo();
        $expired = $this->expiredSession($other);
        $hashExpired = $this->row($expired)->token_hash;
        $e = $this->rejection(fn () => $this->manager()->reissueLink($expired, $user, $this->now()));
        $this->assertSame(WorkSessionException::REASON_SESSION_CLOSED, $e->reason);
        $row = $this->row($expired);
        $this->assertSame('otomatis', $row->closed_reason);
        $this->assertSame($hashExpired, $row->token_hash, 'Token tidak diganti pada sesi yang habis.');
    }

    public function test_w11_a_finished_or_closed_purchase_order_refuses_but_an_inactive_partner_does_not(): void
    {
        $user = $this->poUser('inventaris');

        foreach ([PurchaseOrderStatus::Selesai, PurchaseOrderStatus::Ditutup] as $status) {
            $order = $this->issuedPo(PurchaseOrderStatus::DalamPengerjaan);
            $session = $this->openSession($order)->session;
            // 6.11a: Selesai/Ditutup dengan sesi terbuka tak terjangkau lewat pintu resmi (DA-6.11-1); penjaga dilepas.
            $order = $this->unguardedProbe()->move($order, PurchaseOrderStatus::Selesai, $this->poUser());

            if ($status === PurchaseOrderStatus::Ditutup) {
                $this->unguardedProbe()->move($order, PurchaseOrderStatus::Ditutup, $this->poUser(), documentPath: 'purchase-orders/uji/konfirmasi.pdf');
            }

            $hash = $this->row($session)->token_hash;
            $e = $this->rejection(fn () => $this->manager()->reissueLink($session, $user, $this->now()));
            $this->assertSame(WorkSessionException::REASON_PO_STATUS_NOT_ALLOWED, $e->reason, $status->value);
            $this->assertSame($hash, $this->row($session)->token_hash);
        }

        // Kontrol positif: Mitra dinonaktifkan sesudah sesi dibuka -> Terbitkan Ulang tetap boleh (Q9).
        $order = $this->issuedPo();
        $session = $this->openSession($order)->session;
        Partner::query()->whereKey($order->mitra_id)->update(['is_active' => false]);
        $this->assertNotNull($this->manager()->reissueLink($session, $user, $this->now())->session->id);
    }

    public function test_w12_close_if_expired_writes_only_for_an_expired_open_session(): void
    {
        $order = $this->issuedPo();
        $fresh = $this->openSession($order)->session;
        $events = DB::table('work_session_events')->count();

        $this->assertFalse($this->manager()->closeIfExpired($fresh, $this->now()));
        $this->assertSame($events, DB::table('work_session_events')->count());
        $this->assertNull($this->row($fresh)->closed_at);

        $expired = $this->expiredSession($this->issuedPo());
        $this->assertTrue($this->manager()->closeIfExpired($expired, $this->now()));
        $this->assertSame('otomatis', $this->row($expired)->closed_reason);
        $this->assertNull($this->row($expired)->closed_by);
        $this->assertFalse($this->manager()->closeIfExpired($expired, $this->now()), 'Panggilan kedua tidak menulis lagi.');

        $closed = $this->openSession($this->issuedPo())->session;
        $this->manager()->close($closed, $this->poUser('inventaris'), $this->now());
        $this->assertFalse($this->manager()->closeIfExpired($closed, $this->now()));
    }

    public function test_w12_close_if_expired_runs_in_its_own_short_transaction(): void
    {
        $expired = $this->expiredSession($this->issuedPo());
        $base = DB::transactionLevel();
        $levels = [];
        DB::listen(function () use (&$levels): void {
            $levels[] = DB::transactionLevel();
        });

        $this->manager()->closeIfExpired($expired, $this->now());

        $this->assertNotEmpty($levels);
        $this->assertSame($base + 1, max($levels), 'Seluruh kerja berjalan satu tingkat di atas dasar.');
        $this->assertSame($base, DB::transactionLevel());
    }

    public function test_w13_record_first_work_fills_once_and_keeps_the_first_value(): void
    {
        $session = $this->openSession($this->issuedPo())->session;
        $first = CarbonImmutable::parse('2026-10-15 04:00:00', 'UTC');
        $before = $this->row($session);

        DB::transaction(function () use ($session, $first): void {
            $locked = WorkSession::query()->lockForUpdate()->findOrFail($session->id);
            $this->manager()->recordFirstWork($locked, $first);
            $this->manager()->recordFirstWork($locked->fresh(), $first->addHour());
        });

        $row = $this->row($session);
        $this->assertSame('2026-10-15 04:00:00', substr((string) $row->first_work_at, 0, 19), 'Nilai pertama dipertahankan.');
        $this->assertSame($before->token_hash, $row->token_hash);
        $this->assertSame($before->open_purchase_order_id, $row->open_purchase_order_id);
        $this->assertNull($row->closed_at);
    }

    public function test_w13_outside_a_transaction_it_throws_a_logic_exception(): void
    {
        $session = WorkSession::factory()->make();

        // RefreshDatabase membungkus test dalam transaksi; lepaskan untuk membuktikan penjagaan.
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        $this->expectException(LogicException::class);
        $this->manager()->recordFirstWork($session, $this->now());
    }

    public function test_w13_a_closed_or_expired_session_refuses_with_session_closed(): void
    {
        $order = $this->issuedPo();
        $closed = $this->openSession($order)->session;
        $this->manager()->close($closed, $this->poUser('inventaris'), $this->now());
        $expired = $this->expiredSession($this->issuedPo());

        foreach ([$closed, $expired] as $session) {
            $e = $this->rejection(fn () => DB::transaction(function () use ($session): void {
                $this->manager()->recordFirstWork(WorkSession::query()->lockForUpdate()->findOrFail($session->id), $this->now());
            }));
            $this->assertSame(WorkSessionException::REASON_SESSION_CLOSED, $e->reason);
            $this->assertNull($this->row($session)->first_work_at);
        }

        $this->assertSame(WorkSessionCloseReason::Petugas->value, $this->row($closed)->closed_reason);
    }
}
