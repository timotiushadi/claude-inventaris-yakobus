<?php

namespace Tests\Feature\Integration;

use App\Exceptions\AssetLoanException;
use App\Exceptions\AssetTransferException;
use App\Exceptions\InterTenantGrantException;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Asset;
use App\Models\AssetDraft;
use App\Models\AssetLoan;
use App\Models\AssetStatusHistory;
use App\Models\AssetTransfer;
use App\Models\Borrower;
use App\Models\InterTenantTransfer;
use App\Models\Location;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TransferReason;
use App\Models\User;
use App\Models\UserTenantRole;
use App\Support\Assets\AssetLoanRecorder;
use App\Support\Assets\AssetMover;
use App\Support\Tenancy\PendingRoomDestination;
use App\Support\Tenancy\TenantContext;
use App\Support\Transfers\InterTenantGrantor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsIntegrationFlow;
use Tests\Concerns\LoadsDeferredInertiaProps;
use Tests\TestCase;

/**
 * Checkpoint 5.8a -- Integrasi Fase 5, bagian SQLite (ROADMAP §20C, pola 4.7a). Login sungguhan ->
 * SCR-A02 -> pintu HTTP, memakai matriks kewenangan yang benar-benar di-seed (`DatabaseSeeder`),
 * bukan role sintetis dan bukan `actingAs()`. TANPA kode produksi.
 *
 * Yang SENGAJA tidak ada di sini (5.8b): perilaku kunci baris MySQL (`lockForUpdate`), permintaan
 * bersamaan, dan klaim "bersamaan" apa pun (G-70). SQLite memori tidak menjalankan kunci baris.
 *
 * Waktu dibekukan pada 2026-10-15 10:00 WIB; keterlambatan lewat `travelTo`.
 */
