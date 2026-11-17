<?php

namespace Tests\Feature\VendorProposals;

use App\Enums\VendorWorkPhotoKind;
use App\Http\Middleware\Portal\PortalResponseHeaders;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Models\VendorStatusProposal;
use App\Models\VendorWorkPhoto;
use App\Models\WorkSession;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\Tenancy\TenantContext;
use App\Support\VendorProposals\StatusProposalScreenPayload;
use App\Support\VendorProposals\VendorProposalDecider;
use App\Support\VendorWork\VendorPhotoFiles;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsVendorWork;
use Tests\TestCase;

/**
 * Checkpoint 6.9b-2 tahap 2, S25 sampai S30 -- bagian "Usulan Status" Detail PO ({@see StatusProposalScreenPayload})
 * dan penyaji foto vendor untuk petugas. PO aktif SUNGGUHAN (klaim lewat inti Lifecycle), usulan lewat penulis resmi, Batal lewat
 * pintu publik. Waktu dibekukan di 2026-10-15 03:00 UTC.
 */
class StatusProposalScreenPayloadTest extends TestCase
{
    use BuildsVendorWork, RefreshDatabase;

    private const XSS = '<img src=x onerror="alert(1)">';

    /** Kunci baris PERSIS (C7). */
    private const ROW_KEYS = [
        'approve_blocked_reason', 'asset', 'auto_rejection', 'can', 'created_at', 'current_status', 'decided_at', 'decided_by_name',
        'decision', 'decision_note', 'id', 'photos', 'proposed_status', 'session_label', 'status_at_proposal', 'vendor_note', 'work',
    ];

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

    /**
     * @return array<string, mixed>
     */
    private function props(string $role, PurchaseOrder $order, ?User $user = null, ?string $tenantId = null): array
    {
        $props = [];

        $this->actingAs($user ?? $this->poUser($role))->withSession([TenantContext::SESSION_KEY => $tenantId ?? $this->tenant->id])
            ->get(route('purchase-orders.show', $order))->assertOk()
            ->assertInertia(function (Assert $page) use (&$props): void {
                $props = $page->toArray()['props'];
            });
        app(TenantContext::class)->set($this->tenant, remember: false);

        return $props;
    }

