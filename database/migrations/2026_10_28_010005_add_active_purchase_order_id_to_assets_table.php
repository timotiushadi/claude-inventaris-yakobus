<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Penanda "aset dalam PO aktif" di baris aset (BR-137, K-1, G-195), checkpoint 6.5a. Terisi
     * id PO selama PO itu aktif (Terbit, Dalam Pengerjaan, Selesai), null selainnya. Pemindah,
     * peminjam, penghibah, pengubah status, dan pencatat pemeliharaan membacanya dari baris aset
     * yang SUDAH mereka kunci: nol kunci tambahan, tanpa gap lock (pola `is_on_loan`).
     * Kolom terjaga (`Asset::GUARDED_COLUMNS`); hanya berubah lewat `PurchaseOrderLifecycle`.
     * Kunci asing RESTRICT ke `purchase_orders`; tidak melingkar karena PO tidak menunjuk aset.
     * Data lama: belum ada PO, jadi kolom null tanpa pengisian mundur.
     */
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->foreignUuid('active_purchase_order_id')->nullable()->after('is_on_loan')
                ->constrained('purchase_orders')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     *
     * Kunci asing dibuang lebih dulu; kolom tanpa UNIQUE sehingga tidak ada galat 1553.
     */
    public function down(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->dropForeign(['active_purchase_order_id']);
        });

        Schema::table('assets', function (Blueprint $table) {
            $table->dropColumn('active_purchase_order_id');
        });
    }
};
