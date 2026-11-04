<?php

namespace Tests\Feature\PurchaseOrders;

use App\Contracts\PurchaseOrders\WorkSessionTerminator;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Support\PurchaseOrders\PendingWorkSessionTerminator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\AssertionFailedError;
use Tests\TestCase;

/**
 * Checkpoint 6.6a, D17 (G-200, Q7) -- penjaga Sesi Kerja: implementasi sementara {@see PendingWorkSessionTerminator}
 * menjawab "modul belum ada" dan tidak menutup sesi apa pun. Begitu tabel `work_sessions` lahir (6.7) sementara binding
 * kontrak masih implementasi sementara itu, test ini GAGAL; sebaliknya, bila binding sudah diganti sementara tabelnya belum
 * ada, GAGAL juga (penjaga perlu disamakan). Pola `AssetTransactionConditionsGuardTest`. Batas: bergantung pada NAMA tabel
 * `work_sessions`; bila 6.7 memakai nama lain, ubah daftar di bawah.
 */
class WorkSessionTerminatorGuardTest extends TestCase
{
    use RefreshDatabase;

    private function assertGuardHolds(): void
    {
        $implementation = app(WorkSessionTerminator::class);
        $stillPending = $implementation instanceof PendingWorkSessionTerminator;

        if (Schema::hasTable('work_sessions')) {
            $this->assertFalse(
                $stillPending,
                'Tabel [work_sessions] sudah ada (6.7), tetapi WorkSessionTerminator masih PendingWorkSessionTerminator sehingga '
                .'pembatalan PO diam-diam tidak menutup Sesi Kerja (G-200). Ganti implementasinya, ubah binding di AppServiceProvider, '
                .'lalu perbarui test ini.'
            );

            return;
        }

        $this->assertTrue(
            $stillPending,
            'Tabel [work_sessions] belum ada, tetapi WorkSessionTerminator sudah diganti dari PendingWorkSessionTerminator ('
            .$implementation::class.'). Periksa apakah modulnya memakai nama tabel lain dan sesuaikan penjaga ini (G-200).'
        );
    }

    public function test_d17_the_pending_terminator_is_replaced_exactly_when_the_work_sessions_table_exists(): void
    {
        $this->assertGuardHolds();
    }

    private function guardFailure(): ?AssertionFailedError
    {
        try {
            $this->assertGuardHolds();
        } catch (AssertionFailedError $e) {
            return $e;
        }

        return null;
    }

    public function test_d17_the_guard_goes_red_when_a_work_sessions_table_appears_while_the_pending_terminator_is_still_bound(): void
    {
        $this->assertFalse(Schema::hasTable('work_sessions'));
        Schema::create('work_sessions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
        });

        try {
            $failure = $this->guardFailure();
        } finally {
            Schema::drop('work_sessions');
        }

        $this->assertNotNull($failure, 'Penjaga seharusnya merah begitu tabel work_sessions ada sementara binding masih sementara.');
        $this->assertStringContainsString('sudah ada (6.7)', $failure->getMessage());
        $this->assertNull($this->guardFailure(), 'Setelah tabel dibuang penjaga kembali hijau.');
    }

    public function test_d17_the_guard_goes_red_when_the_terminator_is_replaced_before_the_table_exists(): void
    {
        app()->bind(WorkSessionTerminator::class, fn () => new class implements WorkSessionTerminator
        {
            public function terminateForCancellation(PurchaseOrder $order, User $by): void {}
        });

        $failure = $this->guardFailure();

        $this->assertNotNull($failure, 'Penjaga seharusnya merah bila binding diganti sebelum tabelnya ada.');
        $this->assertStringContainsString('belum ada', $failure->getMessage());
    }
}
