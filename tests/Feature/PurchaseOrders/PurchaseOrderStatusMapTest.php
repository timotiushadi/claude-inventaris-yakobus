<?php

namespace Tests\Feature\PurchaseOrders;

use App\Enums\PurchaseOrderStatus;
use App\Enums\PurchaseOrderType;
use PHPUnit\Framework\TestCase;

/**
 * Checkpoint 6.5a, S12 -- peta transisi `PurchaseOrderStatus` (G-192): dari 36 pasangan status, TEPAT tujuh yang boleh;
 * himpunan "aktif" TEPAT tiga. Tanpa database: enum murni.
 */
class PurchaseOrderStatusMapTest extends TestCase
{
    public function test_s12_exactly_seven_of_the_thirty_six_pairs_are_allowed(): void
    {
        $allowed = [];
        $pairs = 0;

        foreach (PurchaseOrderStatus::cases() as $from) {
            foreach (PurchaseOrderStatus::cases() as $to) {
                $pairs++;

                if ($from->canTransitionTo($to)) {
                    $allowed[] = "{$from->value}>{$to->value}";
                }
            }
        }

        $this->assertSame(36, $pairs);
        sort($allowed);
        $this->assertSame([
            'dalam_pengerjaan>dibatalkan',
            'dalam_pengerjaan>selesai',
            'draft>dibatalkan',
            'draft>terbit',
            'selesai>ditutup',
            'terbit>dalam_pengerjaan',
            'terbit>dibatalkan',
        ], $allowed);
    }

    public function test_s12_terminal_statuses_have_no_way_out_and_selesai_cannot_go_back(): void
    {
        $this->assertSame([], PurchaseOrderStatus::Ditutup->allowedNext());
        $this->assertSame([], PurchaseOrderStatus::Dibatalkan->allowedNext());
        $this->assertFalse(PurchaseOrderStatus::Selesai->canTransitionTo(PurchaseOrderStatus::DalamPengerjaan));
        $this->assertFalse(PurchaseOrderStatus::Draft->canTransitionTo(PurchaseOrderStatus::Draft));
    }

    public function test_s12_exactly_three_statuses_are_active(): void
    {
        $active = array_values(array_filter(PurchaseOrderStatus::cases(), fn (PurchaseOrderStatus $status): bool => $status->isActive()));

        $this->assertSame([PurchaseOrderStatus::Terbit, PurchaseOrderStatus::DalamPengerjaan, PurchaseOrderStatus::Selesai], $active);
    }

    public function test_the_type_letter_is_r_for_routine_and_i_for_incidental(): void
    {
        $this->assertSame('R', PurchaseOrderType::Rutin->numberLetter());
        $this->assertSame('I', PurchaseOrderType::Insidental->numberLetter());
    }
}
