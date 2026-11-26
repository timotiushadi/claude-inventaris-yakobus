<?php

namespace Tests\Feature\VendorProposals;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Checkpoint 6.9a (penjaga statis K14 dan K15; ADR-0013 butir 17-18, G-193):
 *  - K14: `vendor_status_proposals` DIBUAT hanya oleh `VendorWorkRecorder` (sisi vendor) dan DIPUTUSKAN hanya oleh
 *    `VendorProposalDecider` (sisi petugas, `app/Support/VendorProposals`); `follow_up_items` DIBUAT hanya oleh pemutus, dan
 *    kolom penutupannya hanya ditulis `FollowUpCloser` ({@see self::FOLLOW_UP_CLOSERS}, 6.10a).
 *    Dipindai kode TANPA komentar: pembuatan model, `DB::table`, `unlocking`, relasi `followUp()->create`, dan pada berkas yang
 *    menyebut modelnya: ubah/hapus langsung, `saveQuietly`/`withoutEvents`. Pabrik di `database/factories` dan dunia uji di
 *    `tests/` memang di luar `app/`.
 *  - K15: `applyVendorProposal(` didefinisikan hanya di `AssetStatusChanger` dan dipanggil hanya oleh pemutus (satu-satunya
 *    pengecualian larangan "PO aktif", G-193).
 * Jalan pintas diam-diam (`saveQuietly`/`deleteQuietly`/`createQuietly`/`withoutEvents`, `DB::table` ke kedua tabel, `insert*`/`upsert`
 * statis) berlaku bagi SEMUA berkas tanpa kecuali, termasuk pencatat vendor dan pemutus. Kontrol positif: fixture kode per pola, dan
 * pencatat/pemutus nyata harus terdeteksi sebagai penulis oleh pola yang sama. Nama berkas pemutus terkunci (salah ketik = merah).
 * Batas: pemindaian teks; rantai dinamis (nama kelas dari variabel) dan relasi `proposals()`/`statusProposals()` (belum ada;
 * tambahkan pola `->create(` bila kelak ada) tidak terjaring dan ditutup lewat review.
 */
class VendorProposalSingleWriterGuardTest extends TestCase
{
    private const RECORDER = 'Support/VendorWork/VendorWorkRecorder.php';

    private const DECIDER = 'Support/VendorProposals/VendorProposalDecider.php';

    private const CHANGER = 'Support/Assets/AssetStatusChanger.php';

    /** Penutup Tindak Lanjut (6.10a, `FollowUpCloser`). */
    private const FOLLOW_UP_CLOSERS = ['Support/FollowUps/FollowUpCloser.php'];

    private const PROPOSAL_CREATION = [
        '/\bnew\s+(?:\\\\?[A-Za-z_]\w*\\\\)*VendorStatusProposal\b/',
        '/\bVendorStatusProposal::(?:create|forceCreate|insert|insertGetId|upsert|firstOrCreate|updateOrCreate)\s*\(/',
        '/DB::table\(\s*[\'"]vendor_status_proposals[\'"]/',
    ];

    /** Pola yang memutuskan usulan dan berlaku bagi SEMUA berkas selain pemutus (termasuk pencatat vendor). */
    private const PROPOSAL_DECISION = [
        '/\bVendorStatusProposal::unlocking\s*\(/',
    ];

    /** Ubah/hapus langsung: hanya diperiksa pada berkas yang menyebut modelnya dan bukan pencatat/pemutus. */
    private const PROPOSAL_MUTATION_MENTIONING = [
        '/->(?:update|insert|insertGetId|create|createMany|createQuietly|forceCreate|saveQuietly|deleteQuietly|delete|forceDelete)\s*\(/',
        '/\bwithoutEvents\s*\(/',
    ];

    private const FOLLOW_UP_CREATION = [
        '/\bnew\s+(?:\\\\?[A-Za-z_]\w*\\\\)*FollowUpItem\b/',
        '/\bFollowUpItem::(?:create|forceCreate|insert|insertGetId|upsert|firstOrCreate|updateOrCreate)\s*\(/',
        '/DB::table\(\s*[\'"]follow_up_items[\'"]/',
        '/\bfollowUp\(\)\s*->\s*(?:create|forceCreate|createMany|createQuietly|save|saveMany|firstOrCreate|updateOrCreate)\s*\(/',
    ];

    /** Bentuk pembuatan instans tanpa `new` (6.11a): `::make(` membuat instans yang lalu disimpan; hanya pembuat (pemutus) boleh. */
    private const FOLLOW_UP_INSTANCE_FORMS = [
        '/\bFollowUpItem::make\s*\(/',
    ];