class Fase5IntegrationTest extends TestCase
{
    use BuildsIntegrationFlow, LoadsDeferredInertiaProps, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootIntegrationWorld();
    }

    protected function tearDown(): void
    {
        $this->releaseIntegrationWorld();

        parent::tearDown();
    }

    // -- Perkakas ----------------------------------------------------------------

    private function reasonOf(Tenant $tenant): TransferReason
    {
        return TransferReason::query()->withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)->where('is_active', true)->whereNull('deleted_at')
            ->orderBy('name')->firstOrFail();
    }

    /**
     * Riwayat pemindahan aset menurut urutan resmi `Asset::transfers()` (terbaru di atas), dibalik
     * menjadi tertua dulu. TIDAK diurutkan ulang menurut `created_at` (waktu dibekukan: semua sama).
     *
     * @return list<AssetTransfer>
     */
    private function transferHistory(string $assetId): array
    {
        return $this->assetRow($assetId)->transfers()->withoutGlobalScopes()->get()->reverse()->values()->all();
    }

    /**
     * Lokasi aset harus konsisten dengan riwayat (Gate Fase 5 butir 2): baris pertama berasal dari
     * Ruangan awal, tiap `from` = `to` baris sebelumnya, `to` terakhir = `assets.location_id`, dan
     * riwayat lama adalah awalan riwayat baru (hanya-tambah, BR-20).
     *
     * @param  list<array<string, mixed>>  $before  atribut riwayat pada langkah sebelumnya
     * @return list<array<string, mixed>> atribut riwayat sekarang, untuk langkah berikutnya
     */
    private function assertLocationMatchesHistory(string $assetId, string $initialRoomId, array $before, string $step): array
    {
        $rows = $this->transferHistory($assetId);
        $expected = $initialRoomId;

        foreach ($rows as $index => $row) {
            $this->assertSame($expected, $row->from_location_id, "Rantai riwayat putus pada baris ke-{$index} setelah [{$step}].");
            $expected = $row->to_location_id;
        }

        $this->assertSame($expected, $this->assetRow($assetId)->location_id, "assets.location_id tidak sama dengan tujuan riwayat terakhir setelah [{$step}] (Gate Fase 5).");

        $attributes = array_map(fn (AssetTransfer $row): array => $row->getAttributes(), $rows);
        $this->assertGreaterThanOrEqual(count($before), count($attributes), "Baris riwayat berkurang setelah [{$step}].");
        $this->assertSame($before, array_slice($attributes, 0, count($before)), "Baris riwayat lama berubah setelah [{$step}] (BR-20).");

        return $attributes;
    }

    /**
     * @return list<AssetLoan>
     */
    private function loansOf(string $assetId): array
    {
        return AssetLoan::query()->withoutGlobalScopes()->where('asset_id', $assetId)->orderBy('id')->get()->all();
    }

    // =============================================================================
    // F5-T1 -- Alur penuh Inventaris SY: pindah -> koreksi -> massal -> pinjam -> kembali
    // =============================================================================

    public function test_f5_t1_inventaris_flow_keeps_location_consistent_with_history_and_loans_never_erase_history(): void
    {
        // Peminjam luar dibuat Admin (BR-148), lalu Inventaris mengerjakan sisanya.
        $admin = $this->userWithSeededRole('admin', [$this->sy]);
        $inventaris = $this->userWithSeededRole('inventaris', [$this->sy]);

        $this->signIn($admin, $this->sy);
        $this->post(route('master-data.borrowers.store'), [
            'name' => 'Pak Budi (Luar)', 'institution' => 'Komunitas Luar', 'phone' => '0812-0000', 'address' => 'Jl. Mawar 1',
        ])->assertSessionHasNoErrors();
        $borrower = Borrower::query()->withoutGlobalScopes()->where('tenant_id', $this->sy->id)->where('name', 'Pak Budi (Luar)')->sole();
        $this->assertNull($borrower->internal_tenant_id);
        $this->assertTrue($borrower->is_active);
        $this->signOut();

        $this->signIn($inventaris, $this->sy);

        $r1 = $this->roomOf($this->sy);
        $r2 = $this->newRoom($this->sy);
        $r3 = $this->newRoom($this->sy);
        $this->assertCount(3, array_unique([$r1->id, $r2->id, $r3->id]));
        $this->assertSame($r1->parent_id, $r2->parent_id);
        $this->assertSame($r1->parent_id, $r3->parent_id);

        $a = $this->recordAsset($this->sy, 'Kursi Lipat Besi', ['location_id' => $r1->id]);
        $b = $this->recordAsset($this->sy, 'Kursi Lipat Besi', ['location_id' => $r1->id]);
        $c = $this->recordAsset($this->sy, 'Kursi Lipat Besi', ['location_id' => $r1->id]);
        foreach ([$a, $b, $c] as $asset) {
            $this->assertSame($r1->id, $asset->location_id);
            $this->assertSame('BAIK', $asset->status->code);
        }
        $this->assertCount(3, array_unique([$a->asset_number, $b->asset_number, $c->asset_number]));

        $reason = $this->reasonOf($this->sy);
        $invariants = $this->invariantsOf($a->id);
        $history = $this->assertLocationMatchesHistory($a->id, $r1->id, [], 'awal');
        $this->assertSame([], $history);

        // 1. Pindah A ke R2 (expected_location_id = R1).
        $this->post(route('assets.transfers.store', $a->id), [
            'to_location_id' => $r2->id,
            'master_transfer_reason_id' => $reason->id,
            'expected_location_id' => $r1->id,
        ])->assertSessionHasNoErrors()->assertRedirect(route('assets.show', $a->id));
        $this->assertSame('success', session('inertia.flash_data.toast.type'));

        $this->assertSame($r2->id, $this->assetRow($a->id)->location_id);
        $rows = $this->transferHistory($a->id);
        $this->assertCount(1, $rows);
        $first = $rows[0];
        $this->assertSame('permanen', $first->kind->value);
        $this->assertSame([$r1->id, $r2->id, false], [$first->from_location_id, $first->to_location_id, $first->is_cancellation]);
        $this->assertSame($reason->id, $first->master_transfer_reason_id);
        $this->assertNull($first->transfer_batch_id);
        $this->assertSame($invariants, $this->invariantsOf($a->id), 'Pemindahan tidak boleh menyentuh nomor aset, nilai, atau Divisi.');
        $history = $this->assertLocationMatchesHistory($a->id, $r1->id, $history, 'pindah');

        // 2. Koreksi baris itu: lokasi kembali ke R1, baris asal tidak berubah.
        $this->post(route('assets.transfers.cancellation.store', [$a->id, $first->id]), [
            'master_transfer_reason_id' => $reason->id,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame($r1->id, $this->assetRow($a->id)->location_id);
        $rows = $this->transferHistory($a->id);
        $this->assertCount(2, $rows);
        $this->assertTrue($rows[1]->is_cancellation);
        $this->assertSame($first->id, $rows[1]->cancels_transfer_id);
        $this->assertSame([$r2->id, $r1->id], [$rows[1]->from_location_id, $rows[1]->to_location_id]);
        $this->assertSame($first->getAttributes(), $rows[0]->getAttributes(), 'Baris asal tidak boleh diubah oleh koreksi.');
        $this->assertSame($invariants, $this->invariantsOf($a->id));
        $history = $this->assertLocationMatchesHistory($a->id, $r1->id, $history, 'koreksi');

        // 3. Koreksi ulang: konflik already_cancelled (409), tidak ada baris baru.
        $this->postJson(route('assets.transfers.cancellation.store', [$a->id, $first->id]), [
            'master_transfer_reason_id' => $reason->id,
        ])->assertStatus(409)->assertJsonPath('reason', AssetTransferException::REASON_ALREADY_CANCELLED);
        $this->assertCount(2, $this->transferHistory($a->id));
        $history = $this->assertLocationMatchesHistory($a->id, $r1->id, $history, 'koreksi ulang');

        // 4. Pindah massal: A -> R3, B -> R2, C dengan expected_location_id basi (C ada di R1, bukan R2).
        $this->post(route('movements.bulk.store'), ['items' => [
            ['asset_id' => $a->id, 'to_location_id' => $r3->id, 'master_transfer_reason_id' => $reason->id, 'expected_location_id' => $r1->id],
            ['asset_id' => $b->id, 'to_location_id' => $r2->id, 'master_transfer_reason_id' => $reason->id, 'expected_location_id' => $r1->id],
            ['asset_id' => $c->id, 'to_location_id' => $r3->id, 'master_transfer_reason_id' => $reason->id, 'expected_location_id' => $r2->id],
        ]])->assertSessionHasNoErrors();

        $summary = session('inertia.flash_data.bulk_transfer_result');
        $this->assertIsArray($summary);
        $this->assertNotNull($summary['batch_id']);
        $movedIds = array_column($summary['moved'], 'asset_id');
        sort($movedIds, SORT_STRING);
        $expectedMoved = [$a->id, $b->id];
        sort($expectedMoved, SORT_STRING);
        $this->assertSame($expectedMoved, $movedIds);
        $this->assertCount(1, $summary['rejected']);
        $this->assertSame([$c->id, AssetTransferException::REASON_STALE_LOCATION], [$summary['rejected'][0]['asset_id'], $summary['rejected'][0]['reason']]);

        $massal = AssetTransfer::query()->withoutGlobalScopes()->where('kind', 'massal')->get();
        $this->assertCount(2, $massal);
        $this->assertSame([$summary['batch_id']], $massal->pluck('transfer_batch_id')->unique()->values()->all());
        $this->assertCount(0, $this->transferHistory($c->id), 'C ditolak: tidak ada baris baru.');
        $this->assertSame($r1->id, $this->assetRow($c->id)->location_id);
        $this->assertSame($r3->id, $this->assetRow($a->id)->location_id);
        $this->assertSame($r2->id, $this->assetRow($b->id)->location_id);
        $this->assertCount(3, $this->transferHistory($a->id));
        $history = $this->assertLocationMatchesHistory($a->id, $r1->id, $history, 'massal');
        $this->assertLocationMatchesHistory($b->id, $r1->id, [], 'massal B');
        $this->assertLocationMatchesHistory($c->id, $r1->id, [], 'massal C');
        $this->assertSame($invariants, $this->invariantsOf($a->id));

        // 5. Pinjam A (rencana kembali = hari ini + 3): lokasi tetap, riwayat pemindahan tidak bertambah.
        $this->post(route('assets.loans.store', $a->id), [
            'borrower_id' => $borrower->id,
            'loan_date' => '2026-10-15',
            'planned_return_date' => '2026-10-18',
            'note' => 'Untuk acara paroki',
        ])->assertSessionHasNoErrors()->assertRedirect(route('assets.show', $a->id));

        $this->assertTrue($this->assetRow($a->id)->is_on_loan);
        $loans = $this->loansOf($a->id);
        $this->assertCount(1, $loans);
        $this->assertNull($loans[0]->actual_return_date);
        $this->assertSame($r3->id, $this->assetRow($a->id)->location_id);
        $history = $this->assertLocationMatchesHistory($a->id, $r1->id, $history, 'pinjam');
        $this->assertCount(3, $history, 'Meminjam tidak menambah baris asset_transfers.');
        $this->assertSame($invariants, $this->invariantsOf($a->id));

        // 6. Selama dipinjam: pindah tunggal, pindah massal, dan hibah ditolak dengan alasan on_loan.
        $this->postJson(route('assets.transfers.store', $a->id), [
            'to_location_id' => $r2->id, 'master_transfer_reason_id' => $reason->id, 'expected_location_id' => $r3->id,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('asset')
            ->assertJsonPath('errors.asset.0', AssetTransferException::messageFor(AssetTransferException::REASON_ON_LOAN));

        $this->post(route('movements.bulk.store'), ['items' => [
            ['asset_id' => $a->id, 'to_location_id' => $r2->id, 'master_transfer_reason_id' => $reason->id, 'expected_location_id' => $r3->id],
        ]])->assertSessionHasNoErrors();
        $summary = session('inertia.flash_data.bulk_transfer_result');
        $this->assertSame([], $summary['moved']);
        $this->assertCount(1, $summary['rejected']);
        $this->assertSame([$a->id, AssetTransferException::REASON_ON_LOAN], [$summary['rejected'][0]['asset_id'], $summary['rejected'][0]['reason']]);

        $this->get(route('assets.grants.create', $a->id))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('assets/grants/create')
            ->where('grant_blocked_reason', InterTenantGrantException::messageFor(InterTenantGrantException::REASON_ON_LOAN)));

        $this->assertSame($r3->id, $this->assetRow($a->id)->location_id);
        $history = $this->assertLocationMatchesHistory($a->id, $r1->id, $history, 'penolakan saat dipinjam');

        // 7. Lima hari kemudian: peminjaman terlambat 2 hari (rencana kembali 18 Okt, hari ini 20 Okt).
        $this->travelTo(Carbon::parse('2026-10-20 03:00:00'));

        $this->getScreen(route('loans.index', ['state' => 'overdue']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('loans/index')
            ->where('loans.total', 1)
            ->where('loans.data.0.asset.id', $a->id)
            ->where('loans.data.0.state', 'overdue')
            ->where('loans.data.0.days_overdue', 2)
            ->where('overdue_count', 1));
        $this->getScreen(route('assets.index', ['condition' => 'on_loan_overdue']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('assets.total', 1)
            ->where('assets.data.0.id', $a->id)
            ->where('assets.data.0.loan_overdue', true));

        // 8. Kembalikan: peminjaman tetap tercatat (tidak dihapus), pengembalian terisi.
        $this->post(route('assets.loans.return.store', [$a->id, $loans[0]->id]), [
            'actual_return_date' => '2026-10-20',
            'returned_by_name' => 'Pak Budi',
            'return_condition_note' => 'Baik',
        ])->assertSessionHasNoErrors()->assertRedirect(route('assets.show', $a->id));

        $this->assertFalse($this->assetRow($a->id)->is_on_loan);
        $loans = $this->loansOf($a->id);
        $this->assertCount(1, $loans, 'Pengembalian tidak menghapus catatan peminjaman.');
        $returned = $loans[0];
        $this->assertSame('2026-10-20', $returned->actual_return_date->toDateString());
        $this->assertSame($inventaris->id, $returned->returned_by);
        $this->assertSame('Pak Budi', $returned->returned_by_name);
        $history = $this->assertLocationMatchesHistory($a->id, $r1->id, $history, 'kembali');
        $this->assertCount(3, $history);

        $feed = $this->props($this->getScreen(route('movements.index'))->assertOk())['movements'];
        $ofA = array_values(array_filter($feed['data'], fn (array $row): bool => $row['asset']['id'] === $a->id));
        $this->assertCount(4, $ofA);
        $types = array_count_values(array_column($ofA, 'type'));
        ksort($types);
        $this->assertSame(['loan' => 1, 'transfer' => 3], $types);
        $this->assertSame(5, $feed['total'], 'A: 3 pemindahan + 1 peminjaman; B: 1 pemindahan; C: tidak ada.');

        // 9. Kembalikan ulang: konflik already_returned, nilai pengembalian pertama tetap.
        $this->postJson(route('assets.loans.return.store', [$a->id, $returned->id]), [
            'actual_return_date' => '2026-10-20',
            'returned_by_name' => 'Orang Lain',
        ])->assertStatus(409)->assertJsonPath('reason', AssetLoanException::REASON_ALREADY_RETURNED);

        $again = $this->loansOf($a->id);
        $this->assertCount(1, $again);
        $this->assertSame('Pak Budi', $again[0]->returned_by_name);
        $this->assertSame($inventaris->id, $again[0]->returned_by);
        $this->assertSame($returned->getAttributes(), $again[0]->getAttributes());
        $this->assertSame($invariants, $this->invariantsOf($a->id));
        $this->assertSame($r3->id, $this->assetRow($a->id)->location_id);

        $this->assertSame($this->sy->id, session(TenantContext::SESSION_KEY));
        $this->assertInstanceOf(Asset::class, $this->assetRow($c->id));
    }

    // =============================================================================
    // F5-T2 -- Pinjam antar tenant: Buku dua sisi, sisi tujuan tidak membuka data aset (BR-145)
    // =============================================================================

    private const SECRET_ROOM = 'RUANG-RAHASIA-5F8A';

    private const SECRET_NOTE = 'CATATAN-RAHASIA-5F8A';

    /**
     * @param  array<string, mixed>  $row
     * @return list<string>
     */
    private function sortedKeys(array $row): array
    {
        $keys = array_keys($row);
        sort($keys);

        return $keys;
    }

    /**
     * @return list<string>
     */
    private function stepNames(InterTenantTransfer $transfer): array
    {
        return $transfer->steps->map(fn ($step): string => $step->step->value)->all();
    }

    public function test_f5_t2_loan_between_tenants_shows_each_side_only_its_own_view_and_never_leaks_to_the_destination(): void
    {
        $user = $this->userWithSeededRole('inventaris', [$this->sy, $this->jp]);
        $agUser = $this->userWithSeededRole('inventaris', [$this->ag]);

        $this->signIn($user, $this->sy);

        $secretRoom = $this->newRoom($this->sy, ['name' => self::SECRET_ROOM]);
        $asset = $this->recordAsset($this->sy, 'Kursi Lipat Besi', ['location_id' => $secretRoom->id]);
        $internal = Borrower::query()->withoutGlobalScopes()
            ->where('tenant_id', $this->sy->id)->where('name', 'Internal — Tenant JP')->sole();
        $this->assertSame($this->jp->id, $internal->internal_tenant_id);

        // 1. SY meminjamkan ke Peminjam Internal: satu catatan Buku, langkah [diajukan, berjalan].
        $this->post(route('assets.loans.store', $asset->id), [
            'borrower_id' => $internal->id,
            'loan_date' => '2026-10-15',
            'planned_return_date' => '2026-10-18',
            'note' => self::SECRET_NOTE,
        ])->assertSessionHasNoErrors()->assertRedirect(route('assets.show', $asset->id));

        $ledger = InterTenantTransfer::query()->withoutGlobalScopes()->sole();
        $this->assertSame('pinjam', $ledger->type->value);
        $this->assertSame('berjalan', $ledger->status->value);
        $this->assertSame(['diajukan', 'berjalan'], $this->stepNames($ledger));
        $this->assertSame('SY-BP-2026-0001', $ledger->transfer_number);
        $this->assertSame([$this->sy->id, $this->jp->id, $asset->id], [$ledger->from_tenant_id, $ledger->to_tenant_id, $ledger->from_asset_id]);

        // 2. Sisi asal (F11): 15 kunci baris, penanda rahasia TAMPIL.
        $origin = $this->getScreen(route('transfer-ledger.index'))->assertOk();
        $originPage = $this->props($origin);
        $this->assertSame(1, $originPage['transfers']['total']);
        $this->assertCount(1, $originPage['transfers']['data']);
        $row = $originPage['transfers']['data'][0];
        $this->assertSame([
            'asset_href', 'asset_number', 'backfilled', 'counterparty_code', 'direction', 'from_room_text', 'held', 'held_step',
            'id', 'item_description', 'note', 'status', 'steps', 'transfer_number', 'type',
        ], $this->sortedKeys($row));
        $this->assertCount(15, $row);
        $this->assertSame(['out', 'pinjam', 'berjalan', 'JP'], [$row['direction'], $row['type'], $row['status'], $row['counterparty_code']]);
        $this->assertCount(2, $row['steps']);
        foreach ($row['steps'] as $step) {
            $this->assertSame(['actor', 'occurred_at', 'step'], $this->sortedKeys($step));
        }
        $this->assertStringContainsString(self::SECRET_ROOM, $row['from_room_text']);
        // Catatan pinjam tinggal di asset_loans.note (F05 dan Detail Aset sisi asal); kolom `note` Buku tidak
        // diisi pencatat peminjaman, jadi penanda catatan dibuktikan tampil di F05 sisi asal.
        $originLoans = $this->props($this->getScreen(route('loans.index'))->assertOk())['loans']['data'];
        $this->assertCount(1, $originLoans);
        $this->assertSame(self::SECRET_NOTE, $originLoans[0]['note']);
        // Perilaku sekarang (catatan pinjam tidak masuk Buku), bukan keputusan; bila kelak dibawa ke Buku, test ini diubah secara sadar.
        $this->assertNull($row['note']);
        $this->assertSame($ledger->id, $row['id']);
        $this->assertSame(route('assets.show', $asset->id, absolute: false), $row['asset_href']);

        // 3. Sisi tujuan (JP): 10 kunci, tanpa ruangan/catatan/id/pelaku/tautan aset.
        $this->selectTenant($this->jp);
        $destination = $this->getScreen(route('transfer-ledger.index'))->assertOk();
        $destinationPage = $this->props($destination);
        $this->assertSame(1, $destinationPage['transfers']['total']);
        $this->assertCount(1, $destinationPage['transfers']['data']);
        $incoming = $destinationPage['transfers']['data'][0];
        $this->assertSame([
            'asset_number', 'counterparty_code', 'direction', 'held', 'held_step', 'item_description', 'status', 'steps', 'transfer_number', 'type',
        ], $this->sortedKeys($incoming));
        $this->assertCount(10, $incoming);
        $this->assertSame(['in', 'pinjam', 'berjalan', 'SY'], [$incoming['direction'], $incoming['type'], $incoming['status'], $incoming['counterparty_code']]);
        $this->assertSame($ledger->transfer_number, $incoming['transfer_number']);
        $this->assertCount(2, $incoming['steps']);
        foreach ($incoming['steps'] as $step) {
            $this->assertSame(['occurred_at', 'step'], $this->sortedKeys($step));
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $step['occurred_at']);
        }

        // Hanya objek halaman Inertia (props); badan HTML tidak dipakai karena SSR dev server (bila menyala) dapat menjawab dari tenant lain.
        $serialized = json_encode($destination->viewData('page'), JSON_THROW_ON_ERROR);
        foreach ([self::SECRET_ROOM, self::SECRET_NOTE, $asset->id, $ledger->id] as $secret) {
            $this->assertStringNotContainsString($secret, $serialized, "Sisi tujuan membocorkan [{$secret}] (BR-145).");
        }

        $this->get(route('assets.show', $asset->id))->assertNotFound();
        $this->get(route('scan.assets.show', $asset->id))->assertNotFound();

        // Scan nomor aset SY dari JP identik dengan nomor yang tidak ada.
        $kode = $this->seededSub()->parent->code;
        $missing = $this->post(route('scan.resolve'), ['code' => "SY-{$kode}-999999-".$this->acquisitionYear()])->assertSessionHasErrors('code');
        $missingMessage = session('errors')->get('code');
        $leaky = $this->post(route('scan.resolve'), ['code' => $asset->asset_number])->assertSessionHasErrors('code');
        $this->assertSame($missing->getStatusCode(), $leaky->getStatusCode());
        $this->assertSame($missing->headers->get('Location'), $leaky->headers->get('Location'));
        $this->assertSame($missingMessage, session('errors')->get('code'));
        $leaky->assertRedirect(route('scan.index'));

        $this->getScreen(route('loans.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('loans/index')->where('loans.total', 0)->where('has_any', false));

        // 4. Tenant ketiga (AG) tidak melihat apa pun.
        $this->signOut();
        $this->signIn($agUser, $this->ag);
        $this->getScreen(route('transfer-ledger.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('transfer-ledger/index')
            ->where('transfers.total', 0)
            ->where('held_count', 0)
            ->where('has_any', false));

        // 5. SY mengembalikan: [diajukan, berjalan, dikembalikan, selesai]; JP melihat selesai.
        $this->signOut();
        $this->signIn($user, $this->sy);
        $loan = $this->loansOf($asset->id)[0];
        $this->post(route('assets.loans.return.store', [$asset->id, $loan->id]), [
            'actual_return_date' => '2026-10-15',
            'returned_by_name' => 'Petugas JP',
        ])->assertSessionHasNoErrors()->assertRedirect(route('assets.show', $asset->id));

        $ledger = InterTenantTransfer::query()->withoutGlobalScopes()->sole();
        $this->assertSame('selesai', $ledger->status->value);
        $this->assertSame(['diajukan', 'berjalan', 'dikembalikan', 'selesai'], $this->stepNames($ledger));
        $originRow = $this->props($this->getScreen(route('transfer-ledger.index'))->assertOk())['transfers']['data'][0];
        $this->assertSame('selesai', $originRow['status']);
        $this->assertSame(['diajukan', 'berjalan', 'dikembalikan', 'selesai'], array_column($originRow['steps'], 'step'));

        $this->selectTenant($this->jp);
        $destinationRows = $this->props($this->getScreen(route('transfer-ledger.index'))->assertOk())['transfers']['data'];
        $this->assertCount(1, $destinationRows);
        $this->assertSame('selesai', $destinationRows[0]['status']);
        $this->assertCount(1, $this->loansOf($asset->id), 'Pengembalian tidak menghapus catatan peminjaman.');
    }

    // =============================================================================
    // F5-T3 -- Hibah penuh SY -> JP: dari pengajuan sampai aset baru di tujuan
    // =============================================================================

    public function test_f5_t3_full_grant_from_sy_to_jp_creates_a_new_asset_with_the_original_values_and_isolates_both_sides(): void
    {
        $user = $this->userWithRolesIn(['admin' => $this->sy, 'inventaris' => $this->jp]);
        $this->signIn($user, $this->sy);

        $r1 = $this->roomOf($this->sy);
        $r2 = $this->newRoom($this->sy, ['name' => 'Ruang Tujuan Pindah']);
        $reason = $this->reasonOf($this->sy);
        $asset = $this->recordAsset($this->sy, 'Kursi Lipat Besi', ['location_id' => $r1->id]);
        $this->assertSame(0, Asset::query()->withoutGlobalScopes()->where('tenant_id', $this->jp->id)->count(), 'JP belum punya aset.');
        $this->post(route('master-data.borrowers.store'), [
            'name' => 'Pak Budi (Luar)', 'institution' => 'Komunitas Luar', 'phone' => '0812-0000', 'address' => 'Jl. Mawar 1',
        ])->assertSessionHasNoErrors();
        $borrower = Borrower::query()->withoutGlobalScopes()->where('tenant_id', $this->sy->id)->where('name', 'Pak Budi (Luar)')->sole();

        // 1. Ajukan hibah ke JP: satu catatan Buku Diajukan; kondisi "dalam proses" di Daftar dan Detail; status tetap Baik.
        $this->post(route('assets.grants.store', $asset->id), ['to_tenant_id' => $this->jp->id])
            ->assertSessionHasNoErrors();
        $grant = InterTenantTransfer::query()->withoutGlobalScopes()->sole();
        $this->assertSame(['hibah', 'diajukan'], [$grant->type->value, $grant->status->value]);
        $this->assertSame([$this->sy->id, $this->jp->id, $asset->id], [$grant->from_tenant_id, $grant->to_tenant_id, $grant->from_asset_id]);
        $this->get(route('assets.grants.create', $asset->id))->assertOk(); // halaman masih terbuka, tetapi pengajuan kedua ditolak persis di bawah.
        $this->postJson(route('assets.grants.store', $asset->id), ['to_tenant_id' => $this->jp->id])
            ->assertStatus(409)->assertJsonPath('reason', InterTenantGrantException::REASON_GRANT_ALREADY_OPEN);
        $this->assertSame(1, InterTenantTransfer::query()->withoutGlobalScopes()->where('type', 'hibah')->count(), 'Satu aset paling banyak satu hibah aktif (G-172).');

        $this->getScreen(route('assets.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('assets.total', 1)
            ->where('assets.data.0.id', $asset->id)
            ->where('assets.data.0.conditions.grant_in_process', true)
            ->where('assets.data.0.status.name', 'Baik'));
        $detail = $this->props($this->get(route('assets.show', $asset->id))->assertOk());
        $this->assertTrue($detail['conditions']['grant_in_process']);
        $this->assertSame('BAIK', $this->assetRow($asset->id)->status->code);

        // 2. Selama Diajukan, aset boleh dipindah (G-171 butir 8).
        $this->post(route('assets.transfers.store', $asset->id), [
            'to_location_id' => $r2->id, 'master_transfer_reason_id' => $reason->id, 'expected_location_id' => $r1->id,
        ])->assertSessionHasNoErrors()->assertRedirect(route('assets.show', $asset->id));
        $this->assertSame($r2->id, $this->assetRow($asset->id)->location_id);

        // 3. Unggah BA final: status DIHIBAHKAN, Buku ditutup di asal dengan Ruangan BARU, kondisi tetap.
        $statusRowsBefore = AssetStatusHistory::query()->withoutGlobalScopes()->where('asset_id', $asset->id)->count();
        $this->post(route('grants.document.store', $grant->id), [
            'ba_number' => 'BA/001/2026',
            'document' => UploadedFile::fake()->create('ba.pdf', 100, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        $this->assertSame('DIHIBAHKAN', $this->assetRow($asset->id)->status->code);
        $this->assertSame($statusRowsBefore + 1, AssetStatusHistory::query()->withoutGlobalScopes()->where('asset_id', $asset->id)->count());
        $grant = $grant->fresh();
        $this->assertSame('ditutup_di_asal', $grant->status->value);
        $this->assertSame($this->roomText($r2), $grant->from_room_text, 'Potret ruangan asal memuat Ruangan BARU (hasil pemindahan saat Diajukan).');
        $this->assertNotSame($this->roomText($r1), $grant->from_room_text);
        $this->assertTrue($this->props($this->get(route('assets.show', $asset->id))->assertOk())['conditions']['grant_in_process']);

        // Sesudah Dihibahkan: pindah, pinjam, dan ubah status ditolak (422).
        $this->postJson(route('assets.transfers.store', $asset->id), [
            'to_location_id' => $r1->id, 'master_transfer_reason_id' => $reason->id, 'expected_location_id' => $r2->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('asset');
        $this->postJson(route('assets.loans.store', $asset->id), [
            'borrower_id' => $borrower->id, 'loan_date' => '2026-10-15', 'planned_return_date' => '2026-10-18',
        ])->assertUnprocessable()->assertJsonValidationErrors('asset');
        $this->postJson(route('assets.status.store', $asset->id), [
            'status_id' => $this->statusOf('RUSAK_RINGAN')->id, 'note' => 'Coba',
        ])->assertUnprocessable()->assertJsonValidationErrors('status_id');
        $this->assertSame($r2->id, $this->assetRow($asset->id)->location_id);
        $this->assertSame('DIHIBAHKAN', $this->assetRow($asset->id)->status->code);
        $this->assertCount(0, $this->loansOf($asset->id));

        // 4. JP: F13 menampilkan hibah; Terima membuka draft; lengkapi wizard dan Finalkan.
        $this->selectTenant($this->jp);
        $this->get(route('grants.incoming.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('grants/incoming')
            ->has('incoming', 1)
            ->where('incoming.0.transfer_number', $grant->transfer_number)
            ->where('incoming.0.status', 'ditutup_di_asal'));

        $item = $this->ensureItem($this->jp, 'Kursi Lipat Besi');
        $jpRoom = $this->roomOf($this->jp);
        $receive = $this->post(route('grants.incoming.receive', $grant->transfer_number))->assertSessionHasNoErrors();
        $draft = $this->latestDraft($this->jp);
        $receive->assertRedirect(route('assets.drafts.edit', $draft->id));
        $this->assertSame($draft->id, $grant->fresh()->to_draft_id);

        $this->post(route('assets.drafts.update', $draft->id), [
            'master_item_id' => $item->id,
            'location_id' => $jpRoom->id,
            'division_id' => $this->divisionOf($this->jp)->id,
            'unit_type' => Asset::UNIT_BENDA_SENDIRI,
            'brand' => 'Chitose',
        ])->assertSessionHasNoErrors();
        $finalized = $this->post(route('assets.drafts.finalize.store', $draft->id))->assertSessionHasNoErrors();

        $this->assertSame(1, Asset::query()->withoutGlobalScopes()->where('tenant_id', $this->jp->id)->count());
        $new = Asset::query()->withoutGlobalScopes()->where('tenant_id', $this->jp->id)->sole();
        $finalized->assertRedirect(route('assets.finalized', $new->id));
        $original = $this->assetRow($asset->id);
        $kode = $this->seededSub()->parent->code;

        $this->assertSame("JP-{$kode}-000001-".$this->acquisitionYear(), $new->asset_number, 'Nomor pertama deret JP untuk kategori itu.');
        $this->assertStringStartsWith('JP-', $new->asset_number);
        $this->assertSame($original->asset_number, $new->origin_asset_number);
        $this->assertSame('hibah_antar_tenant', $new->acquisition_source->value);
        $this->assertSame('BAIK', $new->status->code);
        // Opsi A (kebijakan original_cost): nilai, tanggal, dan umur ekonomis disalin apa adanya.
        $this->assertSame($original->purchase_price, $new->purchase_price);
        $this->assertSame($original->other_costs, $new->other_costs);
        $this->assertSame($original->acquisition_value, $new->acquisition_value);
        $this->assertSame('1525000.50', $new->acquisition_value);
        $this->assertSame([$original->acquired_day, $original->acquired_month, $original->acquired_year], [$new->acquired_day, $new->acquired_month, $new->acquired_year]);
        $this->assertSame([12, 3, $this->acquisitionYear()], [$new->acquired_day, $new->acquired_month, $new->acquired_year]);
        $this->assertSame($original->useful_life_years, $new->useful_life_years);
        $this->assertSame(5, $new->useful_life_years);
        $this->assertSame($original->tax_group, $new->tax_group);
        $this->assertSame($original->book_value_accounting, $new->book_value_accounting);
        $this->assertSame($original->book_value_tax, $new->book_value_tax);
        $this->assertSame($jpRoom->id, $new->location_id);

        // 5. Buku: empat langkah, Selesai, aset asal tidak lagi "dalam proses", tertaut ke aset baru.
        $grant = $grant->fresh();
        $this->assertSame('selesai', $grant->status->value);
        $this->assertSame(['diajukan', 'ditutup_di_asal', 'terbit_di_tujuan', 'selesai'], $this->stepNames($grant));
        $this->assertSame($new->id, $grant->to_asset_id);
        $this->assertSame($this->jp->id, $new->tenant_id);
        $this->assertSame($new->asset_number, $grant->to_asset_number);

        // 6. Isolasi: tiap sisi hanya melihat asetnya sendiri; baris F11 tujuan 13 kunci.
        $this->get(route('assets.show', $asset->id))->assertNotFound();
        $this->get(route('grants.show', $grant->id))->assertNotFound();
        $ledgerRows = $this->props($this->getScreen(route('transfer-ledger.index'))->assertOk())['transfers']['data'];
        $this->assertCount(1, $ledgerRows);
        $this->assertSame([
            'asset_number', 'counterparty_code', 'direction', 'held', 'held_step', 'item_description', 'receive_href',
            'status', 'steps', 'to_asset_href', 'to_asset_number', 'transfer_number', 'type',
        ], $this->sortedKeys($ledgerRows[0]));
        $this->assertCount(13, $ledgerRows[0]);
        $this->assertSame(['in', 'hibah', 'selesai', $new->asset_number], [$ledgerRows[0]['direction'], $ledgerRows[0]['type'], $ledgerRows[0]['status'], $ledgerRows[0]['to_asset_number']]);
        $this->assertNull($ledgerRows[0]['receive_href']);
        $this->assertSame(route('assets.show', $new->id, absolute: false), $ledgerRows[0]['to_asset_href']);

        // 7. Terima ulang dari halaman basi: 403 (default arsitek S4, G-182 butir 5; BUKAN keputusan pemilik).
        $this->post(route('grants.incoming.receive', $grant->transfer_number))->assertForbidden();
        $this->assertSame(1, Asset::query()->withoutGlobalScopes()->where('tenant_id', $this->jp->id)->count());

        $this->selectTenant($this->sy);
        $this->get(route('assets.show', $new->id))->assertNotFound();
        $this->post(route('grants.incoming.receive', $grant->transfer_number))->assertNotFound();
        $this->assertFalse($this->props($this->get(route('assets.show', $asset->id))->assertOk())['conditions']['grant_in_process'], 'Hibah Selesai: aset asal tidak lagi dalam proses.');
        $this->assertSame('DIHIBAHKAN', $this->assetRow($asset->id)->status->code);
    }

    // =============================================================================
    // F5-T4 -- Wewenang tujuh role dari matriks seed, pintu Fase 5
    // =============================================================================

    /**
     * Role yang BOLEH per kelompok pintu (RolePermissionSeeder / PRD-10).
     *
     * @return array<string, list<string>>
     */
    private static function doorGroups(): array
    {
        $everyone = ['admin', 'inventaris', 'sarpras', 'auditor', 'bendahara', 'sekretariat', 'romo'];

        return [
            'view' => $everyone,                                        // movement.view / location.view
            'move' => ['admin', 'inventaris', 'sarpras'],               // asset.move, asset.loan.record
            'grant' => ['admin', 'inventaris'],                         // asset.grant.inter-tenant, asset.grant.final.upload
            'grant_view' => ['admin', 'inventaris', 'sarpras', 'romo'], // viewGrantDocument
            'incoming' => ['admin', 'inventaris', 'sarpras'],           // asset.manage + asset.bulk-draft
            'borrowers' => ['admin', 'inventaris', 'sarpras'],          // master.borrower.view
            'reasons' => ['admin'],                                     // master.other.manage
        ];
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function sevenRoles(): array
    {
        return [
            'admin' => ['admin'],
            'inventaris' => ['inventaris'],
            'sarpras' => ['sarpras'],
            'auditor' => ['auditor'],
            'bendahara' => ['bendahara'],
            'sekretariat' => ['sekretariat'],
            'romo' => ['romo'],
        ];
    }

    /**
     * Aset siap pakai (Baik, lengkap tanggal perolehan, nilai buku terisi) untuk satu pintu; tenant
     * bawaan SY.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function doorAsset(Location $room, array $overrides = [], ?Tenant $tenant = null): Asset
    {
        return Asset::factory()->create([
            'tenant_id' => ($tenant ?? $this->sy)->id,
            'location_id' => $room->id,
            'master_status_id' => $this->statusOf('BAIK')->id,
            'purchase_price' => '1000000.00',
            'other_costs' => '50000.00',
            'acquisition_value' => '1050000.00',
            'book_value_accounting' => '1050000.00',
            'book_value_tax' => '1050000.00',
            ...$overrides,
        ]);
    }

    #[DataProvider('sevenRoles')]
    public function test_f5_t4_each_seeded_role_gets_exactly_the_phase_5_doors_of_its_matrix(string $roleCode): void
    {
        $groups = self::doorGroups();
        $user = $this->userWithSeededRole($roleCode, [$this->sy, $this->jp]);
        $setup = User::factory()->create();

        // -- Data milik SY lewat penulis resmi (satu aset per pintu yang menulis) -------------------
        app(TenantContext::class)->set($this->sy, remember: false);
        $r1 = $this->roomOf($this->sy);
        $r2 = $this->newRoom($this->sy);
        $reason = $this->reasonOf($this->sy);
        $borrower = Borrower::factory()->create(['tenant_id' => $this->sy->id]);
        $mover = app(AssetMover::class);
        $recorder = app(AssetLoanRecorder::class);
        $grantor = app(InterTenantGrantor::class);
        $pdf = fn (): UploadedFile => UploadedFile::fake()->create('ba.pdf', 100, 'application/pdf');

        $transferAsset = $this->doorAsset($r1);
        $bulkAsset = $this->doorAsset($r1);
        $loanAsset = $this->doorAsset($r1);
        $grantAsset = $this->doorAsset($r1);
        $correctionAsset = $this->doorAsset($r1);
        $correctionRow = $mover->move($correctionAsset, $r2->id, $reason->id, $r1->id, $setup);
        $returnAsset = $this->doorAsset($r1);
        $returnLoan = $recorder->record($returnAsset, $borrower->id, '2026-10-15', '2026-10-18', null, $setup);
        // Satu hibah TERPISAH per pintu, dalam keadaan tepat.
        $uploadGrant = $grantor->request($this->doorAsset($r1), $this->jp, $setup);
        $cancelGrant = $grantor->request($this->doorAsset($r1), $this->jp, $setup);
        $viewGrant = $grantor->closeAtOriginWithUpload($grantor->request($this->doorAsset($r1), $this->jp, $setup), 'BA/VIEW/2026', $pdf(), $setup);
        $receiveGrant = $grantor->closeAtOriginWithUpload($grantor->request($this->doorAsset($r1), $this->jp, $setup), 'BA/RECV/2026', $pdf(), $setup);
        app(TenantContext::class)->forget(remember: false);

        $this->assertSame('diajukan', $uploadGrant->status->value);
        $this->assertSame('diajukan', $cancelGrant->status->value);
        $this->assertSame('ditutup_di_asal', $viewGrant->status->value);
        $this->assertSame('ditutup_di_asal', $receiveGrant->status->value);
        $this->assertNotNull($viewGrant->document_path);

        $this->signIn($user, $this->sy);

        $reasonId = $reason->id;
        /** @var list<array{0: string, 1: string, 2: string, 3: string, 4: array<string, mixed>, 5: array<string, UploadedFile>}> $sy grup, label, metode, url, isi, berkas */
        $sy = [
            ['view', 'movements.index', 'GET', route('movements.index'), [], []],
            ['view', 'loans.index', 'GET', route('loans.index'), [], []],
            ['view', 'transfer-ledger.index', 'GET', route('transfer-ledger.index'), [], []],
            ['view', 'qr.rooms.show', 'GET', route('qr.rooms.show', $r1->id), [], []],
            ['move', 'assets.transfers.store', 'POST', route('assets.transfers.store', $transferAsset->id), ['to_location_id' => $r2->id, 'master_transfer_reason_id' => $reasonId, 'expected_location_id' => $r1->id], []],
            ['move', 'assets.transfers.cancellation.store', 'POST', route('assets.transfers.cancellation.store', [$correctionAsset->id, $correctionRow->id]), ['master_transfer_reason_id' => $reasonId], []],
            ['move', 'movements.bulk.create', 'GET', route('movements.bulk.create', ['ids' => [$bulkAsset->id]]), [], []],
            ['move', 'movements.bulk.store', 'POST', route('movements.bulk.store'), ['items' => [['asset_id' => $bulkAsset->id, 'to_location_id' => $r2->id, 'master_transfer_reason_id' => $reasonId, 'expected_location_id' => $r1->id]]], []],
            ['move', 'assets.loans.store', 'POST', route('assets.loans.store', $loanAsset->id), ['borrower_id' => $borrower->id, 'loan_date' => '2026-10-15', 'planned_return_date' => '2026-10-18'], []],
            ['move', 'assets.loans.return.store', 'POST', route('assets.loans.return.store', [$returnAsset->id, $returnLoan->id]), ['actual_return_date' => '2026-10-15', 'returned_by_name' => 'Pak Budi'], []],
            ['grant', 'assets.grants.create', 'GET', route('assets.grants.create', $grantAsset->id), [], []],
            ['grant', 'assets.grants.store', 'POST', route('assets.grants.store', $grantAsset->id), ['to_tenant_id' => $this->jp->id], []],
            ['grant', 'grants.cancellation.store', 'POST', route('grants.cancellation.store', $cancelGrant->id), ['cancel_reason' => 'Salah pilih aset'], []],
            ['grant', 'grants.document.store', 'POST', route('grants.document.store', $uploadGrant->id), ['ba_number' => 'BA/UP/2026'], ['document' => $pdf()]],
            ['grant_view', 'grants.show', 'GET', route('grants.show', $viewGrant->id), [], []],
            ['grant_view', 'grants.print', 'GET', route('grants.print', $viewGrant->id), [], []],
            ['grant_view', 'grants.document.file', 'GET', route('grants.document.file', $viewGrant->id), [], []],
            ['borrowers', 'master-data.borrowers.index', 'GET', route('master-data.borrowers.index'), [], []],
            ['reasons', 'master-data.transfer-reasons.index', 'GET', route('master-data.transfer-reasons.index'), [], []],
        ];
        $this->assertCount(19, $sy);

        $mismatches = [];
        $check = function (array $door) use ($groups, $roleCode, &$mismatches): void {
            [$group, $label, $method, $url, $payload, $files] = $door;
            $response = $this->call($method, $url, $payload, [], $files);
            $status = $response->getStatusCode();
            $permitted = in_array($roleCode, $groups[$group], true);

            if ($permitted) {
                $errors = session('errors');
                $failed = $status < 200 || $status >= 400 || ($errors !== null && $errors->any());

                if ($failed) {
                    $mismatches[] = "{$roleCode}: {$label} [{$group}] seharusnya lolos dan berhasil, dapat {$status}".($errors !== null && $errors->any() ? ' (galat validasi: '.json_encode($errors->getBag('default')->toArray()).')' : '');
                }

                return;
            }

            if ($status !== 403) {
                $mismatches[] = "{$roleCode}: {$label} [{$group}] seharusnya 403, dapat {$status}";
            }
        };

        foreach ($sy as $door) {
            $check($door);
        }

        // -- Efek nyata di database untuk pintu tulis yang lolos; tidak ada efek bila ditolak --------
        $writes = [
            'move' => [
                fn (): bool => $this->assetRow($transferAsset->id)->location_id === $r2->id,
                fn (): bool => $this->assetRow($bulkAsset->id)->location_id === $r2->id,
                fn (): bool => $this->assetRow($loanAsset->id)->is_on_loan === true,
                fn (): bool => $this->assetRow($returnAsset->id)->is_on_loan === false,
                fn (): bool => $this->assetRow($correctionAsset->id)->location_id === $r1->id,
            ],
            'grant' => [
                fn (): bool => InterTenantTransfer::query()->withoutGlobalScopes()->where('from_asset_id', $grantAsset->id)->exists(),
                fn (): bool => $this->grantStatus($cancelGrant->id) === 'dibatalkan',
                fn (): bool => $this->grantStatus($uploadGrant->id) === 'ditutup_di_asal',
            ],
        ];
        foreach ($writes as $group => $effects) {
            $permitted = in_array($roleCode, $groups[$group], true);

            foreach ($effects as $index => $effect) {
                if ($effect() !== $permitted) {
                    $mismatches[] = "{$roleCode}: efek tulis {$group}#{$index} ".($permitted ? 'seharusnya terjadi' : 'seharusnya TIDAK terjadi');
                }
            }
        }

        // -- Pintu di JP: pengguna dengan role yang sama ---------------------------------------------
        $this->selectTenant($this->jp);
        $incoming = [
            ['incoming', 'grants.incoming.index', 'GET', route('grants.incoming.index'), [], []],
            ['incoming', 'grants.incoming.receive', 'POST', route('grants.incoming.receive', $receiveGrant->transfer_number), [], []],
        ];
        foreach ($incoming as $door) {
            $check($door);
        }
        $draftOpened = AssetDraft::query()->withoutGlobalScopes()->where('tenant_id', $this->jp->id)->where('grant_transfer_id', $receiveGrant->id)->exists();
        if ($draftOpened !== in_array($roleCode, $groups['incoming'], true)) {
            $mismatches[] = "{$roleCode}: draf hibah di JP ".($draftOpened ? 'terbuka' : 'tidak terbuka').' tidak sesuai matriks';
        }
        $this->selectTenant($this->sy);

        $this->assertSame([], $mismatches, implode("\n", $mismatches));

        // -- `can` SCR-D02 dan menu Pemindahan --------------------------------------------------------
        $can = $this->props($this->get(route('qr.rooms.show', $r1->id))->assertOk())['can'];
        $this->assertSame([
            'view_assets' => true,
            'move_here' => in_array($roleCode, ['admin', 'inventaris', 'sarpras'], true),
            'scan' => in_array($roleCode, ['admin', 'inventaris', 'sarpras', 'auditor'], true),
            'add_asset' => in_array($roleCode, ['admin', 'inventaris', 'sarpras'], true),
        ], $can, "can D02 untuk {$roleCode}");

        $menu = collect($this->props($this->get(route('dashboard'))->assertOk())['shell']['menu'])->firstWhere('key', 'movement');
        $this->assertNotNull($menu, "Menu Pemindahan hilang untuk {$roleCode}.");
        $expectedChildren = ['history', 'loans', 'ledger'];
        if (in_array($roleCode, $groups['incoming'], true)) {
            $expectedChildren[] = 'incoming_grants';
        }
        $this->assertSame($expectedChildren, array_column($menu['children'], 'key'));
    }

    private function grantStatus(string $id): string
    {
        return InterTenantTransfer::query()->withoutGlobalScopes()->findOrFail($id)->status->value;
    }

    // =============================================================================
    // F5-T5 -- Isolasi pintu tulis: tenant aktif SY, data JP ada
    // =============================================================================

    public function test_f5_t5_write_doors_of_the_active_tenant_never_touch_the_other_tenants_data(): void
    {
        $user = $this->userWithSeededRole('inventaris', [$this->sy]);
        $setup = User::factory()->create();

        // -- Data JP lewat penulis resmi, lalu bukti keberadaannya tanpa scope tenant ---------------
        app(TenantContext::class)->set($this->jp, remember: false);
        $jpMain = $this->mainLocationOf($this->jp);
        $jpRoomA = Location::factory()->room($jpMain)->create();
        $jpRoomB = Location::factory()->room($jpMain)->create();
        $jpReason = $this->reasonOf($this->jp);
        $jpBorrower = Borrower::factory()->create(['tenant_id' => $this->jp->id]);
        $jpPlain = $this->doorAsset($jpRoomA, tenant: $this->jp);
        $jpLoaned = $this->doorAsset($jpRoomA, tenant: $this->jp);
        $jpLoan = app(AssetLoanRecorder::class)->record($jpLoaned, $jpBorrower->id, '2026-10-15', '2026-10-18', null, $setup);
        $jpMoved = $this->doorAsset($jpRoomA, tenant: $this->jp);
        $jpRow = app(AssetMover::class)->move($jpMoved, $jpRoomB->id, $jpReason->id, $jpRoomA->id, $setup);
        app(TenantContext::class)->forget(remember: false);

        $this->assertSame(3, Asset::query()->withoutGlobalScopes()->where('tenant_id', $this->jp->id)->count());
        $this->assertSame(1, AssetLoan::query()->withoutGlobalScopes()->where('tenant_id', $this->jp->id)->count());
        $this->assertSame(1, AssetTransfer::query()->withoutGlobalScopes()->where('tenant_id', $this->jp->id)->count());
        $this->assertTrue($this->assetRow($jpLoaned->id)->is_on_loan);

        // -- Data dan pengguna SY ---------------------------------------------------------------------
        $this->signIn($user, $this->sy);
        $r1 = $this->roomOf($this->sy);
        $r2 = $this->newRoom($this->sy);
        $reason = $this->reasonOf($this->sy);
        $sy1 = $this->doorAsset($r1);
        $sy2 = $this->doorAsset($r1);
        $syBorrower = Borrower::factory()->create(['tenant_id' => $this->sy->id]);

        $jpSnapshot = fn (): array => [
            Asset::query()->withoutGlobalScopes()->where('tenant_id', $this->jp->id)->orderBy('id')->get()->map(fn (Asset $a): array => [$a->id, $a->location_id, $a->is_on_loan, $a->master_status_id])->all(),
            AssetTransfer::query()->withoutGlobalScopes()->where('tenant_id', $this->jp->id)->orderBy('id')->get()->map(fn (AssetTransfer $t): array => $t->getAttributes())->all(),
            AssetLoan::query()->withoutGlobalScopes()->where('tenant_id', $this->jp->id)->orderBy('id')->get()->map(fn (AssetLoan $l): array => $l->getAttributes())->all(),
        ];
        $before = $jpSnapshot();

        // 1. Pindah aset JP: 404 (pengikat model, sebelum Policy).
        $this->postJson(route('assets.transfers.store', $jpPlain->id), [
            'to_location_id' => $jpRoomB->id, 'master_transfer_reason_id' => $jpReason->id, 'expected_location_id' => $jpRoomA->id,
        ])->assertNotFound();

        // 2. Pindah aset SY ke Ruangan JP: 422 destination_unavailable pada to_location_id.
        $this->postJson(route('assets.transfers.store', $sy1->id), [
            'to_location_id' => $jpRoomA->id, 'master_transfer_reason_id' => $reason->id, 'expected_location_id' => $r1->id,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('to_location_id')
            ->assertJsonPath('errors.to_location_id.0', AssetTransferException::messageFor(AssetTransferException::REASON_DESTINATION_UNAVAILABLE));
        $this->assertSame($r1->id, $this->assetRow($sy1->id)->location_id);

        // 3. Massal berisi id aset JP: ditolak asset_unavailable, aset JP tak berubah, aset SY tetap berpindah.
        $this->post(route('movements.bulk.store'), ['items' => [
            ['asset_id' => $jpPlain->id, 'to_location_id' => $r2->id, 'master_transfer_reason_id' => $reason->id, 'expected_location_id' => $jpRoomA->id],
            ['asset_id' => $sy1->id, 'to_location_id' => $r2->id, 'master_transfer_reason_id' => $reason->id, 'expected_location_id' => $r1->id],
        ]])->assertSessionHasNoErrors();
        $summary = session('inertia.flash_data.bulk_transfer_result');
        $this->assertSame([$sy1->id], array_column($summary['moved'], 'asset_id'));
        $this->assertCount(1, $summary['rejected']);
        $this->assertSame([$jpPlain->id, AssetTransferException::REASON_ASSET_UNAVAILABLE], [$summary['rejected'][0]['asset_id'], $summary['rejected'][0]['reason']]);
        $this->assertSame($r2->id, $this->assetRow($sy1->id)->location_id);
        $this->assertSame($jpRoomA->id, $this->assetRow($jpPlain->id)->location_id);

        // 4. Pinjam aset SY ke Peminjam JP: 422 pada borrower_id; pinjam normal (SY) berjalan.
        $this->postJson(route('assets.loans.store', $sy2->id), [
            'borrower_id' => $jpBorrower->id, 'loan_date' => '2026-10-15', 'planned_return_date' => '2026-10-18',
        ])->assertUnprocessable()->assertJsonValidationErrors('borrower_id');
        $this->assertFalse($this->assetRow($sy2->id)->is_on_loan);
        $this->post(route('assets.loans.store', $sy2->id), [
            'borrower_id' => $syBorrower->id, 'loan_date' => '2026-10-15', 'planned_return_date' => '2026-10-18',
        ])->assertSessionHasNoErrors();
        $this->assertTrue($this->assetRow($sy2->id)->is_on_loan);

        // 5. Kembalikan peminjaman JP: lewat aset SY (peminjaman bukan milik aset itu) dan lewat aset JP -> 404.
        $returnPayload = ['actual_return_date' => '2026-10-15', 'returned_by_name' => 'Orang Asing'];
        $this->postJson(route('assets.loans.return.store', [$sy2->id, $jpLoan->id]), $returnPayload)->assertNotFound();
        $this->postJson(route('assets.loans.return.store', [$jpLoaned->id, $jpLoan->id]), $returnPayload)->assertNotFound();

        // 6. Koreksi baris pemindahan aset JP: lewat aset JP dan lewat aset SY -> 404.
        $this->postJson(route('assets.transfers.cancellation.store', [$jpMoved->id, $jpRow->id]), ['master_transfer_reason_id' => $reason->id])->assertNotFound();
        $this->postJson(route('assets.transfers.cancellation.store', [$sy1->id, $jpRow->id]), ['master_transfer_reason_id' => $reason->id])->assertNotFound();

        $this->assertSame($before, $jpSnapshot(), 'Tidak satu pun pintu tulis SY boleh mengubah aset, riwayat, atau peminjaman JP.');

        // 7. F01 dan F05 hanya memuat baris SY, dengan jumlah persis (1 pemindahan massal + 1 peminjaman).
        $feed = $this->props($this->getScreen(route('movements.index'))->assertOk())['movements'];
        $this->assertSame(2, $feed['total']);
        $this->assertCount(2, $feed['data']);
        $this->assertEqualsCanonicalizing([$sy1->id, $sy2->id], array_column(array_column($feed['data'], 'asset'), 'id'));
        $this->assertSame(['loan' => 1, 'transfer' => 1], collect($feed['data'])->countBy('type')->sortKeys()->all());

        $loans = $this->props($this->getScreen(route('loans.index'))->assertOk())['loans'];
        $this->assertSame(1, $loans['total']);
        $this->assertCount(1, $loans['data']);
        $this->assertSame($sy2->id, $loans['data'][0]['asset']['id']);
        $this->assertSame($this->sy->id, session(TenantContext::SESSION_KEY));
    }

    // =============================================================================
    // F5-T7 (alur HTTP) -- Master Fase 5 yang masih dipakai tidak bisa dibuang
    // =============================================================================

    public function test_f5_t7_a_borrower_with_an_open_loan_is_held_until_returned_and_a_history_only_reason_can_be_discarded(): void
    {
        $this->signIn($this->userWithSeededRole('admin', [$this->sy]), $this->sy);

        $this->post(route('master-data.borrowers.store'), [
            'name' => 'Peminjam Uji Buang', 'institution' => 'Komunitas', 'phone' => '0812-0000', 'address' => 'Jl. Melati 2',
        ])->assertSessionHasNoErrors();
        $borrower = Borrower::query()->withoutGlobalScopes()->where('tenant_id', $this->sy->id)->where('name', 'Peminjam Uji Buang')->sole();
        $this->post(route('master-data.transfer-reasons.store'), ['name' => 'Alasan Uji Riwayat'])->assertSessionHasNoErrors();
        $reason = TransferReason::query()->withoutGlobalScopes()->where('tenant_id', $this->sy->id)->where('name', 'Alasan Uji Riwayat')->sole();

        $r1 = $this->roomOf($this->sy);
        $r2 = $this->newRoom($this->sy);
        $asset = $this->recordAsset($this->sy, 'Kursi Lipat Besi', ['location_id' => $r1->id]);

        $trashed = fn (string $class, string $id): bool => $class::query()->withoutGlobalScopes()->withTrashed()->findOrFail($id)->deleted_at !== null;

        // (b) Peminjaman terbuka menahan buang Peminjam; sesudah dikembalikan, boleh dibuang.
        $this->post(route('assets.loans.store', $asset->id), [
            'borrower_id' => $borrower->id, 'loan_date' => '2026-10-15', 'planned_return_date' => '2026-10-18',
        ])->assertSessionHasNoErrors();
        $loan = $this->loansOf($asset->id)[0];

        $this->delete(route('master-data.borrowers.destroy'), ['ids' => [$borrower->id]])->assertSessionHasNoErrors();
        $this->assertSame('warning', session('inertia.flash_data.toast.type'));
        $this->assertFalse($trashed(Borrower::class, $borrower->id), 'Peminjam dengan peminjaman terbuka tidak boleh terbuang (BR-09).');

        $this->post(route('assets.loans.return.store', [$asset->id, $loan->id]), [
            'actual_return_date' => '2026-10-15', 'returned_by_name' => 'Pak Budi',
        ])->assertSessionHasNoErrors();
        $this->assertFalse($this->assetRow($asset->id)->is_on_loan);

        $this->delete(route('master-data.borrowers.destroy'), ['ids' => [$borrower->id]])->assertSessionHasNoErrors();
        $this->assertSame('success', session('inertia.flash_data.toast.type'));
        $this->assertTrue($trashed(Borrower::class, $borrower->id), 'Hanya peminjaman tertutup (riwayat) tidak menahan buang Peminjam (G-138).');
        $this->assertCount(1, $this->loansOf($asset->id), 'Catatan peminjaman tetap ada walau Peminjam terbuang.');

        // (c) Alasan Pemindahan yang hanya dipakai riwayat: boleh dibuang, riwayat tetap menampilkan namanya (G-73).
        $this->post(route('assets.transfers.store', $asset->id), [
            'to_location_id' => $r2->id, 'master_transfer_reason_id' => $reason->id, 'expected_location_id' => $r1->id,
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, AssetTransfer::query()->withoutGlobalScopes()->where('master_transfer_reason_id', $reason->id)->count());

        $this->delete(route('master-data.transfer-reasons.destroy'), ['ids' => [$reason->id]])->assertSessionHasNoErrors();
        $this->assertSame('success', session('inertia.flash_data.toast.type'));
        $this->assertTrue($trashed(TransferReason::class, $reason->id));

        $rows = $this->props($this->getScreen(route('movements.index'))->assertOk())['movements']['data'];
        $transferRows = array_values(array_filter($rows, fn (array $row): bool => $row['type'] === 'transfer'));
        $this->assertCount(1, $transferRows);
        $this->assertSame('Alasan Uji Riwayat', $transferRows[0]['reason']);
    }

    // =============================================================================
    // F5-T8 -- Matriks 58/183 (sejak 6.5a menambah `po.cancel`, G-200); setiap kode bertitik pada middleware `can:` ada di tabel permissions
    // =============================================================================

    public function test_f5_t8_the_matrix_has_the_documented_totals_and_every_dotted_can_middleware_code_exists_in_the_permissions_table(): void
    {
        $this->assertSame(3, Tenant::query()->count());
        $this->assertSame(7, Role::query()->count());
        $this->assertSame(58, Permission::query()->count());
        $this->assertSame(183, DB::table('role_permissions')->count());

        $codes = Permission::query()->pluck('code')->all();
        $this->assertCount(58, $codes);

        $used = [];
        $checked = 0;

        foreach (Route::getRoutes() as $route) {
            if ($route->getName() === null) {
                continue;
            }

            foreach ($route->gatherMiddleware() as $middleware) {
                if (! is_string($middleware) || ! str_starts_with($middleware, 'can:')) {
                    continue;
                }

                $ability = explode(',', substr($middleware, 4))[0];

                // Hanya kode kapabilitas bertitik; `can:update,asset` dst. adalah Policy.
                if (! str_contains($ability, '.')) {
                    continue;
                }

                $checked++;
                $used[$ability] = true;
                $this->assertContains($ability, $codes, "Rute [{$route->getName()}] memakai kapabilitas [{$ability}] yang tidak ada di tabel permissions.");
            }
        }

        $this->assertGreaterThan(20, $checked, 'Pemindaian rute diam-diam kosong.');
        $this->assertGreaterThanOrEqual(8, count($used), 'Terlalu sedikit kapabilitas berbeda yang terperiksa.');
        foreach (['movement.view', 'location.view', 'asset.move', 'asset.scan-qr', 'master.borrower.view'] as $phase5) {
            $this->assertArrayHasKey($phase5, $used, "Tidak ada rute Fase 5 yang memakai [{$phase5}].");
        }
    }

    // =============================================================================
    // F5-T9 -- QR ruangan + wajib ganti kata sandi (G-184 butir 15; P2-a KEPUTUSAN PEMILIK 14 Okt 2026, G-185 butir 4)
    // =============================================================================

    /**
     * @return array<string, array{0: bool}>
     */
    public static function requestStyles(): array
    {
        return ['permintaan polos' => [false], 'permintaan peramban (XHR Inertia)' => [true]];
    }

    /**
     * Mengunci perilaku yang DIPUTUSKAN pemilik (P2-a, 14 Okt 2026, G-185 butir 4): pengguna yang wajib ganti kata sandi dan membuka QR
     * ruangan lebih dulu diarahkan ke Ubah Kata Sandi oleh `EnsurePasswordChanged` (jalan di grup `web`, sebelum
     * middleware `tenant`), sehingga tujuan QR TIDAK diingat; sesudah kata sandi diganti, memilih tenant
     * berakhir di dashboard. Bila pemilik memutuskan tujuan itu harus diingat (P2-b), test ini yang diubah.
     */
    #[DataProvider('requestStyles')]
    public function test_f5_t9_a_user_who_must_change_the_password_loses_the_room_qr_destination_by_current_design(bool $browser): void
    {
        $user = User::factory()->create(['password' => 'Sandi-Lama-1', 'must_change_password' => true]);
        $role = Role::query()->where('code', 'admin')->firstOrFail();
        UserTenantRole::factory()->create(['user_id' => $user->id, 'tenant_id' => $this->sy->id, 'role_id' => $role->id, 'granted_by' => $user->id]);
        $room = $this->roomOf($this->sy);
        $qr = route('qr.rooms.show', $room->id);
        $headers = $browser
            ? ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()), 'X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'text/html, application/xhtml+xml']
            : [];

        $this->get($qr)->assertRedirect(route('login'));
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'Sandi-Lama-1'], $headers)->assertRedirect($qr);
        $this->assertAuthenticated();

        // Tanpa tenant aktif dan wajib ganti kata sandi: dialihkan ke Ubah Kata Sandi, tujuan tidak diingat.
        $this->get($qr, $headers)->assertRedirect(route('security.edit'));
        $this->assertFalse(session()->has(PendingRoomDestination::SESSION_KEY), 'Tujuan QR tidak boleh tersimpan selama wajib ganti kata sandi.');
        $this->assertTrue($user->fresh()->must_change_password);

        $this->put(route('user-password.update'), [
            'current_password' => 'Sandi-Lama-1',
            'password' => 'Sandi-Baru-Sekali-2',
            'password_confirmation' => 'Sandi-Baru-Sekali-2',
        ], $headers)->assertSessionHasNoErrors();
        $this->assertFalse($user->fresh()->must_change_password);
        $this->assertFalse(session()->has(PendingRoomDestination::SESSION_KEY));

        $this->get(route('tenant.selection'), $headers)->assertOk();
        $this->post(route('tenant.selection.store'), ['tenant_id' => $this->sy->id], $headers)->assertRedirect(route('dashboard', absolute: false));
        $this->assertSame($this->sy->id, session(TenantContext::SESSION_KEY));
        $this->assertFalse(session()->has(PendingRoomDestination::SESSION_KEY));
    }
}
