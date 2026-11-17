<?php

namespace Tests\Feature\FollowUps;

use App\Enums\VendorProposalAutoRejection;
use App\Exceptions\FollowUpException;
use App\Models\FollowUpItem;
use App\Models\VendorStatusProposal;
use App\Support\FollowUps\FollowUpCloser;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\BuildsFollowUps;
use Tests\TestCase;

/**
 * Checkpoint 6.10a, F1 sampai F12 -- {@see FollowUpCloser}: satu-satunya penutup Tindak Lanjut. Baris dibuat lewat jalur NYATA
 * (pemutus usulan; Batal PO lewat pintu publik Lifecycle), hasil dibaca dari database. Penutupan mengisi status, pelaku, waktu, dan
 * catatan SEKALI; satu-satunya kunci adalah baris Tindak Lanjut sendiri (DA-6.10-2).
 */
class FollowUpCloserTest extends TestCase
{
    use BuildsFollowUps, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPurchaseOrders();
        $this->fakeVendorPhotoDisk();
    }

    protected function tearDown(): void
    {
        $this->tearDownPurchaseOrders();

        parent::tearDown();
    }

    private function closer(): FollowUpCloser
    {
        return app(FollowUpCloser::class);
    }

    /**
     * Asersi bersama F1 sampai F3: kolom penutupan terisi, kolom definisi tidak berubah, baris tetap satu.
     */
    private function assertClosedOnce(FollowUpItem $item, string $note = 'sudah dibuang'): void
    {
        $officer = $this->poUser('inventaris');
        $before = $this->followUpRow($item);
        $this->assertSame('terbuka', $before->status, 'Prasyarat: baris lahir terbuka.');
        $this->travelTo(CarbonImmutable::parse('2026-10-16 04:00:00', 'UTC'));

        $returned = $this->closer()->close($item, $officer, '  '.$note.'  ');

        $after = $this->followUpRow($item);
        $this->assertSame('ditutup', $after->status);
        $this->assertSame($officer->id, $after->closed_by);
        $this->assertSame($note, $after->closed_note, 'Catatan tersimpan ter-trim.');
        $this->assertSame('2026-10-16 04:00:00', substr((string) $after->closed_at, 0, 19));
        foreach (['tenant_id', 'vendor_status_proposal_id', 'asset_id', 'created_at'] as $column) {
            $this->assertSame($before->{$column}, $after->{$column}, "Kolom {$column} tidak boleh berubah.");
        }
        $this->assertSame(1, DB::table('follow_up_items')->count());
        $this->assertSame($item->id, $returned->id);
    }

    public function test_f1_closing_an_approved_follow_up_fills_the_closing_columns_once_and_trims_the_note(): void
    {
        ['item' => $item] = $this->approvedFollowUp();

        $this->assertSame('disetujui', DB::table('vendor_status_proposals')->where('id', $item->vendor_status_proposal_id)->value('decision'));
        $this->assertClosedOnce($item);
    }

    public function test_f2_closing_a_manually_rejected_follow_up_works_the_same(): void
    {
        ['item' => $item] = $this->rejectedFollowUp();

        $this->assertSame('ditolak', DB::table('vendor_status_proposals')->where('id', $item->vendor_status_proposal_id)->value('decision'));
        $this->assertNull(DB::table('vendor_status_proposals')->where('id', $item->vendor_status_proposal_id)->value('auto_rejection'));
        $this->assertClosedOnce($item);
    }

    public function test_f3_closing_an_automatically_rejected_follow_up_leaves_the_proposal_untouched(): void
    {
        ['item' => $item] = $this->autoRejectedFollowUp();
        $proposalBefore = (array) DB::table('vendor_status_proposals')->where('id', $item->vendor_status_proposal_id)->first();
        $this->assertSame(VendorProposalAutoRejection::PoDibatalkan->value, $proposalBefore['auto_rejection'], 'Prasyarat: penolakan otomatis sungguhan dari Batal PO.');

        $this->assertClosedOnce($item);

        $this->assertSame($proposalBefore, (array) DB::table('vendor_status_proposals')->where('id', $item->vendor_status_proposal_id)->first(), 'Usulan tidak berubah.');
    }

    public function test_f4_closing_twice_is_already_closed_and_keeps_the_first_closer_and_note(): void
    {
        ['item' => $item] = $this->approvedFollowUp();
        $first = $this->poUser('inventaris');
        $second = $this->poUser('inventaris');
        $this->closer()->close($item, $first, 'pertama');
        $closedRow = $this->followUpRow($item);

        try {
            $this->closer()->close($item, $second, 'kedua');
            $this->fail('Penutupan kedua seharusnya ditolak.');
        } catch (FollowUpException $e) {
            $this->assertSame(FollowUpException::REASON_ALREADY_CLOSED, $e->reason);
        }

        $this->assertEquals($closedRow, $this->followUpRow($item));
        $this->assertSame($first->id, $this->followUpRow($item)->closed_by);
        $this->assertSame('pertama', $this->followUpRow($item)->closed_note);
    }

    public function test_f5_an_invalid_note_is_refused_before_any_query_to_the_follow_up_table(): void
    {
        ['item' => $item] = $this->approvedFollowUp();
        $officer = $this->poUser('inventaris');
        $before = $this->followUpRow($item);
        $queries = [];
        Event::listen(QueryExecuted::class, function (QueryExecuted $event) use (&$queries): void {
            $queries[] = $event->sql;
        });

        foreach ([
            'kosong' => ['', FollowUpException::REASON_NOTE_REQUIRED],
            'spasi' => ['   ', FollowUpException::REASON_NOTE_REQUIRED],
            '1001 karakter mb' => [str_repeat('😀', 1001), FollowUpException::REASON_NOTE_TOO_LONG],
        ] as $label => [$note, $reason]) {
            $queries = [];

            try {
                $this->closer()->close($item, $officer, $note);
                $this->fail("{$label}: seharusnya ditolak.");
            } catch (FollowUpException $e) {
                $this->assertSame($reason, $e->reason, $label);
            }

            $this->assertSame([], $queries, "{$label}: tidak boleh ada kueri sama sekali sebelum transaksi.");
        }

        $this->assertEquals($before, $this->followUpRow($item));
    }

    public function test_f6_a_note_of_exactly_one_thousand_multibyte_characters_is_accepted(): void
    {
        ['item' => $item] = $this->approvedFollowUp();
        $note = str_repeat('😀', FollowUpCloser::NOTE_MAX);

        $this->closer()->close($item, $this->poUser('inventaris'), $note);

        $this->assertSame($note, $this->followUpRow($item)->closed_note);
        $this->assertSame(1000, mb_strlen($this->followUpRow($item)->closed_note));
    }

    public function test_f7_the_transaction_holds_exactly_one_locking_read_and_one_update_on_the_follow_up_row(): void
    {
        ['item' => $item] = $this->approvedFollowUp();
        $officer = $this->poUser('inventaris');
        $events = [];
        Event::listen(TransactionBeginning::class, function () use (&$events): void {
            $events[] = 'BEGIN';
        });
        DB::listen(function ($query) use (&$events): void {
            $events[] = $query->sql;
        });

        $this->closer()->close($item, $officer, 'selesai');

        $begin = array_search('BEGIN', $events, true);
        $this->assertNotFalse($begin);
        $inside = array_values(array_slice($events, $begin + 1));
        $this->assertCount(2, $inside, 'Tepat dua pernyataan di dalam transaksi: '.json_encode($inside));
        $this->assertStringContainsString('select * from "follow_up_items" where', $inside[0]);
        $this->assertStringContainsString('"follow_up_items"."id" = ?', $inside[0], 'Pernyataan pertama = kunci utama.');
        $this->assertStringStartsWith('update "follow_up_items"', $inside[1]);

        foreach ($inside as $sql) {
            foreach (['"assets"', '"vendor_status_proposals"', '"purchase_orders"', '"work_sessions"'] as $table) {
                $this->assertStringNotContainsString($table, $sql, 'Penutup tidak menyentuh tabel lain.');
            }
        }
    }

    public function test_f8_a_follow_up_of_another_tenant_is_not_found_and_stays_open(): void
    {
        ['item' => $item] = $this->approvedFollowUp();
        $this->assertSame(1, DB::table('follow_up_items')->where('id', $item->id)->where('tenant_id', $this->tenant->id)->count(), 'Prasyarat: baris tenant A ada.');
        $outsider = $this->poUser('inventaris', $this->other);
        app(TenantContext::class)->set($this->other, remember: false);

        try {
            $this->closer()->close($item, $outsider, 'lintas tenant');
            $this->fail('Baris tenant lain seharusnya tidak ditemukan.');
        } catch (ModelNotFoundException) {
            // diharapkan
        }

        app(TenantContext::class)->set($this->tenant, remember: false);
        $this->assertSame('terbuka', $this->followUpRow($item)->status);
        $this->assertNull($this->followUpRow($item)->closed_note);
    }

    public function test_f9_the_door_still_works_inside_an_outer_transaction(): void
    {
        ['item' => $item] = $this->approvedFollowUp();
        $officer = $this->poUser('inventaris');

        DB::transaction(function () use ($item, $officer): void {
            $this->closer()->close($item, $officer, 'dalam transaksi luar');
        });

        $this->assertSame('ditutup', $this->followUpRow($item)->status);
    }

    public function test_f10_closing_ignores_the_asset_state_even_while_the_asset_is_in_an_active_order(): void
    {
        ['item' => $item, 'world' => $world] = $this->approvedFollowUp();
        DB::table('assets')->where('id', $item->asset_id)->update(['master_status_id' => $this->statusOf('HILANG')->id]);
        $this->assertSame($world['order']->id, DB::table('assets')->where('id', $item->asset_id)->value('active_purchase_order_id'), 'Prasyarat: aset masih dalam PO aktif.');
        $assetsBefore = DB::table('assets')->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all();

        $this->closer()->close($item, $this->poUser('inventaris'), 'aset masih di vendor');

        $this->assertSame('ditutup', $this->followUpRow($item)->status);
        $this->assertSame($assetsBefore, DB::table('assets')->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all(), 'Tabel aset tidak disentuh.');
    }

    public function test_f11_another_pending_proposal_on_the_same_asset_is_left_alone(): void
    {
        ['item' => $item, 'world' => $world] = $this->rejectedFollowUp();
        $second = $this->recorder()->propose($world['session']->id, $this->hashOf($world['session']), $world['assets'][0], ['status_id' => $this->statusOf('RUSAK_RINGAN')->id, 'note' => 'Usulan kedua'], CarbonImmutable::now('UTC'));
        $this->assertSame('menunggu', DB::table('vendor_status_proposals')->where('id', $second->id)->value('decision'), 'Prasyarat: usulan kedua menunggu.');
        $proposalBefore = (array) DB::table('vendor_status_proposals')->where('id', $second->id)->first();

        $this->closer()->close($item, $this->poUser('inventaris'), 'usulan lama selesai');

        $this->assertSame('ditutup', $this->followUpRow($item)->status);
        $this->assertSame($proposalBefore, (array) DB::table('vendor_status_proposals')->where('id', $second->id)->first());
        $this->assertSame(1, VendorStatusProposal::query()->where('decision', 'menunggu')->count());
    }

    public function test_f12_the_closer_does_not_check_roles_and_records_the_given_user(): void
    {
        // Wewenang ada di Policy dan rute (F16, F25); penutup hanya mencatat pelaku yang diberikan pemanggil.
        ['item' => $item] = $this->approvedFollowUp();
        $stranger = $this->poUser('auditor', $this->other);

        $this->closer()->close($item, $stranger, 'dicatat apa adanya');

        $this->assertSame($stranger->id, $this->followUpRow($item)->closed_by);
    }
}
