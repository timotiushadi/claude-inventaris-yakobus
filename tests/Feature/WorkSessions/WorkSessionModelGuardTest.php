<?php

namespace Tests\Feature\WorkSessions;

use App\Enums\WorkSessionCloseReason;
use App\Exceptions\WorkSessionException;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Models\WorkSession;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsWorkSessions;
use Tests\TestCase;

/**
 * Checkpoint 6.7a, W2 -- penjaga model {@see WorkSession}: kolom definisi tidak pernah berubah, kolom terjaga hanya di
 * `unlocking()`, `first_work_at` sekali isi, penutupan akhir dan wajib mengosongkan slot, sidik token wajib 64
 * heksadesimal huruf kecil (teks token tidak pernah masuk), hapus dan update/hapus massal ditolak. Kontrol positif:
 * penutupan resmi lewat `unlocking()` diterima.
 */
class WorkSessionModelGuardTest extends TestCase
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

    private function newSession(): WorkSession
    {
        return WorkSession::factory()->create(['purchase_order_id' => PurchaseOrder::factory()->create(['tenant_id' => $this->tenant->id])->id]);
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

    public function test_w2_definition_columns_never_change_even_inside_unlocking(): void
    {
        $session = $this->newSession();
        $spk = $session->spk_number;
        $other = PurchaseOrder::factory()->create(['tenant_id' => $this->tenant->id]);

        foreach (['purchase_order_id' => $other->id, 'spk_number' => 'SPK/LAIN', 'tenant_id' => $this->other->id, 'opened_by' => User::factory()->create()->id] as $column => $value) {
            $e = $this->rejection(function () use ($session, $column, $value): void {
                WorkSession::unlocking(WorkSession::GUARDED_COLUMNS, function () use ($session, $column, $value): void {
                    $session->forceFill([$column => $value])->save();
                });
            });
            $this->assertStringContainsString('tidak dapat diubah setelah sesi dibuat', $e->getMessage(), $column);
            $session->refresh();
        }

        $this->assertSame($spk, $session->spk_number);
    }

    public function test_w2_guarded_columns_cannot_be_written_outside_unlocking(): void
    {
        $session = $this->newSession();

        // Pesan penjaga kolom terjaga (bukan penjaga lain seperti penutupan tak lengkap): membuktikan `unlocking()` yang menahan.
        $guard = 'hanya boleh berubah lewat WorkSessionManager';

        $e = $this->rejection(fn () => $session->forceFill(['closed_at' => CarbonImmutable::now('UTC')])->save());
        $this->assertStringContainsString('closed_at', $e->getMessage());
        $this->assertStringContainsString($guard, $e->getMessage());

        $session->refresh();
        $e = $this->rejection(fn () => $session->forceFill(['first_work_at' => CarbonImmutable::now('UTC')])->save());
        $this->assertStringContainsString($guard, $e->getMessage());

        $session->refresh();
        $e = $this->rejection(fn () => $session->forceFill(['token_hash' => hash('sha256', 'baru')])->save());
        $this->assertStringContainsString($guard, $e->getMessage());

        $this->assertNull($session->fresh()->closed_at);
    }

    public function test_w2_first_work_at_is_write_once_even_inside_unlocking(): void
    {
        $session = $this->newSession();
        $first = CarbonImmutable::parse('2026-10-15 03:00:00', 'UTC');

        // Kontrol positif: pengisian pertama diterima.
        WorkSession::unlocking(['first_work_at'], fn () => $session->forceFill(['first_work_at' => $first])->save());
        $this->assertTrue($first->equalTo($session->fresh()->first_work_at));

        $e = $this->rejection(fn () => WorkSession::unlocking(['first_work_at'], fn () => $session->forceFill(['first_work_at' => $first->addDay()])->save()));
        $this->assertStringContainsString('SEKALI', $e->getMessage());
        $this->assertTrue($first->equalTo($session->fresh()->first_work_at));
    }

    public function test_w2_an_official_close_is_accepted_and_afterwards_nothing_can_change_or_reopen(): void
    {
        $session = $this->newSession();
        $columns = ['closed_at', 'closed_reason', 'closed_by', 'open_purchase_order_id'];

        WorkSession::unlocking($columns, fn () => $session->forceFill([
            'closed_at' => CarbonImmutable::now('UTC'), 'closed_reason' => WorkSessionCloseReason::Petugas,
            'closed_by' => $session->opened_by, 'open_purchase_order_id' => null,
        ])->save());

        $fresh = $session->fresh();
        $this->assertNotNull($fresh->closed_at);
        $this->assertNull($fresh->open_purchase_order_id);

        // Buka ulang, ganti alasan, ganti token, isi pengerjaan: semuanya ditolak sesudah tertutup.
        foreach ([
            ['closed_at' => null, 'closed_reason' => null, 'open_purchase_order_id' => $fresh->purchase_order_id],
            ['closed_reason' => WorkSessionCloseReason::Otomatis],
            ['token_hash' => hash('sha256', 'baru')],
            ['first_work_at' => CarbonImmutable::now('UTC')],
        ] as $change) {
            $e = $this->rejection(fn () => WorkSession::unlocking(WorkSession::GUARDED_COLUMNS, fn () => $fresh->forceFill($change)->save()));
            $this->assertStringContainsString('ditutup', $e->getMessage());
            $fresh->refresh();
        }
    }

    public function test_w2_closing_must_fill_both_columns_and_empty_the_slot(): void
    {
        $session = $this->newSession();

        // Tanpa mengosongkan slot.
        $this->rejection(fn () => WorkSession::unlocking(['closed_at', 'closed_reason'], fn () => $session->forceFill(['closed_at' => now(), 'closed_reason' => WorkSessionCloseReason::Petugas])->save()));
        $session->refresh();

        // Hanya closed_at (tanpa alasan).
        $this->rejection(fn () => WorkSession::unlocking(['closed_at', 'open_purchase_order_id'], fn () => $session->forceFill(['closed_at' => now(), 'open_purchase_order_id' => null])->save()));
        $session->refresh();

        // Slot dikosongkan tanpa penutupan.
        $this->rejection(fn () => WorkSession::unlocking(['open_purchase_order_id'], fn () => $session->forceFill(['open_purchase_order_id' => null])->save()));
        $session->refresh();

        $this->assertNull($session->closed_at);
        $this->assertSame($session->purchase_order_id, $session->open_purchase_order_id);
    }

    public function test_w2_the_slot_can_never_go_from_null_to_a_value(): void
    {
        $session = WorkSession::factory()->closed()->create(['purchase_order_id' => PurchaseOrder::factory()->create(['tenant_id' => $this->tenant->id])->id]);

        // Sesi tertutup tidak boleh dibuka ulang lewat slot.
        $this->rejection(fn () => WorkSession::unlocking(['open_purchase_order_id'], fn () => $session->forceFill(['open_purchase_order_id' => $session->purchase_order_id])->save()));
        $this->assertNull($session->fresh()->open_purchase_order_id);
    }

    public function test_w2_the_token_hash_must_be_64_lowercase_hex_and_never_a_token_text(): void
    {
        $order = PurchaseOrder::factory()->create(['tenant_id' => $this->tenant->id]);
        $tokenText = 'SY.'.Str::random(48);
        $make = fn (string $hash) => new WorkSession([
            'purchase_order_id' => $order->id, 'spk_number' => 'SPK/1', 'token_hash' => $hash, 'token_issued_at' => now(),
            'token_issued_by' => User::factory()->create()->id, 'opened_by' => User::factory()->create()->id, 'open_purchase_order_id' => $order->id,
        ]);

        foreach ([$tokenText, strtoupper(hash('sha256', 'x')), substr(hash('sha256', 'x'), 0, 63), hash('sha256', 'x')."\n"] as $bad) {
            $this->rejection(fn () => $make($bad)->save());
        }

        $this->assertSame(0, WorkSession::query()->count());

        // Kontrol positif: sidik sah diterima.
        $make(hash('sha256', 'x'))->save();
        $this->assertSame(1, WorkSession::query()->count());

        // Pembaruan token ke teks token juga ditolak.
        $session = WorkSession::query()->firstOrFail();
        $this->rejection(fn () => WorkSession::unlocking(['token_hash'], fn () => $session->forceFill(['token_hash' => $tokenText])->save()));
    }

    public function test_w2_creation_requires_the_slot_to_equal_the_purchase_order_and_no_close_columns(): void
    {
        $order = PurchaseOrder::factory()->create(['tenant_id' => $this->tenant->id]);
        $attributes = [
            'purchase_order_id' => $order->id, 'spk_number' => 'SPK/1', 'token_hash' => hash('sha256', 'a'), 'token_issued_at' => now(),
            'token_issued_by' => User::factory()->create()->id, 'opened_by' => User::factory()->create()->id,
        ];

        $this->rejection(fn () => (new WorkSession([...$attributes, 'open_purchase_order_id' => null]))->save());
        $this->rejection(fn () => (new WorkSession([...$attributes, 'open_purchase_order_id' => (string) Str::uuid7()]))->save());
        $this->rejection(fn () => (new WorkSession([...$attributes, 'open_purchase_order_id' => $order->id]))->forceFill(['closed_at' => now()])->save());
        $this->assertSame(0, WorkSession::query()->count());
    }

    public function test_w2_the_token_hash_is_hidden_from_serialisation(): void
    {
        $session = $this->newSession();

        $this->assertArrayNotHasKey('token_hash', $session->toArray());
        $this->assertStringNotContainsString($session->token_hash, $session->toJson());
        $this->assertNotEmpty($session->token_hash, 'Atribut tetap terbaca untuk penulis.');
    }

    public function test_w2_deleting_and_mass_writes_are_rejected_including_through_the_relation(): void
    {
        $session = $this->newSession();
        $order = PurchaseOrder::query()->findOrFail($session->purchase_order_id);

        $e = $this->rejection(fn () => $session->delete());
        $this->assertStringContainsString('ditutup, bukan dihapus', $e->getMessage(), 'Penjaga event, bukan hanya builder.');
        $this->rejection(fn () => $session->forceDelete());
        $this->rejection(fn () => WorkSession::query()->update(['spk_number' => 'X']));
        $this->rejection(fn () => $order->workSessions()->update(['spk_number' => 'X']));
        $this->rejection(fn () => WorkSession::query()->delete());
        $this->rejection(fn () => $order->workSessions()->delete());
        $this->rejection(fn () => WorkSession::query()->increment('id'));
        $this->rejection(fn () => WorkSession::query()->touch());

        // Update massal kolom terjaga di dalam unlocking() juga ditolak (bukan simpan instans).
        $this->rejection(fn () => WorkSession::unlocking(['first_work_at'], fn () => WorkSession::query()->update(['first_work_at' => now()])));

        $this->assertSame(1, WorkSession::query()->count());
        $this->assertNull($session->fresh()->first_work_at);
    }
}
