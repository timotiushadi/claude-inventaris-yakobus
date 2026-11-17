<?php

namespace Tests\Feature\Portal;

use App\Enums\VendorWorkPhotoKind;
use App\Models\Tenant;
use App\Models\VendorWorkItem;
use App\Support\Tenancy\TenantContext;
use App\Support\VendorWork\VendorWorkRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsPortalWork;
use Tests\Concerns\CapturesLogRecords;
use Tests\TestCase;

/**
 * Rute dan payload pekerjaan vendor Portal (checkpoint 6.8b langkah 4; katalog B1-B6, B11, B13, B21, B22; rencana
 * `docs/handoff/2026-11-12-fase-6-8b-rencana.md` §4.2-§4.4). Semua lewat rute NYATA di dalam `ValidatePortalSession`.
 */
class PortalWorkRoutesTest extends TestCase
{
    use BuildsPortalWork, CapturesLogRecords, RefreshDatabase;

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

    /**
     * B1. Kunci rekursif PERSIS H01/H02/H04/H06; data larangan NYATA ada (nama tenant unik, SPK, catatan PO dan baris, harga) tetapi
     * tidak ada di badan; kode tenant hanya di dalam `po_number`/`asset_number` (Q2).
     */
    public function test_b1_payloads_have_exactly_the_whitelisted_keys_and_leak_nothing(): void
    {
        Tenant::query()->whereKey($this->tenant->id)->update(['name' => 'Paroki Zeta Unik']);
        $w = $this->portalWorkWorld(3);
        $mitra = 'Mitra Rahasia Unik';
        $this->vendor->forceFill(['name' => $mitra])->save();
        // Nomor Ruangan hasil pabrik memuat kode tenant ("SY-20-10"); itu isi master Ruangan, bukan identitas tenant, jadi dinetralkan.
        DB::table('locations')->where('id', $w['assets'][0]->location_id)->update(['room_number' => 'R-101']);
        [$a, $b] = $w['numbers'];

        $this->restoreTestTenant();
        $this->startAsset($w['session'], $a);
        $this->addPhotoFor($w['session'], $a, VendorWorkPhotoKind::Before);
        $this->addPhotoFor($w['session'], $a, VendorWorkPhotoKind::After);
        $this->startAsset($w['session'], $b);
        $this->addPhotoFor($w['session'], $b, VendorWorkPhotoKind::Before);
        $this->addPhotoFor($w['session'], $b, VendorWorkPhotoKind::After);
        $this->finishAsset($w['session'], $b, ['is_unrepairable' => true, 'urgent_note' => 'Rusak berat']);
        $this->portalSignIn($w['token']);

        $pages = [
            'H01' => [$this->browseGet('/portal'), ['can_enter', 'locale', 'mitra_name', 'po_number']],
            'H02' => [$this->browseGet('/portal/pekerjaan'), [
                'counts.finished', 'counts.in_progress', 'counts.not_started', 'counts.total', 'items[].asset_number', 'items[].brand',
                'items[].is_unrepairable', 'items[].model', 'items[].name', 'items[].room', 'items[].state', 'locale', 'po_number', 'subject',
            ]],
            'H04' => [$this->browseGet("/portal/aset/{$a}"), [
                'asset_number', 'brand', 'can.finish', 'can.propose', 'can.start', 'can.upload_after', 'can.upload_before', 'finish_blocked_reason', 'finished_at',
                'is_unrepairable', 'limits.max_kb', 'limits.max_per_kind', 'limits.min_per_kind_to_finish', 'locale', 'model', 'name',
                'photos.after[].id', 'photos.after[].url', 'photos.before[].id', 'photos.before[].url', 'propose_blocked_reason', 'room', 'started_at', 'state',
                'urgent_note', 'work_note',
            ]],
            'H06' => [$this->browseGet('/portal/kirim'), [
                'blocked_reason', 'can_submit', 'counts.finished', 'counts.finished_in_session', 'counts.in_progress', 'counts.not_started',
                'counts.total', 'in_progress[]', 'locale', 'po_number',
            ]],
        ];

        $code = $this->tenant->code;

        foreach ($pages as $label => [$response, $expected]) {
            $this->assertSame(200, $response->getStatusCode(), $label);
            $props = $this->portalProps($response);
            $this->assertSame($expected, $this->keyPaths($props), "{$label}: kunci payload menyimpang");

            $json = (string) json_encode($props, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            // Nama Mitra hanya boleh di H01 (kontrol positif di bawah); `problem_description` tidak pernah.
            $forbidden = ['Paroki Zeta Unik', self::SECRET_PROBLEM, self::SECRET_SPK, self::SECRET_PO_NOTE, self::SECRET_ROW_NOTE, '1500000', $w['order']->id, $w['session']->id, $this->tenant->id, ...array_map(fn ($asset): string => $asset->id, $w['assets'])];

            if ($label === 'H01') {
                $this->assertSame($mitra, $props['mitra_name'], 'Kontrol positif: Mitra tampil di H01.');
            } else {
                $forbidden[] = $mitra;
            }

            foreach ($forbidden as $secret) {
                $this->assertStringNotContainsString($secret, $json, "{$label} membocorkan: {$secret}");
            }

            // Q2: kode tenant boleh ada HANYA di dalam nomor PO / nomor aset.
            foreach (array_merge([$w['order']->po_number], $w['numbers']) as $number) {
                $json = str_replace($number, '', $json);
            }

            $this->assertStringNotContainsString($code, $json, "{$label}: kode tenant di luar nomor PO/aset");
        }

        // Pekerjaan URGENT tampil di H02 sebagai tanda per baris (m3), bukan di aset lain.
        $items = collect($this->portalProps($pages['H02'][0])['items'])->keyBy('asset_number');
        $this->assertTrue($items[$b]['is_unrepairable']);
        $this->assertFalse($items[$a]['is_unrepairable']);
        $this->assertSame(['finished', 'in_progress', 'not_started'], collect($items)->pluck('state')->sort()->values()->all());
    }

    /**
     * B2. Jumlah kueri halaman H02/H04/H06 tidak bergantung pada jumlah aset (1 lawan 20); H02 tidak lebih dari 8 kueri total.
     */
    public function test_b2_query_counts_do_not_grow_with_the_number_of_assets(): void
    {
        $counts = [];

        foreach ([1, 20] as $size) {
            $w = $this->portalWorkWorld($size, "SPK/{$size}");
            $this->restoreTestTenant();
            $this->startAsset($w['session'], $w['numbers'][0]);
            $this->addPhotoFor($w['session'], $w['numbers'][0], VendorWorkPhotoKind::Before);
            $this->portalSignIn($w['token']);

            foreach (['H02' => '/portal/pekerjaan', 'H04' => "/portal/aset/{$w['numbers'][0]}", 'H06' => '/portal/kirim'] as $label => $path) {
                DB::enableQueryLog();
                DB::flushQueryLog();
                $this->assertSame(200, $this->browseGet($path)->getStatusCode(), $label);
                $counts[$size][$label] = count(DB::getQueryLog());
                DB::disableQueryLog();
            }
        }

        $this->assertSame($counts[1], $counts[20], 'Jumlah kueri tidak boleh tumbuh bersama jumlah aset.');
        $this->assertLessThanOrEqual(8, $counts[20]['H02']);
    }

    /**
     * B3. Sesi PO A tidak dapat menyentuh aset PO B (tenant sama) maupun aset tenant lain, atau nomor fiktif: GET H04, POST
     * mulai/foto/selesai, dan GET foto = 404 yang IDENTIK; H02 A tanpa aset B; kontrol positif: sesi B bisa menyentuh asetnya.
     */
    public function test_b3_a_session_cannot_reach_assets_of_another_purchase_order_or_tenant(): void
    {
        $a = $this->portalWorkWorld(2, 'SPK/A');
        $b = $this->portalWorkWorld(1, 'SPK/B');
        $foreign = $this->poAsset($this->other)->asset_number;
        $fictional = 'SY-999-999999-2026';

        // PO B: baris kerja + foto, supaya jalur foto ada.
        $this->restoreTestTenant();
        $this->startAsset($b['session'], $b['numbers'][0]);
        $photo = $this->addPhotoFor($b['session'], $b['numbers'][0], VendorWorkPhotoKind::Before);

        $this->portalSignIn($a['token']);
        $targets = [$b['numbers'][0], $foreign, $fictional];

        $pages = [];
        $posts = [];

        foreach ($targets as $number) {
            $page = $this->browseGet("/portal/aset/{$number}");
            $this->assertSame(404, $page->getStatusCode(), $number);
            $pages[] = [$this->portalPage($page)['component'], $this->portalPage($page)['props']];

            foreach (['mulai' => $this->portalStart($number), 'foto' => $this->portalPhoto($number), 'selesai' => $this->portalFinish($number)] as $label => $response) {
                $this->assertSame(404, $response->getStatusCode(), "{$label} {$number}");
                $posts[$label][] = $response->getContent();
            }

            $this->assertSame(404, $this->browseGet("/portal/aset/{$number}/foto/{$photo->id}")->getStatusCode(), "foto {$number}");
        }

        $this->assertCount(1, array_unique(array_map('json_encode', $pages)), 'Halaman 404 harus identik.');

        foreach ($posts as $label => $bodies) {
            $this->assertCount(1, array_unique($bodies), "Badan {$label} harus identik.");
            $this->assertSame(['reason' => 'not_in_po'], json_decode($bodies[0], true));
        }

        $this->assertSame(0, DB::table('vendor_work_items')->where('purchase_order_id', $a['order']->id)->count());
        $numbers = collect($this->portalProps($this->browseGet('/portal/pekerjaan'))['items'])->pluck('asset_number')->sort()->values()->all();
        $this->assertSame(collect($a['numbers'])->sort()->values()->all(), $numbers);

        // Kontrol positif: sesi A memakai asetnya sendiri; sesi B memakai miliknya.
        $this->assertSame(200, $this->portalStart($a['numbers'][0])->getStatusCode());
        $this->portalSignIn($b['token']);
        $this->assertSame(200, $this->browseGet("/portal/aset/{$b['numbers'][0]}")->getStatusCode());
        $this->assertSame(200, $this->browseGet("/portal/aset/{$b['numbers'][0]}/foto/{$photo->id}")->getStatusCode());
    }

    /**
     * B4. Pindai: tiga kasus `not_in_po` byte-identik; QR Ruangan dan teks acak = `not_asset_code` TANPA kueri ke `assets` /
     * `purchase_order_items`; huruf kecil dan U+2011 dikenali; 300 karakter = `not_asset_code`; tanpa `code` = 422; input tidak dipantulkan.
     */
    public function test_b4_scan_answers_a_search_without_an_oracle(): void
    {
        $a = $this->portalWorkWorld(2);
        $b = $this->portalWorkWorld(1);
        $foreign = $this->poAsset($this->other)->asset_number;
        $this->portalSignIn($a['token']);
        $scan = fn (array $body) => $this->portalJsonPost('/portal/pindai', $body);

        $in = $scan(['code' => $a['numbers'][0]]);
        $this->assertSame(200, $in->getStatusCode());
        $this->assertSame(['result' => 'in_po', 'asset_number' => $a['numbers'][0], 'state' => 'not_started'], $in->json());

        $contents = [];

        foreach ([$b['numbers'][0], $foreign, 'SY-999-999999-2026'] as $number) {
            $response = $scan(['code' => $number]);
            $this->assertSame(200, $response->getStatusCode());
            $this->assertSame(['result' => 'not_in_po'], $response->json());
            $contents[] = $response->getContent();
            $this->assertStringNotContainsString($number, (string) $response->getContent());
        }

        $this->assertCount(1, array_unique($contents));

        // Normalisasi: huruf kecil dan tanda hubung unik dikenali.
        $variant = str_replace('-', "\u{2011}", strtolower($a['numbers'][0]));
        $this->assertSame('in_po', $scan(['code' => " {$variant} "])->json('result'));

        // Bukan nomor aset: tidak ada kueri ke aset atau baris PO.
        $tables = [];
        DB::listen(function ($query) use (&$tables): void {
            $tables[] = $query->sql;
        });

        foreach (['http://localhost/qr/ruangan/'.fake()->uuid(), 'teks-acak', str_repeat('A', 300)] as $code) {
            $response = $scan(['code' => $code]);
            $this->assertSame(200, $response->getStatusCode());
            $this->assertSame(['result' => 'not_asset_code'], $response->json());
            $this->assertStringNotContainsString('teks-acak', (string) $response->getContent());
        }

        $joined = implode("\n", $tables);
        $this->assertNotEmpty($tables, 'Middleware tetap membaca sesi.');
        $this->assertStringNotContainsString('"assets"', $joined);
        $this->assertStringNotContainsString('"purchase_order_items"', $joined);

        foreach ([[], ['code' => 123], ['code' => ['x']], ['code' => null]] as $body) {
            $bad = $scan($body);
            $this->assertSame(422, $bad->getStatusCode());
            $this->assertSame(['reason' => 'invalid', 'errors' => ['code' => ['required']]], $bad->json());
        }
    }

    /**
     * B5 (rute NYATA). Tulis tanpa `X-Portal-Xsrf` (juga dengan `X-XSRF-TOKEN` aplikasi) = 419 JSON dan tidak menulis apa pun.
     */
    public function test_b5_real_write_routes_refuse_a_missing_portal_csrf_header(): void
    {
        $w = $this->portalWorkWorld(1);
        $this->portalSignIn($w['token']);
        $number = $w['numbers'][0];
        $token = (string) ($this->portalSessionData()['_token'] ?? '');
        $this->assertNotSame('', $token, 'Token CSRF sah sesi portal dipakai sebagai X-XSRF-TOKEN aplikasi.');

        foreach (["/portal/aset/{$number}/mulai", "/portal/aset/{$number}/selesai", '/portal/kirim', '/portal/pindai'] as $path) {
            foreach ([['X-Portal-Xsrf' => null], ['X-Portal-Xsrf' => null, 'X-XSRF-TOKEN' => $token, 'X-CSRF-TOKEN' => $token]] as $headers) {
                $response = $this->browseJson('POST', $path, [], $headers);
                $this->assertSame(419, $response->getStatusCode(), $path);
                $this->assertSame(['reason' => 'csrf_mismatch'], $response->json(), $path);
                $this->assertPortalSecurityHeaders($response);
            }
        }

        $upload = $this->browseUpload("/portal/aset/{$number}/foto", ['kind' => 'before'], ['photo' => $this->jpegUpload()], ['X-Portal-Xsrf' => null]);
        $this->assertSame(419, $upload->getStatusCode());
        $this->assertSame(0, DB::table('vendor_work_items')->count(), 'Tidak ada baris kerja.');
        $this->assertSame(0, $this->storedPhotoFiles(), 'Tidak ada berkas foto.');
        $this->assertSame(200, $this->portalStart($number)->getStatusCode(), 'Kontrol positif.');
    }

    /**
     * B6. Selesai: isian salah dijawab 422 `invalid` dengan `errors` persis (bukan 302); isi cookie data sesi portal tidak berubah.
     */
    public function test_b6_finish_validation_answers_error_codes_and_never_touches_the_session_cookie(): void
    {
        $w = $this->portalWorkWorld(1);
        $number = $w['numbers'][0];
        $this->restoreTestTenant();
        $this->readyToFinish($w['session'], $number);
        $this->portalSignIn($w['token']);
        $before = $this->portalSessionData();
        $path = "/portal/aset/{$number}/selesai";

        $cases = [
            'terlalu panjang' => [['is_unrepairable' => false, 'work_note' => str_repeat('a', 2001)], ['work_note' => ['too_long']]],
            'bool berupa teks' => [['is_unrepairable' => 'true'], ['is_unrepairable' => ['invalid_type']]],
            'catatan angka' => [['is_unrepairable' => false, 'work_note' => 123], ['work_note' => ['invalid_type']]],
            'tanpa is_unrepairable' => [['work_note' => 'x'], ['is_unrepairable' => ['required']]],
            'URGENT tanpa catatan' => [['is_unrepairable' => true], ['urgent_note' => ['required']]],
        ];

        foreach ($cases as $label => [$body, $errors]) {
            $response = $this->browseJson('POST', $path, $body);
            $this->assertSame(422, $response->getStatusCode(), $label);
            $this->assertSame(['reason' => 'invalid', 'errors' => $errors], $response->json(), $label);
            $this->assertNull($response->headers->get('Location'), $label);
        }

        $notJson = $this->browseJson('POST', $path, rawBody: 'bukan json');
        $this->assertSame(422, $notJson->getStatusCode());
        $this->assertSame(['reason' => 'invalid', 'errors' => ['is_unrepairable' => ['required']]], $notJson->json());

        $list = $this->browseJson('POST', $path, rawBody: '[1,2]');
        $this->assertSame(['reason' => 'invalid', 'errors' => ['is_unrepairable' => ['required']]], $list->json());

        $this->assertSame($before, $this->portalSessionData());
        $this->assertNull(DB::table('vendor_work_items')->value('finished_at'), 'Tidak ada yang selesai.');

        // Kunci lain dibuang; kontrol positif.
        $ok = $this->browseJson('POST', $path, ['is_unrepairable' => false, 'work_note' => 'Selesai rapi', 'finished_at' => '2000-01-01', 'asset_id' => 'x']);
        $this->assertSame(200, $ok->getStatusCode());
        $this->assertSame(['result' => 'finished'], $ok->json());
        $row = DB::table('vendor_work_items')->first();
        $this->assertSame('Selesai rapi', $row->work_note);
        $this->assertStringStartsWith('2026-10-15', (string) $row->finished_at);
    }

    /**
     * B11. Satu aset selesai, nol berjalan: Kirim = 200 `{result, crosscheck}` dengan 8 kunci persis; sesudahnya GET portal = H07
     * `submitted` 403.
     */
    public function test_b11_submit_closes_the_session_and_returns_the_eight_key_crosscheck(): void
    {
        $w = $this->portalWorkWorld(2);
        $this->restoreTestTenant();
        $this->completeAsset($w['session'], $w['numbers'][0]);
        $this->portalSignIn($w['token']);

        $response = $this->portalJsonPost('/portal/kirim');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(['result', 'crosscheck'], array_keys($response->json()));
        $this->assertSame(
            ['finished_in_session', 'finished_total', 'in_progress', 'incomplete', 'items_total', 'matches_po', 'not_started', 'unrepairable_count'],
            collect(array_keys($response->json('crosscheck')))->sort()->values()->all(),
        );
        $this->assertSame(1, $response->json('crosscheck.finished_in_session'));

        $after = $this->browseGet('/portal');
        $this->assertSame(403, $after->getStatusCode());
        $this->assertSame('submitted', $this->portalPage($after)['props']['variant']);
    }

    /**
     * B13. H01: `can_enter` benar; kunci persis; jumlah kueri tetap (tenant + sesi + PO + Mitra).
     */
    public function test_b13_the_entry_page_exposes_can_enter_in_four_queries(): void
    {
        $w = $this->portalWorkWorld(1);
        $this->portalSignIn($w['token']);
        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });

