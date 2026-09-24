<?php

namespace Tests\Concerns;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\Models\TestSharedMaster;
use Tests\Fixtures\Models\TestTenantMaster;

/**
 * Tabel master semu untuk menguji pola dasar master (checkpoint 3.1) sebelum
 * master konkret lahir. Bentuk kolomnya mengikuti database-schema.md §1.3:
 * setiap master punya `is_active` dan `deleted_at`.
 *
 * Fixture pemakaian aset diarahkan ke tests/Fixtures/asset-usage, bukan
 * fixture pengembangan.
 *
 * @see TestSharedMaster
 * @see TestTenantMaster
 */
trait CreatesTestMasterTables
{
    protected function createTestMasterTables(): void
    {
        config(['master_data.asset_usage_fixture_path' => base_path('tests/Fixtures/asset-usage')]);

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
