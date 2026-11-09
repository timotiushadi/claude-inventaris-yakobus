<?php

namespace Tests\Feature\WorkSessions;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Checkpoint 6.7a (W25, penjaga statis; ADR-0013 butir 18) -- `WorkSessionManager` adalah SATU-SATUNYA penulis `work_sessions`
 * dan `work_session_events` di `app/`. Dipindai (kode tanpa komentar) seluruh `app/` kecuali `WorkSessionManager.php`:
 *  - pembuatan model sesi/event (`new WorkSession`, `WorkSession::create|forceCreate|insert|insertGetId|upsert|firstOrCreate|updateOrCreate`);
 *  - `DB::table('work_sessions'|'work_session_events')`;
 *  - pada berkas yang menyebut `WorkSession*` (kecuali kontrak `WorkSessionTerminator`): `->update(`, `->insert(`, `->insertGetId(`, `->forceCreate(`, `->saveQuietly(`,
 *    `->deleteQuietly(`, `withoutEvents(`, `->delete(`, `->forceDelete(`.
 * Batas: pemindaian teks; rantai yang dibangun dinamis (nama kelas dari variabel) tidak terjaring dan ditutup lewat review.
 * Model dan builder sesi sendiri lolos karena penjaganya memakai `parent::` dan `throw`, bukan pemanggilan di atas.
 */
class WorkSessionSingleWriterGuardTest extends TestCase
{
    /** Satu-satunya penulis, dikenali lewat jalur relatif LENGKAP (bukan basename). */
    private const MANAGER = 'Support/WorkSessions/WorkSessionManager.php';

    private const MODEL_WRITES = [
        '/\bnew\s+WorkSession(?:Event)?\b/',
        '/\bWorkSession(?:Event)?::(?:create|forceCreate|insert|insertGetId|upsert|firstOrCreate|updateOrCreate)\s*\(/',
        '/DB::table\(\s*[\'"]work_session(?:_event)?s[\'"]/',
        '/\bWorkSession::unlocking\s*\(/',
        '/\bworkSessions\(\)\s*->\s*(?:create|forceCreate|createMany|createQuietly|save|saveMany|firstOrCreate|updateOrCreate)\s*\(/',
        '/\bevents\(\)\s*->\s*(?:create|forceCreate|createMany|save|saveMany)\s*\(/',
    ];

    private const MENTIONING_WRITES = [
        '/->(?:update|insert|insertGetId|create|createMany|createQuietly|forceCreate|saveQuietly|deleteQuietly|delete|forceDelete)\s*\(/',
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
     * @return list<string> pola yang dilanggar
     */
    private function violations(string $code): array
    {
        $hits = [];

        foreach (self::MODEL_WRITES as $pattern) {
            if (preg_match($pattern, $code) === 1) {
                $hits[] = $pattern;
            }
        }

        if (preg_match('/\bWorkSession(?!Terminator)/', $code) === 1) {
            foreach (self::MENTIONING_WRITES as $pattern) {
                if (preg_match($pattern, $code) === 1) {
                    $hits[] = $pattern;
                }
            }
        }

        return $hits;
    }

    public function test_only_the_work_session_manager_writes_sessions_and_their_events(): void
    {
        $scanned = [];
        $violations = [];

        foreach (File::allFiles(app_path()) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $name = str_replace('\\', '/', $file->getRelativePathname());
            $scanned[] = $name;

            if ($name === self::MANAGER) {
                continue;
            }

            $hits = $this->violations($this->withoutComments((string) file_get_contents($file->getPathname())));

            if ($hits !== []) {
                $violations[$name] = $hits;
            }
        }

        $this->assertContains(self::MANAGER, $scanned, 'Pemindaian diam-diam melewatkan penulis sesi.');
        $this->assertContains('Models/WorkSession.php', $scanned);
        $this->assertSame([], $violations, 'Hanya WorkSessionManager yang boleh menulis work_sessions/work_session_events: '.json_encode($violations));
    }

    public function test_the_manager_itself_does_write_so_the_scan_is_not_vacuous(): void
    {
        $code = $this->withoutComments((string) file_get_contents(app_path('Support/WorkSessions/WorkSessionManager.php')));

        $this->assertNotSame([], $this->violations($code), 'Penulis resmi harus terdeteksi oleh pola yang sama (kontrol positif).');
    }

    /**
     * J1 (checkpoint 6.7b): penulis event `signed_in` hanya `WorkSessionManager::signIn()`. Tidak ada method `signIn` lain dan
     * tidak ada penyebutan `WorkSessionEventType::SignedIn` di `app/` selain manager dan enum-nya sendiri.
     */
    public function test_j1_sign_in_is_defined_and_recorded_only_by_the_work_session_manager(): void
    {
        $definitions = [];
        $recorders = [];

        foreach (File::allFiles(app_path()) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $name = str_replace('\\', '/', $file->getRelativePathname());
            $code = $this->withoutComments((string) file_get_contents($file->getPathname()));

            if (preg_match('/function\s+signIn\s*\(/i', $code) === 1) {
                $definitions[] = $name;
            }

            if (preg_match('/WorkSessionEventType::SignedIn\b/', $code) === 1) {
                $recorders[] = $name;
            }
        }

        $this->assertSame([self::MANAGER], $definitions);
        $this->assertSame([self::MANAGER], $recorders);
        $this->assertSame(1, preg_match('/function\s+signIn\s*\(/i', 'public function signIn(WorkSession $s)'), 'Kontrol positif pola.');
    }

    public function test_the_patterns_recognise_each_forbidden_form(): void
    {
        foreach ([
            'new WorkSession([]);',
            'new WorkSessionEvent([]);',
            'WorkSession::create([]);',
            'WorkSessionEvent::forceCreate([]);',
            "DB::table('work_sessions')->insert([]);",
            'DB::table("work_session_events")->get();',
            '$q = WorkSession::query(); $q->update([]);',
            '$s = WorkSession::query()->first(); $s->saveQuietly();',
            'WorkSession::withoutEvents(fn () => 1);',
            '$x = WorkSession::query()->insertGetId([]);',
            'WorkSession::unlocking(["closed_at"], fn () => 1);',
            '$order->workSessions()->create([]);',
            '$order->workSessions()->firstOrCreate([]);',
            '$session->events()->create([]);',
            '$session->events()->saveMany([]);',
            '$x = WorkSession::query(); $x->create([]);',
            '$x = WorkSession::query(); $x->createMany([]);',
            '$x = WorkSession::query(); $x->createQuietly([]);',
        ] as $code) {
            $this->assertNotSame([], $this->violations($code), $code);
        }

        foreach ([
            '$s = WorkSession::query()->find($id);',
            '$other->update([]);',
            "DB::table('assets')->insert([]);",
        ] as $code) {
            $this->assertSame([], $this->violations($code), $code);
        }
    }
}
