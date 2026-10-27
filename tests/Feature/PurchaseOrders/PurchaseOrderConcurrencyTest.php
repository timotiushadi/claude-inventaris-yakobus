<?php

namespace Tests\Feature\PurchaseOrders;

use App\Enums\PurchaseOrderType;
use App\Exceptions\PurchaseOrderException;
use App\Support\Assets\FiscalCalendar;
use App\Support\PurchaseOrders\PoNumberIssuer;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsConcurrencyWorld;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\Concerns\RunsConcurrentWorker;
use Tests\TestCase;

/**
 * Checkpoint 6.5a (M79; M80 dan seterusnya menyusul di tahap 2): penomoran PO dari proses PHP terpisah ke MySQL
 * sungguhan. Dua penerbit nomor Rutin bersamaan, baris penghitung SUDAH disiapkan (`prepare()` di luar transaksi,
 * G-67): keduanya tertahan di `lockForUpdate` baris penghitung yang dipegang penahan, lalu berjalan satu per satu
 * dan mendapat `0001` dan `0002` tanpa deadlock (1213) dan tanpa nomor ganda.
 *
 * Tanpa `lockForUpdate`, bacaan biasa memakai snapshot (tidak menunggu), dua penerbit sama-sama membaca 0 dan
 * menulis 1 sesudah penahan commit: nomor ganda `0001` (dibuktikan lewat mutasi lokal, tidak di-commit).
 */
#[Group('mysql')]
class PurchaseOrderConcurrencyTest extends TestCase
{
    use BuildsConcurrencyWorld, RequiresMySqlTestDatabase, RunsConcurrentWorker;

    /**
     * M79 -- dua penerbit nomor bersamaan: `0001` dan `0002`, penghitung 2, tanpa 1213.
     */
    public function test_m79_two_concurrent_number_issuers_get_consecutive_numbers_without_deadlock(): void
    {
        app(PoNumberIssuer::class)->prepare(PurchaseOrderType::Rutin, PoNumberIssuer::yearNow());
        $counterId = (string) DB::table('po_number_counters')->value('id');
        $job = ['issue_po_number', ['tenant_id' => $this->sy->id, 'po_type' => PurchaseOrderType::Rutin->value]];

        $results = $this->raceBehindRowLock('po_number_counters', $counterId, [$job, $job]);

        foreach ($results as $result) {
            $this->assertNotSame('40001', $result['exception']['sql_state'] ?? null, 'Deadlock (1213) tidak boleh terjadi: '.json_encode($results));
            $this->assertTrue($result['ok'], json_encode($results));
        }

        $year = FiscalCalendar::now()->year;
        $numbers = array_map(fn (array $result): string => $result['data']['po_number'], $results);
        sort($numbers);

        $this->assertSame(["SY/PO/R/0001/{$year}", "SY/PO/R/0002/{$year}"], $numbers);
        $this->assertSame(2, (int) DB::table('po_number_counters')->value('last_number'));
        $this->assertSame(1, DB::table('po_number_counters')->count(), 'Satu baris penghitung, tidak dibuat ulang.');
    }

    /**
     * M79b -- Draft yang gagal SESUDAH nomor terbit di proses lain: proses anak menerbitkan nomor lalu melempar
     * sebelum commit; induk membaca lewat koneksinya sendiri dan melihat penghitung kembali ke 0 (rollback sungguhan
     * lintas koneksi, bukan semantik savepoint SQLite). Nomor berikutnya tetap `0001`.
     */
    public function test_m79b_a_child_that_fails_after_issuing_a_number_leaves_the_counter_untouched_for_the_parent(): void
    {
        app(PoNumberIssuer::class)->prepare(PurchaseOrderType::Rutin, PoNumberIssuer::yearNow());
        $params = ['tenant_id' => $this->sy->id, 'po_type' => PurchaseOrderType::Rutin->value];

        $failed = $this->collectWorker($this->startWorker('issue_po_number_then_fail', $params));

        $this->assertFalse($failed['ok'], json_encode($failed));
        $this->assertSame(\RuntimeException::class, $failed['exception']['class']);
        $this->assertSame(0, (int) DB::table('po_number_counters')->value('last_number'), 'Rollback anak harus mengembalikan penghitung.');

        $next = $this->collectWorker($this->startWorker('issue_po_number', $params));
        $this->assertTrue($next['ok'], json_encode($next));
        $this->assertSame('SY/PO/R/0001/'.PoNumberIssuer::yearNow(), $next['data']['po_number']);
    }

    /**
     * M79c -- `issue()` tanpa transaksi pembungkus ditolak (`numberOutsideTransaction`): kunci `FOR UPDATE` di
     * autocommit dilepas seketika, jadi penghitung tidak terlindungi. Grup `mysql` tidak membungkus test dalam
     * transaksi, jadi tingkat transaksi benar-benar 0 (di SQLite `RefreshDatabase` selalu >= 1).
     */
    public function test_m79c_issuing_a_number_outside_a_transaction_is_refused(): void
    {
        $issuer = app(PoNumberIssuer::class);
        $year = PoNumberIssuer::yearNow();
        $issuer->prepare(PurchaseOrderType::Rutin, $year);
        $this->assertSame(0, DB::transactionLevel(), 'Prasyarat: tanpa transaksi pembungkus.');

        try {
            $issuer->issue(PurchaseOrderType::Rutin, $year);
            $this->fail('issue() di luar transaksi seharusnya ditolak.');
        } catch (PurchaseOrderException $e) {
            $this->assertNull($e->reason);
            $this->assertStringContainsString('di dalam transaksi', $e->getMessage());
        }

        $this->assertSame(0, (int) DB::table('po_number_counters')->value('last_number'));
    }
}
