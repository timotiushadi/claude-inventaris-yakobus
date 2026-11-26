<?php

namespace Tests\Feature\VendorProposals;

use App\Contracts\PurchaseOrders\PendingProposalRejector;
use App\Enums\PurchaseOrderStatus;
use App\Enums\VendorProposalAutoRejection;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Models\VendorStatusProposal;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\VendorProposals\VendorProposalDecider;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\AssertionFailedError;
use Tests\Concerns\BuildsVendorWork;
use Tests\TestCase;

/**
 * Checkpoint 6.9b-1, D18 dan K17 (pola D17 `WorkSessionTerminatorGuardTest`; ADR-0013 butir 18):
 *  - D18a: binding {@see PendingProposalRejector} di container = {@see VendorProposalDecider};
 *  - D18b (INTI): PO Dalam Pengerjaan + usulan menunggu dibatalkan lewat pintu publik `PurchaseOrderLifecycle::cancel()` dari
 *    container TANPA penggantian apa pun; barisnya diperiksa (ditolak, penanda, pelaku, slot, satu Tindak Lanjut);
 *  - D18c: penjaga memerah bila penolak diganti implementasi kosong (kontrol negatif: asersi D18b benar-benar membedakan);
 *  - K17 (statis, tanpa komentar): `PurchaseOrderLifecycle` hanya menyebut kontrak (dilarang pemutus, model usulan, Tindak
 *    Lanjut); `rejectPendingForEndedOrder(` didefinisikan hanya di pemutus dan kontrak, dan DIPANGGIL (`->`) hanya di Lifecycle.
 *    Fixture kontrol positif per pola.
 */
class PendingProposalRejectorGuardTest extends TestCase
{
    use BuildsVendorWork, RefreshDatabase;

    private const LIFECYCLE = 'Support/PurchaseOrders/PurchaseOrderLifecycle.php';

    private const DECIDER = 'Support/VendorProposals/VendorProposalDecider.php';

    private const CONTRACT = 'Contracts/PurchaseOrders/PendingProposalRejector.php';

    /** Yang dilarang disebut Lifecycle: ia hanya bicara lewat kontrak. */
    private const LIFECYCLE_FORBIDDEN = '/\b(?:VendorProposalDecider|VendorStatusProposal|FollowUpItem)\b/';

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

    public function test_d18a_the_rejector_binding_is_the_proposal_decider(): void
    {
        $this->assertInstanceOf(VendorProposalDecider::class, app(PendingProposalRejector::class));

        $provider = (string) file_get_contents(app_path('Providers/AppServiceProvider.php'));
        $this->assertStringContainsString('PendingProposalRejector::class, VendorProposalDecider::class', $provider);
    }

    /**
     * Batalkan PO Dalam Pengerjaan ber-usulan lewat pintu publik dari container dan periksa barisnya. Gagal dengan pesan jelas
     * bila usulan tidak ditolak sebagaimana mestinya.
     */
    private function assertCancellationRejectsTheProposal(): void
    {
        ['order' => $order, 'session' => $session, 'assets' => [$number]] = $this->vendorWorld(1);
        $this->startAsset($session, $number);
        $proposal = $this->recorder()->propose($session->id, $this->hashOf($session), $number, ['status_id' => $this->statusOf('RUSAK_BERAT')->id, 'note' => 'Catatan'], CarbonImmutable::now('UTC'));
        $canceller = $this->poUser('admin');
        $this->assertSame('menunggu', DB::table('vendor_status_proposals')->where('id', $proposal->id)->value('decision'), 'Prasyarat: usulan menunggu.');
        $fresh = PurchaseOrder::query()->findOrFail($order->id);

        app(PurchaseOrderLifecycle::class)->cancel($fresh, 'Dibatalkan oleh uji D18', $fresh->revision, $canceller);

        $this->assertSame(PurchaseOrderStatus::Dibatalkan, PurchaseOrder::query()->findOrFail($order->id)->status);

        $row = VendorStatusProposal::query()->findOrFail($proposal->id);

        if ($row->decision->value === 'menunggu') {
            throw new AssertionFailedError('Pembatalan PO tidak menolak usulan: penolak tidak melakukan penolakan (Q-B1).');
        }

        $this->assertSame('ditolak', $row->decision->value);
        $this->assertSame(VendorProposalAutoRejection::PoDibatalkan, $row->auto_rejection);
        $this->assertSame($canceller->id, $row->decided_by, 'decided_by = pembatal PO (Q-B4).');
        $this->assertNull($row->pending_asset_id, 'Slot dikosongkan.');
        $this->assertSame('Dibatalkan oleh uji D18', $row->decision_note);
        $this->assertSame(1, DB::table('follow_up_items')->where('vendor_status_proposal_id', $proposal->id)->where('status', 'terbuka')->count());
    }

