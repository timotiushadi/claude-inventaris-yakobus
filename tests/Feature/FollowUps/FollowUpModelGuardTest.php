<?php

namespace Tests\Feature\FollowUps;

use App\Enums\FollowUpStatus;
use App\Exceptions\VendorProposalException;
use App\Models\FollowUpItem;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsFollowUps;
use Tests\TestCase;

/**
 * Checkpoint 6.10a, F13 sampai F15 -- penjaga model Tindak Lanjut sesudah penutup ada (pelengkap A10 di
 * `VendorProposalModelGuardTest`): `ditutup` wajib membawa catatan terisi (F13), tidak ada jalan kembali ke `terbuka` (F14), dan
 * ubah/hapus massal tetap ditolak termasuk lewat scope baru `open()` (F15).
 */
class FollowUpModelGuardTest extends TestCase
{
    use BuildsFollowUps, RefreshDatabase;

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
     * @param  array<string, mixed>  $values
     */
    private function forceInsideUnlocking(FollowUpItem $item, array $values): void
    {
        FollowUpItem::unlocking(FollowUpItem::GUARDED_COLUMNS, function () use ($item, $values): void {
            FollowUpItem::query()->findOrFail($item->id)->forceFill($values)->save();
        });
    }

    private function assertRejected(callable $action, string $fragment): void
    {
        try {
            $action();
            $this->fail('Seharusnya ditolak: '.$fragment);
        } catch (VendorProposalException $e) {
            $this->assertStringContainsString($fragment, $e->getMessage());
        }
    }

    public function test_f13_a_follow_up_cannot_become_closed_without_a_filled_note_even_inside_unlocking(): void
    {
        ['item' => $item] = $this->approvedFollowUp();
        $before = $this->followUpRow($item);
        $closer = $this->poUser('inventaris');
        $close = ['status' => FollowUpStatus::Ditutup, 'closed_by' => $closer->id, 'closed_at' => CarbonImmutable::now('UTC')];

        foreach (['null' => null, 'spasi' => '   ', 'kosong' => ''] as $label => $note) {
            $this->assertRejected(fn () => $this->forceInsideUnlocking($item, [...$close, 'closed_note' => $note]), 'catatan penutupan');
            $this->assertEquals($before, $this->followUpRow($item), "{$label}: tidak ada yang tertulis.");
        }

        // Kontrol positif: bentuk yang sama dengan catatan terisi lolos.
        $this->forceInsideUnlocking($item, [...$close, 'closed_note' => 'Ditangani']);
        $this->assertSame('ditutup', $this->followUpRow($item)->status);
    }

    public function test_f14_a_closed_follow_up_never_returns_to_open_or_changes_its_note(): void
    {
        ['item' => $item] = $this->approvedFollowUp();
        $closer = $this->poUser('inventaris');
        $this->forceInsideUnlocking($item, ['status' => FollowUpStatus::Ditutup, 'closed_by' => $closer->id, 'closed_at' => CarbonImmutable::now('UTC'), 'closed_note' => 'Ditangani']);
        $closed = $this->followUpRow($item);

        $this->assertRejected(fn () => $this->forceInsideUnlocking($item, ['status' => FollowUpStatus::Terbuka, 'closed_by' => null, 'closed_at' => null, 'closed_note' => null]), 'Penutupan Tindak Lanjut');
        $this->assertRejected(fn () => $this->forceInsideUnlocking($item, ['closed_note' => 'Diubah']), 'Penutupan Tindak Lanjut');
        $this->assertEquals($closed, $this->followUpRow($item));
    }

    public function test_f15_mass_updates_and_deletes_are_refused_also_through_the_open_scope(): void
    {
        ['item' => $item] = $this->approvedFollowUp();
        $before = $this->followUpRow($item);

        $this->assertRejected(fn () => FollowUpItem::query()->open()->update(['closed_note' => 'massal']), 'massal');
        $this->assertRejected(fn () => FollowUpItem::query()->open()->delete(), 'massal');
        $this->assertRejected(fn () => FollowUpItem::query()->open()->increment('id'), 'massal');
        $this->assertRejected(fn () => FollowUpItem::query()->closed()->forceDelete(), 'massal');

        $this->assertEquals($before, $this->followUpRow($item));
    }
}
