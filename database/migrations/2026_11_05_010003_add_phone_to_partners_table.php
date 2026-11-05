<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Telepon Mitra opsional (FR-11), tercetak di lembar PO sebagai "Telp : ..." (checkpoint 6.6c). Teks bebas
     * (bukan format baku). Ditulis `PartnerController` (jejak K-8 otomatis). Mitra lama: null. TANPA indeks dan
     * TANPA UNIQUE (peringatan galat 1553 tidak berlaku).
     */
    public function up(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            $table->string('phone', 30)->nullable()->after('contact_pic');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            $table->dropColumn('phone');
        });
    }
};
