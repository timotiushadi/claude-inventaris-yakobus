<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Identitas Penerbit lembar PO (alamat, telepon, jalur logo), checkpoint 6.6c. Hanya `TenantIdentitySeeder`
     * yang menulisnya (tidak ada rute tulis); `TenantSeeder` tidak memuatnya supaya tidak tertimpa. `logo_path`
     * relatif terhadap `public/` dan diperiksa polanya saat dibaca. Data lama null (lembar menampilkan "—").
     * TANPA indeks dan TANPA UNIQUE (peringatan galat 1553 tidak berlaku). Tabel `tenants` hanya tiga baris,
     * jadi `ALGORITHM` tidak perlu dipikirkan.
     */
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('address', 500)->nullable()->after('color_token');
            $table->string('phone', 30)->nullable()->after('address');
            $table->string('logo_path', 255)->nullable()->after('phone');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['address', 'phone', 'logo_path']);
        });
    }
};
