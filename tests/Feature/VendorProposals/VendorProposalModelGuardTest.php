<?php

namespace Tests\Feature\VendorProposals;

use App\Enums\FollowUpStatus;
use App\Enums\VendorProposalAutoRejection;
use App\Enums\VendorStatusProposalDecision;
use App\Exceptions\VendorProposalException;
use App\Models\Asset;
use App\Models\FollowUpItem;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\User;
use App\Models\VendorStatusProposal;
use App\Models\VendorWorkItem;
use App\Models\WorkSession;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsVendorWork;
use Tests\TestCase;

/**
 * Checkpoint 6.9a, A10 -- penjaga model usulan status vendor dan Tindak Lanjut: usulan lahir menunggu dengan slot = asset_id,
 * kolom definisi tidak pernah berubah, kolom keputusan hanya lewat `unlocking()` dan hanya SEKALI dari menunggu ke
 * disetujui|ditolak (pelaku, waktu, catatan bersama, slot dikosongkan), hapus dan ubah/hapus massal ditolak, hook `creating`
 * MEMBANDINGKAN tenant/relasi (tidak mengadopsi); Tindak Lanjut hanya lahir dari usulan yang sudah diputuskan. Baris dibuat
 * lewat pabrik (menguji penjaga model); perilaku penulis diuji di tahap berikutnya.
 */
class VendorProposalModelGuardTest extends TestCase
{
    use BuildsVendorWork, RefreshDatabase;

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

    private function workItem(): VendorWorkItem
    {
        $order = PurchaseOrder::factory()->create(['tenant_id' => $this->tenant->id]);
        $row = PurchaseOrderItem::factory()->create(['purchase_order_id' => $order->id, 'tenant_id' => $this->tenant->id]);

        return VendorWorkItem::factory()->create(['purchase_order_item_id' => $row->id]);
    }

    private function proposal(?VendorWorkItem $item = null): VendorStatusProposal
    {
        return VendorStatusProposal::factory()->create(['vendor_work_item_id' => ($item ?? $this->workItem())->id]);
    }

    private function proposalRow(VendorStatusProposal $proposal): object
    {
        return DB::table('vendor_status_proposals')->where('id', $proposal->id)->first();
    }

    private function followUpRow(FollowUpItem $item): object
    {
        return DB::table('follow_up_items')->where('id', $item->id)->first();
    }

    private function assertRejected(callable $action, string $messageFragment): void
    {
        try {
            $action();
            $this->fail('Seharusnya ditolak: '.$messageFragment);
        } catch (VendorProposalException $e) {
            $this->assertStringContainsString($messageFragment, $e->getMessage());
        }
    }

    /**
     * Putuskan lewat jalur resmi (kolom keputusan dibuka) dengan nilai bawaan yang sah, ditimpa `$values`.
     *
     * @param  array<string, mixed>  $values
     */
    private function decide(VendorStatusProposal $proposal, array $values = []): void
    {
        $fresh = VendorStatusProposal::query()->findOrFail($proposal->id);

        VendorStatusProposal::unlocking(VendorStatusProposal::GUARDED_COLUMNS, function () use ($fresh, $values): void {
            $fresh->forceFill([
                'decision' => VendorStatusProposalDecision::Disetujui,
                'pending_asset_id' => null,
                'decided_by' => User::factory()->create()->id,
                'decided_at' => CarbonImmutable::now('UTC'),
                'decision_note' => 'Disetujui',
                ...$values,
            ])->save();
        });
    }

    /**
     * Bahan usulan sah di tenant aktif untuk memicu `creating` langsung (bukan lewat pabrik).
     *
     * @return array<string, mixed>
     */
    private function validAttributes(): array
    {
        $item = $this->workItem();
        $asset = Asset::query()->findOrFail($item->asset_id);

        return [
            'purchase_order_id' => $item->purchase_order_id,
            'purchase_order_item_id' => $item->purchase_order_item_id,
            'vendor_work_item_id' => $item->id,
            'asset_id' => $item->asset_id,
            'work_session_id' => $item->started_work_session_id,
            'from_status_id' => $asset->master_status_id,
            'proposed_status_id' => $this->statusOf('RUSAK_BERAT')->id,
            'vendor_note' => 'Mesin rusak',
        ];
    }

