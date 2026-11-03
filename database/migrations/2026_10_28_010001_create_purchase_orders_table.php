<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Purchase Order (FR-13, BR-51, BR-137, DD-48), checkpoint 6.5a. Kepala PO: jenis (rutin
     * atau insidental, beku sejak Draft disimpan), nomor `SY/PO/R/0001/2026` (G-194), Mitra
     * pelaksana, status, dan penawaran final untuk Draft Insidental (K-5 a). TANPA
     * `payment_status`, `invoice_path`, dan `signed_scan_path`: pembayaran dan berkas
     * bertanda tangan milik 6.6 dan 6.11 (G-196).
     *
     * `number_year` dan `number_sequence` memecah nomor untuk UNIQUE per jenis dan tahun;
     * `po_number` UNIQUE per tenant. `revision` naik pada setiap penulisan Draft dan transisi
     * (dasar `expected_revision`, G-70 butir 3). Seluruh kunci asing RESTRICT (ADR-0007 D-07);
     * nama indeks eksplisit karena nama otomatisnya melewati batas 64 karakter MySQL.
     */
    public function up(): void
    {
        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->string('po_number', 30);
            $table->string('po_type', 20);
            $table->unsignedSmallInteger('number_year');
            $table->unsignedInteger('number_sequence');
            $table->foreignUuid('mitra_id')->constrained('partners')->restrictOnDelete();
            $table->string('status', 20);
            $table->text('problem_description')->nullable();
            $table->text('note')->nullable();
            $table->string('offer_path')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->foreignUuid('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'po_number'], 'po_tenant_number_unique');
            $table->unique(['tenant_id', 'po_type', 'number_year', 'number_sequence'], 'po_tenant_type_year_seq_unique');
            $table->index(['tenant_id', 'status'], 'po_tenant_status_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('purchase_orders');
    }
};