    /** Pemeriksa Policy lewat instans kosong (`::query()->getModel()`): hanya `FollowUpController` (G-342 penyimpangan 1) dan pembuat. */
    private const FOLLOW_UP_POLICY_PROBE = [
        '/\bFollowUpItem::query\(\)\s*->\s*getModel\s*\(/',
    ];

    private const FOLLOW_UP_POLICY_PROBE_FILES = ['Http/Controllers/Maintenance/FollowUpController.php'];

    private const FOLLOW_UP_CLOSING = [
        '/\bFollowUpItem::unlocking\s*\(/',
    ];

    private const FOLLOW_UP_MUTATION_MENTIONING = [
        // 6.11a (menutup utang 6.10b (b)): `->save(` ikut dikenali; sejak PO Ditutup ada jalur pembuat Tindak Lanjut kedua lewat pemutus.
        '/->(?:update|insert|insertGetId|create|createMany|createQuietly|forceCreate|saveQuietly|deleteQuietly|delete|forceDelete|save)\s*\(/',
        '/\bwithoutEvents\s*\(/',
    ];

    /** Berlaku bagi SEMUA berkas tanpa kecuali (termasuk pencatat vendor dan pemutus): jalan pintas yang melewati event model. */
    private const SILENT_WRITES_EVERYWHERE = [
        '/DB::table\(\s*[\'"](?:vendor_status_proposals|follow_up_items)[\'"]/',
        '/\b(?:VendorStatusProposal|FollowUpItem)::(?:query\(\)\s*->\s*)?(?:insert(?:OrIgnore|GetId|Using)?|upsert)\s*\(/',
        // K14+ (6.9b-2): relasi `PurchaseOrder::statusProposals()` hanya untuk dibaca; menulis lewat relasi itu terlarang di SEMUA berkas.
        '/\bstatusProposals\(\)\s*->\s*(?:create|forceCreate|createMany|createQuietly|save|saveMany|firstOrCreate|updateOrCreate|update|delete)\s*\(/',
    ];

    /** Berlaku bagi SEMUA berkas yang menyebut salah satu model (termasuk pencatat vendor dan pemutus). */
    private const SILENT_WRITES_MENTIONING = [
        '/->(?:saveQuietly|deleteQuietly|createQuietly|forceCreateQuietly|updateQuietly)\s*\(/',
        '/\bwithoutEvents\s*\(/',
    ];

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

    /**
     * @return array<string, string> jalur relatif => kode tanpa komentar
     */
    private function appSources(): array
    {
        $sources = [];

        foreach (File::allFiles(app_path()) as $file) {
            if ($file->getExtension() === 'php') {
                $sources[str_replace('\\', '/', $file->getRelativePathname())] = $this->withoutComments((string) file_get_contents($file->getPathname()));
            }
        }

        return $sources;
    }

    /**
     * @param  list<string>  $patterns
     */
    private function matchesAny(string $code, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $code) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Pelanggaran usulan menurut peran berkas: `creator` (pencatat vendor) boleh membuat, `decider` (pemutus) boleh memutuskan.
     *
     * @return list<string> kategori yang dilanggar
     */
    private function proposalViolations(string $code, bool $isCreator, bool $isDecider): array
    {
        $hits = [];

        if (! $isCreator && $this->matchesAny($code, self::PROPOSAL_CREATION)) {
            $hits[] = 'create-proposal';
        }

        if (! $isDecider && $this->matchesAny($code, self::PROPOSAL_DECISION)) {
            $hits[] = 'decide-proposal';
        }

        if (! $isCreator && ! $isDecider && preg_match('/\bVendorStatusProposal\b/', $code) === 1 && $this->matchesAny($code, self::PROPOSAL_MUTATION_MENTIONING)) {
            $hits[] = 'mutate-proposal';
        }

        return $hits;
    }

    /**
     * @return list<string>
     */
    private function followUpViolations(string $code, bool $isCreator, bool $isCloser, bool $isPolicyProbe = false): array
    {
        $hits = [];

        if (! $isCreator && $this->matchesAny($code, self::FOLLOW_UP_INSTANCE_FORMS)) {
            $hits[] = 'make-follow-up';
        }

        if (! $isCreator && ! $isPolicyProbe && $this->matchesAny($code, self::FOLLOW_UP_POLICY_PROBE)) {
            $hits[] = 'instance-follow-up';
        }

        if (! $isCreator && $this->matchesAny($code, self::FOLLOW_UP_CREATION)) {
            $hits[] = 'create-follow-up';
        }

        if (! $isCloser && $this->matchesAny($code, self::FOLLOW_UP_CLOSING)) {
            $hits[] = 'close-follow-up';
        }

        if (! $isCreator && ! $isCloser && preg_match('/\bFollowUpItem\b/', $code) === 1 && $this->matchesAny($code, self::FOLLOW_UP_MUTATION_MENTIONING)) {
            $hits[] = 'mutate-follow-up';
        }

        return $hits;
    }