    public function test_a10_a_new_proposal_starts_pending_with_the_slot_filled_and_no_decision_columns(): void
    {
        $proposal = $this->proposal();
        $row = $this->proposalRow($proposal);

        $this->assertSame('menunggu', $row->decision);
        $this->assertSame($row->asset_id, $row->pending_asset_id, 'Slot = asset_id selama menunggu.');
        $this->assertNull($row->decided_by);
        $this->assertNull($row->decided_at);
        $this->assertNull($row->decision_note);
        $this->assertSame($proposal->tenant_id, $this->tenant->id);

        // Slot diisi hook walau pemanggil tidak mengisinya (pemanggil penulis tidak perlu tahu slot).
        $this->assertSame(VendorStatusProposalDecision::Menunggu, VendorStatusProposal::query()->findOrFail($proposal->id)->decision);
    }

    public function test_a10_a_new_proposal_cannot_be_born_decided_or_with_a_foreign_slot(): void
    {
        $base = $this->validAttributes();

        $this->assertRejected(function () use ($base): void {
            $new = new VendorStatusProposal($base);
            $new->decision = VendorStatusProposalDecision::Disetujui;
            $new->save();
        }, 'lahir berstatus menunggu');

        $this->assertRejected(function () use ($base): void {
            $new = new VendorStatusProposal($base);
            $new->decided_by = User::factory()->create()->id;
            $new->save();
        }, 'lahir berstatus menunggu');

        $this->assertRejected(function () use ($base): void {
            $new = new VendorStatusProposal($base);
            $new->decision_note = 'sudah ada';
            $new->save();
        }, 'lahir berstatus menunggu');

        $this->assertRejected(function () use ($base): void {
            $new = new VendorStatusProposal($base);
            $new->pending_asset_id = Asset::factory()->create(['tenant_id' => $this->tenant->id])->id;
            $new->save();
        }, 'lahir berstatus menunggu');

        $this->assertSame(0, DB::table('vendor_status_proposals')->count());

        // Kontrol positif: bentuk yang sama, benar, tersimpan.
        (new VendorStatusProposal($base))->save();
        $this->assertSame(1, DB::table('vendor_status_proposals')->count());
    }

    public function test_a23_auto_rejection_is_refused_at_creation_outside_unlocking_and_together_with_an_approval(): void
    {
        // (1) lahir dengan penanda otomatis: ditolak hook creating.
        $base = $this->validAttributes();
        $this->assertRejected(function () use ($base): void {
            $new = new VendorStatusProposal($base);
            $new->auto_rejection = VendorProposalAutoRejection::PoDibatalkan;
            $new->save();
        }, 'lahir berstatus menunggu');
        $this->assertSame(0, DB::table('vendor_status_proposals')->count());

        // (2) di luar unlocking: kolom terjaga.
        $proposal = $this->proposal();
        $this->assertRejected(function () use ($proposal): void {
            $fresh = VendorStatusProposal::query()->findOrFail($proposal->id);
            $fresh->auto_rejection = VendorProposalAutoRejection::PoDibatalkan;
            $fresh->save();
        }, 'auto_rejection');

        // (3) bersama keputusan `disetujui` walau di dalam unlocking dan semua kolom lain sah.
        $this->assertRejected(fn () => $this->decide($proposal, ['auto_rejection' => VendorProposalAutoRejection::PoDibatalkan]), 'hanya bersama keputusan ditolak');
        $this->assertSame('menunggu', $this->proposalRow($proposal)->decision);
        $this->assertNull($this->proposalRow($proposal)->auto_rejection);

        // Kontrol positif: `ditolak` + penanda lolos dan tersimpan sebagai enum.
        $this->decide($proposal, ['decision' => VendorStatusProposalDecision::Ditolak, 'auto_rejection' => VendorProposalAutoRejection::PoDibatalkan]);
        $this->assertSame('po_dibatalkan', $this->proposalRow($proposal)->auto_rejection);
        $this->assertSame(VendorProposalAutoRejection::PoDibatalkan, VendorStatusProposal::query()->findOrFail($proposal->id)->auto_rejection);
    }

