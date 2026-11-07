<?php

namespace Tests\Feature\WorkSessions;

use App\Enums\WorkSessionEventType;
use App\Exceptions\AppendOnlyRecordException;
use App\Exceptions\WorkSessionException;
use App\Models\PurchaseOrder;
use App\Models\Tenant;
use App\Models\WorkSession;
use App\Models\WorkSessionEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsWorkSessions;
use Tests\TestCase;

/**
 * Checkpoint 6.7a, W3 -- {@see WorkSessionEvent} hanya-tambah (BR-20, S-04): ubah dan hapus model, juga update/hapus
 * massal lewat builder dan relasi, ditolak {@see AppendOnlyRecordException}; kontrol positif: menambah sah. Event juga
 * tidak mengadopsi tenant lain (ADR-0001).
 */
class WorkSessionEventAppendOnlyTest extends TestCase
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

    private function newEvent(): WorkSessionEvent
    {
        $session = WorkSession::factory()->create(['purchase_order_id' => PurchaseOrder::factory()->create(['tenant_id' => $this->tenant->id])->id]);

        return WorkSessionEvent::factory()->create(['work_session_id' => $session->id]);
    }

    public function test_w3_adding_an_event_is_allowed_and_it_has_no_updated_at(): void
    {
        $event = $this->newEvent();

        $this->assertSame(WorkSessionEventType::Opened, $event->fresh()->type);
        $this->assertNull(WorkSessionEvent::UPDATED_AT);
    }

    public function test_w3_updating_or_deleting_a_model_is_rejected(): void
    {
        $event = $this->newEvent();

        $this->expectException(AppendOnlyRecordException::class);

        try {
            $event->forceFill(['ip_hash' => str_repeat('a', 64)])->save();
        } finally {
            $this->assertNull($event->fresh()->ip_hash);
        }
    }

    public function test_w3_deleting_a_model_is_rejected(): void
    {
        $event = $this->newEvent();

        try {
            $event->delete();
            $this->fail('Hapus event harus ditolak.');
        } catch (AppendOnlyRecordException) {
            $this->assertSame(1, WorkSessionEvent::query()->count());
        }
    }

    public function test_w3_mass_update_and_delete_are_rejected_including_through_the_relation(): void
    {
        $event = $this->newEvent();
        $session = WorkSession::query()->findOrFail($event->work_session_id);

        foreach ([
            fn () => WorkSessionEvent::query()->update(['ip_hash' => 'x']),
            fn () => WorkSessionEvent::query()->delete(),
            fn () => WorkSessionEvent::query()->forceDelete(),
            fn () => $session->events()->update(['ip_hash' => 'x']),
            fn () => $session->events()->delete(),
        ] as $call) {
            try {
                $call();
                $this->fail('Perubahan massal event harus ditolak.');
            } catch (AppendOnlyRecordException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(1, WorkSessionEvent::query()->count());
    }

    public function test_w3_an_event_never_adopts_another_tenant_than_its_session(): void
    {
        $session = WorkSession::factory()->create(['purchase_order_id' => PurchaseOrder::factory()->create(['tenant_id' => $this->tenant->id])->id]);
        $event = new WorkSessionEvent(['work_session_id' => $session->id, 'type' => WorkSessionEventType::Opened]);
        $event->tenant_id = Tenant::query()->where('id', '!=', $this->tenant->id)->firstOrFail()->id;

        $this->expectException(WorkSessionException::class);
        $event->save();
    }
}