    /**
     * @return list<string>
     */
    private function silentWriteViolations(string $code): array
    {
        $hits = [];

        if ($this->matchesAny($code, self::SILENT_WRITES_EVERYWHERE)) {
            $hits[] = 'silent-write-everywhere';
        }

        if (preg_match('/\b(?:VendorStatusProposal|FollowUpItem)\b/', $code) === 1 && $this->matchesAny($code, self::SILENT_WRITES_MENTIONING)) {
            $hits[] = 'silent-write-mentioning';
        }

        return $hits;
    }

    public function test_k14_only_the_designated_writers_touch_the_proposal_and_follow_up_tables(): void
    {
        $sources = $this->appSources();
        $violations = [];

        foreach ($sources as $name => $code) {
            $hits = [
                ...$this->proposalViolations($code, $name === self::RECORDER, $name === self::DECIDER),
                ...$this->followUpViolations($code, $name === self::DECIDER, in_array($name, self::FOLLOW_UP_CLOSERS, true), in_array($name, self::FOLLOW_UP_POLICY_PROBE_FILES, true)),
                ...$this->silentWriteViolations($code),
            ];

            if ($hits !== []) {
                $violations[$name] = $hits;
            }
        }

        $this->assertArrayHasKey('Models/VendorStatusProposal.php', $sources, 'Pemindaian diam-diam melewatkan model.');
        $this->assertArrayHasKey('Models/FollowUpItem.php', $sources);
        $this->assertArrayHasKey(self::RECORDER, $sources);
        $this->assertArrayHasKey(self::DECIDER, $sources, 'Nama berkas pemutus terkunci di penjaga ini.');
        $this->assertNotSame([], $this->proposalViolations($sources[self::RECORDER], false, false), 'Kontrol positif: pencatat memang membuat usulan.');
        $this->assertNotSame([], $this->proposalViolations($sources[self::DECIDER], false, false), 'Kontrol positif: pemutus memang memutuskan usulan.');
        $this->assertNotSame([], $this->followUpViolations($sources[self::DECIDER], false, false), 'Kontrol positif: pemutus memang membuat Tindak Lanjut.');
        $this->assertArrayHasKey(self::FOLLOW_UP_CLOSERS[0], $sources, 'Nama berkas penutup terkunci di penjaga ini.');
        $this->assertSame(['close-follow-up', 'mutate-follow-up'], $this->followUpViolations($sources[self::FOLLOW_UP_CLOSERS[0]], false, false), 'Kontrol positif: penutup memang menutup Tindak Lanjut (dan menyimpannya) tanpa membuatnya.');
        $this->assertArrayHasKey(self::FOLLOW_UP_POLICY_PROBE_FILES[0], $sources);
        $this->assertSame(['instance-follow-up'], $this->followUpViolations($sources[self::FOLLOW_UP_POLICY_PROBE_FILES[0]], false, false), 'Kontrol positif: controller memang memakai pemeriksa instans kosong, dan hanya itu.');
        // K14 final (6.10a): berkas kueri, payload, umur, dan controller Tindak Lanjut/usulan menunggu HARUS ada, menyebut modelnya, dan
        // bebas pola tulis (pola `mutate-follow-up` berlaku pada berkas yang menyebut `FollowUpItem`; jangan menamai method `create`).
        foreach ([
            'Support/FollowUps/FollowUpListQuery.php', 'Support/FollowUps/FollowUpRowPayload.php', 'Support/FollowUps/FollowUpAge.php',
            'Http/Controllers/Maintenance/FollowUpController.php', 'Support/VendorProposals/PendingProposalListQuery.php',
            'Http/Controllers/Maintenance/StatusProposalListController.php',
        ] as $reader) {
            $this->assertArrayHasKey($reader, $sources, "Berkas pembaca {$reader} hilang (nama terkunci).");
            $this->assertSame([], $this->followUpViolations($sources[$reader], false, false, in_array($reader, self::FOLLOW_UP_POLICY_PROBE_FILES, true)), "{$reader} tidak boleh menulis Tindak Lanjut.");
            $this->assertSame([], $this->silentWriteViolations($sources[$reader]), "{$reader} tanpa jalan pintas diam-diam.");
        }
        $this->assertSame(1, preg_match('/\bFollowUpItem\b/', $sources['Support/FollowUps/FollowUpListQuery.php']), 'Kontrol positif: kueri daftar memang menyebut model.');
        $this->assertSame([], $violations, 'Hanya pencatat vendor yang membuat usulan, hanya pemutus yang memutuskan usulan dan membuat Tindak Lanjut: '.json_encode($violations));
    }