    public function test_a23_auto_rejection_is_fill_once_and_unchanged_after_the_decision_is_final(): void
    {
        $proposal = $this->proposal();
        $this->decide($proposal, ['decision' => VendorStatusProposalDecision::Ditolak, 'auto_rejection' => VendorProposalAutoRejection::PoDibatalkan]);

        // Mengubah atau mengosongkan penanda sesudah final ditolak walau di dalam unlocking.
        foreach ([VendorProposalAutoRejection::PoDitutup, null] as $value) {
            $this->assertRejected(function () use ($proposal, $value): void {
                $fresh = VendorStatusProposal::query()->findOrFail($proposal->id);

                VendorStatusProposal::unlocking(['auto_rejection'], function () use ($fresh, $value): void {
                    $fresh->forceFill(['auto_rejection' => $value])->save();
                });
            }, 'sudah diputuskan');
        }

        $this->assertSame('po_dibatalkan', $this->proposalRow($proposal)->auto_rejection);

        // Keputusan petugas (bukan otomatis) lain menyimpan penanda NULL.
        $manual = $this->proposal();
        $this->decide($manual, ['decision' => VendorStatusProposalDecision::Ditolak]);
        $this->assertNull($this->proposalRow($manual)->auto_rejection);
    }

    public function test_a10_only_one_pending_proposal_per_asset_but_a_decided_one_frees_the_slot(): void
    {
        $item = $this->workItem();
        $first = $this->proposal($item);

        try {
            $this->proposal($item);
            $this->fail('Dua usulan menunggu untuk aset yang sama seharusnya ditolak UNIQUE.');
        } catch (UniqueConstraintViolationException $e) {
            $this->assertStringContainsString('pending_asset_id', $e->getMessage());
        }

        $this->assertSame(1, DB::table('vendor_status_proposals')->count());

        // Kontrol positif: sesudah diputuskan slot kosong dan usulan ulang boleh (NULL berulang diizinkan UNIQUE).
        $this->decide($first, ['decision' => VendorStatusProposalDecision::Ditolak]);
        $this->assertNull($this->proposalRow($first)->pending_asset_id);
        $this->proposal($item);
        $this->assertSame(2, DB::table('vendor_status_proposals')->count());
    }

    public function test_a10_each_tenant_source_of_a_new_proposal_is_compared_on_its_own(): void
    {
        $base = $this->validAttributes();
        $foreignOrder = PurchaseOrder::factory()->create(['tenant_id' => $this->other->id]);
        $foreignAsset = Asset::factory()->create(['tenant_id' => $this->other->id]);
        $foreignSession = WorkSession::factory()->create(['purchase_order_id' => $foreignOrder->id]);
        $foreignWork = VendorWorkItem::factory()->create();
        $this->assertNotSame($this->tenant->id, $foreignWork->tenant_id, 'Prasyarat: baris kerja tenant lain.');

        // Tepat SATU sumber dari tenant lain per kasus; tiga sumber lain dan tenant baris sama (tenant aktif).
        foreach ([
            'hanya PO' => ['purchase_order_id' => $foreignOrder->id],
            'hanya aset' => ['asset_id' => $foreignAsset->id],
            'hanya baris kerja' => ['vendor_work_item_id' => $foreignWork->id],
            'hanya sesi' => ['work_session_id' => $foreignSession->id],
        ] as $label => $override) {
            $this->assertRejected(fn () => (new VendorStatusProposal([...$base, ...$override]))->save(), 'Tenant usulan');
            $this->assertSame(0, DB::table('vendor_status_proposals')->count(), $label);
        }

        // Tenant baris sendiri berbeda dari semua sumber: dibandingkan, tidak diadopsi.
        $this->assertRejected(function () use ($base): void {
            $new = new VendorStatusProposal($base);
            $new->tenant_id = $this->other->id;
            $new->save();
        }, 'Tenant usulan');
        $this->assertSame(0, DB::table('vendor_status_proposals')->count());
    }