    /**
     * PO aktif dengan `$count` aset yang dimulai, masing-masing diusulkan (satu usulan menunggu per aset) dengan foto sebelum/sesudah.
     *
     * @return array{order: PurchaseOrder, session: WorkSession, assets: list<string>, proposals: list<VendorStatusProposal>}
     */
    private function pendingWorld(int $count, bool $withPhotos = true, string $note = 'Catatan vendor'): array
    {
        ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->vendorWorld($count);
        $target = $this->statusOf('RUSAK_BERAT')->id;
        $proposals = [];

        foreach ($assets as $asset) {
            $this->startAsset($session, $asset);

            if ($withPhotos) {
                $this->addPhotoFor($session, $asset, VendorWorkPhotoKind::Before);
                $this->addPhotoFor($session, $asset, VendorWorkPhotoKind::After);
            }

            $proposals[] = $this->recorder()->propose($session->id, $this->hashOf($session), $asset, ['status_id' => $target, 'note' => $note], CarbonImmutable::now('UTC'));
        }

        return ['order' => $order, 'session' => $session, 'assets' => $assets, 'proposals' => $proposals];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, array<string, mixed>>
     */
    private function byId(array $rows): array
    {
        $out = [];

        foreach ($rows as $row) {
            $out[$row['id']] = $row;
        }

        return $out;
    }

    /**
     * @return list<string>
     */
    private function allKeys(mixed $value): array
    {
        $keys = [];

        if (is_array($value)) {
            foreach ($value as $key => $child) {
                if (is_string($key)) {
                    $keys[] = $key;
                }

                $keys = [...$keys, ...$this->allKeys($child)];
            }
        }

        return $keys;
    }

    private function cancel(PurchaseOrder $order, string $reason, User $by): void
    {
        $fresh = PurchaseOrder::query()->findOrFail($order->id);
        app(PurchaseOrderLifecycle::class)->cancel($fresh, $reason, $fresh->revision, $by);
        app(TenantContext::class)->set($this->tenant, remember: false);
    }

    /**
     * S25 dan S13c. Empat jenis baris: menunggu yang dapat disetujui (aset dalam PO aktif, penanda terbaca: S13c), menunggu pada aset
     * berstatus milik proses, disetujui, ditolak petugas; lalu Batal PO menambah baris ditolak OTOMATIS.
     */
    public function test_s25_and_s13c_every_kind_of_row_has_the_exact_keys_order_and_state(): void
    {
        $officer = $this->poUser('inventaris');
        $w = $this->pendingWorld(4, note: self::XSS);
        [$p1, $p2, $p3, $p4] = $w['proposals'];
        $decider = app(VendorProposalDecider::class);
        $decider->approve(VendorStatusProposal::query()->findOrFail($p3->id), $officer, 'Disetujui uji');
        $decider->reject(VendorStatusProposal::query()->findOrFail($p4->id), $officer, 'Ditolak uji');
        DB::table('assets')->where('id', $p2->asset_id)->update(['master_status_id' => $this->statusOf('HILANG')->id]);
        $this->assertSame($w['order']->id, DB::table('assets')->where('id', $p1->asset_id)->value('active_purchase_order_id'), 'Prasyarat: aset dalam PO aktif sungguhan.');

        $props = $this->props('inventaris', $w['order'], $officer);
        $rows = $this->byId($props['status_proposals']);

        $this->assertCount(4, $rows);

        foreach ($rows as $row) {
            $keys = array_keys($row);
            sort($keys);
            $this->assertSame(self::ROW_KEYS, $keys);
            $this->assertSame(['approve', 'reject'], array_keys($row['can']));
            $this->assertSame(['before', 'after'], array_keys($row['photos']));
            $this->assertCount(1, $row['photos']['before']);
            $this->assertSame(['id', 'url'], array_keys($row['photos']['before'][0]));
            $this->assertSame(['asset_number', 'id', 'name'], collect(array_keys($row['asset']))->sort()->values()->all());
            $this->assertSame(['dihitung_aset_aktif', 'mengunci_transaksi', 'name', 'wajib_diaudit'], collect(array_keys($row['current_status']))->sort()->values()->all());
        }

        // Urutan: menunggu dulu (created_at menurun), lalu yang sudah diputuskan.
        $ids = array_column($props['status_proposals'], 'id');
        $this->assertSame(['menunggu', 'menunggu', 'ditolak', 'disetujui'], array_map(fn (string $id): string => $rows[$id]['decision'], $ids));
        // created_at sama (waktu dibekukan): urutan jatuh ke id menurun.
        $this->assertSame([$p2->id, $p1->id, $p4->id, $p3->id], $ids);

        // S13c: menunggu pada PO aktif sungguhan dapat disetujui.
        $this->assertNull($rows[$p1->id]['approve_blocked_reason']);
        $this->assertSame(['approve' => true, 'reject' => true], $rows[$p1->id]['can']);
        $this->assertSame(self::XSS, $rows[$p1->id]['vendor_note'], 'Catatan vendor dikirim apa adanya sebagai string (layar yang meloloskannya).');
        $this->assertSame('Rusak Berat', $rows[$p1->id]['proposed_status']['name']);
        $this->assertNull($rows[$p1->id]['auto_rejection']);
        $this->assertNull($rows[$p1->id]['decided_by_name']);

        // Aset milik proses: Tolak tetap boleh, Setujui tidak.
        $this->assertSame(__('ui.status_proposal.flash.asset_locked'), $rows[$p2->id]['approve_blocked_reason']);
        $this->assertSame(['approve' => false, 'reject' => true], $rows[$p2->id]['can']);
        $this->assertTrue($rows[$p2->id]['current_status']['mengunci_transaksi']);

        // Final: tombol mati, pelaku dan catatan petugas tampil.
        $this->assertSame('disetujui', $rows[$p3->id]['decision']);
        $this->assertSame(['approve' => false, 'reject' => false], $rows[$p3->id]['can']);
        $this->assertSame($officer->name, $rows[$p3->id]['decided_by_name']);
        $this->assertSame('Disetujui uji', $rows[$p3->id]['decision_note']);
        $this->assertNull($rows[$p3->id]['approve_blocked_reason']);
        $this->assertSame('SPK/001', $rows[$p3->id]['session_label']);

        // Batal PO: dua usulan menunggu menjadi ditolak otomatis; pelaku = pembatal, catatan = alasan batal.
        $canceller = $this->poUser('admin');
        $this->cancel($w['order'], 'Alasan batal uji', $canceller);
        $after = $this->byId($this->props('inventaris', $w['order'], $officer)['status_proposals']);

        foreach ([$p1, $p2] as $proposal) {
            $row = $after[$proposal->id];
            $this->assertSame('ditolak', $row['decision']);
            $this->assertSame('po_dibatalkan', $row['auto_rejection']);
            $this->assertSame($canceller->name, $row['decided_by_name']);
            $this->assertSame('Alasan batal uji', $row['decision_note']);
            $this->assertSame(['approve' => false, 'reject' => false], $row['can']);
            $this->assertNull($row['approve_blocked_reason']);
        }

        $this->assertNull($after[$p4->id]['auto_rejection'], 'Penolakan petugas bukan otomatis.');
    }

    /**
     * S26. Kueri konstan terhadap jumlah usulan (dengan foto) dan nol kueri usulan bagi yang tidak berhak.
     */
    public function test_s26_query_counts_are_constant_and_unauthorised_roles_run_no_proposal_query(): void
    {
        $count = function (string $role, PurchaseOrder $order): array {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->props($role, $order);
            $queries = array_column(DB::getQueryLog(), 'query');
            DB::disableQueryLog();

            return [count($queries), count(array_filter($queries, fn (string $sql): bool => str_contains($sql, 'from "vendor_status_proposals"')))];
        };

        $one = $this->pendingWorld(1);
        $ten = $this->pendingWorld(10);

        $this->assertSame($count('inventaris', $one['order'])[0], $count('inventaris', $ten['order'])[0], 'Jumlah kueri tidak boleh tumbuh bersama jumlah usulan.');
        [, $holderProposalQueries] = $count('inventaris', $ten['order']);
        $this->assertSame(2, $holderProposalQueries, 'Pemegang: daftar usulan dan satu count.');
        $this->assertSame(1, $count('admin', $ten['order'])[1], 'Admin (dapat membatalkan): hanya count.');
        $this->assertSame(1, $count('sarpras', $ten['order'])[1], 'Sie Sarpras (dapat membatalkan): hanya count.');
        $this->assertSame(0, $count('romo', $ten['order'])[1], 'Tanpa hak lihat dan tanpa hak batal: nol kueri usulan.');
        $this->assertSame(0, $count('bendahara', $ten['order'])[1]);
    }

    public function test_s27_the_payload_leaks_no_internal_key_and_hides_the_tab_from_other_roles(): void
    {
        $w = $this->pendingWorld(2, note: self::XSS);
        $props = $this->props('inventaris', $w['order']);
        $forbidden = ['token_hash', 'ip_hash', 'tenant_id', 'pending_asset_id', 'vendor_work_item_id', 'purchase_order_item_id', 'work_session_id', 'decided_by', 'opened_by'];
        $keys = $this->allKeys($props['status_proposals']);

        foreach ($forbidden as $key) {
            $this->assertNotContains($key, $keys, "Bocor kunci {$key}");
        }

        $this->assertSame(self::XSS, $props['status_proposals'][0]['vendor_note']);
        $this->assertContains('status_proposals', $props['tabs']);
        $this->assertTrue($props['can']['view_status_proposals']);

        foreach (['admin', 'sarpras', 'bendahara', 'romo'] as $role) {
            $other = $this->props($role, $w['order']);
            $this->assertNotContains('status_proposals', $other['tabs'], $role);
            $this->assertFalse($other['can']['view_status_proposals'], $role);
            $this->assertNull($other['status_proposals'], $role);
        }
    }

    /**
     * S28. `pending_proposal_count`: pemegang dan pembatal melihat jumlah usulan menunggu; PO yang tidak dapat dibatalkan lagi atau
     * peran tanpa hak = null; sama dengan jumlah yang ditolak otomatis saat Batal.
     */
    public function test_s28_the_pending_count_is_visible_only_to_holders_and_cancellers_and_matches_the_auto_rejection(): void
    {
        $w = $this->pendingWorld(3);
        $decider = app(VendorProposalDecider::class);
        $decider->reject(VendorStatusProposal::query()->findOrFail($w['proposals'][2]->id), $this->poUser('inventaris'), 'Ditolak uji');

        $this->assertSame(2, $this->props('inventaris', $w['order'])['pending_proposal_count']);
        $this->assertSame(2, $this->props('admin', $w['order'])['pending_proposal_count']);
        $this->assertSame(2, $this->props('sarpras', $w['order'])['pending_proposal_count']);
        $this->assertNull($this->props('romo', $w['order'])['pending_proposal_count']);
        $this->assertNull($this->props('bendahara', $w['order'])['pending_proposal_count']);

        $this->cancel($w['order'], 'Alasan batal uji', $this->poUser('admin'));

        $this->assertSame(2, DB::table('vendor_status_proposals')->where('auto_rejection', 'po_dibatalkan')->count(), 'Jumlah yang ditolak otomatis = angka sebelum Batal.');
        $this->assertNull($this->props('admin', $w['order'])['pending_proposal_count'], 'PO Dibatalkan: Admin tidak lagi dapat membatalkan, angka null.');
        $this->assertSame(0, $this->props('inventaris', $w['order'])['pending_proposal_count'], 'Pemegang tetap melihat angka (0).');
    }

    // Foto --------------------------------------------------------------------------------------------------------------

    private function photoUrl(PurchaseOrder $order, string $photoId): string
    {
        return route('purchase-orders.vendor-photos.show', [$order, $photoId]);
    }

    private function as(User $user, ?string $tenantId = null): static
    {
        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $tenantId ?? $this->tenant->id]);
    }

    public function test_s29_a_valid_photo_is_served_inline_under_the_sandbox_policy(): void
    {
        $w = $this->pendingWorld(1);
        $photo = VendorWorkPhoto::query()->firstOrFail();

        $response = $this->as($this->poUser('inventaris'))->get($this->photoUrl($w['order'], $photo->id));

        $response->assertOk();
        $this->assertSame('image/jpeg', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('inline', (string) $response->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $this->assertSame(PortalResponseHeaders::PHOTO_POLICY, $response->headers->get('Content-Security-Policy'));
        $this->assertStringStartsWith("\xFF\xD8", $response->streamedContent(), 'Isi berkas JPEG.');

        foreach (['admin', 'sarpras', 'bendahara', 'romo', 'sekretariat', 'auditor'] as $role) {
            $this->as($this->poUser($role))->get($this->photoUrl($w['order'], $photo->id))->assertForbidden();
        }
    }

    public function test_s30_every_failure_is_the_same_404(): void
    {
        $a = $this->pendingWorld(2);
        $b = $this->pendingWorld(1);
        $photoA = VendorWorkPhoto::query()->where('kind', 'before')->orderBy('id')->firstOrFail();
        $photoB = VendorWorkPhoto::query()->whereIn('vendor_work_item_id', DB::table('vendor_work_items')->where('purchase_order_id', $b['order']->id)->pluck('id'))->firstOrFail();
        $otherItemPhoto = VendorWorkPhoto::query()->where('id', '!=', $photoA->id)->whereIn('vendor_work_item_id', DB::table('vendor_work_items')->where('purchase_order_id', $a['order']->id)->where('id', '!=', $photoA->vendor_work_item_id)->pluck('id'))->firstOrFail();
        $missing = VendorWorkPhoto::query()->where('vendor_work_item_id', $photoA->vendor_work_item_id)->where('kind', 'after')->firstOrFail();
        $officer = $this->poUser('inventaris');
        $outsider = $this->poUser('inventaris', $this->other);

        // Prasyarat: foto tenant lain / PO lain ada; sebuah berkas dibuang; sebuah jalur dipindah ke baris kerja lain.
        $this->assertNotNull(DB::table('vendor_work_photos')->where('id', $photoB->id)->first());
        Storage::disk(VendorPhotoFiles::disk())->delete($missing->path);
        DB::table('vendor_work_photos')->where('id', $otherItemPhoto->id)->update(['path' => $photoA->path]);

        $cases = [
            'foto PO lain (tenant sama)' => $this->as($officer)->get($this->photoUrl($a['order'], $photoB->id)),
            'foto tenant lain lewat PO tenant lain' => $this->as($outsider, $this->other->id)->get($this->photoUrl($a['order'], $photoA->id)),
            'uuid fiktif' => $this->as($officer)->get($this->photoUrl($a['order'], '00000000-0000-7000-8000-000000000000')),
            'jalur milik baris kerja lain' => $this->as($officer)->get($this->photoUrl($a['order'], $otherItemPhoto->id)),
            'berkas hilang' => $this->as($officer)->get($this->photoUrl($a['order'], $missing->id)),
        ];

        $bodies = [];

        foreach ($cases as $label => $response) {
            $this->assertSame(404, $response->getStatusCode(), $label);

            // Pengguna tenant lain melihat halaman galat dengan bagian bersama tenant-nya sendiri: hanya status yang dibandingkan.
            if (str_contains($label, 'tenant lain')) {
                continue;
            }

            // Alamat permintaan ikut dalam halaman galat: uuid dinormalkan supaya yang dibandingkan hanya jawabannya.
            // Vite dalam satu proses hanya menulis tag `<link rel="preload">` pada render PERTAMA (keadaan singleton, bukan jawaban
            // aplikasi); tanpa berkas `public/hot` (CI) permintaan pertama membawanya dan sisanya tidak, jadi tag itu dibuang.
            $body = (string) preg_replace('/<link rel="preload"[^>]*>\s*/', '', (string) $response->getContent());
            $bodies[$label] = preg_replace('/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/', 'UUID', $body);
        }

        $this->assertCount(1, array_unique($bodies), 'Badan 404 harus identik (pengguna tenant yang sama).');
        $this->as($officer)->get($this->photoUrl($a['order'], $photoA->id))->assertOk();
    }
}
