<?php

namespace Tests\Feature\Assets;

use App\Contracts\Assets\AssetTransactionConditions;
use App\Support\Assets\PendingModuleTransactionConditions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Checkpoint 5.1a -- penjaga G-71: larangan PO aktif (BR-137) dan konfirmasi
 * Periode Stock Opname (BR-142) tidak boleh diam-diam tidak berlaku.
 *
 * Per method, test membandingkan dua hal: apakah tabel modulnya sudah ada, dan
 * apakah method itu masih dideklarasikan {@see PendingModuleTransactionConditions}
 * (jawaban "modul belum ada"). Tabel ada tetapi method masih sementara = GAGAL;
 * tabel belum ada tetapi sudah diganti = GAGAL juga (penjaganya perlu disamakan).
 *
 * Sejak 6.5a tabel `purchase_orders` ada dan `ActivePurchaseOrderConditions` menimpa `isInActivePurchaseOrder()`
 * (bukti merah: mengembalikan binding ke kelas sementara menggagalkan test "PO aktif"); `runningAuditPeriodId()`
 * masih dideklarasikan kelas sementara dan `stock_opname_periods` belum ada (Fase 7), jadi kasus itu tetap hijau.
 *
 * Batas penjaga: ia bergantung pada NAMA tabel (`purchase_orders`,
 * `stock_opname_periods`). Modul yang memakai nama tabel lain tidak terjaring;
 * perbarui daftar di bawah bila Fase 6/7 memilih nama berbeda.
 */
class AssetTransactionConditionsGuardTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function guardedMethods(): array
    {
        return [
            'PO aktif' => ['isInActivePurchaseOrder', 'purchase_orders', 'BR-137, Fase 6 (Purchase Order)'],
            'Periode Stock Opname' => ['runningAuditPeriodId', 'stock_opname_periods', 'BR-142, Fase 7 (Stock Opname)'],
        ];
    }

    #[DataProvider('guardedMethods')]
    public function test_pending_implementation_is_replaced_exactly_when_the_module_table_exists(string $method, string $table, string $rule): void
    {
        $implementation = app(AssetTransactionConditions::class);
        $declaredBy = (new ReflectionMethod($implementation, $method))->getDeclaringClass()->getName();
        $stillPending = $declaredBy === PendingModuleTransactionConditions::class;

        if (Schema::hasTable($table)) {
            $this->assertFalse(
                $stillPending,
                "Tabel [{$table}] sudah ada ({$rule}), tetapi {$method}() masih dideklarasikan PendingModuleTransactionConditions "
                .'sehingga aturannya diam-diam tidak berlaku (G-71). Ganti implementasi kontrak AssetTransactionConditions '
                .'dengan yang sungguhan, ubah binding di AppServiceProvider, lalu perbarui test ini.'
            );

            return;
        }

        $this->assertTrue(
            $stillPending,
            "Tabel [{$table}] belum ada, tetapi {$method}() sudah diganti dari PendingModuleTransactionConditions ({$declaredBy}). "
            .'Periksa apakah modulnya memakai nama tabel lain dan sesuaikan penjaga ini (G-71).'
        );
    }
}