    public function test_a10_the_work_item_and_session_must_match_the_proposals_order_row_and_asset(): void
    {
        $base = $this->validAttributes();
        $sameTenantOrder = PurchaseOrder::factory()->create(['tenant_id' => $this->tenant->id]);
        $strangerSession = WorkSession::factory()->create(['purchase_order_id' => $sameTenantOrder->id]);
        $otherAsset = Asset::factory()->create(['tenant_id' => $this->tenant->id]);
        $otherRow = PurchaseOrderItem::factory()->create(['purchase_order_id' => $base['purchase_order_id'], 'tenant_id' => $this->tenant->id]);

        $this->assertRejected(fn () => (new VendorStatusProposal([...$base, 'work_session_id' => $strangerSession->id]))->save(), 'baris kerja');
        $this->assertRejected(fn () => (new VendorStatusProposal([...$base, 'asset_id' => $otherAsset->id]))->save(), 'baris kerja');
        $this->assertRejected(fn () => (new VendorStatusProposal([...$base, 'purchase_order_item_id' => $otherRow->id]))->save(), 'baris kerja');
        $this->assertRejected(fn () => (new VendorStatusProposal([...$base, 'purchase_order_id' => $sameTenantOrder->id]))->save(), 'baris kerja');
        $this->assertSame(0, DB::table('vendor_status_proposals')->count());

        // Kontrol positif.
        (new VendorStatusProposal($base))->save();
        $this->assertSame(1, DB::table('vendor_status_proposals')->count());
    }

    public function test_a10_definition_columns_never_change_even_inside_unlocking(): void
    {
        $proposal = $this->proposal();
        $other = $this->proposal();
        $before = $this->proposalRow($proposal);

        foreach ([
            'purchase_order_id' => $other->purchase_order_id,
            'purchase_order_item_id' => $other->purchase_order_item_id,
            'vendor_work_item_id' => $other->vendor_work_item_id,
            'asset_id' => $other->asset_id,
            'work_session_id' => $other->work_session_id,
            'from_status_id' => $other->proposed_status_id,
            'proposed_status_id' => $other->from_status_id,
            'vendor_note' => 'Diubah',
            'tenant_id' => $this->other->id,
        ] as $column => $value) {
            $fresh = VendorStatusProposal::query()->findOrFail($proposal->id);
            $this->assertRejected(function () use ($fresh, $column, $value): void {
                VendorStatusProposal::unlocking(VendorStatusProposal::GUARDED_COLUMNS, function () use ($fresh, $column, $value): void {
                    $fresh->forceFill([$column => $value])->save();
                });
            }, "[{$column}]");
        }

        $this->assertEquals($before, $this->proposalRow($proposal), 'Tidak ada kolom yang berubah.');
    }

    public function test_a10_decision_columns_change_only_inside_unlocking_and_only_once(): void
    {
        $proposal = $this->proposal();
        $before = $this->proposalRow($proposal);
        $decider = User::factory()->create();
        $fields = ['decision' => VendorStatusProposalDecision::Disetujui, 'pending_asset_id' => null, 'decided_by' => $decider->id, 'decided_at' => CarbonImmutable::now('UTC'), 'decision_note' => 'OK'];

        // Tanpa unlocking(): ditolak.
        $this->assertRejected(fn () => VendorStatusProposal::query()->findOrFail($proposal->id)->forceFill($fields)->save(), 'penulis resminya');
        $this->assertEquals($before, $this->proposalRow($proposal));

        // Satu kolom terbuka tidak membuka kolom lain.
        $this->assertRejected(function () use ($proposal, $fields): void {
            VendorStatusProposal::unlocking(['decision'], function () use ($proposal, $fields): void {
                VendorStatusProposal::query()->findOrFail($proposal->id)->forceFill($fields)->save();
            });
        }, 'penulis resminya');
        $this->assertEquals($before, $this->proposalRow($proposal));

        // Jalur resmi: berhasil sekali.
        $this->decide($proposal, ['decided_by' => $decider->id]);
        $done = $this->proposalRow($proposal);
        $this->assertSame('disetujui', $done->decision);
        $this->assertNull($done->pending_asset_id);
        $this->assertSame($decider->id, $done->decided_by);
        $this->assertNotNull($done->decided_at);

        // Kedua kali, juga di dalam unlocking(): ditolak, termasuk menolak setelah menyetujui; nilai pertama bertahan.
        $this->assertRejected(fn () => $this->decide($proposal, ['decision' => VendorStatusProposalDecision::Ditolak]), 'sudah diputuskan');
        $this->assertRejected(fn () => $this->decide($proposal, ['decision_note' => 'Diubah']), 'sudah diputuskan');
        $this->assertEquals($done, $this->proposalRow($proposal));
    }

