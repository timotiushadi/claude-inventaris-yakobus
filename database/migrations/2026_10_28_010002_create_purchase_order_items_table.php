<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Baris aset pada PO (FR-13, BR-137, G-195), checkpoint 6.5a. Anak sejati PO, jadi kunci
     * asing ke `purchase_orders` CASCADE (ADR-0007 bagian 4); kunci asing ke `assets` RESTRICT.
     * `total_price` dihitung server dalam sen (string, tidak pernah float).
     *
     * `active_asset_id` TANPA kunci asing: salinan `asset_id` selama PO aktif, null di Draft dan
     * sesudah Ditutup atau Dibatalkan. UNIQUE-nya (`poi_active_asset_unique`) menjamin satu aset
     * paling banyak satu PO aktif (G-195; NULL berulang diizinkan), lapis terakhir; penjaga
     * utamanya penanda `assets.active_purchase_order_id` di bawah kunci aset (K-1). Tanpa kunci
     * asing sengaja: baris anak ber-FK memasang kunci BERSAMA pada baris induk saat disisipkan.
     *
     * `poi_po_asset_unique` diawali kolom kunci asing `purchase_order_id`, sehingga MySQL
     * memakainya sebagai indeks kunci asing itu: membuangnya kelak WAJIB memakai pola migrasi
     * `2026_10_09_020001` (galat 1553).
     */
    public function up(): void
    {
        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('purchase_order_id')->constrained('purchase_orders')->cascadeOnDelete();
            $table->foreignUuid('asset_id')->constrained('assets')->restrictOnDelete();
            $table->decimal('unit_price', 18, 2);
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('total_price', 18, 2);
            $table->text('note')->nullable();
            $table->uuid('active_asset_id')->nullable();
            $table->timestamps();

            $table->unique(['purchase_order_id', 'asset_id'], 'poi_po_asset_unique');
            $table->unique('active_asset_id', 'poi_active_asset_unique');
            $table->index(['tenant_id', 'asset_id'], 'poi_tenant_asset_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('purchase_order_items');
    }
};
