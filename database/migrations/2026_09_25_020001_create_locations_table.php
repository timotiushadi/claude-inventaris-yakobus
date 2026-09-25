<?php

use App\Models\Location;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Master Lokasi Utama & Ruangan (FR-03, BR-162, checkpoint 3.6), pola
     * satu tabel dua level sama seperti `master_categories` (3.3a):
     * `parent_id` NULL = Lokasi Utama (level `utama`), `parent_id` terisi =
     * Ruangan (level `ruangan`, induknya selalu baris Utama).
     *
     * Beda dengan `master_categories`: tabel ini **bertenant**
     * (`BelongsToTenant`), karena Ruangan milik satu tenant. Konsekuensinya
     * `code` **tidak** diberi `unique()` DB-level -- lihat catatan di bawah.
     *
     * `code` dipakai kedua level dengan arti berbeda: di Utama = kode 2
     * digit kelipatan sepuluh (10-90) atau 99 (placeholder "Tidak
     * Diketahui", BR-159); di Ruangan = kode 2 digit sub-lokasi di bawah
     * induknya (FR-04). `room_number` (nomor resmi "SY-30-10") dan
     * `photo_path` hanya dipakai Ruangan -- Utama sengaja tanpa keduanya
     * (FR-03: "Pengelompokan saja -- tanpa karakteristik/foto/QR").
     * `qr_url` disiapkan di sini tapi baru diisi checkpoint 3.7 (Detail
     * Ruangan & QR) -- kolom lahir sekarang supaya skemanya tidak berubah
     * lagi saat itu (database-schema.md §6).
     *
     * `name` ditambahkan di migrasi ini walau tidak tercantum eksplisit di
     * daftar kolom `locations` pada database-schema.md §6 -- keperluannya
     * jelas dari UI Blueprint (SCR-L15/E01/E02/E04 semua menampilkan
     * "nama"), dan kolom lain (`master_items`, `divisions`, `borrowers`) di
     * baris tabel yang sama semuanya mencantumkan `name`. Diperlakukan
     * sebagai kelalaian penulisan dokumen, bukan keputusan yang perlu
     * dibuka ke pemilik proyek.
     *
     * **Keputusan kode 99 lintas tenant (klarifikasi DD-44, checkpoint
     * 3.6).** `docs/prd/12-migrasi-data-lama.md` BR-159 menyebut placeholder
     * "Tidak Diketahui" **per tenant** di kedua tingkat -- jadi ada TIGA
     * baris Utama kode 99 (satu per tenant SY/JP/AG), masing-masing dengan
     * satu baris Ruangan placeholder di bawahnya. Ini bertentangan dengan
     * bacaan literal "`UNIQUE(code)` untuk baris level Utama" di
     * database-schema.md §6 bila diterapkan sebagai constraint DB polos,
     * karena tiga baris kode 99 akan saling melanggar. Karena MySQL tidak
     * punya unique index parsial yang mudah, keunikan kode Utama (kecuali
     * 99) diperiksa di lapisan aplikasi ({@see Location},
     * form request), bukan constraint DB. Yang dipasang di skema hanya
     * `UNIQUE(parent_id, code)` -- itu sudah cukup mencegah dua Ruangan
     * dengan kode sub-lokasi sama di bawah induk yang sama, dan tidak
     * terganggu oleh Utama (yang `parent_id`-nya selalu NULL, sehingga tidak
     * saling membandingkan lewat index itu).
     */
    public function up(): void
    {
        Schema::create('locations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('parent_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->enum('level', ['utama', 'ruangan']);
            $table->char('code', 2);
            $table->string('name', 64);
            $table->string('room_number', 20)->nullable();
            $table->string('photo_path')->nullable();
            $table->string('qr_url')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['parent_id', 'code']);
            $table->unique(['tenant_id', 'room_number']);
            $table->index(['tenant_id', 'level']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('locations');
    }
};