    public function test_d18b_cancelling_a_po_rejects_its_pending_proposals_through_the_unreplaced_container_binding(): void
    {
        $this->assertCancellationRejectsTheProposal();
    }

    public function test_d18c_the_guard_goes_red_when_the_rejector_is_replaced_by_a_no_op(): void
    {
        app()->bind(PendingProposalRejector::class, fn () => new class implements PendingProposalRejector
        {
            public function rejectPendingForEndedOrder(PurchaseOrder $lockedOrder, array $lockedAssets, VendorProposalAutoRejection $why, User $by, string $note): int
            {
                return 0;
            }
        });

        try {
            $this->assertCancellationRejectsTheProposal();
            $this->fail('Penjaga seharusnya merah bila penolak tidak menolak usulan.');
        } catch (AssertionFailedError $e) {
            $this->assertStringContainsString('tidak menolak usulan', $e->getMessage());
        }

        // Kontrol positif: usulan memang tertinggal menunggu pada keadaan itu (dan slotnya terisi: pintu yang mengurung vendor lain).
        $this->assertSame(1, DB::table('vendor_status_proposals')->where('decision', 'menunggu')->whereNotNull('pending_asset_id')->count());
    }

    /**
     * Pelanggaran K17 sebuah berkas (kode TANPA komentar).
     *
     * @return list<string>
     */
    private function rejectorViolations(string $code, bool $isLifecycle, bool $mayDefine): array
    {
        $hits = [];

        if ($isLifecycle && preg_match(self::LIFECYCLE_FORBIDDEN, $code) === 1) {
            $hits[] = 'lifecycle-mentions-decider-or-models';
        }

        if (! $mayDefine && preg_match('/function\s+rejectPendingForEndedOrder\s*\(/', $code) === 1) {
            $hits[] = 'defines-rejector';
        }

        if (! $isLifecycle && preg_match('/->\s*rejectPendingForEndedOrder\s*\(/', $code) === 1) {
            $hits[] = 'calls-rejector';
        }

        return $hits;
    }

    private function withoutComments(string $code): string
    {
        $out = '';

        foreach (token_get_all($code) as $token) {
            if (is_array($token)) {
                if ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
                    continue;
                }

                $out .= $token[1];
            } else {
                $out .= $token;
            }
        }

