<?php

namespace Tests\Feature\Portal;

use App\Enums\PurchaseOrderStatus;
use App\Exceptions\VendorProposalException;
use App\Models\MasterStatus;
use App\Models\Tenant;
use App\Models\User;
use App\Models\VendorStatusProposal;
use App\Models\VendorWorkItem;
use App\Support\Tenancy\TenantContext;
use App\Support\VendorProposals\VendorProposalDecider;
use App\Support\VendorWork\VendorWorkRecorder;
use App\Support\WorkSessions\WorkSessionTiming;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsPortalWork;
use Tests\Concerns\CapturesLogRecords;
use Tests\Support\VendorWorkRecorderProbe;
use Tests\TestCase;
use Throwable;

/**
 * Rute Portal Vendor untuk usulan status (checkpoint 6.9b-2 tahap 1; katalog S1-S14p; rencana
 * `docs/handoff/2026-11-17-fase-6-9b2-rencana.md` §2 C1-C3, §3 D1). Semua lewat rute NYATA di dalam `ValidatePortalSession`,
 * penulis `VendorWorkRecorder::propose()` SUNGGUHAN. Halaman klien `portal/proposal` belum ada (6.9c), jadi payload dibaca lewat
 * `portalPage()` (data-page HTML), bukan `assertInertia`.
 */
class PortalProposalRoutesTest extends TestCase
{
    use BuildsPortalWork, CapturesLogRecords, RefreshDatabase;

    private const NOTE_SENTINEL = 'CATATAN-VENDOR-SENTINEL-QWERTY';

