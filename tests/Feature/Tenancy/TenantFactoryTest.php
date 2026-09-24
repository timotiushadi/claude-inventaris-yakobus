<?php

namespace Tests\Feature\Tenancy;

use App\Models\Tenant;
use Tests\TestCase;

/**
 * Factory tenant tidak pernah menghasilkan kode tenant sungguhan. Tabrakan
 * dengan SY/JP/AG pernah membuat CI gagal sesekali (run #94, issue #78).
 */
class TenantFactoryTest extends TestCase
{
    public function test_random_codes_never_match_a_real_tenant_code(): void
    {
        // 600 dari 676 kombinasi dua huruf: tanpa pengecualian, hampir pasti
        // salah satu kode sungguhan ikut terambil.
        $codes = Tenant::factory()->count(600)->make()->pluck('code')->all();

        $this->assertSame([], array_values(array_intersect($codes, ['SY', 'JP', 'AG'])));
        $this->assertCount(600, array_unique($codes));
    }
}