    public function test_k14_the_patterns_recognise_each_forbidden_form_per_role(): void
    {
        // Berkas biasa (bukan pencatat/pemutus): setiap bentuk menulis dikenali.
        foreach ([
            'new VendorStatusProposal([]);',
            'new \App\Models\VendorStatusProposal([]);',
            'return new App\Models\VendorStatusProposal();',
            'VendorStatusProposal::create([]);',
            'VendorStatusProposal::forceCreate([]);',
            "DB::table('vendor_status_proposals')->insert([]);",
            'DB::table("vendor_status_proposals")->delete();',
            'VendorStatusProposal::unlocking(["decision"], fn () => 1);',
            '$q = VendorStatusProposal::query(); $q->update([]);',
            '$x = VendorStatusProposal::query()->first(); $x->saveQuietly();',
            '$x = VendorStatusProposal::query()->first(); $x->delete();',
            'VendorStatusProposal::withoutEvents(fn () => 1);',
        ] as $code) {
            $this->assertNotSame([], $this->proposalViolations($code, false, false), $code);
        }

        foreach ([
            'new FollowUpItem([]);',
            'new \App\Models\FollowUpItem([]);',
            'FollowUpItem::create([]);',
            "DB::table('follow_up_items')->insert([]);",
            '$proposal->followUp()->create([]);',
            'FollowUpItem::unlocking(["status"], fn () => 1);',
            '$q = FollowUpItem::query(); $q->update([]);',
            '$x = FollowUpItem::query()->first(); $x->saveQuietly();',
            'FollowUpItem::withoutEvents(fn () => 1);',
            // 6.11a: bentuk yang lolos sebelumnya.
            '$x = FollowUpItem::query()->first(); $x->save();',
            '$f = FollowUpItem::make([]); $f->save();',
            '$gate->can("close", FollowUpItem::query()->getModel());',
        ] as $code) {
            $this->assertNotSame([], $this->followUpViolations($code, false, false), $code);
        }

        // Jalan pintas diam-diam dikenali di SEMUA berkas, juga berkas penulis resmi.
        foreach ([
            '$p->saveQuietly(); // VendorStatusProposal',
            '$x = VendorStatusProposal::query()->first(); $x->deleteQuietly();',
            '$f = FollowUpItem::query()->first(); $f->createQuietly([]);',
            'FollowUpItem::query()->first()->updateQuietly([]);',
            'VendorStatusProposal::withoutEvents(fn () => 1);',
            'FollowUpItem::withoutEvents(fn () => 1);',
            "DB::table('vendor_status_proposals')->where('id', 1)->update([]);",
            'DB::table("follow_up_items")->get();',
            'VendorStatusProposal::insert([]);',
            'VendorStatusProposal::query()->insert([]);',
            'VendorStatusProposal::query()->insertOrIgnore([]);',
            'FollowUpItem::query()->insertGetId([]);',
            'FollowUpItem::insertUsing([], $q);',
            'VendorStatusProposal::upsert([], []);',
            // K14+: menulis lewat relasi statusProposals() (satu fixture per bentuk).
            '$order->statusProposals()->create([]);',
            '$order->statusProposals()->forceCreate([]);',
            '$order->statusProposals()->createMany([]);',
            '$order->statusProposals()->createQuietly([]);',
            '$order->statusProposals()->save($p);',
            '$order->statusProposals()->saveMany([]);',
            '$order->statusProposals()->firstOrCreate([]);',
            '$order->statusProposals()->updateOrCreate([]);',
            '$order->statusProposals()->update([]);',
            '$order->statusProposals()->delete();',
        ] as $code) {
            $this->assertNotSame([], $this->silentWriteViolations($code), $code);
        }

        foreach ([
            '$p = new VendorStatusProposal([]); $p->save();',
            '$x->saveQuietly();',
            "DB::table('assets')->insert([]);",
            '$q = VendorStatusProposal::query()->where("a", 1)->exists();',
            '$rows = $order->statusProposals()->with("asset")->get();',
            '$n = $order->statusProposals()->count();',
        ] as $code) {
            $this->assertSame([], $this->silentWriteViolations($code), $code);
        }

        // Peran: pencatat boleh membuat usulan tetapi tidak memutuskan; pemutus sebaliknya dan membuat Tindak Lanjut.
        $this->assertSame([], $this->proposalViolations('$p = new VendorStatusProposal([]);', true, false));
        $this->assertSame(['decide-proposal'], $this->proposalViolations('VendorStatusProposal::unlocking(["decision"], fn () => 1);', true, false));
        $this->assertSame(['create-proposal'], $this->proposalViolations('$p = new VendorStatusProposal([]);', false, true));
        $this->assertSame([], $this->proposalViolations('VendorStatusProposal::unlocking(["decision"], fn () => 1);', false, true));
        $this->assertSame([], $this->followUpViolations('$f = new FollowUpItem([]);', true, false));
        $this->assertSame(['close-follow-up'], $this->followUpViolations('FollowUpItem::unlocking(["status"], fn () => 1);', true, false));
        $this->assertSame(['create-follow-up'], $this->followUpViolations('$f = new FollowUpItem([]);', false, true));
        $this->assertSame([], $this->followUpViolations('FollowUpItem::unlocking(["status"], fn () => 1);', false, true));
        // Pengecualian: pembuat (pemutus) boleh membuat instans; hanya controller Tindak Lanjut boleh memakai pemeriksa instans kosong.
        $this->assertSame([], $this->followUpViolations('$f = FollowUpItem::make([]); $f->save();', true, false));
        $this->assertSame([], $this->followUpViolations('can("close", FollowUpItem::query()->getModel());', false, false, true));
        $this->assertSame(['make-follow-up'], $this->followUpViolations('FollowUpItem::make([]);', false, false, true));

        // Bacaan dan kode yang tidak menyebut model tidak dituduh.
        foreach ([
            '$s = VendorStatusProposal::query()->where("decision", "menunggu")->get();',
            '$other->update([]);',
            "DB::table('assets')->insert([]);",
            '$proposal->followUp;',
            '$items = FollowUpItem::query()->where("status", "terbuka")->count();',
        ] as $code) {
            $this->assertSame([], $this->proposalViolations($code, false, false), $code);
            $this->assertSame([], $this->followUpViolations($code, false, false), $code);
        }
    }

