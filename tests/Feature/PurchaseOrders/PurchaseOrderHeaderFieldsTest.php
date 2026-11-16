<?php

namespace Tests\Feature\PurchaseOrders;

use App\Enums\PurchaseOrderStatus;
use App\Exceptions\PurchaseOrderException;
use App\Models\PoNumberCounter;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\PurchaseOrders\PurchaseOrderPrintPayload;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsPurchaseOrders;
use Tests\TestCase;

/**
 * Checkpoint 6.6c-1, S19 sampai S25 -- Perihal (`subject`) dan Rencana Pengerjaan (`planned_start_date`,
 * `planned_end_date`) di penulis Draft: tersimpan persis (Rutin dan Insidental), penggantian penuh lewat PUT
 * (G-272), galat PERSIS per kunci, aturan penulis tanpa FormRequest (pertahanan kedua), beku sejak Terbit (G-195),
 * PO lama berkolom null tetap berfungsi, dan urutan kunci penulis TIDAK berubah (pernyataan berkunci pertama di
 * transaksi penulis tetap bacaan `assets`, G-235/M66b).
 */
class PurchaseOrderHeaderFieldsTest extends TestCase
{
    use BuildsPurchaseOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPurchaseOrders();
        Storage::fake(PurchaseOrderFiles::disk());
    }

    protected function tearDown(): void
    {
        $this->tearDownPurchaseOrders();

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function store(array $payload, bool $json = true): TestResponse
    {
        return $this->actingAs($this->poUser())
            ->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->post(route('purchase-orders.store'), $payload, $json ? ['Accept' => 'application/json'] : []);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function update(PurchaseOrder $order, array $payload): TestResponse
    {
        return $this->actingAs($this->poUser())
            ->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->put(route('purchase-orders.update', $order), $payload, ['Accept' => 'application/json']);
    }

    /**
     * Isian sah penuh untuk HTTP: Rutin, atau Insidental dengan deskripsi dan berkas.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validInput(string $type = 'rutin', array $overrides = []): array
    {
        $payload = $this->poPayload([$this->poAsset()], [
            'po_type' => $type,
            'subject' => 'Perawatan AC gedung gereja',
            'planned_start_date' => '2025-12-08',
            'planned_end_date' => '2025-12-19',
            ...$overrides,
        ]);

        if ($type === 'insidental') {
            $payload['problem_description'] = 'AC bocor';
            $payload['offer'] = UploadedFile::fake()->create('penawaran.pdf', 20, 'application/pdf');
        }

        return $payload;
    }

    /**
     * Isian PUT sah (tanpa jenis), satu aset.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function putInput(PurchaseOrder $order, int $revision, array $overrides = []): array
    {
        $payload = $this->poPayload([$this->poAsset()], ['subject' => 'Perihal baru', 'planned_start_date' => '2025-12-08', 'planned_end_date' => '2025-12-19', ...$overrides]);
        unset($payload['po_type']);

        return ['expected_revision' => $revision, ...$payload];
    }

    /**
     * S19.
     */
    public function test_s19_a_draft_is_created_with_the_subject_and_the_planned_dates_for_rutin_and_insidental(): void
    {
        $rutin = $this->store($this->validInput('rutin'))->assertCreated();
        $this->store($this->validInput('insidental'), json: false)->assertStatus(303);

        foreach (PurchaseOrder::query()->get() as $order) {
            $this->assertSame('Perawatan AC gedung gereja', $order->subject);
            $this->assertInstanceOf(CarbonImmutable::class, $order->planned_start_date);
            $this->assertSame('2025-12-08', $order->planned_start_date->toDateString());
            $this->assertSame('2025-12-19', $order->planned_end_date->toDateString());
            $this->assertSame(1, $order->revision);
        }

        $this->assertSame(2, PurchaseOrder::query()->count());
        $this->assertSame(1, $rutin->json('revision'));
    }

    /**
     * S19b: tanpa Rencana (opsional) kedua tanggal tersimpan null.
     */
    public function test_s19_a_draft_without_the_plan_stores_both_dates_as_null(): void
    {
        $this->store($this->validInput('rutin', ['planned_start_date' => null, 'planned_end_date' => null]))->assertCreated();

        $order = PurchaseOrder::query()->sole();
        $this->assertSame('Perawatan AC gedung gereja', $order->subject);
        $this->assertNull($order->planned_start_date);
        $this->assertNull($order->planned_end_date);
    }

    /**
     * S20.
     */
    public function test_s20_put_that_changes_only_the_subject_bumps_the_revision_and_the_content_revision(): void
    {
        $asset = $this->poAsset();
        $order = $this->makeDraft([$asset], ['subject' => 'Perihal lama', 'planned_start_date' => '2025-12-08', 'planned_end_date' => '2025-12-19']);
        $user = $this->poUser();

        // Revisi 3: dua penulisan Draft lebih dulu.
        foreach ([1, 2] as $revision) {
            $order = $this->poWriter()->updateDraft($order, [
                'mitra_id' => $this->vendor->id, 'subject' => 'Perihal lama', 'planned_start_date' => '2025-12-08', 'planned_end_date' => '2025-12-19',
                'items' => [['asset_id' => $asset->id, 'unit_price' => '1500000.00', 'quantity' => 1]],
            ], null, $revision, $user);
        }

        $this->assertSame(3, $order->revision);
        $print = app(PurchaseOrderPrintPayload::class);
        $contentBefore = $print->contentRevision($order);
        $rowsBefore = PurchaseOrderItem::query()->where('purchase_order_id', $order->id)->orderBy('asset_id')->get(['asset_id', 'unit_price', 'quantity', 'total_price'])->toArray();

        $this->update($order, [
            'expected_revision' => 3, 'mitra_id' => $this->vendor->id, 'subject' => 'Perihal diganti',
            'planned_start_date' => '2025-12-08', 'planned_end_date' => '2025-12-19',
            'items' => [['asset_id' => $asset->id, 'unit_price' => '1500000.00', 'quantity' => 1]],
        ])->assertOk();

        $fresh = $order->fresh();
        $this->assertSame(['Perihal diganti', 4], [$fresh->subject, $fresh->revision]);
        $this->assertSame($contentBefore + 1, $print->contentRevision($fresh));
        $this->assertSame('2025-12-08', $fresh->planned_start_date->toDateString());
        $this->assertSame('2025-12-19', $fresh->planned_end_date->toDateString());
        $this->assertEquals($rowsBefore, PurchaseOrderItem::query()->where('purchase_order_id', $order->id)->orderBy('asset_id')->get(['asset_id', 'unit_price', 'quantity', 'total_price'])->toArray(), 'Baris aset identik.');
    }

    /**
     * S20b: PUT adalah penggantian penuh (G-272): tanggal yang tak dikirim menjadi null.
     */
    public function test_s20b_put_without_the_date_keys_clears_both_dates(): void
    {
        $order = $this->makeDraft([$this->poAsset()], ['planned_start_date' => '2025-12-08', 'planned_end_date' => '2025-12-19']);
        $this->assertNotNull($order->fresh()->planned_start_date);

        $payload = $this->putInput($order, 1);
        unset($payload['planned_start_date'], $payload['planned_end_date']);
        $this->update($order, $payload)->assertOk();

        $fresh = $order->fresh();
        $this->assertNull($fresh->planned_start_date);
        $this->assertNull($fresh->planned_end_date);
        $this->assertSame(2, $fresh->revision);
    }

    /**
     * @return array<string, array{0: string, 1: array<string, mixed>, 2: list<string>}>
     */
    public static function invalidHeaders(): array
    {
        $cases = [
            'perihal kosong' => [['subject' => ''], ['subject']],
            'perihal null' => [['subject' => null], ['subject']],
            'perihal 151 karakter' => [['subject' => str_repeat('a', 151)], ['subject']],
            'hanya mulai' => [['planned_start_date' => '2025-12-08', 'planned_end_date' => null], ['planned_end_date']],
            'hanya selesai' => [['planned_start_date' => null, 'planned_end_date' => '2025-12-19'], ['planned_start_date']],
            'selesai sebelum mulai' => [['planned_start_date' => '2025-12-19', 'planned_end_date' => '2025-12-08'], ['planned_end_date']],
            'mulai 30 Februari' => [['planned_start_date' => '2025-02-30'], ['planned_start_date']],
            'selesai 30 Februari' => [['planned_end_date' => '2025-02-30'], ['planned_end_date']],
            'mulai 29 Februari bukan kabisat' => [['planned_start_date' => '2025-02-29', 'planned_end_date' => '2025-03-05'], ['planned_start_date']],
            'tahun mulai 0025' => [['planned_start_date' => '0025-12-08'], ['planned_start_date']],
            'tahun selesai 2100' => [['planned_end_date' => '2100-01-01'], ['planned_end_date']],
            'format mulai salah' => [['planned_start_date' => '08/12/2025'], ['planned_start_date']],
        ];

        $rows = [];

        foreach (['rutin', 'insidental'] as $type) {
            foreach ($cases as $name => [$overrides, $keys]) {
                $rows["{$name} ({$type})"] = [$type, $overrides, $keys];
            }
        }

        return $rows;
    }

    /**
     * S21: galat HANYA pada kunci yang diuji (isian lain sah), dan tidak ada PO tersimpan.
     *
     * @param  array<string, mixed>  $overrides
     * @param  list<string>  $keys
     */
    #[DataProvider('invalidHeaders')]
    public function test_s21_invalid_subject_and_plan_are_rejected_with_the_exact_error_keys(string $type, array $overrides, array $keys): void
    {
        $response = $this->store($this->validInput($type, $overrides))->assertUnprocessable();

        $this->assertSame($keys, array_keys($response->json('errors')));
        $this->assertSame(0, PurchaseOrder::query()->count());
    }

    public function test_s21_a_leap_day_is_accepted_and_round_trips(): void
    {
        $this->store($this->validInput('rutin', ['planned_start_date' => '2024-02-29', 'planned_end_date' => '2024-03-01']))->assertCreated();

        $order = PurchaseOrder::query()->sole();
        $this->assertSame(['2024-02-29', '2024-03-01'], [$order->planned_start_date->toDateString(), $order->planned_end_date->toDateString()]);
    }

    public function test_s21_the_same_day_for_start_and_end_is_accepted(): void
    {
        $this->store($this->validInput('rutin', ['planned_start_date' => '2025-12-08', 'planned_end_date' => '2025-12-08']))->assertCreated();

        $order = PurchaseOrder::query()->sole();
        $this->assertSame('2025-12-08', $order->planned_end_date->toDateString());
    }

    public function test_s21_the_same_rules_apply_to_put(): void
    {
        $order = $this->makeDraft([$this->poAsset()]);

        $response = $this->update($order, $this->putInput($order, 1, ['subject' => '']))->assertUnprocessable();
        $this->assertSame(['subject'], array_keys($response->json('errors')));

        $response = $this->update($order, $this->putInput($order, 1, ['planned_start_date' => '2025-12-19', 'planned_end_date' => '2025-12-08']))->assertUnprocessable();
        $this->assertSame(['planned_end_date'], array_keys($response->json('errors')));
        $this->assertSame(1, $order->fresh()->revision);
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function writerViolations(): array
    {
        return [
            'selesai sebelum mulai' => [['subject' => 'Ok', 'planned_start_date' => '2025-12-19', 'planned_end_date' => '2025-12-08']],
            'hanya mulai' => [['subject' => 'Ok', 'planned_start_date' => '2025-12-08', 'planned_end_date' => null]],
            'hanya selesai' => [['subject' => 'Ok', 'planned_start_date' => null, 'planned_end_date' => '2025-12-19']],
            'format salah' => [['subject' => 'Ok', 'planned_start_date' => '2025-12-8', 'planned_end_date' => '2025-12-19']],
            'tanggal tak ada (30 Februari)' => [['subject' => 'Ok', 'planned_start_date' => '2025-02-30', 'planned_end_date' => '2025-03-05']],
            'tanggal tak ada (29 Februari bukan kabisat)' => [['subject' => 'Ok', 'planned_start_date' => '2025-02-27', 'planned_end_date' => '2025-02-29']],
            'tahun di luar batas' => [['subject' => 'Ok', 'planned_start_date' => '1999-12-31', 'planned_end_date' => '2000-01-02']],
            'perihal tanpa isi' => [['subject' => '   ']],
            'perihal hanya NBSP' => [['subject' => "\u{00A0}"]],
            'perihal hanya spasi lebar nol' => [['subject' => "\u{200B}"]],
            'perihal tak ada' => [['subject' => null]],
            'perihal bukan teks' => [['subject' => ['x']]],
            'perihal 151 karakter' => [['subject' => 'Ok'.str_repeat('a', 149)]],
        ];
    }

    /**
     * S22: penulis dipanggil langsung (tanpa FormRequest): pertahanan kedua menolak SEBELUM berkas disimpan dan
     * sebelum penghitung disentuh; Insidental berberkas.
     *
     * @param  array<string, mixed>  $header
     */
    #[DataProvider('writerViolations')]
    public function test_s22_the_writer_refuses_a_bad_header_before_touching_files_or_counters(array $header): void
    {
        $payload = $this->poPayload([$this->poAsset()], ['po_type' => 'insidental', 'problem_description' => 'AC bocor', ...$header]);
        $disk = Storage::disk(PurchaseOrderFiles::disk());
        $filesBefore = count($disk->allFiles());
        $countersBefore = PoNumberCounter::query()->count();

        try {
            $this->poWriter()->create($payload, UploadedFile::fake()->create('penawaran.pdf', 20, 'application/pdf'), $this->poUser());
            $this->fail('Penulis harus menolak isian yang salah.');
        } catch (PurchaseOrderException $e) {
            $this->assertSame(PurchaseOrderException::REASON_INVALID_INPUT, $e->reason);
        }

        $this->assertSame(0, PurchaseOrder::query()->count());
        $this->assertCount($filesBefore, $disk->allFiles(), 'Berkas penawaran tidak tersisa.');
        $this->assertSame($countersBefore, PoNumberCounter::query()->count());
        $this->assertSame(0, (int) PoNumberCounter::query()->sum('last_number'), 'Penghitung tidak naik.');
    }

    public function test_s22_updating_with_a_bad_plan_changes_nothing(): void
    {
        $order = $this->makeDraft([$this->poAsset()], ['subject' => 'Lama']);

        try {
            $this->poWriter()->updateDraft($order, [
                'mitra_id' => $this->vendor->id, 'subject' => 'Baru', 'planned_start_date' => '2025-12-19', 'planned_end_date' => '2025-12-08',
                'items' => [['asset_id' => PurchaseOrderItem::query()->where('purchase_order_id', $order->id)->value('asset_id'), 'unit_price' => '1.00', 'quantity' => 1]],
            ], null, 1, $this->poUser());
            $this->fail('Penulis harus menolak rentang terbalik.');
        } catch (PurchaseOrderException $e) {
            $this->assertSame(PurchaseOrderException::REASON_INVALID_INPUT, $e->reason);
        }

        $fresh = $order->fresh();
        $this->assertSame(['Lama', 1], [$fresh->subject, $fresh->revision]);
    }

    /**
     * S23: beku sejak Terbit dan Dibatalkan (G-195): penulis menjawab `not_draft`, model menolak simpan langsung.
     */
    public function test_s23_the_header_is_frozen_once_the_po_is_issued_or_cancelled(): void
    {
        $user = $this->poUser();

        foreach ([PurchaseOrderStatus::Terbit, PurchaseOrderStatus::Dibatalkan] as $status) {
            $asset = $this->poAsset();
            $order = $this->makeActivePo([$asset], PurchaseOrderStatus::Terbit);

            if ($status === PurchaseOrderStatus::Dibatalkan) {
                $order = $this->probe()->move($order, PurchaseOrderStatus::Dibatalkan, $user, note: 'batal');
            }

            $subject = $order->subject;

            try {
                $this->poWriter()->updateDraft($order, [
                    'mitra_id' => $this->vendor->id, 'subject' => 'Diubah', 'planned_start_date' => '2025-12-08', 'planned_end_date' => '2025-12-19',
                    'items' => [['asset_id' => $asset->id, 'unit_price' => '1.00', 'quantity' => 1]],
                ], null, $order->revision, $user);
                $this->fail("Penulis harus menjawab not_draft ({$status->value}).");
            } catch (PurchaseOrderException $e) {
                $this->assertSame(PurchaseOrderException::REASON_NOT_DRAFT, $e->reason);
            }

            $this->assertSame($subject, $order->fresh()->subject);

            foreach (['subject' => 'x', 'planned_start_date' => '2025-12-08', 'planned_end_date' => '2025-12-19'] as $column => $value) {
                $fresh = $order->fresh();
                $fresh->{$column} = $value;

                try {
                    $fresh->save();
                    $this->fail("Kolom {$column} berubah pada PO {$status->value}.");
                } catch (PurchaseOrderException $e) {
                    $this->assertNull($e->reason);
                    $this->assertStringContainsString($order->id, $e->getMessage());
                }
            }

            $this->assertSame($subject, $order->fresh()->subject);
        }
    }

    /**
     * S24: PO lama (kolom baru null) tetap terbuka di Detail, cetak, dan form Ubah, dan tetap dapat Terbit.
     */
    public function test_s24_a_po_with_null_header_columns_still_opens_and_can_be_issued(): void
    {
        $order = $this->makeDraft([$this->poAsset()]);
        DB::table('purchase_orders')->where('id', $order->id)->update(['subject' => null, 'planned_start_date' => null, 'planned_end_date' => null]);
        $order = $order->fresh();
        $this->assertNull($order->subject);

        $get = fn (string $route) => $this->actingAs($this->poUser())->withSession([TenantContext::SESSION_KEY => $this->tenant->id])->get(route($route, $order));

        $get('purchase-orders.show')->assertOk();
        $sheet = $get('purchase-orders.print')->assertOk()->viewData('page')['props']['sheet'];
        $this->assertNull($sheet['subject']);
        $this->assertNull($sheet['planned_start_date']);
        $this->assertNull($sheet['planned_end_date']);
        $get('purchase-orders.edit')->assertOk();

        $issued = app(PurchaseOrderLifecycle::class)->issueWithUpload($order, UploadedFile::fake()->create('po-ttd.pdf', 20, 'application/pdf'), $order->revision, $this->poUser());
        $this->assertSame(PurchaseOrderStatus::Terbit, $issued->status);
        $this->assertNull($issued->fresh()->subject);
    }

    /**
     * Urutan kejadian sejak TransactionBeginning terdekat sebelum INSERT `purchase_orders`: kueri pertamanya harus
     * pembacaan `assets` (kunci aset pertama, G-235/M66b). Penanda transaksi `prepare()` tidak dipakai.
     *
     * @param  callable(): mixed  $write
     * @return list<string> kueri sejak awal transaksi penyisip/pengubah PO, sampai penulisan PO
     */
    private function statementsInsideThePoTransaction(callable $write, string $poStatement): array
    {
        $log = [];
        Event::listen(TransactionBeginning::class, function () use (&$log): void {
            $log[] = 'BEGIN';
        });
        Event::listen(QueryExecuted::class, function (QueryExecuted $query) use (&$log): void {
            $log[] = strtolower($query->sql);
        });

        $write();

        $target = null;

        foreach ($log as $index => $entry) {
            if ($entry !== 'BEGIN' && str_starts_with($entry, $poStatement)) {
                $target = $index;
                break;
            }
        }

        $this->assertNotNull($target, "Pernyataan {$poStatement} tidak terekam.");

        $begin = null;

        for ($i = $target; $i >= 0; $i--) {
            if ($log[$i] === 'BEGIN') {
                $begin = $i;
                break;
            }
        }

        $this->assertNotNull($begin, 'Transaksi penulis PO tidak terekam.');

        return array_slice($log, $begin + 1, $target - $begin);
    }

    /**
     * S25: urutan kunci TIDAK berubah oleh isian baru: kueri pertama di transaksi penulis = `select` dari `assets`,
     * untuk create dan update dengan Perihal dan Rencana. Aturan baru dijalankan di luar transaksi tanpa query.
     */
    public function test_s25_the_first_statement_in_the_writer_transaction_is_still_the_asset_read(): void
    {
        $assets = [$this->poAsset(), $this->poAsset()];
        $payload = $this->poPayload($assets, ['subject' => 'Perihal', 'planned_start_date' => '2025-12-08', 'planned_end_date' => '2025-12-19']);

        $created = null;
        $createStatements = $this->statementsInsideThePoTransaction(function () use ($payload, &$created): void {
            $created = $this->poWriter()->create($payload, null, $this->poUser());
        }, 'insert into "purchase_orders"');

        $this->assertStringStartsWith('select', $createStatements[0]);
        $this->assertStringContainsString('from "assets"', $createStatements[0]);

        $order = $created;
        $updateStatements = $this->statementsInsideThePoTransaction(function () use ($order, $payload): void {
            $this->poWriter()->updateDraft($order, [...$payload, 'subject' => 'Perihal 2'], null, 1, $this->poUser());
        }, 'update "purchase_orders"');

        $this->assertStringStartsWith('select', $updateStatements[0]);
        $this->assertStringContainsString('from "assets"', $updateStatements[0]);
        $this->assertSame('Perihal 2', $order->fresh()->subject);
    }
}
