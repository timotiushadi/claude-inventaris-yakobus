<?php

namespace Tests\Feature\Concurrency;

use App\Models\Asset;
use App\Models\AssetDraft;
use App\Models\AssetNumberCounter;
use App\Support\Assets\AssetFinalizer;
use App\Support\Assets\AssetNumberIssuer;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsConcurrencyWorld;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\Concerns\RunsConcurrentWorker;
use Tests\TestCase;

/**
 * Checkpoint 4.7b (G-61): finalisasi draft dua proses PHP terpisah terhadap
 * satu MySQL sungguhan -- penomoran tidak dobel (BR-13, NFR-06) dan satu draft
 * tidak menjadi dua aset.
 *
 * Cara menahan: induk memegang kunci baris yang sama dengan yang dibutuhkan
 * anak (penghitung nomor atau baris Divisi lewat kunci asing), menunggu anak
 * benar-benar tertahan (INNODB_TRX LOCK WAIT), baru melepasnya.
 */
#[Group('mysql')]
class FinalizationConcurrencyTest extends TestCase
{
    use BuildsConcurrencyWorld, RequiresMySqlTestDatabase, RunsConcurrentWorker;

    private function parentCode(): string
    {
        return (string) $this->seededSubcategory()->parent->code;
    }

    /**
     * M1 -- dua draft BERBEDA, Kategori Induk sama, difinalkan bersamaan:
     * dua nomor berurutan berbeda, keduanya sukses. Induk memegang kunci
     * penghitung (finalisasi draft pertama di transaksi yang belum commit),
     * anak (draft kedua) menunggu lalu mendapat nomor berikutnya.
     */
    public function test_m1_two_different_drafts_of_the_same_category_get_consecutive_distinct_numbers(): void
    {
        $item = $this->makeItem();
        $room = $this->makeRoom();
        $draftA = $this->makeDraft($item, $room);
        $draftB = $this->makeDraft($item, $room);

        DB::beginTransaction();

        try {
            $first = app(AssetFinalizer::class)->finalize($draftA, $this->admin->id);

            $handle = $this->startWorker('finalize_draft', ['tenant_id' => $this->sy->id, 'draft_id' => $draftB->id, 'user_id' => $this->admin->id]);
            $this->waitUntilBlocked(1);
        } catch (\Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        DB::commit();
        $result = $this->collectWorker($handle);

        $this->assertTrue($result['ok'], json_encode($result));
        $code = $this->parentCode();
        $this->assertSame("SY-{$code}-000001-2024", $first->asset_number);
        $this->assertSame(["SY-{$code}-000002-2024"], $result['data']['asset_numbers']);
        $this->assertSame(2, Asset::query()->count());
        $this->assertSame(2, AssetNumberCounter::query()->sole()->last_number);
        $this->assertSame(0, AssetDraft::query()->count(), 'Kedua draft sudah dihapus.');
    }

    /**
     * M1b -- dua anak sekaligus menunggu kunci penghitung yang sama, lalu
     * dilepas bersamaan. Pembeda dari M1: di sini DUA penunggu berlomba
     * setelah kunci lepas (INSERT IGNORE pada baris yang sudah ada memegang
     * kunci bersama sebelum SELECT ... FOR UPDATE), bukan satu.
     */
    public function test_m1b_two_recorders_released_together_still_get_distinct_numbers(): void
    {
        $item = $this->makeItem();
        $room = $this->makeRoom();
        $draftA = $this->makeDraft($item, $room);
        $draftB = $this->makeDraft($item, $room);

        // Baris penghitung harus sudah ada supaya bisa dikunci penahan.
        app(AssetNumberIssuer::class)->issue($this->seededSubcategory()->parent, 2024);

        $results = $this->raceBehindRowLock('asset_number_counters', $this->sy->id, [
            ['finalize_draft', ['tenant_id' => $this->sy->id, 'draft_id' => $draftA->id, 'user_id' => $this->admin->id]],
            ['finalize_draft', ['tenant_id' => $this->sy->id, 'draft_id' => $draftB->id, 'user_id' => $this->admin->id]],
        ], column: 'tenant_id');

        foreach ($results as $result) {
            $this->assertTrue($result['ok'], 'Kedua pencatat harus sukses, tidak ada yang jadi korban deadlock: '.json_encode($result));
        }

        $numbers = Asset::query()->orderBy('asset_number')->pluck('asset_number')->all();
        $this->assertCount(2, $numbers);
        $this->assertSame(2, count(array_unique($numbers)));
        $this->assertSame(3, AssetNumberCounter::query()->sole()->last_number);
    }

    /**
     * M2 -- draft YANG SAMA difinalkan dua proses bersamaan: tepat satu aset
     * terbuat, proses lain gagal terkendali (bukan galat database).
     *
     * Titik tahan: induk mengunci baris Divisi (dirujuk kunci asing
     * `assets.division_id`, jadi INSERT aset menunggu kunci bersama). Kedua
     * anak sudah memuat draft yang sama sebelum tertahan; anak pertama
     * memegang kunci DRAFT lalu menunggu kunci baris Divisi, anak kedua
     * tertahan di kunci draft (bukan penghitung: berkat F-1 anak kedua tidak
     * pernah menyentuh penghitung). Sesudah dilepas anak pertama commit, anak
     * kedua membaca ulang draft, menemukannya sudah tiada, lalu ditolak.
     */
    public function test_m2_the_same_draft_finalized_by_two_processes_creates_exactly_one_asset(): void
    {
        $item = $this->makeItem();
        $room = $this->makeRoom();
        $draft = $this->makeDraft($item, $room);

        $params = ['tenant_id' => $this->sy->id, 'draft_id' => $draft->id, 'user_id' => $this->admin->id];
        $results = $this->raceBehindRowLock('divisions', $this->division()->id, [['finalize_draft', $params], ['finalize_draft', $params]]);
        $succeeded = array_values(array_filter($results, fn (array $r): bool => $r['ok']));
        $failed = array_values(array_filter($results, fn (array $r): bool => ! $r['ok']));

        $this->assertSame(
            1,
            Asset::query()->count(),
            'Satu draft hanya boleh menjadi satu aset (F-1). Hasil anak: '.json_encode($results),
        );
        $this->assertCount(1, $succeeded, 'Tepat satu proses sukses. Hasil anak: '.json_encode($results));
        $this->assertCount(1, $failed, 'Proses kedua harus gagal terkendali. Hasil anak: '.json_encode($results));
        $this->assertNotSame(QueryException::class, $failed[0]['exception']['class'], 'Gagal harus terkendali, bukan galat database (mis. deadlock): '.json_encode($failed[0]));
        $this->assertSame(1, AssetNumberCounter::query()->sole()->last_number, 'Penghitung hanya naik sekali.');
        $this->assertSame(0, AssetDraft::query()->count());
    }
}
