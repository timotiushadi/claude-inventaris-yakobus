<?php

namespace Tests\Concerns;

use App\Contracts\MasterData\AssetUsageProvider;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\Models\TestSharedMaster;
use Tests\Fixtures\Models\TestTenantMaster;
use Tests\Fixtures\Support\ArrayAssetUsageProvider;

/**
 * Tabel master semu untuk menguji pola dasar master (checkpoint 3.1) sebelum
 * master konkret lahir. Bentuk kolomnya mengikuti database-schema.md §1.3:
 * setiap master punya `is_active` dan `deleted_at`.
 *
 * Tabel semu tidak punya pemakai di tabel aset, jadi jawaban pemakaian aset
 * datang dari {@see ArrayAssetUsageProvider} (test double yang dipasang lewat
 * container) -- bukan dari provider domain, yang menolak tabel tak terdaftar.
 *
 * @see TestSharedMaster
 * @see TestTenantMaster
 */
trait CreatesTestMasterTables
{
    protected ArrayAssetUsageProvider $usage;

    protected function createTestMasterTables(): void
    {
        $this->usage = new ArrayAssetUsageProvider(app(TenantContext::class));
        $this->app->instance(AssetUsageProvider::class, $this->usage);

        Schema::create('test_shared_masters', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('code');
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->boolean('used_by_other_master')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('test_tenant_masters', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }
}
