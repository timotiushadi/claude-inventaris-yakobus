<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\MySqlConnection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Peminjaman aset (BR-131..BR-135, BR-148, DD-29), checkpoint 5.4a. Satu baris
     * per peminjaman; baris "terbuka" selama `actual_return_date` kosong dan diisi
     * SEKALI saat pengembalian. Keterlambatan tidak disimpan: dihitung saat dibaca
     * dari `planned_return_date` (G-85), jadi tidak ada kolom penanda dan tidak ada
     * penjadwal.
     *
     * `open_asset_id` adalah kolom turunan (virtual) yang berisi `asset_id` hanya
     * selama peminjaman masih terbuka; UNIQUE-nya menjamin satu aset paling banyak
     * satu peminjaman terbuka (lapis terakhir, penjaga utamanya kunci aset di
     * `AssetLoanRecorder`). NULL berulang diizinkan, jadi banyak baris tertutup
     * per aset sah. Kolom ini tidak boleh ditulis (INSERT/UPDATE ke kolom turunan
     * gagal), jadi tidak masuk `$fillable` maupun pabrik.
     *
     * Seluruh kunci asing RESTRICT (ADR-0007 D-07). Indeks `open_due_index` diberi
     * nama eksplisit karena nama otomatisnya 66 karakter, melewati batas 64 MySQL.
     * `returned_by` dan `updated_at` ada demi jejak siapa/kapan menutup peminjaman.
     */
    public function up(): void
    {
        Schema::create('asset_loans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('asset_id')->constrained('assets')->restrictOnDelete();
            $table->foreignUuid('borrower_id')->constrained('borrowers')->restrictOnDelete();
            $table->date('loan_date');
            $table->date('planned_return_date');
            $table->text('note')->nullable();
            $table->date('actual_return_date')->nullable();
            $table->string('returned_by_name', 100)->nullable();
            $table->text('return_condition_note')->nullable();
            $table->foreignUuid('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('returned_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->uuid('open_asset_id')->nullable()->virtualAs($this->openAssetExpression());
            $table->unique('open_asset_id', 'asset_loans_open_asset_id_unique');

            $table->index(['tenant_id', 'asset_id', 'loan_date'], 'asset_loans_tenant_asset_loan_date_index');
            $table->index(['tenant_id', 'actual_return_date', 'planned_return_date'], 'asset_loans_open_due_index');
        });
    }

    /**
     * MariaDB (server tujuan deploy, jalur D, issue #323) menolak kolom generated ber-indeks
     * yang membaca kolom CHAR apa adanya (galat 1901: hasilnya bergantung `sql_mode`
     * PAD_CHAR_TO_FULL_LENGTH). `rtrim()` menghilangkan ketergantungan itu. MySQL dan SQLite
     * memakai ekspresi lama tanpa perubahan.
     */
    private function openAssetExpression(): string
    {
        $connection = Schema::getConnection();
        $expression = 'case when actual_return_date is null then asset_id end';

        return $connection instanceof MySqlConnection && $connection->isMaria()
            ? str_replace('then asset_id end', 'then rtrim(asset_id) end', $expression)
            : $expression;
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Membuang tabel tanpa menurunkan penanda akan meninggalkan aset macet
        // (`is_on_loan = true` tanpa baris terbuka, G-140). Penanda hanya berarti
        // selama ada peminjaman, jadi dipulihkan sebelum tabel dibuang.
        if (Schema::hasTable('assets') && Schema::hasColumn('assets', 'is_on_loan')) {
            DB::table('assets')->where('is_on_loan', true)->update(['is_on_loan' => false]);
        }

        Schema::dropIfExists('asset_loans');
    }
};
