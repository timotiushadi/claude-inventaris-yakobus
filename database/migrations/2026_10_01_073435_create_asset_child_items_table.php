<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Item Anak Tipe A (Kewajiban Berjadwal) dan Tipe B (Komponen Fisik) dalam
     * satu tabel (DD-07, BR-31), checkpoint 4.5a. Kolom khusus satu tipe boleh
     * kosong; kelengkapan per tipe dijaga lapisan aplikasi, bukan database.
     * Kolom Tipe B dibuat sekarang supaya skema cukup satu migrasi; logikanya
     * dikerjakan di 4.5b.
     *
     * Tipe A menyimpan periode terakhir pada barisnya: `due_date` (tenggat
     * periode berjalan), `paid_date` (tanggal bayar periode terakhir), dan
     * `next_due_date` (tenggat berikutnya, dihitung otomatis; kosong untuk
     * "sekali saja" yang sudah dituntaskan). `anchor_day`/`anchor_month`
     * menyimpan jangkar tanggal yang diambil dari tenggat pertama (tanggal
     * tetap, serta bulanan/tahunan basis tenggat supaya siklus tidak bergeser
     * akibat jepit akhir bulan). Jangkar adalah keputusan 4.5a (akan dicatat
     * G-xx), bukan bagian BR-35. Biaya hanya ada di riwayat penuntasan (BR-34).
     *
     * Semua kunci asing RESTRICT (ADR-0007 D-07). `tenant_id` ada di tabel ini
     * sendiri (ADR-0001) dan harus sama dengan tenant aset induknya. Item Anak
     * tidak punya nomor aset/QR (BR-32).
     */
    public function up(): void
    {
        Schema::create('asset_child_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('asset_id')->constrained('assets')->restrictOnDelete();
            $table->string('type', 1);
            $table->string('name', 100);
            $table->boolean('is_active')->default(true);

            // Tipe A -- Kewajiban Berjadwal
            $table->string('interval_type', 20)->nullable();
            $table->unsignedSmallInteger('interval_value')->nullable();
            $table->string('interval_basis', 10)->nullable();
            $table->unsignedTinyInteger('anchor_day')->nullable();
            $table->unsignedTinyInteger('anchor_month')->nullable();
            $table->date('due_date')->nullable();
            $table->date('paid_date')->nullable();
            $table->date('next_due_date')->nullable();

            // Tipe B -- Komponen Fisik (logika di 4.5b)
            $table->unsignedSmallInteger('quantity')->nullable();
            $table->foreignUuid('master_unit_id')->nullable()->constrained('master_units')->restrictOnDelete();
            $table->foreignUuid('master_status_id')->nullable()->constrained('master_statuses')->restrictOnDelete();

            $table->foreignUuid('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['tenant_id', 'asset_id', 'type'], 'aci_tenant_asset_type_idx');
            // Tenggat aktif = due_date bila belum dibayar, selain itu next_due_date
            // (kueri tenggat kelak memakai salah satunya, jadi keduanya diindeks).
            $table->index(['tenant_id', 'type', 'next_due_date'], 'aci_tenant_type_next_due_idx');
            $table->index(['tenant_id', 'type', 'due_date'], 'aci_tenant_type_due_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('asset_child_items');
    }
};
