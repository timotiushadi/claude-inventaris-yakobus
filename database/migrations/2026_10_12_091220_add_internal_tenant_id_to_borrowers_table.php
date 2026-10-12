<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Penanda Peminjam "Internal -- Tenant [Kode]" (BR-155, DD-40, G-164, ADR-0012),
     * checkpoint 5.5a. Kolom ini menunjuk tenant sasaran peminjaman; kosong untuk
     * Peminjam biasa. Hanya kolomnya yang lahir di sini: validasi (tidak boleh sama
     * dengan tenant pemilik, satu Peminjam Internal aktif per tenant sasaran) dijaga
     * aplikasi di Master Peminjam.
     *
     * Indeks diberi nama eksplisit dan dibuat SEBELUM kunci asing, sehingga MySQL
     * memakainya untuk kunci asing dan `down()` dapat membuang keduanya terurut
     * (kunci asing dulu, baru indeks, baru kolom).
     */
    public function up(): void
    {
        Schema::table('borrowers', function (Blueprint $table) {
            $table->uuid('internal_tenant_id')->nullable()->after('tenant_id');
            $table->index('internal_tenant_id', 'borrowers_internal_tenant_id_index');
            $table->foreign('internal_tenant_id', 'borrowers_internal_tenant_id_foreign')
                ->references('id')->on('tenants')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('borrowers', function (Blueprint $table) {
            $table->dropForeign('borrowers_internal_tenant_id_foreign');
            $table->dropIndex('borrowers_internal_tenant_id_index');
            $table->dropColumn('internal_tenant_id');
        });
    }
};
