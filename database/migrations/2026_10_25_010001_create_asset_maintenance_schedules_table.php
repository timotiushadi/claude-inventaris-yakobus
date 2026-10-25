<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Jadwal Pemeliharaan Aset (DD-47, BR-169, FR-12 Jalur A), checkpoint 6.2a:
     * satu jadwal per aset (UNIQUE `asset_id`, ERD `||--o|`). Jadwal TIDAK memuat
     * Jenis Pekerjaan (keputusan pemilik 25 Oktober 2026, MRD DD-47); Jenis
     * Pekerjaan baru dipakai catatan pemeliharaan (6.3), jadi tabel ini tidak
     * punya kunci asing ke tabel master mana pun.
     *
     * Definisi interval memakai mesin bersama dengan Item Anak Tipe A
     * (`DueDateCalculator`): jenis, nilai (1..100, null untuk "sekali saja"),
     * basis, dan jangkar tanggal (`anchor_day`/`anchor_month`, penjabaran G-26).
     * `next_due_at` diisi pengguna untuk tenggat pertama; `last_maintained_at`
     * opsional. Keduanya hanya berubah lewat penulis resmi (model menjaganya).
     *
     * Bukan tabel master (tanpa `deleted_at`) dan bukan tabel hanya-tambah:
     * jadwal diubah di tempat dan dinonaktifkan lewat `is_active`, tidak dihapus.
     * Semua kunci asing RESTRICT (ADR-0007 D-07). `tenant_id` ada di tabel ini
     * sendiri (ADR-0001, G-203) dan harus sama dengan tenant aset induknya.
     * Indeks tenggat disiapkan untuk pemindaian jatuh tempo di 6.4.
     */
    public function up(): void
    {
        Schema::create('asset_maintenance_schedules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('asset_id')->constrained('assets')->restrictOnDelete();

            $table->string('interval_type', 20);
            $table->unsignedSmallInteger('interval_value')->nullable();
            $table->string('interval_basis', 10)->nullable();
            $table->unsignedTinyInteger('anchor_day')->nullable();
            $table->unsignedTinyInteger('anchor_month')->nullable();

            $table->date('last_maintained_at')->nullable();
            $table->date('next_due_at')->nullable();
            $table->boolean('is_active')->default(true);

            $table->foreignUuid('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            // DD-47 "PER ASET": paling banyak satu jadwal per aset.
            $table->unique('asset_id', 'ams_asset_unique');
            $table->index(['tenant_id', 'is_active', 'next_due_at'], 'ams_tenant_active_next_due_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('asset_maintenance_schedules');
    }
};
