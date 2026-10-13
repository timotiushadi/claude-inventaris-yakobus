<?php

namespace Tests\Feature\Concurrency;

use App\Enums\AcquisitionSource;
use App\Exceptions\AssetDraftException;
use App\Exceptions\InterTenantGrantException;
use App\Models\Asset;
use App\Models\AssetDraft;
use App\Models\Division;
use App\Models\InterTenantTransfer;
use App\Models\Location;
use App\Models\MasterItem;
use App\Models\Tenant;
use App\Support\Assets\AssetFinalizer;
use App\Support\Assets\AssetNumberIssuer;
use App\Support\Tenancy\TenantContext;
use App\Support\Transfers\GrantDocumentFiles;
use App\Support\Transfers\InterTenantGrantor;
use App\Support\Transfers\InterTenantGrantReceiver;
use App\Support\Transfers\InterTenantTransferLedger;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Tests\Concerns\BuildsConcurrencyWorld;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\Concerns\RunsConcurrentWorker;
use Tests\Support\ConcurrencyActions;
use Tests\TestCase;

/**
 * Checkpoint 5.6b tahap B3 (ADR-0012, G-171, G-97): Terima Hibah di SISI TUJUAN dari proses PHP terpisah ke satu
 * MySQL sungguhan (M50 dst.). Urutan kunci sisi tujuan: Buku (X lewat kunci utama) -> draft (X) -> penghitung nomor
 * tujuan (X) -> INSERT aset -> langkah -> UPDATE Buku -> DELETE draft; buka draft: Buku -> INSERT draft; buang draft:
 * Buku -> draft. Tiap hasil diperiksa terhadap isi database.
 */
#[Group('mysql')]
class GrantReceiverConcurrencyTest extends TestCase
{
    use BuildsConcurrencyWorld, RequiresMySqlTestDatabase, RunsConcurrentWorker;

    private const ACQUISITION_MIGRATION = 'database/migrations/2026_10_13_010001_change_acquisition_source_to_string_on_assets_table.php';

    private const DRAFT_MIGRATION = 'database/migrations/2026_10_13_010002_add_grant_transfer_id_to_asset_drafts_table.php';

    /**
     * Berkas BA yang dibuat test di disk `local` sungguhan (proses anak tidak berbagi Storage::fake).
     *
     * @var list<string>
     */
    private array $createdFiles = [];

    /** @var array{0: MasterItem, 1: Location, 2: Division}|null */
    private ?array $jpWorld = null;

    protected function tearDown(): void
    {
        foreach ($this->createdFiles as $path) {
            Storage::disk(GrantDocumentFiles::DISK)->delete($path);
        }

        parent::tearDown();
    }

    private function jp(): Tenant
    {
        return Tenant::query()->where('code', 'JP')->firstOrFail();
    }

    private function inTenant(Tenant $tenant): void
    {
        app(TenantContext::class)->set($tenant, remember: false);
    }

    /**
     * Jenis Barang, Ruangan, dan Divisi milik tenant TUJUAN (petugas tujuan memilih sendiri).
     *
     * @return array{0: MasterItem, 1: Location, 2: Division}
     */
    private function jpWorld(): array
    {
        if ($this->jpWorld === null) {
            $this->inTenant($this->jp());
            $item = MasterItem::factory()->create(['tenant_id' => $this->jp()->id, 'master_category_id' => $this->seededSubcategory()->id, 'name' => 'Kursi JP '.Str::random(4)]);
            $this->jpWorld = [$item, $this->makeRoom(), $this->division()];
            app(AssetNumberIssuer::class)->prepare($this->seededSubcategory()->parent);
            $this->inTenant($this->sy);
        }

        return $this->jpWorld;
    }

    private function documentFor(InterTenantTransfer $transfer): string
    {
        $path = 'grants/'.$transfer->from_tenant_id.'/'.$transfer->id.'-'.Str::uuid7().'.pdf';
        Storage::disk(GrantDocumentFiles::DISK)->put($path, 'ba');
        $this->createdFiles[] = $path;

        return $path;
    }