        $props = $this->portalProps($this->browseGet('/portal'));

        $this->assertSame(['can_enter', 'locale', 'mitra_name', 'po_number'], $this->keyPaths($props));
        $this->assertTrue($props['can_enter']);
        $this->assertSame(4, $queries);
    }

    /**
     * B21. Petunjuk H04/H06 sama dengan fungsi murni penulis di setiap keadaan: belum mulai, berjalan 0/0, 1/0, 1/1, kuota penuh,
     * selesai; H06: berjalan, nol selesai, siap kirim.
     */
    public function test_b21_hints_match_the_writers_pure_functions_in_every_state(): void
    {
        $w = $this->portalWorkWorld(3);
        [$n0] = $w['numbers'];
        $hint = fn (string $number): array => $this->portalProps($this->browseGet("/portal/aset/{$number}"));

        $this->portalSignIn($w['token']);
        $fresh = $hint($n0);
        $this->assertSame(['start' => true, 'upload_before' => false, 'upload_after' => false, 'finish' => false, 'propose' => false], $fresh['can']);
        $this->assertSame('not_started', $fresh['finish_blocked_reason']);
        $this->assertSame('not_started', $fresh['propose_blocked_reason']);
        $this->assertSame('nothing_to_submit', $this->portalProps($this->browseGet('/portal/kirim'))['blocked_reason']);

        $this->restoreTestTenant();
        $this->startAsset($w['session'], $n0);
        $this->portalSignIn($w['token']);
        $running = $hint($n0);
        $this->assertSame(['start' => false, 'upload_before' => true, 'upload_after' => true, 'finish' => false, 'propose' => true], $running['can']);
        $this->assertNull($running['propose_blocked_reason']);
        $this->assertSame('photos_incomplete', $running['finish_blocked_reason']);
        $submit = $this->portalProps($this->browseGet('/portal/kirim'));
        $this->assertSame('work_in_progress', $submit['blocked_reason']);
        $this->assertFalse($submit['can_submit']);
        $this->assertSame([$n0], $submit['in_progress']);

        $this->restoreTestTenant();
        $this->addPhotoFor($w['session'], $n0, VendorWorkPhotoKind::Before);
        $this->portalSignIn($w['token']);
        $this->assertSame('photos_incomplete', $hint($n0)['finish_blocked_reason']);

        $this->restoreTestTenant();
        $this->addPhotoFor($w['session'], $n0, VendorWorkPhotoKind::After);
        $this->portalSignIn($w['token']);
        $ready = $hint($n0);
        $this->assertTrue($ready['can']['finish']);
        $this->assertNull($ready['finish_blocked_reason']);

        // Kuota penuh: foto sebelum 10; sesudah masih boleh.
        $this->restoreTestTenant();
        for ($i = 1; $i < 10; $i++) {
            $this->addPhotoFor($w['session'], $n0, VendorWorkPhotoKind::Before);
        }
        $this->portalSignIn($w['token']);
        $full = $hint($n0);
        $this->assertFalse($full['can']['upload_before']);
        $this->assertTrue($full['can']['upload_after']);

        // Selesai: semua tertutup.
        $this->restoreTestTenant();
        $this->finishAsset($w['session'], $n0, ['is_unrepairable' => false]);
        $this->portalSignIn($w['token']);
        $done = $hint($n0);
        $this->assertSame(['start' => false, 'upload_before' => false, 'upload_after' => false, 'finish' => false, 'propose' => true], $done['can']);
        $this->assertSame('already_finished', $done['finish_blocked_reason']);
        $this->assertNull($this->portalProps($this->browseGet('/portal/kirim'))['blocked_reason']);
        $this->assertTrue($this->portalProps($this->browseGet('/portal/kirim'))['can_submit']);

        // Hint = fungsi murni penulis untuk baris sungguhan.
        $this->restoreTestTenant();
        $item = VendorWorkItem::query()->first();
        $this->assertSame('already_finished', VendorWorkRecorder::finishBlockingReason($item, 10, 1));
        $this->assertSame('already_finished', VendorWorkRecorder::uploadBlockingReason($item, 0));
        $this->assertSame('already_finished', VendorWorkRecorder::startBlockingReason($item));
        $this->assertNull(VendorWorkRecorder::startBlockingReason(null));
        $this->assertSame('not_started', VendorWorkRecorder::uploadBlockingReason(null, 0));
    }

    /**
     * B22. Konteks tenant kosong sesudah setiap rute baru (sukses, 404, dan penolakan).
     */
    public function test_b22_the_tenant_context_is_empty_after_every_new_route(): void
    {
        $w = $this->portalWorkWorld(1);
        $number = $w['numbers'][0];
        $this->portalSignIn($w['token']);
        $context = app(TenantContext::class);

        $requests = [
            fn () => $this->browseGet('/portal/pekerjaan'),
            fn () => $this->browseGet('/portal/pindai'),
            fn () => $this->portalJsonPost('/portal/pindai', ['code' => $number]),
            fn () => $this->browseGet("/portal/aset/{$number}"),
            fn () => $this->browseGet('/portal/aset/SY-999-999999-2026'),
            fn () => $this->portalStart($number),
            fn () => $this->portalStart($number),
            fn () => $this->portalPhoto($number),
            fn () => $this->portalFinish($number),
            fn () => $this->browseGet('/portal/kirim'),
            fn () => $this->portalJsonPost('/portal/kirim'),
        ];

        foreach ($requests as $index => $request) {
            $request();
            $this->assertFalse($context->has(), "permintaan #{$index}");
        }
    }
}