    public function test_a10_a_decision_must_be_final_complete_and_clear_the_slot(): void
    {
        $proposal = $this->proposal();
        $before = $this->proposalRow($proposal);

        // Kembali ke menunggu (keputusan baru bukan final), meski kolom lain terisi.
        $this->assertRejected(fn () => $this->decide($proposal, ['decision' => VendorStatusProposalDecision::Menunggu]), 'disetujui atau ditolak');
        // Hanya slot dikosongkan tanpa keputusan: keputusan tetap menunggu.
        $this->assertRejected(function () use ($proposal): void {
            VendorStatusProposal::unlocking(VendorStatusProposal::GUARDED_COLUMNS, function () use ($proposal): void {
                VendorStatusProposal::query()->findOrFail($proposal->id)->forceFill(['pending_asset_id' => null])->save();
            });
        }, 'disetujui atau ditolak');
        // Diputuskan tetapi slot masih terisi (melanggar invarian menunggu <=> slot).
        $this->assertRejected(fn () => $this->decide($proposal, ['pending_asset_id' => $proposal->asset_id]), 'slot');
        // Pelaku, waktu, dan catatan wajib bersama (catatan kosong/spasi, pelaku kosong, waktu kosong).
        $this->assertRejected(fn () => $this->decide($proposal, ['decision_note' => null]), 'bersama');
        $this->assertRejected(fn () => $this->decide($proposal, ['decision_note' => '   ']), 'bersama');
        $this->assertRejected(fn () => $this->decide($proposal, ['decided_by' => null]), 'bersama');
        $this->assertRejected(fn () => $this->decide($proposal, ['decided_at' => null]), 'bersama');

        $this->assertEquals($before, $this->proposalRow($proposal), 'Semua penolakan tidak menulis apa pun.');

        // Kontrol positif: Ditolak yang lengkap lolos.
        $this->decide($proposal, ['decision' => VendorStatusProposalDecision::Ditolak]);
        $this->assertSame('ditolak', $this->proposalRow($proposal)->decision);
    }

    public function test_a10_unknown_unlock_columns_are_refused(): void
    {
        $this->assertRejected(fn () => VendorStatusProposal::unlocking(['asset_id'], fn () => 1), '[asset_id]');
        $this->assertRejected(fn () => VendorStatusProposal::unlocking(['decision', 'tenant_id'], fn () => 1), '[tenant_id]');
        $this->assertRejected(fn () => FollowUpItem::unlocking(['asset_id'], fn () => 1), '[asset_id]');
    }

    public function test_a10_mass_writes_and_deletes_are_refused_even_inside_unlocking_and_a_row_is_never_deleted(): void
    {
        $proposal = $this->proposal();
        $before = $this->proposalRow($proposal);

        $this->assertRejected(fn () => VendorStatusProposal::query()->update(['decision_note' => 'massal']), 'massal');
        $this->assertRejected(fn () => VendorStatusProposal::query()->whereKey($proposal->id)->update(['decision' => 'disetujui']), 'massal');
        $this->assertRejected(function () use ($proposal): void {
            VendorStatusProposal::unlocking(VendorStatusProposal::GUARDED_COLUMNS, function () use ($proposal): void {
                VendorStatusProposal::query()->whereKey($proposal->id)->update(['decision' => 'disetujui', 'pending_asset_id' => null]);
            });
        }, 'massal');
        $this->assertRejected(fn () => VendorStatusProposal::query()->increment('id'), 'massal');
        $this->assertRejected(fn () => VendorStatusProposal::query()->touch(), 'massal');
        $this->assertRejected(fn () => VendorStatusProposal::query()->delete(), 'massal');
        $this->assertRejected(fn () => VendorStatusProposal::query()->forceDelete(), 'massal');
        $this->assertRejected(fn () => $proposal->delete(), 'tidak pernah dihapus');
        $this->assertRejected(fn () => $proposal->forceDelete(), 'tidak pernah dihapus');

        $this->assertEquals($before, $this->proposalRow($proposal));
        $this->assertSame(1, DB::table('vendor_status_proposals')->count());
    }