    /**
     * Hibah SY -> JP yang SUDAH Ditutup di Asal lewat Grantor sungguhan (di-commit).
     *
     * @param  array<string, mixed>  $assetOverrides
     */
    private function closedGrant(array $assetOverrides = []): InterTenantTransfer
    {
        $this->inTenant($this->sy);
        $asset = $this->makeAsset($assetOverrides);
        $grantor = app(InterTenantGrantor::class);
        $transfer = $grantor->request($asset, $this->jp(), $this->admin);

        return $grantor->closeAtOrigin($transfer, 'BA/'.Str::random(5), $this->documentFor($transfer), $this->admin);
    }

    /**
     * Draft penerima yang sudah dibuka (lewat penerima sungguhan) dan diisi lengkap oleh petugas tujuan.
     */
    private function readyGrantDraft(InterTenantTransfer $grant): AssetDraft
    {
        [$item, $room, $division] = $this->jpWorld();
        $this->inTenant($this->jp());

        $draft = app(InterTenantGrantReceiver::class)->openDraft($grant, $this->admin);
        $draft->forceFill(['master_item_id' => $item->id, 'payload' => [
            ...$draft->payload,
            'master_item_id' => $item->id,
            'brand' => 'Chitose',
            'location_id' => $room->id,
            'division_id' => $division->id,
            'unit_type' => Asset::UNIT_BENDA_SENDIRI,
            'custom_fields' => [],
            'photos' => [],
        ]])->save();

        $this->inTenant($this->sy);

        return $draft;
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function openJob(InterTenantTransfer $grant): array
    {
        return ['grant_open_draft', ['tenant_id' => $this->jp()->id, 'transfer_id' => $grant->id, 'user_id' => $this->admin->id]];
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function finalizeJob(AssetDraft $draft): array
    {
        return ['finalize_draft', ['tenant_id' => $this->jp()->id, 'draft_id' => $draft->id, 'user_id' => $this->admin->id]];
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function discardJob(AssetDraft $draft): array
    {
        return ['grant_discard_draft', ['tenant_id' => $this->jp()->id, 'draft_id' => $draft->id]];
    }

    /**
     * @param  list<array<string, mixed>>  $results
     */
    private function assertNoDeadlock(array $results): void
    {
        foreach ($results as $result) {
            $this->assertNotSame('40001', $result['exception']['sql_state'] ?? null, 'Deadlock (1213) tidak boleh terjadi: '.json_encode($results));
        }
    }

    /**
     * @return list<string>
     */
    private function stepsOf(string $transferId): array
    {
        return DB::table('inter_tenant_transfer_steps')->where('inter_tenant_transfer_id', $transferId)->pluck('step')->sort()->values()->all();
    }

    private function ledgerRow(InterTenantTransfer $grant): object
    {
        return DB::table('inter_tenant_transfers')->where('id', $grant->id)->first();
    }

    private function counterTotal(): int
    {
        return (int) DB::table('asset_number_counters')->where('tenant_id', $this->jp()->id)->sum('last_number');
    }

    /**
     * M50 -- dua penerima menekan Terima bersamaan: keduanya sudah memuat Buku (basi) lalu tertahan di kunci
     * baris Buku. Tepat SATU draft; keduanya berhasil dan mendapat draft yang SAMA; `to_draft_id` menunjuk draft
     * itu; tanpa 1213.
     */
    public function test_m50_two_receivers_pressing_receive_together_share_one_draft(): void
    {
        $grant = $this->closedGrant();

        $results = $this->raceBehindRowLock('inter_tenant_transfers', $grant->id, [$this->openJob($grant), $this->openJob($grant)]);

        $this->assertNoDeadlock($results);
        $this->assertTrue($results[0]['ok'], json_encode($results));
        $this->assertTrue($results[1]['ok'], json_encode($results));
        $this->assertSame($results[0]['data']['draft_id'], $results[1]['data']['draft_id']);
        $this->assertSame(1, $this->rowCount('asset_drafts'));
        $this->assertSame($results[0]['data']['draft_id'], $this->ledgerRow($grant)->to_draft_id);
        $this->assertSame($grant->id, DB::table('asset_drafts')->value('grant_transfer_id'));
        $this->assertSame('ditutup_di_asal', $this->ledgerRow($grant)->status);
    }

    /**
     * M51 -- dua finalisasi draft hibah YANG SAMA bersamaan (penahan memegang baris draft): tepat satu aset dan
     * satu pasang langkah; yang kalah `already_finalized` (draft sudah tiada). Nomor tujuan terpakai satu.
     */
    public function test_m51_two_finalizations_of_the_same_grant_draft_make_one_asset_and_one_step_pair(): void
    {
        $grant = $this->closedGrant();
        $draft = $this->readyGrantDraft($grant);

        $results = $this->raceBehindRowLock('asset_drafts', $draft->id, [$this->finalizeJob($draft), $this->finalizeJob($draft)]);

        $this->assertNoDeadlock($results);
        $this->assertCount(1, array_filter($results, fn (array $r): bool => $r['ok']), json_encode($results));
        $loser = collect($results)->firstWhere('ok', false);
        $this->assertSame(AssetDraftException::REASON_ALREADY_FINALIZED, $loser['exception']['reason'], json_encode($results));

        $this->assertSame(1, $this->rowCount('assets', 'acquisition_source', 'hibah_antar_tenant'));
        $row = $this->ledgerRow($grant);
        $this->assertSame('selesai', $row->status);
        $this->assertNotNull($row->to_asset_id);
        $this->assertNull($row->to_draft_id);
        $this->assertSame(['diajukan', 'ditutup_di_asal', 'selesai', 'terbit_di_tujuan'], $this->stepsOf($grant->id));
        $this->assertSame(0, $this->rowCount('asset_drafts'));
        $this->assertSame(1, $this->counterTotal());
        $this->assertSame($this->jp()->id, DB::table('assets')->where('id', $row->to_asset_id)->value('tenant_id'));
    }

    /**
     * M52 -- buang draft lawan finalisasi (penahan memegang baris draft). Kedua jalur memegang Buku lebih dulu,
     * jadi tidak ada siklus: (a) buang menang -> finalisasi `already_finalized`, tidak ada aset, `to_draft_id`
     * kosong, Buku tetap Ditutup di Asal; (b) finalisasi menang -> buang tidak berbuat apa-apa, Buku Selesai.
     */
    public function test_m52_discarding_a_grant_draft_against_a_finalization_never_deadlocks(): void
    {
        $a = $this->closedGrant();
        $draftA = $this->readyGrantDraft($a);
        $results = $this->raceBehindRowLock('asset_drafts', $draftA->id, [$this->discardJob($draftA), $this->finalizeJob($draftA)]);

        $this->assertNoDeadlock($results);
        $this->assertTrue($results[0]['ok'], json_encode($results));
        $this->assertFalse($results[1]['ok'], json_encode($results));
        $this->assertSame(AssetDraftException::REASON_ALREADY_FINALIZED, $results[1]['exception']['reason']);
        $rowA = $this->ledgerRow($a);
        $this->assertSame('ditutup_di_asal', $rowA->status);
        $this->assertNull($rowA->to_draft_id);
        $this->assertSame(0, $this->rowCount('assets', 'acquisition_source', 'hibah_antar_tenant'));
        $this->assertSame(0, $this->counterTotal());

        $b = $this->closedGrant();
        $draftB = $this->readyGrantDraft($b);
        $results = $this->raceBehindRowLock('asset_drafts', $draftB->id, [$this->finalizeJob($draftB), $this->discardJob($draftB)]);

        $this->assertNoDeadlock($results);
        $this->assertTrue($results[0]['ok'], json_encode($results));
        $this->assertTrue($results[1]['ok'], json_encode($results));
        $rowB = $this->ledgerRow($b);
        $this->assertSame('selesai', $rowB->status);
        $this->assertNull($rowB->to_draft_id);
        $this->assertNotNull($rowB->to_asset_id);
        $this->assertSame(1, $this->rowCount('assets', 'acquisition_source', 'hibah_antar_tenant'));
    }

    /**
     * M53 -- finalisasi hibah lawan finalisasi biasa di Kategori Induk yang sama: keduanya tertahan di baris
     * penghitung nomor tujuan yang sama. Nomor berurutan tanpa celah dan tanpa 1213.
     */
    public function test_m53_a_grant_finalization_and_an_ordinary_one_in_the_same_category_get_gapless_numbers(): void
    {
        $grant = $this->closedGrant();
        $grantDraft = $this->readyGrantDraft($grant);

        [$item, $room] = $this->jpWorld();
        $this->inTenant($this->jp());
        $ordinary = $this->makeDraft($item, $room);
        $counter = DB::table('asset_number_counters')->where('tenant_id', $this->jp()->id)->first();
        $this->inTenant($this->sy);

        $results = $this->raceBehindRowLock('asset_number_counters', $counter->id, [$this->finalizeJob($grantDraft), $this->finalizeJob($ordinary)]);

        $this->assertNoDeadlock($results);
        $this->assertTrue($results[0]['ok'], json_encode($results));
        $this->assertTrue($results[1]['ok'], json_encode($results));
        $this->assertSame(2, $this->counterTotal());

        $sequences = DB::table('assets')->where('tenant_id', $this->jp()->id)->pluck('asset_number')
            ->map(fn (string $number): int => (int) explode('-', $number)[2])->sort()->values()->all();
        $this->assertSame([1, 2], $sequences);
        $this->assertSame(2, $this->rowCount('assets', 'tenant_id', $this->jp()->id));
    }

    /**
     * M54a -- UNIQUE `to_asset_id` sebagai penjaga TERAKHIR: penahan menuliskan aset hasil ke catatan A tanpa
     * commit; UPDATE mentah catatan B ke aset yang sama tertahan di indeks unik lalu gagal 23000 dengan nama indeks
     * yang dikenali {@see InterTenantTransferLedger::isToAssetUniqueViolation()}. Kontrol: penahan ROLLBACK -> berhasil.
     */
    public function test_m54a_the_unique_to_asset_index_is_the_last_guard_and_a_rollback_releases_it(): void
    {
        $a = $this->closedGrant();
        $b = $this->closedGrant();
        $this->inTenant($this->jp());
        $target = $this->makeAsset(['tenant_id' => $this->jp()->id]);
        $this->inTenant($this->sy);

        $holder = $this->extraConnection('mysql_holder');
        $holder->beginTransaction();
        $holder->table('inter_tenant_transfers')->where('id', $a->id)->update(['to_asset_id' => $target->id]);

        try {
            $handle = $this->startWorker('raw_set_to_asset', ['transfer_id' => $b->id, 'asset_id' => $target->id]);
            $this->waitUntilBlocked(1, 15);
        } finally {
            $holder->commit();
        }

        $result = $this->collectWorker($handle);

        $this->assertFalse($result['ok'], json_encode($result));
        $this->assertSame('23000', $result['exception']['sql_state']);
        $this->assertStringContainsString('inter_tenant_transfers.itt_to_asset_id_unique', $result['exception']['message']);
        $this->assertTrue(InterTenantTransferLedger::isToAssetUniqueViolation($this->asUnique($result['exception']['message'])));
        $this->assertNull($this->ledgerRow($b)->to_asset_id);

        // Kontrol: dengan penahan ROLLBACK, UPDATE yang tertahan berhasil.
        DB::table('inter_tenant_transfers')->where('id', $a->id)->update(['to_asset_id' => null]);
        $holder->beginTransaction();
        $holder->table('inter_tenant_transfers')->where('id', $a->id)->update(['to_asset_id' => $target->id]);

        try {
            $handle = $this->startWorker('raw_set_to_asset', ['transfer_id' => $b->id, 'asset_id' => $target->id]);
            $this->waitUntilBlocked(1, 15);
        } finally {
            $holder->rollBack();
        }

        $control = $this->collectWorker($handle);

        $this->assertTrue($control['ok'], json_encode($control));
        $this->assertSame($target->id, $this->ledgerRow($b)->to_asset_id);
    }

    /**
     * M54b -- UNIQUE (catatan, langkah) pada langkah `terbit_di_tujuan` sebagai penjaga TERAKHIR, pola M54a.
     */
    public function test_m54b_the_unique_receipt_step_index_is_the_last_guard_and_a_rollback_releases_it(): void
    {
        $grant = $this->closedGrant();
        $params = ['transfer_id' => $grant->id, 'user_id' => $this->admin->id];

        $holder = $this->extraConnection('mysql_holder');
        $holder->beginTransaction();
        $holder->table('inter_tenant_transfer_steps')->insert(ConcurrencyActions::rawReceiptStepRow((string) Str::uuid7(), $params));

        try {
            $handle = $this->startWorker('raw_insert_receipt_step', $params);
            $this->waitUntilBlocked(1, 15);
        } finally {
            $holder->commit();
        }

        $result = $this->collectWorker($handle);

        $this->assertFalse($result['ok'], json_encode($result));
        $this->assertSame('23000', $result['exception']['sql_state']);
        $this->assertStringContainsString('itt_steps_transfer_step_unique', $result['exception']['message']);
        $this->assertTrue(InterTenantTransferLedger::isStepUniqueViolation($this->asUnique($result['exception']['message'])));
        $this->assertSame(1, $this->rowCount('inter_tenant_transfer_steps', 'step', 'terbit_di_tujuan'));

        // Kontrol: dengan penahan ROLLBACK, INSERT yang tertahan berhasil.
        DB::table('inter_tenant_transfer_steps')->where('step', 'terbit_di_tujuan')->delete();
        $holder->beginTransaction();
        $holder->table('inter_tenant_transfer_steps')->insert(ConcurrencyActions::rawReceiptStepRow((string) Str::uuid7(), $params));

        try {
            $handle = $this->startWorker('raw_insert_receipt_step', $params);
            $this->waitUntilBlocked(1, 15);
        } finally {
            $holder->rollBack();
        }

        $control = $this->collectWorker($handle);

        $this->assertTrue($control['ok'], json_encode($control));
        $this->assertSame(1, $this->rowCount('inter_tenant_transfer_steps', 'step', 'terbit_di_tujuan'));
    }

    private function asUnique(string $message): UniqueConstraintViolationException
    {
        return new UniqueConstraintViolationException('mysql', 'sql', [], new RuntimeException($message));
    }

    /**
     * M55 -- finalisasi hibah yang gagal di tengah (langkah `terbit_di_tujuan` sudah ada, jadi penulisan langkah
     * menabrak UNIQUE SESUDAH aset baru disisipkan) dibatalkan seluruhnya di MySQL sungguhan: nomor mundur, tidak
     * ada aset, Buku tidak berubah, draft tetap, dan galatnya `grant_already_received` (bukan 500).
     */
    public function test_m55_a_failed_grant_finalization_rolls_back_the_asset_the_number_and_the_ledger(): void
    {
        $grant = $this->closedGrant();
        $draft = $this->readyGrantDraft($grant);
        DB::table('inter_tenant_transfer_steps')->insert(ConcurrencyActions::rawReceiptStepRow((string) Str::uuid7(), ['transfer_id' => $grant->id, 'user_id' => $this->admin->id]));
        $before = $this->ledgerRow($grant);
        $counterBefore = $this->counterTotal();

        $this->inTenant($this->jp());

        try {
            app(AssetFinalizer::class)->finalize($draft->fresh(), $this->admin->id);
            $this->fail('Finalisasi seharusnya gagal.');
        } catch (InterTenantGrantException $e) {
            $this->assertSame(InterTenantGrantException::REASON_ALREADY_RECEIVED, $e->reason);
        }

        $this->inTenant($this->sy);
        $this->assertSame(0, $this->rowCount('assets', 'acquisition_source', 'hibah_antar_tenant'));
        $this->assertSame($counterBefore, $this->counterTotal());
        $after = $this->ledgerRow($grant);
        $this->assertSame($before->status, $after->status);
        $this->assertSame($before->to_draft_id, $after->to_draft_id);
        $this->assertNull($after->to_asset_id);
        $this->assertSame(1, $this->rowCount('asset_drafts'));
        $this->assertSame(1, $this->rowCount('inter_tenant_transfer_steps', 'step', 'terbit_di_tujuan'));
        $this->assertSame(0, $this->rowCount('inter_tenant_transfer_steps', 'step', 'selesai'));
    }

    /**
     * M56 -- migrasi 5.6b di MySQL bersih, naik-turun dua kali: `acquisition_source` kembali ke ENUM dan ke
     * string(30) tanpa kehilangan nilai; `down()` MENOLAK selama masih ada aset `hibah_antar_tenant`;
     * `asset_drafts.grant_transfer_id` beserta UNIQUE-nya terbuang dan pulih, draft penerima terbuka dibuang dan
     * `to_draft_id` Buku dikosongkan (tidak Tertahan selamanya).
     */
    public function test_m56_the_5_6b_migrations_roll_back_and_forward_twice_without_losing_data(): void
    {
        $columnType = fn (): string => (string) DB::selectOne(
            "select COLUMN_TYPE as t from information_schema.COLUMNS where TABLE_SCHEMA = database() and TABLE_NAME = 'assets' and COLUMN_NAME = 'acquisition_source'",
        )->t;

        $this->assertStringStartsWith('varchar(30)', $columnType());
        $this->assertTrue(collect(Schema::getIndexes('asset_drafts'))->firstWhere('name', 'asset_drafts_grant_transfer_unique')['unique'] ?? false);

        $purchase = $this->makeAsset();
        $donation = $this->makeAsset(['acquisition_source' => AcquisitionSource::Donasi]);
        $granted = $this->makeAsset(['acquisition_source' => AcquisitionSource::HibahAntarTenant]);
        $grant = $this->closedGrant();
        $draft = $this->readyGrantDraft($grant);
        $this->assertSame($draft->id, $this->ledgerRow($grant)->to_draft_id);

        // Draft penerima turun lebih dulu: draft dibuang, Buku tidak lagi menunggu draft yang hilang.
        $this->assertSame(0, Artisan::call('migrate:rollback', ['--path' => self::DRAFT_MIGRATION, '--force' => true]));
        $this->assertFalse(Schema::hasColumn('asset_drafts', 'grant_transfer_id'));
        $this->assertSame(0, $this->rowCount('asset_drafts'));
        $this->assertNull($this->ledgerRow($grant)->to_draft_id);
        $this->assertSame('ditutup_di_asal', $this->ledgerRow($grant)->status);

        // Aset hibah masih ada: rollback DITOLAK dan tidak mengubah apa pun.
        try {
            Artisan::call('migrate:rollback', ['--path' => self::ACQUISITION_MIGRATION, '--force' => true]);
            $this->fail('Rollback seharusnya ditolak selama ada aset hibah.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('hibah_antar_tenant', $e->getMessage());
        }

        $this->assertStringStartsWith('varchar(30)', $columnType());
        $this->assertSame('hibah_antar_tenant', DB::table('assets')->where('id', $granted->id)->value('acquisition_source'));

        // Setelah tidak ada aset hibah, ENUM lama kembali dan nilai lama utuh; lalu naik-turun kedua kali.
        DB::table('assets')->where('id', $granted->id)->update(['acquisition_source' => 'pembelian']);

        for ($round = 1; $round <= 2; $round++) {
            $this->assertSame(0, Artisan::call('migrate:rollback', ['--path' => self::ACQUISITION_MIGRATION, '--force' => true]), "rollback ke-{$round}");
            $this->assertStringStartsWith("enum('pembelian','donasi')", $columnType());
            $this->assertSame('pembelian', DB::table('assets')->where('id', $purchase->id)->value('acquisition_source'));
            $this->assertSame('donasi', DB::table('assets')->where('id', $donation->id)->value('acquisition_source'));

            $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), "migrate ke-{$round}");
            $this->assertStringStartsWith('varchar(30)', $columnType());
            $this->assertSame('donasi', DB::table('assets')->where('id', $donation->id)->value('acquisition_source'));
            $this->assertTrue(Schema::hasColumn('asset_drafts', 'grant_transfer_id'));

            DB::table('assets')->where('id', $granted->id)->update(['acquisition_source' => 'hibah_antar_tenant']);
            $this->assertSame('hibah_antar_tenant', DB::table('assets')->where('id', $granted->id)->value('acquisition_source'));
            DB::table('assets')->where('id', $granted->id)->update(['acquisition_source' => 'pembelian']);
        }

        // Sesudah naik lagi, UNIQUE `grant_transfer_id` tetap menjaga.
        [$item] = $this->jpWorld();
        $this->inTenant($this->jp());
        $first = app(InterTenantGrantReceiver::class)->openDraft($grant, $this->admin);
        $this->inTenant($this->sy);
        $this->assertSame($first->id, DB::table('asset_drafts')->value('id'));

        try {
            DB::table('asset_drafts')->insert([
                'id' => (string) Str::uuid7(), 'tenant_id' => $this->jp()->id, 'master_item_id' => $item->id, 'grant_transfer_id' => $grant->id,
                'payload' => '{}', 'created_by' => $this->admin->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->fail('UNIQUE harus kembali berlaku sesudah migrasi naik.');
        } catch (QueryException $e) {
            $this->assertSame('23000', (string) $e->getCode());
        }
    }

    /**
     * M57 -- finalisasi hibah lawan Admin yang mengubah baris master status Baik (penahan memegang baris status
     * itu): finalisasi mengambil kunci bersama baris status lewat kunci asing aset baru, penyunting meminta kunci
     * eksklusif. Keduanya selesai tanpa deadlock yang tak tertangani dan hasil akhirnya konsisten.
     */
    public function test_m57_a_grant_finalization_against_an_admin_status_edit_ends_without_an_unhandled_deadlock(): void
    {
        $grant = $this->closedGrant();
        $draft = $this->readyGrantDraft($grant);
        $baik = $this->statusOf('BAIK');
        $edit = ['edit_status', ['tenant_id' => $this->sy->id, 'status_id' => $baik->id, 'attributes' => ['name' => 'Baik Sekali']]];

        $results = $this->raceBehindRowLock('master_statuses', $baik->id, [$this->finalizeJob($draft), $edit]);

        $this->assertNoDeadlock($results);
        $this->assertTrue($results[0]['ok'], json_encode($results));
        $this->assertTrue($results[1]['ok'], json_encode($results));
        $row = $this->ledgerRow($grant);
        $this->assertSame('selesai', $row->status);
        $this->assertSame($baik->id, DB::table('assets')->where('id', $row->to_asset_id)->value('master_status_id'));

        if (! $results[1]['data']['process_failure']) {
            $this->assertSame('Baik Sekali', DB::table('master_statuses')->where('id', $baik->id)->value('name'));
        }
    }
}
