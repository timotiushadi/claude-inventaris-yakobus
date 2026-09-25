<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Master Mitra (BR-152, DD-?? -- FR-11 `docs/prd/07-mitra-po-pemeliharaan.md`),
     * checkpoint 3.5, SCR-L09. Daftar tertutup bersama seluruh tenant (tanpa
     * `tenant_id`) -- pengelolaannya dibatasi Policy ke Admin tenant SY saja
     * (BR-152), bukan lewat scope tenant.
     *
     * `role` bernilai supplier/vendor/both; `work_category` wajib hanya bila
     * peran vendor atau keduanya (divalidasi di request, bukan di database).
     *
     * Nama tidak diberi UNIQUE di database (pola master_units): baris yang
     * dibuang tetap ada dan namanya boleh dipakai lagi. Keunikan di antara
     * baris yang belum dibuang dijaga validasi (3.4-D).
     */
    public function up(): void
    {
        Schema::create('partners', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 150);
            $table->string('role', 20);
            $table->string('work_category', 150)->nullable();
            $table->string('bank_account', 100);
            $table->string('contact_pic', 150);
            $table->string('address', 500);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index('name');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('partners');
    }
};