    public function test_a10_a_follow_up_is_born_only_from_a_decided_proposal_and_open(): void
    {
        $pending = $this->proposal();

        $this->assertRejected(fn () => FollowUpItem::factory()->create(['vendor_status_proposal_id' => $pending->id, 'asset_id' => $pending->asset_id, 'tenant_id' => $pending->tenant_id]), 'sudah diputuskan');
        $this->assertSame(0, DB::table('follow_up_items')->count());

        // Kontrol positif: usulan disetujui DAN ditolak masing-masing boleh punya Tindak Lanjut terbuka.
        foreach ([VendorStatusProposalDecision::Disetujui, VendorStatusProposalDecision::Ditolak] as $decision) {
            $proposal = VendorStatusProposal::factory()->decided($decision)->create(['vendor_work_item_id' => $this->workItem()->id]);
            $item = FollowUpItem::factory()->create(['vendor_status_proposal_id' => $proposal->id]);
            $row = $this->followUpRow($item);

            $this->assertSame('terbuka', $row->status);
            $this->assertSame($proposal->asset_id, $row->asset_id);
            $this->assertSame($proposal->tenant_id, $row->tenant_id);
            $this->assertNull($row->closed_by);
        }

        $this->assertSame(2, DB::table('follow_up_items')->count());
    }

    public function test_a10_a_follow_up_compares_tenant_and_asset_and_cannot_be_born_closed_or_twice(): void
    {
        $proposal = VendorStatusProposal::factory()->decided()->create(['vendor_work_item_id' => $this->workItem()->id]);
        $foreignAsset = Asset::factory()->create(['tenant_id' => $this->other->id]);
        $sameTenantAsset = Asset::factory()->create(['tenant_id' => $this->tenant->id]);
        $base = ['vendor_status_proposal_id' => $proposal->id, 'asset_id' => $proposal->asset_id];

        $this->assertRejected(fn () => (new FollowUpItem([...$base, 'asset_id' => $foreignAsset->id]))->save(), 'Tenant usulan');
        $this->assertRejected(fn () => (new FollowUpItem([...$base, 'asset_id' => $sameTenantAsset->id]))->save(), 'Aset Tindak Lanjut');
        $this->assertRejected(function () use ($base): void {
            $new = new FollowUpItem($base);
            $new->tenant_id = $this->other->id;
            $new->save();
        }, 'Tenant usulan');
        $this->assertRejected(function () use ($base): void {
            $new = new FollowUpItem($base);
            $new->status = FollowUpStatus::Ditutup;
            $new->save();
        }, 'berstatus terbuka');
        $this->assertRejected(function () use ($base): void {
            $new = new FollowUpItem($base);
            $new->closed_note = 'sudah';
            $new->save();
        }, 'berstatus terbuka');
        $this->assertSame(0, DB::table('follow_up_items')->count());

        // Kontrol positif lalu UNIQUE: satu Tindak Lanjut per usulan.
        (new FollowUpItem($base))->save();
        $this->assertSame(1, DB::table('follow_up_items')->count());
        $this->expectException(UniqueConstraintViolationException::class);
        (new FollowUpItem($base))->save();
    }

