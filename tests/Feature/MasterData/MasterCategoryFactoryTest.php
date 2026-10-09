<?php

namespace Tests\Feature\MasterData;

use App\Models\MasterCategory;
use Database\Seeders\MasterCategorySeeder;
use Database\Seeders\MasterUnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

/**
 * Pabrik Kategori Induk tidak boleh menabrak kode yang sudah ada (UNIQUE
 * `master_categories.code`, BR-03). Dulu kodenya acak murni sehingga test yang
 * memakai pabrik ini bersama seed kadang gagal secara acak.
 */
class MasterCategoryFactoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_factory_never_reuses_seeded_or_discarded_parent_codes(): void
    {
        $this->seed([MasterUnitSeeder::class, MasterCategorySeeder::class]);
        $seeded = MasterCategory::query()->whereNull('parent_id')->pluck('code')->all();

        $discarded = MasterCategory::factory()->create();
        $discarded->discard();

        // 99 kode - 14 seed - 1 dibuang = 84 yang masih bebas: semuanya terpakai tanpa tabrakan.
        $created = MasterCategory::factory()->count(84)->create();

        $codes = $created->pluck('code')->all();
        $this->assertCount(84, array_unique($codes));
        $this->assertSame([], array_intersect($codes, $seeded));
        $this->assertNotContains($discarded->code, $codes);
    }

    public function test_factory_fails_loudly_when_every_parent_code_is_taken(): void
    {
        $this->seed([MasterUnitSeeder::class, MasterCategorySeeder::class]);
        MasterCategory::factory()->count(85)->create();

        $this->expectException(RuntimeException::class);

        MasterCategory::factory()->create();
    }
}
