<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Riwayat Item Anak, hanya tambah (BR-65, DD-08, S-04), checkpoint 4.5a.
     * Satu tabel untuk dua jenis baris: penuntasan Tipe A dan perubahan status
     * Tipe B, dibedakan kolom `type`. Tanpa `updated_at`; seluruh kunci asing
     * RESTRICT (ADR-0007 D-07). Lapis penolakan ubah/hapus ada di trait
     * `AppendOnly`.
     *
     * `asset_id` disalin dari item supaya linimasa per aset terbaca tanpa join.
     * `cost` (Tipe A) adalah pengeluaran, tidak menambah nilai buku (BR-34).
     * `fiscal_year` wajib dan dihitung memakai zona WIB (ADR-0007 D-02).
     */
    public function up(): void
    {
        Schema::create('asset_child_item_histories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('asset_child_item_id')->constrained('asset_child_items')->restrictOnDelete();
            $table->foreignUuid('asset_id')->constrained('assets')->restrictOnDelete();
            $table->string('type', 1);

            // Tipe A -- penuntasan
            $table->date('period_due_date')->nullable();
            $table->date('paid_date')->nullable();
            $table->date('next_due_date')->nullable();
            $table->decimal('cost', 18, 2)->nullable();

            // Tipe B -- perubahan status (logika di 4.5b)
            $table->foreignUuid('from_status_id')->nullable()->constrained('master_statuses')->restrictOnDelete();
            $table->foreignUuid('to_status_id')->nullable()->constrained('master_statuses')->restrictOnDelete();
            $table->string('source_type', 30)->nullable();

            $table->text('note')->nullable();
            $table->unsignedSmallInteger('fiscal_year');
            $table->foreignUuid('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tenant_id', 'asset_id', 'created_at'], 'acih_tenant_asset_created_idx');
            $table->index(['tenant_id', 'asset_child_item_id', 'created_at'], 'acih_tenant_item_created_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('asset_child_item_histories');
    }
};