    public function test_k15_apply_vendor_proposal_is_defined_in_the_changer_and_called_only_by_the_decider(): void
    {
        $definitions = [];
        $callers = [];

        foreach ($this->appSources() as $name => $code) {
            if (preg_match('/function\s+applyVendorProposal\s*\(/', $code) === 1) {
                $definitions[] = $name;
            }

            if (preg_match('/(?:->|::)\s*applyVendorProposal\s*\(/', $code) === 1) {
                $callers[] = $name;
            }
        }

        $this->assertSame([self::CHANGER], $definitions);
        $this->assertSame([], array_values(array_diff($callers, [self::DECIDER])), 'Hanya VendorProposalDecider yang boleh memanggil applyVendorProposal(): '.json_encode($callers));
        $this->assertSame(1, preg_match('/(?:->|::)\s*applyVendorProposal\s*\(/', '$this->changer->applyVendorProposal($a, $t, $u, $id, $n);'), 'Kontrol positif pola pemanggil.');
        $this->assertSame(1, preg_match('/function\s+applyVendorProposal\s*\(/', 'public function applyVendorProposal(Asset $asset)'), 'Kontrol positif pola definisi.');
        $this->assertSame(0, preg_match('/(?:->|::)\s*applyVendorProposal\s*\(/', 'public function applyVendorProposal(Asset $asset)'), 'Definisi bukan panggilan.');
    }

    /**
     * K15b: bendera `guardActivePurchaseOrder: false` (pelepas larangan PO aktif, G-193) hanya boleh ditulis di `AssetStatusChanger`;
     * pemanggil lain tidak boleh membuka pengecualian itu sendiri.
     */
    public function test_k15_the_active_order_guard_is_released_only_inside_the_status_changer(): void
    {
        $pattern = '/guardActivePurchaseOrder\s*:\s*false/';
        $hits = [];

        foreach ($this->appSources() as $name => $code) {
            if (preg_match($pattern, $code) === 1) {
                $hits[] = $name;
            }
        }

        $this->assertSame([self::CHANGER], $hits, 'Kontrol positif (changer memang memakainya) dan tidak ada pemakai lain.');
        $this->assertSame(1, preg_match($pattern, '$this->change($a, $t, $u, $s, null, $n, guardProcessStatuses: true, guardActivePurchaseOrder: false);'));
        $this->assertSame(1, preg_match($pattern, 'x(guardActivePurchaseOrder:false)'));
        $this->assertSame(0, preg_match($pattern, 'x(guardActivePurchaseOrder: true)'));
    }
}
