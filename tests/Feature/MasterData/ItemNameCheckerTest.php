<?php

namespace Tests\Feature\MasterData;

use App\Models\MasterCategory;
use App\Models\MasterConsumableKeyword;
use App\Models\MasterItem;
use App\Models\Tenant;
use App\Support\MasterData\ItemNameChecker;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterCategorySeeder;
use Database\Seeders\MasterUnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Checkpoint 3.3b -- ambang "mirip" dan kata kunci habis pakai (keputusan
 * 3.3b-B, BR-178). Ambang selisih huruf: 2 bila nama lebih pendek >= 6
 * huruf, 1 bila >= 4, selain itu hanya yang sama persis setelah dibersihkan.
 */
class ItemNameCheckerTest extends TestCase
{
    use RefreshDatabase;

    private ItemNameChecker $checker;

    private MasterCategory $sub;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([MasterUnitSeeder::class, MasterCategorySeeder::class]);
        app(TenantContext::class)->set(Tenant::factory()->create(['code' => 'SY']), remember: false);
        $this->checker = app(ItemNameChecker::class);
        $this->sub = MasterCategory::query()->whereNotNull('parent_id')->orderBy('name')->firstOrFail();
    }

    public function test_similarity_thresholds_follow_the_shorter_name(): void
    {
        $this->item('Speaker Aktif');
        $this->item('Kursi');
        $this->item('Meja');
        $this->item('Aki');

        // >= 6 huruf: selisih 2 mirip, selisih 3 tidak.
        $this->assertSame(['Speaker Aktif'], $this->similar('Speaker Aktiv'));
        $this->assertSame(['Speaker Aktif'], $this->similar('Speaker Akti'));
        $this->assertSame([], $this->similar('Speaker Ak'));

        // 4-5 huruf: selisih 1 mirip, selisih 2 tidak.
        $this->assertSame(['Kursi'], $this->similar('Kursy'));
        $this->assertSame([], $this->similar('Kurss i x'));
        $this->assertSame(['Meja'], $this->similar('Meje'));
        $this->assertSame([], $this->similar('Mejaxy'));

        // < 4 huruf: hanya yang sama persis setelah dibersihkan.
        $this->assertSame(['Aki'], $this->similar('AKI'));
        $this->assertSame([], $this->similar('Ako'));
    }

    public function test_cleaning_ignores_case_spaces_punctuation_and_word_order(): void
    {
        $this->item('Kursi Lipat Besi');

        foreach (['kursi-lipat besi', 'Besi, Kursi Lipat', 'KURSI  LIPAT   BESI'] as $name) {
            $this->assertSame(['Kursi Lipat Besi'], $this->similar($name), $name);
        }
    }

    public function test_an_item_never_matches_itself(): void
    {
        $item = $this->item('Speaker Aktif');

        $this->assertSame([], array_column($this->checker->warnings('Speaker Aktif', $item->id)['similar'], 'name'));
    }

    public function test_only_active_keywords_match_and_multiword_keywords_match_in_order(): void
    {
        MasterConsumableKeyword::query()->create(['keyword' => 'kertas hvs', 'is_active' => true]);
        MasterConsumableKeyword::query()->create(['keyword' => 'lakban', 'is_active' => false]);

        $this->assertSame(['kertas hvs'], $this->checker->warnings('Kertas HVS A4')['keywords']);
        $this->assertSame([], $this->checker->warnings('HVS Kertas')['keywords']);
        $this->assertSame([], $this->checker->warnings('Lakban Bening')['keywords']);
    }

    /**
     * @return list<string>
     */
    private function similar(string $name): array
    {
        return array_column($this->checker->warnings($name)['similar'], 'name');
    }

    private function item(string $name): MasterItem
    {
        return MasterItem::factory()->create([
            'tenant_id' => app(TenantContext::class)->id(),
            'master_category_id' => $this->sub->id,
            'name' => $name,
        ]);
    }
}