        return $out;
    }

    public function test_k17_only_the_lifecycle_calls_the_rejector_and_it_speaks_only_through_the_contract(): void
    {
        $sources = [];

        foreach (File::allFiles(app_path()) as $file) {
            if ($file->getExtension() === 'php') {
                $sources[str_replace('\\', '/', $file->getRelativePathname())] = $this->withoutComments((string) file_get_contents($file->getPathname()));
            }
        }

        $violations = [];

        foreach ($sources as $name => $code) {
            $hits = $this->rejectorViolations($code, $name === self::LIFECYCLE, in_array($name, [self::DECIDER, self::CONTRACT], true));

            if ($hits !== []) {
                $violations[$name] = $hits;
            }
        }

        $this->assertArrayHasKey(self::LIFECYCLE, $sources, 'Nama berkas Lifecycle terkunci di penjaga ini.');
        $this->assertArrayHasKey(self::DECIDER, $sources);
        $this->assertArrayHasKey(self::CONTRACT, $sources);
        // Kontrol positif: Lifecycle memang memanggil lewat kontrak, pemutus dan kontrak memang mendefinisikan.
        $this->assertStringContainsString('PendingProposalRejector', $sources[self::LIFECYCLE]);
        $this->assertSame(1, preg_match('/->\s*rejectPendingForEndedOrder\s*\(/', $sources[self::LIFECYCLE]), 'Lifecycle memanggil penolak SATU kali.');
        $this->assertSame(1, substr_count($sources[self::LIFECYCLE], 'rejectPendingForEndedOrder('), 'Tepat satu penyebutan pemanggilan di Lifecycle.');
        // 6.11a: Ditutup memakai penolak yang SAMA (satu pemanggilan); penyebab penolakan disebut tepat sekali per jenis di Lifecycle.
        $this->assertSame(1, substr_count($sources[self::LIFECYCLE], 'VendorProposalAutoRejection::PoDitutup'), 'PoDitutup tepat sekali di Lifecycle.');
        $this->assertSame(1, substr_count($sources[self::LIFECYCLE], 'VendorProposalAutoRejection::PoDibatalkan'), 'PoDibatalkan tepat sekali di Lifecycle.');
        $this->assertNotSame([], $this->rejectorViolations($sources[self::DECIDER], false, false), 'Kontrol positif: pemutus memang mendefinisikan penolak.');
        $this->assertNotSame([], $this->rejectorViolations($sources[self::CONTRACT], false, false), 'Kontrol positif: kontrak memang mendefinisikan penolak.');
        $this->assertSame([], $violations, 'Hanya Lifecycle yang memanggil penolak, hanya lewat kontrak: '.json_encode($violations));
    }

    public function test_k17_the_patterns_recognise_each_forbidden_form(): void
    {
        // Lifecycle tidak boleh menyebut pemutus, model usulan, atau Tindak Lanjut.
        foreach ([
            'use App\Support\VendorProposals\VendorProposalDecider;',
            '$x = new VendorProposalDecider($changer);',
            'VendorStatusProposal::query()->get();',
            'FollowUpItem::query()->count();',
            'protected VendorProposalDecider $proposals;',
        ] as $code) {
            $this->assertNotSame([], $this->rejectorViolations($code, true, false), $code);
        }

        // Berkas lain tidak boleh mendefinisikan atau memanggil penolak.
        foreach ([
            'public function rejectPendingForEndedOrder(PurchaseOrder $o): int { return 0; }',
            'function rejectPendingForEndedOrder($o) {}',
        ] as $code) {
            $this->assertSame(['defines-rejector'], $this->rejectorViolations($code, false, false), $code);
        }

        foreach ([
            '$this->proposals->rejectPendingForEndedOrder($o, $a, $w, $by, $n);',
            '$decider->rejectPendingForEndedOrder($o, [], $why, $by, $note);',
            'app(PendingProposalRejector::class)->rejectPendingForEndedOrder($o, [], $why, $by, $note);',
        ] as $code) {
            $this->assertSame(['calls-rejector'], $this->rejectorViolations($code, false, false), $code);
        }

        // Yang sah: Lifecycle memanggil lewat kontrak; pemutus/kontrak mendefinisikan; penyebutan di komentar tidak dihitung.
        $this->assertSame([], $this->rejectorViolations('$this->proposals->rejectPendingForEndedOrder($o, $a, $w, $by, $n);', true, false));
        $this->assertSame([], $this->rejectorViolations('public function rejectPendingForEndedOrder(PurchaseOrder $o): int { return 0; }', false, true));
        $this->assertSame([], $this->rejectorViolations($this->withoutComments("<?php\n// \$x->rejectPendingForEndedOrder(\$o);\n/** VendorProposalDecider */\n"), true, false));
        $this->assertSame([], $this->rejectorViolations('PendingProposalRejector::class; VendorProposalAutoRejection::PoDibatalkan; VendorStatusProposalDecision::Ditolak;', true, false));
    }
}