    public function test_a10_follow_up_closing_columns_change_only_inside_unlocking_once_and_never_the_definition(): void
    {
        $item = FollowUpItem::factory()->create(['vendor_status_proposal_id' => VendorStatusProposal::factory()->decided()->create(['vendor_work_item_id' => $this->workItem()->id])->id]);
        $other = FollowUpItem::factory()->create(['vendor_status_proposal_id' => VendorStatusProposal::factory()->decided()->create(['vendor_work_item_id' => $this->workItem()->id])->id]);
        $before = $this->followUpRow($item);
        $closer = User::factory()->create();
        $close = ['status' => FollowUpStatus::Ditutup, 'closed_by' => $closer->id, 'closed_at' => CarbonImmutable::now('UTC'), 'closed_note' => 'Ditangani'];

        // Definisi tidak pernah berubah, juga di dalam unlocking().
        foreach (['vendor_status_proposal_id' => $other->vendor_status_proposal_id, 'asset_id' => $other->asset_id, 'tenant_id' => $this->other->id] as $column => $value) {
            $this->assertRejected(function () use ($item, $column, $value): void {
                FollowUpItem::unlocking(FollowUpItem::GUARDED_COLUMNS, function () use ($item, $column, $value): void {
                    FollowUpItem::query()->findOrFail($item->id)->forceFill([$column => $value])->save();
                });
            }, "[{$column}]");
        }

        // Tanpa unlocking(), dan satu kolom terbuka tidak membuka kolom lain.
        $this->assertRejected(fn () => FollowUpItem::query()->findOrFail($item->id)->forceFill($close)->save(), 'penulis resminya');
        $this->assertRejected(function () use ($item, $close): void {
            FollowUpItem::unlocking(['status'], function () use ($item, $close): void {
                FollowUpItem::query()->findOrFail($item->id)->forceFill($close)->save();
            });
        }, 'penulis resminya');
        // Menutup tanpa pelaku atau waktu.
        $this->assertRejected(function () use ($item): void {
            FollowUpItem::unlocking(FollowUpItem::GUARDED_COLUMNS, function () use ($item): void {
                FollowUpItem::query()->findOrFail($item->id)->forceFill(['status' => FollowUpStatus::Ditutup])->save();
            });
        }, 'Penutupan Tindak Lanjut');
        $this->assertEquals($before, $this->followUpRow($item));

        // Jalur resmi: berhasil sekali; menutup lagi atau membuka kembali ditolak.
        FollowUpItem::unlocking(FollowUpItem::GUARDED_COLUMNS, function () use ($item, $close): void {
            FollowUpItem::query()->findOrFail($item->id)->forceFill($close)->save();
        });
        $closed = $this->followUpRow($item);
        $this->assertSame('ditutup', $closed->status);
        $this->assertSame($closer->id, $closed->closed_by);

        foreach ([[...$close, 'closed_note' => 'Diubah'], ['status' => FollowUpStatus::Terbuka, 'closed_by' => null, 'closed_at' => null, 'closed_note' => null]] as $again) {
            $this->assertRejected(function () use ($item, $again): void {
                FollowUpItem::unlocking(FollowUpItem::GUARDED_COLUMNS, function () use ($item, $again): void {
                    FollowUpItem::query()->findOrFail($item->id)->forceFill($again)->save();
                });
            }, 'Penutupan Tindak Lanjut');
        }

        $this->assertEquals($closed, $this->followUpRow($item));
    }

    public function test_a10_follow_up_mass_writes_and_deletes_are_refused_and_a_row_is_never_deleted(): void
    {
        $item = FollowUpItem::factory()->create(['vendor_status_proposal_id' => VendorStatusProposal::factory()->decided()->create(['vendor_work_item_id' => $this->workItem()->id])->id]);
        $before = $this->followUpRow($item);

        $this->assertRejected(fn () => FollowUpItem::query()->update(['closed_note' => 'massal']), 'massal');
        $this->assertRejected(function () use ($item): void {
            FollowUpItem::unlocking(FollowUpItem::GUARDED_COLUMNS, function () use ($item): void {
                FollowUpItem::query()->whereKey($item->id)->update(['status' => 'ditutup']);
            });
        }, 'massal');
        $this->assertRejected(fn () => FollowUpItem::query()->touch(), 'massal');
        $this->assertRejected(fn () => FollowUpItem::query()->delete(), 'massal');
        $this->assertRejected(fn () => FollowUpItem::query()->forceDelete(), 'massal');
        $this->assertRejected(fn () => $item->delete(), 'tidak pernah dihapus');
        $this->assertRejected(fn () => $item->forceDelete(), 'tidak pernah dihapus');

        $this->assertEquals($before, $this->followUpRow($item));
        $this->assertSame(1, DB::table('follow_up_items')->count());
    }
}