    private const OFFICER_SENTINEL = 'RAHASIA-PETUGAS';

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPurchaseOrders();
        $this->fakeVendorPhotoDisk();
        config(['app.debug' => false]);
    }

    protected function tearDown(): void
    {
        $this->tearDownPurchaseOrders();

        parent::tearDown();
    }

    private function officer(): User
    {
        return $this->poUser('inventaris');
    }

    private function target(string $code = 'RUSAK_BERAT'): string
    {
        return $this->statusOf($code)->id;
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function propose(string $number, array $body): TestResponse
    {
        return $this->portalJsonPost("/portal/aset/{$number}/usulan", $body);
    }

    private function show(string $number): TestResponse
    {
        return $this->browseGet("/portal/aset/{$number}/usulan");
    }

    /**
     * Usulan lewat penulis resmi (konteks tenant test harus terpasang).
     */
    private function seedProposal(array $world, string $number, ?string $statusId = null, ?string $note = 'Catatan vendor'): VendorStatusProposal
    {
        $this->restoreTestTenant();

        return $this->recorder()->propose($world['session']->id, $this->hashOf($world['session']), $number, ['status_id' => $statusId ?? $this->target(), 'note' => $note], CarbonImmutable::now('UTC'));
    }

    private function reject(VendorStatusProposal $proposal, string $note = 'Ditolak uji'): void
    {
        $this->restoreTestTenant();
        app(VendorProposalDecider::class)->reject(VendorStatusProposal::query()->findOrFail($proposal->id), $this->officer(), $note);
    }

    /**
     * Status tambahan: satu dapat diusulkan, satu milik proses, satu nonaktif, satu dibuang.
     *
     * @return array{proposable: MasterStatus, process: MasterStatus, inactive: MasterStatus, trashed: MasterStatus}
     */
    private function extraStatuses(): array
    {
        $this->restoreTestTenant();
        $trashed = MasterStatus::factory()->create(['name' => 'Dibuang Uji']);
        $trashed->discard();

        return [
            'proposable' => MasterStatus::factory()->create(['name' => 'Status Uji A']),
            'process' => MasterStatus::factory()->create(['name' => 'Proses Uji', 'mengunci_transaksi' => true, 'is_system' => true]),
            'inactive' => MasterStatus::factory()->create(['name' => 'Nonaktif Uji', 'is_active' => false]),
            'trashed' => $trashed,
        ];
    }

    /**
     * Dunia dengan satu aset mulai dikerjakan dan sudah masuk sebagai peramban.
     *
     * @return array<string, mixed>
     */
    private function startedWorld(int $count = 2): array
    {
        $w = $this->portalWorkWorld($count);
        $this->restoreTestTenant();
        $this->startAsset($w['session'], $w['numbers'][0]);
        $this->portalSignIn($w['token']);

        return $w;
    }

    /**
     * Pernyataan terkunci di sekitar 404: halaman dan badan identik, dan tidak ada kueri ke aset/baris PO/status untuk kode yang
     * bukan nomor aset.
     */
    public function test_s2_every_unreachable_target_gets_the_same_404_and_a_non_asset_code_runs_no_asset_query(): void
    {
        $a = $this->portalWorkWorld(1);
        $b = $this->portalWorkWorld(1);
        $foreign = $this->poAsset($this->other)->asset_number;
        $fictional = 'SY-999-999999-2026';
        $this->assertNotNull(DB::table('assets')->where('asset_number', $b['numbers'][0])->first(), 'Prasyarat: aset PO lain ada.');
        $this->assertNotNull(DB::table('assets')->where('asset_number', $foreign)->first(), 'Prasyarat: aset tenant lain ada.');
        $this->portalSignIn($a['token']);

        $pages = [];
        $posts = [];

        foreach ([$b['numbers'][0], $foreign, $fictional, 'teks-acak'] as $number) {
            $page = $this->show($number);
            $this->assertSame(404, $page->getStatusCode(), $number);
            $pages[] = json_encode([$this->portalPage($page)['component'], $this->portalPage($page)['props']]);

            $post = $this->propose($number, ['status_id' => $this->target(), 'note' => self::NOTE_SENTINEL]);
            $this->assertSame(404, $post->getStatusCode(), $number);
            $posts[] = $post->getContent();
        }

        $this->assertCount(1, array_unique($pages), 'Halaman 404 harus identik.');
        $this->assertCount(1, array_unique($posts), 'Badan 404 POST harus identik.');
        $this->assertSame(['reason' => 'not_in_po'], json_decode($posts[0], true));
        $this->assertSame(0, DB::table('vendor_status_proposals')->count());

        $target = $this->target();
        $sql = [];
        DB::listen(function ($query) use (&$sql): void {
            $sql[] = $query->sql;
        });
        $this->show('teks-acak');
        $this->propose('teks-acak', ['status_id' => $target]);
        $joined = implode("\n", $sql);

        $this->assertNotEmpty($sql, 'Middleware tetap membaca sesi.');

        foreach (['"assets"', '"purchase_order_items"', '"master_statuses"', '"vendor_status_proposals"'] as $table) {
            $this->assertStringNotContainsString($table, $joined, "Bukan nomor aset tidak boleh menyentuh {$table}.");
        }
    }

    public function test_s1_the_payload_has_exactly_the_whitelisted_keys_and_leaks_nothing(): void
    {
        Tenant::query()->whereKey($this->tenant->id)->update(['name' => 'Paroki Zeta Unik']);
        $extra = $this->extraStatuses();
        $w = $this->portalWorkWorld(2);
        $this->vendor->forceFill(['name' => 'Mitra Rahasia Unik'])->save();
        DB::table('locations')->where('id', $w['assets'][0]->location_id)->update(['room_number' => 'R-101']);
        [$a] = $w['numbers'];

        $this->restoreTestTenant();
        $this->startAsset($w['session'], $a);
        $first = $this->seedProposal($w, $a, $extra['proposable']->id, 'Catatan vendor satu');
        $this->reject($first, self::OFFICER_SENTINEL);
        $this->assertSame(self::OFFICER_SENTINEL, DB::table('vendor_status_proposals')->where('id', $first->id)->value('decision_note'), 'Prasyarat: catatan petugas ada di database.');
        $second = $this->seedProposal($w, $a, $this->target(), 'Catatan vendor dua');
        $this->restoreTestTenant();
        $this->manager()->close($w['session'], $this->officer(), now());
        $other = $this->openSession($w['order'], spk: 'SPK/DUA');
        $this->portalSignIn($other->reveal());

        $response = $this->show($a);

        $this->assertSame(200, $response->getStatusCode());
        $page = $this->portalPage($response);
        $this->assertSame('portal/proposal', $page['component']);
        $props = $this->portalProps($response);
        $expected = [
            'asset_number', 'brand', 'can.propose', 'limits.note_max', 'locale', 'model', 'name', 'pending.created_at', 'pending.note',
            'pending.status_name', 'propose_blocked_reason', 'room', 'statuses[].id', 'statuses[].name',
        ];
        sort($expected);
        $this->assertSame($expected, $this->keyPaths($props), 'Kunci payload menyimpang.');

        // Hanya tiga status yang dapat diusulkan (BAIK = status sekarang, milik proses, nonaktif, dan dibuang tidak muncul).
        $this->assertSame(['Rusak Berat', 'Rusak Ringan', 'Status Uji A'], array_column($props['statuses'], 'name'));
        $this->assertSame('Rusak Berat', $props['pending']['status_name']);
        $this->assertSame('Catatan vendor dua', $props['pending']['note']);
        $this->assertFalse($props['can']['propose']);
        $this->assertSame('proposal_pending', $props['propose_blocked_reason']);
        $this->assertSame(2000, $props['limits']['note_max']);
        $this->assertSame($second->id, DB::table('vendor_status_proposals')->where('decision', 'menunggu')->value('id'), 'Prasyarat: usulan menunggu ada.');

        $json = (string) json_encode($props, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $forbidden = [
            'Paroki Zeta Unik', 'Mitra Rahasia Unik', self::OFFICER_SENTINEL, $this->officer()->name, $this->officer()->email, self::SECRET_PROBLEM, self::SECRET_SPK,
            self::SECRET_PO_NOTE, self::SECRET_ROW_NOTE, '1500000', $w['order']->po_number, $w['order']->id, $w['session']->id, $other->session->id,
            $this->tenant->id, $first->id, $second->id, ...array_map(fn ($asset): string => $asset->id, $w['assets']),
        ];

        foreach ($forbidden as $secret) {
            $this->assertStringNotContainsString($secret, $json, "H05 membocorkan: {$secret}");
        }

        // Nama status sekarang tidak dikirim (Q-C2: hanya dapat ditebak dari daftar), begitu pula nama status yang tidak dapat dipilih.
        $this->assertStringNotContainsString('Baik', $json);
        $this->assertStringNotContainsString($extra['process']->name, $json);
        $this->assertStringNotContainsString($extra['inactive']->name, $json);
        $this->assertStringNotContainsString($extra['trashed']->name, $json);
    }

    public function test_s1b_a_pending_proposal_of_another_purchase_order_is_blocked_but_never_detailed(): void
    {
        $w = $this->portalWorkWorld(1);
        $other = $this->portalWorkWorld(1);
        $this->restoreTestTenant();
        $this->startAsset($w['session'], $w['numbers'][0]);
        $proposal = $this->seedProposal($w, $w['numbers'][0], null, self::NOTE_SENTINEL);
        // Data lama: slot milik PO lain (hanya dari data sebelum 6.9b-1 atau probe).
        DB::table('vendor_status_proposals')->where('id', $proposal->id)->update(['purchase_order_id' => $other['order']->id]);
        $this->portalSignIn($w['token']);

        $props = $this->portalProps($this->show($w['numbers'][0]));

        $this->assertNull($props['pending']);
        $this->assertFalse($props['can']['propose']);
        $this->assertSame('proposal_pending', $props['propose_blocked_reason']);
        $this->assertStringNotContainsString(self::NOTE_SENTINEL, (string) json_encode($props));
    }

    /**
     * Jumlah kueri GET H05 tidak bergantung pada jumlah status maupun jumlah usulan, per keadaan "ada usulan menunggu atau tidak".
     * Bila ada usulan menunggu, satu kueri tambahan membaca nama status usulan (penyimpangan dari rencana: dicatat di berkas bukti).
     */
    public function test_s3_query_counts_do_not_grow_with_statuses_or_proposals(): void
    {
        $counts = [];

        foreach ([['few', 0, 0], ['many', 17, 3]] as [$label, $extraStatuses, $history]) {
            $this->extraStatuses();

            for ($i = 0; $i < $extraStatuses; $i++) {
                MasterStatus::factory()->create(['name' => "Status Massal {$label} {$i}"]);
            }

            $w = $this->portalWorkWorld(1, "SPK/{$label}");
            $this->restoreTestTenant();
            $number = $w['numbers'][0];
            $this->startAsset($w['session'], $number);

            // Tahap tanpa usulan menunggu, tetapi dengan riwayat usulan ditolak sebanyak $history.
            for ($i = 0; $i < $history; $i++) {
                $this->reject($this->seedProposal($w, $number));
            }

            $this->portalSignIn($w['token']);
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->assertSame(200, $this->show($number)->getStatusCode());
            $counts[$label]['none'] = count(DB::getQueryLog());
            DB::disableQueryLog();

            $this->seedProposal($w, $number);
            $this->portalSignIn($w['token']);
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->assertSame(200, $this->show($number)->getStatusCode());
            $counts[$label]['pending'] = count(DB::getQueryLog());
            DB::disableQueryLog();
        }

        $this->assertSame($counts['few']['none'], $counts['many']['none'], 'Tanpa usulan menunggu: kueri tidak boleh tumbuh.');
        $this->assertSame($counts['few']['pending'], $counts['many']['pending'], 'Dengan usulan menunggu: kueri tidak boleh tumbuh.');
        $this->assertSame($counts['few']['none'] + 1, $counts['few']['pending'], 'Usulan menunggu menambah tepat satu kueri (nama status).');
    }

    /**
     * S4. `can.propose` dan `propose_blocked_reason` di H04 sama dengan fungsi murni penulis di setiap keadaan, dan H05 menjawab sama.
     */
    public function test_s4_the_hints_of_h04_and_h05_match_the_writers_pure_function_in_every_state(): void
    {
        $w = $this->portalWorkWorld(6);
        [$fresh, $running, $finishedHere, $pending, $limit, $finishedElsewhere] = $w['numbers'];
        $this->restoreTestTenant();
        $this->startAsset($w['session'], $running);
        $this->completeAsset($w['session'], $finishedHere);
        $this->startAsset($w['session'], $pending);
        $this->seedProposal($w, $pending);
        $this->startAsset($w['session'], $limit);

        for ($i = 0; $i < 5; $i++) {
            $this->reject($this->seedProposal($w, $limit));
        }

        $this->completeAsset($w['session'], $finishedElsewhere);
        $this->portalSignIn($w['token']);

        $expected = [
            $fresh => 'not_started',
            $running => null,
            $finishedHere => null,
            $pending => 'proposal_pending',
            $limit => 'proposal_limit',
            $finishedElsewhere => null,
        ];

        $this->assertHintsMatch($w['session']->id, $expected);

        // Sesi lain: yang selesai di sesi pertama tidak lagi boleh diusulkan.
        $this->restoreTestTenant();
        $this->manager()->close($w['session'], $this->officer(), now());
        $second = $this->openSession($w['order'], spk: 'SPK/DUA');
        $this->portalSignIn($second->reveal());

        $this->assertHintsMatch($second->session->id, [
            $fresh => 'not_started',
            $running => null,
            $finishedHere => 'not_worked_in_session',
            $pending => 'proposal_pending',
            $limit => 'proposal_limit',
            $finishedElsewhere => 'not_worked_in_session',
        ]);
    }

    /**
     * @param  array<string, string|null>  $expected
     */
    private function assertHintsMatch(string $sessionId, array $expected): void
    {
        foreach ($expected as $number => $reason) {
            $h04 = $this->portalProps($this->browseGet("/portal/aset/{$number}"));
            $h05 = $this->portalProps($this->show($number));
            $this->restoreTestTenant();
            $itemRow = $this->workItemRow($number);
            $item = $itemRow === null ? null : VendorWorkItem::query()->find($itemRow->id);
            $assetId = (string) DB::table('assets')->where('asset_number', $number)->value('id');
            $pure = VendorWorkRecorder::proposeBlockingReason(
                $item,
                $sessionId,
                DB::table('vendor_status_proposals')->where('pending_asset_id', $assetId)->exists(),
                $item === null ? 0 : DB::table('vendor_status_proposals')->where('vendor_work_item_id', $item->id)->count(),
            );
            $this->restoreTestTenant();

            $this->assertSame($reason, $pure, "{$number}: fungsi murni");
            $this->assertSame($reason, $h04['propose_blocked_reason'], "{$number}: H04");
            $this->assertSame($reason === null, $h04['can']['propose'], "{$number}: H04 can");
            $this->assertSame($reason, $h05['propose_blocked_reason'], "{$number}: H05");
            $this->assertSame($reason === null, $h05['can']['propose'], "{$number}: H05 can");
        }
    }

    public function test_s5_a_valid_proposal_is_created_pending_and_changes_nothing_else(): void
    {
        $w = $this->startedWorld();
        $number = $w['numbers'][0];
        $statusBefore = DB::table('assets')->where('asset_number', $number)->value('master_status_id');
        $historiesBefore = DB::table('asset_status_histories')->count();

        $response = $this->propose($number, ['status_id' => $this->target(), 'note' => '  Perlu penggantian  ']);

        $this->assertSame(201, $response->getStatusCode());
        $this->assertSame(['result' => 'proposed'], $response->json());
        $rows = DB::table('vendor_status_proposals')->get();
        $this->assertCount(1, $rows);
        $this->assertSame('menunggu', $rows[0]->decision);
        $this->assertSame($w['session']->id, $rows[0]->work_session_id);
        $this->assertSame($w['order']->id, $rows[0]->purchase_order_id);
        $this->assertSame($this->target(), $rows[0]->proposed_status_id);
        $this->assertSame('Perlu penggantian', $rows[0]->vendor_note);
        $this->assertSame($statusBefore, DB::table('assets')->where('asset_number', $number)->value('master_status_id'), 'Status aset tidak berubah (BR-43).');
        $this->assertSame($historiesBefore, DB::table('asset_status_histories')->count());
        $this->assertSame(0, DB::table('follow_up_items')->count());
    }

    /**
     * S6. Setiap alasan: status HTTP dan badan persis; badan tanpa isi input; tiap kasus diawali asersi keadaan database pemicunya.
     */
    public function test_s6_every_reason_answers_the_contract_status_and_body_without_echoing_input(): void
    {
        $w = $this->portalWorkWorld(5);
        [$started, $fresh, $pending, $limit, $elsewhere] = $w['numbers'];
        $other = $this->portalWorkWorld(1);
        $foreign = $this->poAsset($this->other)->asset_number;
        $this->restoreTestTenant();
        $this->startAsset($w['session'], $started);
        $this->startAsset($w['session'], $pending);
        $this->seedProposal($w, $pending);
        $this->startAsset($w['session'], $limit);

        for ($i = 0; $i < 5; $i++) {
            $this->reject($this->seedProposal($w, $limit));
        }

        $this->completeAsset($w['session'], $elsewhere);
        $this->manager()->close($w['session'], $this->officer(), now());
        $second = $this->openSession($w['order'], spk: 'SPK/DUA');
        $this->portalSignIn($second->reveal());

        $body = ['status_id' => $this->target(), 'note' => self::NOTE_SENTINEL];
        $cases = [];

        // not_in_po: aset PO lain, tenant lain, fiktif.
        foreach ([$other['numbers'][0], $foreign, 'SY-999-999999-2026'] as $number) {
            $this->assertSame(0, DB::table('purchase_order_items')->where('purchase_order_items.purchase_order_id', $w['order']->id)->join('assets', 'assets.id', '=', 'purchase_order_items.asset_id')->where('assets.asset_number', $number)->count());
            $cases["not_in_po {$number}"] = [$number, $body, 404, ['reason' => 'not_in_po']];
        }

        $this->assertNull($this->workItemRow($fresh), 'Prasyarat: belum dimulai.');
        $cases['not_started'] = [$fresh, $body, 409, ['reason' => 'not_started']];
        $this->assertNotNull(DB::table('vendor_work_items')->whereNotNull('finished_at')->where('finished_work_session_id', '!=', $second->session->id)->first(), 'Prasyarat: selesai di sesi lain.');
        $cases['not_worked_in_session'] = [$elsewhere, $body, 409, ['reason' => 'not_worked_in_session']];
        $this->assertSame(1, DB::table('vendor_status_proposals')->where('decision', 'menunggu')->count(), 'Prasyarat: satu usulan menunggu.');
        $cases['proposal_pending'] = [$pending, $body, 409, ['reason' => 'proposal_pending']];
        $this->assertSame(5, DB::table('vendor_status_proposals')->where('decision', 'ditolak')->count(), 'Prasyarat: batas 5 tercapai.');
        $cases['proposal_limit'] = [$limit, $body, 409, ['reason' => 'proposal_limit']];
        $currentStatus = (string) DB::table('assets')->where('asset_number', $started)->value('master_status_id');
        $cases['status_changed'] = [$started, ['status_id' => $currentStatus, 'note' => self::NOTE_SENTINEL], 409, ['reason' => 'status_changed']];
        $cases['invalid'] = [$started, ['note' => self::NOTE_SENTINEL], 422, ['reason' => 'invalid', 'errors' => ['status_id' => ['required']]]];

        $before = DB::table('vendor_status_proposals')->count();

        foreach ($cases as $label => [$number, $payload, $status, $json]) {
            $response = $this->propose($number, $payload);

            $this->assertSame($status, $response->getStatusCode(), $label);
            $this->assertSame($json, $response->json(), $label);
            $this->assertStringNotContainsString(self::NOTE_SENTINEL, (string) $response->getContent(), $label);
            $this->assertNull($response->headers->get('Location'), $label);
        }

        $this->assertSame($before, DB::table('vendor_status_proposals')->count(), 'Penolakan tidak menulis apa pun.');
    }

    public function test_s7_invalid_bodies_get_error_codes_and_foreign_keys_are_dropped(): void
    {
        $w = $this->startedWorld();
        $number = $w['numbers'][0];
        $this->restoreTestTenant();
        $inactive = MasterStatus::factory()->create(['name' => 'Nonaktif Uji', 'is_active' => false]);
        $this->portalSignIn($w['token']);
        $before = $this->portalSessionData();
        $path = "/portal/aset/{$number}/usulan";
        $valid = $this->target();

        $cases = [
            'tanpa status_id' => [['note' => 'x'], ['status_id' => ['required']]],
            'status_id angka' => [['status_id' => 5], ['status_id' => ['invalid_type']]],
            'status_id bukan uuid' => [['status_id' => 'abc'], ['status_id' => ['invalid']]],
            'status_id uuid fiktif' => [['status_id' => '00000000-0000-7000-8000-000000000000'], ['status_id' => ['invalid']]],
            'status_id nonaktif' => [['status_id' => $inactive->id], ['status_id' => ['invalid']]],
            'note larik' => [['status_id' => $valid, 'note' => []], ['note' => ['invalid_type']]],
            'note 2001 karakter' => [['status_id' => $valid, 'note' => str_repeat('a', 2001)], ['note' => ['too_long']]],
        ];

        foreach ($cases as $label => [$body, $errors]) {
            $response = $this->browseJson('POST', $path, $body);

            $this->assertSame(422, $response->getStatusCode(), $label);
            $this->assertSame(['reason' => 'invalid', 'errors' => $errors], $response->json(), $label);
            $this->assertNull($response->headers->get('Location'), $label);
        }

        foreach (['bukan json', '[1]', '{}', ''] as $raw) {
            $response = $this->browseJson('POST', $path, rawBody: $raw);

            $this->assertSame(422, $response->getStatusCode(), $raw);
            $this->assertSame(['reason' => 'invalid', 'errors' => ['status_id' => ['required']]], $response->json(), $raw);
        }

        $this->assertSame(0, DB::table('vendor_status_proposals')->count());
        $this->assertSame($before, $this->portalSessionData(), 'Cookie sesi portal tidak berubah.');

        // Kunci asing dibuang: hanya status_id dan note yang sampai ke penulis.
        $probe = app(VendorWorkRecorderProbe::class);
        app()->instance(VendorWorkRecorder::class, $probe);

        $ok = $this->browseJson('POST', $path, ['status_id' => $valid, 'note' => 'Sah', 'tenant_id' => $this->other->id, 'purchase_order_id' => 'x', 'asset_id' => 'y', 'decision' => 'disetujui']);

        $this->assertSame(201, $ok->getStatusCode());
        $this->assertSame(['status_id', 'note'], array_keys((array) $probe->lastProposeData), 'Hanya dua kunci diteruskan ke penulis.');
        $row = DB::table('vendor_status_proposals')->first();
        $this->assertSame($w['order']->id, $row->purchase_order_id);
        $this->assertSame($this->tenant->id, $row->tenant_id);
        $this->assertSame('menunggu', $row->decision);
    }

    public function test_s8_an_ended_session_is_refused_before_the_input_is_judged_and_the_next_page_is_the_right_variant(): void
    {
        $cases = [
            'closed_by_officer' => fn (array $w) => $this->manager()->close($w['session'], $this->officer(), now()),
            'invalid_reissued' => fn (array $w) => $this->manager()->reissueLink($w['session'], $this->officer(), now()),
            'invalid_finished' => function (array $w): void {
                // 6.11a: PO Selesai dengan sesi terbuka tak terjangkau lewat pintu resmi (DA-6.11-1); penjaga dilepas.
                $this->unguardedProbe()->move($w['order']->fresh(), PurchaseOrderStatus::Selesai, $this->poUser());
            },
        ];

        foreach ($cases as $label => $end) {
            $w = $this->startedWorld(1);
            $number = $w['numbers'][0];
            $before = $this->portalSessionData();
            $this->restoreTestTenant();
            $end($w);

            // Isian salah SEKALIGUS sesi berakhir: sesi menang (403), bukan 422.
            $response = $this->propose($number, ['status_id' => 5, 'note' => []]);

            $this->assertSame(403, $response->getStatusCode(), $label);
            $this->assertSame(['reason' => 'session_ended'], $response->json(), $label);
            $this->assertSame($before, $this->portalSessionData(), "{$label}: sesi portal tidak dihapus oleh 403 JSON.");
            $this->assertSame(0, DB::table('vendor_status_proposals')->count(), $label);

            $page = $this->show($number);
            $this->assertSame(403, $page->getStatusCode(), $label);
            $this->assertSame('portal/session-ended', $this->portalPage($page)['component'], $label);
            $this->assertSame(str_starts_with($label, 'invalid') ? 'invalid' : $label, $this->portalPage($page)['props']['variant'], $label);
        }

        // Sesi lewat batas 60 hari.
        $w = $this->portalWorkWorld(1);
        $this->restoreTestTenant();
        $this->startAsset($w['session'], $w['numbers'][0]);
        $deadline = WorkSessionTiming::deadlineInstant($w['session']->fresh());
        $this->travelTo($deadline->subSecond());
        $this->portalSignIn($w['token']);
        $this->travelTo($deadline);
        $response = $this->propose($w['numbers'][0], ['status_id' => 5]);

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame(['reason' => 'session_ended'], $response->json());
        $this->assertSame(0, DB::table('vendor_status_proposals')->count());
    }

    /**
     * B18 untuk usul: tepat satu transaksi, dan pernyataan pertama sesudah BEGIN menyentuh `assets` (kunci aset).
     */
    public function test_s9_the_proposal_opens_exactly_one_transaction_that_starts_on_the_asset_row(): void
    {
        $w = $this->startedWorld(1);
        $number = $w['numbers'][0];
        $events = [];
        Event::listen(TransactionBeginning::class, function () use (&$events): void {
            $events[] = 'BEGIN';
        });
        DB::listen(function ($query) use (&$events): void {
            $events[] = $query->sql;
        });

        $response = $this->propose($number, ['status_id' => $this->target()]);

        $this->assertSame(201, $response->getStatusCode());
        $begins = array_keys($events, 'BEGIN', true);
        $this->assertCount(1, $begins, 'Tepat satu transaksi.');
        $this->assertStringContainsString('from "assets"', $events[$begins[0] + 1] ?? '', 'Pernyataan pertama sesudah BEGIN.');
    }

    public function test_s10_the_unique_slot_is_the_last_line_of_defence_over_http(): void
    {
        $w = $this->startedWorld(1);
        $number = $w['numbers'][0];
        $this->seedProposal($w, $number);
        $this->portalSignIn($w['token']);
        $probe = app(VendorWorkRecorderProbe::class);
        $probe->skipPendingLookup = true;
        app()->instance(VendorWorkRecorder::class, $probe);

        $response = $this->propose($number, ['status_id' => $this->target('RUSAK_RINGAN')]);

        $this->assertSame(409, $response->getStatusCode());
        $this->assertSame(['reason' => 'proposal_pending'], $response->json());
        $this->assertSame(1, DB::table('vendor_status_proposals')->count());
    }

    public function test_s11_missing_csrf_missing_json_and_the_page_limit_are_refused_without_writing(): void
    {
        $w = $this->startedWorld(1);
        $number = $w['numbers'][0];
        $body = ['status_id' => $this->target()];

        $noCsrf = $this->browseJson('POST', "/portal/aset/{$number}/usulan", $body, ['X-Portal-Xsrf' => null]);
        $this->assertSame(419, $noCsrf->getStatusCode());
        $this->assertSame(['reason' => 'csrf_mismatch'], $noCsrf->json());

        $noJson = $this->browseJson('POST', "/portal/aset/{$number}/usulan", $body, ['Accept' => null]);
        $this->assertSame(406, $noJson->getStatusCode());
        $this->assertSame(['reason' => 'not_acceptable'], $noJson->json());
        $this->assertSame(0, DB::table('vendor_status_proposals')->count());

        // Batas laju halaman: masuk (GET /portal) + satu usul menghabiskan batas 2.
        $this->resetBrowser();
        config(['inventory.portal.rate_limits.page_per_minute' => 2]);
        $this->portalSignIn($w['token']);
        $this->assertSame(201, $this->propose($number, $body)->getStatusCode(), 'Kontrol positif sebelum batas.');
        $limited = $this->propose($number, $body);
        $this->assertSame(429, $limited->getStatusCode());
        $this->assertSame(['reason' => 'rate_limited'], $limited->json());
        $page = $this->show($number);
        $this->assertSame(429, $page->getStatusCode());
        $this->assertSame('portal/error', $this->portalPage($page)['component']);
        $this->assertSame(1, DB::table('vendor_status_proposals')->count());
    }

    public function test_s12_the_tenant_context_is_empty_after_every_new_route(): void
    {
        $w = $this->startedWorld(1);
        $number = $w['numbers'][0];
        $context = app(TenantContext::class);

        $requests = [
            fn () => $this->show($number),
            fn () => $this->show('SY-999-999999-2026'),
            fn () => $this->show('teks-acak'),
            fn () => $this->propose($number, ['status_id' => $this->target()]),
            fn () => $this->propose($number, ['status_id' => $this->target()]),
            fn () => $this->propose($number, []),
            fn () => $this->propose('SY-999-999999-2026', ['status_id' => $this->target()]),
            fn () => $this->propose('teks-acak', []),
        ];

        foreach ($requests as $index => $request) {
            $request();
            $this->assertFalse($context->has(), "permintaan #{$index}");
        }
    }

    /**
     * S13p. Pengecualian model tanpa `reason` dari penulis = 500 `server_error`, dilaporkan sebagai ERROR; jejak (dengan argumen
     * dipaksa tampil) tidak memuat sidik sesi, token, atau cookie portal.
     */
    public function test_s13p_a_model_guard_exception_from_the_writer_is_a_500_that_leaks_no_secret(): void
    {
        $w = $this->startedWorld(1);
        $number = $w['numbers'][0];
        $hash = $this->hashOf($w['session']);
        $cookies = array_map(fn ($name): string => (string) $this->browserCookieValue($name), ['portal_session', 'portal_session_data', 'portal_xsrf']);
        $probe = app(VendorWorkRecorderProbe::class);
        $probe->failProposalInsertUsing = fn (): VendorProposalException => new VendorProposalException('Penjaga model gagal tanpa alasan');
        app()->instance(VendorWorkRecorder::class, $probe);

        $oldArgs = ini_get('zend.exception_ignore_args');
        $oldLen = ini_get('zend.exception_string_param_max_len');
        ini_set('zend.exception_ignore_args', '0');
        ini_set('zend.exception_string_param_max_len', '64');

        try {
            $handler = $this->captureLogRecords();
            $response = $this->propose($number, ['status_id' => $this->target()]);
        } finally {
            ini_set('zend.exception_ignore_args', (string) $oldArgs);
            ini_set('zend.exception_string_param_max_len', (string) $oldLen);
        }

        $this->assertSame(500, $response->getStatusCode());
        $this->assertSame(['reason' => 'server_error'], $response->json());
        $this->assertSame(0, DB::table('vendor_status_proposals')->count(), 'Atomik: tidak ada usulan.');
        $errors = array_filter($handler->getRecords(), fn ($r): bool => $r->level->name === 'Error');
        $this->assertNotEmpty($errors, 'Galat penjaga model dilaporkan sebagai ERROR.');

        $dump = '';
        $raw = '';
        $masked = 0;

        foreach ($handler->getRecords() as $record) {
            $dump .= $record->message.json_encode($record->context, JSON_PARTIAL_OUTPUT_ON_ERROR);

            for ($e = $record->context['exception'] ?? null; $e instanceof Throwable; $e = $e->getPrevious()) {
                $dump .= $e->getMessage().$e->getTraceAsString();

                // Argumen MENTAH tiap bingkai (tidak bergantung pada pemotongan string jejak oleh setelan PHP).
                foreach ($e->getTrace() as $frame) {
                    foreach ($frame['args'] ?? [] as $arg) {
                        $raw .= is_string($arg) ? $arg.'
' : '';
                        $masked += $arg instanceof \SensitiveParameterValue ? 1 : 0;
                    }
                }
            }
        }

        $this->assertGreaterThan(0, $masked, 'Prasyarat: argumen rahasia disamarkan, bukan dibuang.');
        $this->assertStringNotContainsString($hash, $raw, 'Argumen mentah jejak memuat sidik sesi.');
        $this->assertStringContainsString('#', $dump, 'Prasyarat: jejak ikut dicatat.');
        $this->assertStringContainsString('SensitiveParameterValue', $dump, 'Prasyarat: argumen rahasia disamarkan, bukan dibuang.');
        // PHP memotong argumen string di jejak (bawaan 15 karakter), jadi yang dicari awalan 10 karakter, bukan nilai penuh.
        $this->assertStringNotContainsString(substr($hash, 0, 10), $dump);
        $this->assertStringNotContainsString(substr(explode('.', $w['token'], 2)[1], 0, 10), $dump);

        foreach ($cookies as $cookie) {
            $this->assertStringNotContainsString(substr($cookie, 0, 10), $dump);
        }
    }
}
