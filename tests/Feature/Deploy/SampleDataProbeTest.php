<?php

namespace Tests\Feature\Deploy;

use App\Models\Asset;
use App\Models\Donor;
use App\Models\Partner;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Deploy\SampleDataProbe;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\DonorSeeder;
use Database\Seeders\PartnerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Jalur D, checkpoint D.4c (G-365), P46: pembaca sungguhan {@see SampleDataProbe} atas basis data bermigrasi. Ia harus
 * menghitung akun latihan (juga yang dihapus lunak), aset berpenanda `[CONTOH]` di tenant MANA PUN (juga tenant dihapus
 * lunak) dengan konteks tenantnya sendiri, serta Mitra dan Donatur contoh; data nyata tidak dihitung; konteks tenant
 * semula dipulihkan; dan tidak ada yang ditulis.
 */
class SampleDataProbeTest extends TestCase
{
    use RefreshDatabase;

    private function probe(): SampleDataProbe
    {
        return $this->app->make(SampleDataProbe::class);
    }

    public function test_p46_an_empty_database_has_no_traces(): void
    {
        $facts = $this->probe()->probe();

        $this->assertSame([0, 0, 0], [$facts->demoAccounts, $facts->sampleAssets, $facts->sampleMasters]);
        $this->assertSame(0, $facts->total());
    }

    public function test_p46_real_data_is_not_counted(): void
    {
        User::factory()->create(['email' => 'romo.nyata@gereja.example']);
        Partner::factory()->create(['name' => 'CV Vendor Nyata']);
        Donor::factory()->create(['name' => 'Donatur Nyata']);
        Asset::factory()->create(['name_note' => 'Kursi gereja asli']);
        Asset::factory()->create(['name_note' => null]);
        Asset::factory()->create(['name_note' => 'Berisi [CONTOH] di tengah, bukan awalan']);

        $this->assertSame(0, $this->probe()->probe()->total());
    }

    public function test_p46_every_kind_of_trace_is_counted(): void
    {
        User::factory()->create(['email' => 'admin@parokisaya.com']);
        User::factory()->create(['email' => 'romo@parokisaya.com'])->delete();
        Partner::factory()->create(['name' => PartnerSeeder::sampleNames()[0]]);
        Donor::factory()->create(['name' => DonorSeeder::sampleNames()[0]]);
        Donor::factory()->create(['name' => DonorSeeder::sampleNames()[1]])->delete();

        $first = Tenant::factory()->create();
        $second = Tenant::factory()->create();
        Asset::factory()->create(['tenant_id' => $first->id, 'name_note' => '[CONTOH] Kursi']);
        Asset::factory()->create(['tenant_id' => $first->id, 'name_note' => '[CONTOH] Meja']);
        Asset::factory()->create(['tenant_id' => $second->id, 'name_note' => '[CONTOH] Lemari']);
        $second->delete();

        $facts = $this->probe()->probe();

        $this->assertSame(2, $facts->demoAccounts, 'termasuk akun yang dihapus lunak');
        $this->assertSame(3, $facts->sampleAssets, 'termasuk aset di tenant dihapus lunak');
        $this->assertSame(3, $facts->sampleMasters, 'termasuk Donatur dihapus lunak');
    }

    public function test_p46_the_tenant_context_is_restored_and_nothing_is_written(): void
    {
        $tenant = Tenant::factory()->create();
        Asset::factory()->create(['tenant_id' => $tenant->id, 'name_note' => '[CONTOH] Kursi']);
        $context = $this->app->make(TenantContext::class);

        $before = [User::query()->count(), Partner::query()->count(), Donor::query()->count()];

        $this->probe()->probe();
        $this->assertFalse($context->has(), 'konteks yang semula kosong tetap kosong');

        $other = Tenant::factory()->create();
        $context->set($other, false);
        $this->probe()->probe();
        $this->assertSame($other->id, $context->idOrNull(), 'konteks yang semula terpasang dipulihkan');

        $this->assertSame($before, [User::query()->count(), Partner::query()->count(), Donor::query()->count()]);
    }
}
