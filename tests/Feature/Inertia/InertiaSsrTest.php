<?php

namespace Tests\Feature\Inertia;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Vite;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * Checkpoint 5.8c (G-188) -- SSR Inertia dimatikan secara eksplisit. `SsrState` terdaftar `scoped` dan menyimpan
 * hasil render pertama (`dispatched`); dalam satu aplikasi yang sama (semua `$this->get()` satu metode test) render
 * kedua tidak dikirim ulang, jadi badan HTML permintaan berikutnya = render pertama (tenant lain). Di PHP-FPM tiap
 * permintaan membuat aplikasi baru, sehingga aman; di antrian Laravel mengosongkan objek scoped. S1 membuktikan
 * jalur SSR menyala TIDAK bocor antar tenant bila objek scoped dikosongkan per permintaan; S3 membuktikan bawaan mati.
 */
class InertiaSsrTest extends TestCase
{
    use BuildsTenantRoles, RefreshDatabase;

    private ?string $hotFile = null;

    protected function tearDown(): void
    {
        if ($this->hotFile !== null && is_file($this->hotFile)) {
            unlink($this->hotFile);
        }

        parent::tearDown();
    }

    /**
     * Menyalakan SSR dengan server Vite dev palsu: berkas hot sementara + Http::fake yang membalas HTML berisi kode
     * tenant yang DITERIMA dalam payload halaman (bukan kode yang diharapkan test).
     */
    private function enableFakeSsr(): void
    {
        $this->hotFile = tempnam(sys_get_temp_dir(), 'hot');
        file_put_contents($this->hotFile, 'http://127.0.0.1:5173');
        Vite::useHotFile($this->hotFile);

        config(['inertia.ssr.enabled' => true, 'inertia.ssr.ensure_bundle_exists' => false]);

        Http::preventStrayRequests();
        Http::fake(fn (Request $request) => Http::response([
            'head' => [],
            'body' => '<div id="app">TENANT:'.($request->data()['props']['auth']['active_tenant']['code'] ?? 'NONE').'</div>',
        ]));
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Tenant}
     */
    private function userInTwoTenants(): array
    {
        $sy = Tenant::factory()->create(['code' => 'SY']);
        $jp = Tenant::factory()->create(['code' => 'JP']);
        $role = Role::factory()->create();
        $user = $this->userWithRole($sy, $role);
        $this->userWithRole($jp, $role, $user);

        return [$user, $sy, $jp];
    }

    public function test_enabled_ssr_renders_each_tenant_request_separately_when_scoped_state_is_flushed(): void
    {
        [$user, $sy, $jp] = $this->userInTwoTenants();
        $this->enableFakeSsr();

        $first = $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $sy->id])->get(route('dashboard'));

        app()->forgetScopedInstances();

        $second = $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $jp->id])->get(route('dashboard'));

        $first->assertOk();
        $second->assertOk();
        $this->assertStringContainsString('TENANT:SY', $first->getContent());
        $this->assertStringNotContainsString('TENANT:JP', $first->getContent());
        $this->assertStringContainsString('TENANT:JP', $second->getContent());
        $this->assertStringNotContainsString('TENANT:SY', $second->getContent());
        $this->assertSame('SY', $first->viewData('page')['props']['auth']['active_tenant']['code']);
        $this->assertSame('JP', $second->viewData('page')['props']['auth']['active_tenant']['code']);

        Http::assertSentCount(2);
        $sent = Http::recorded()->map(fn (array $pair): string => $pair[0]->data()['props']['auth']['active_tenant']['code'])->all();
        $this->assertSame(['SY', 'JP'], $sent);
    }

    public function test_ssr_is_off_by_default_so_no_render_request_is_sent_and_the_page_object_is_embedded(): void
    {
        [$user, $sy] = $this->userInTwoTenants();
        $this->hotFile = tempnam(sys_get_temp_dir(), 'hot');
        file_put_contents($this->hotFile, 'http://127.0.0.1:5173');
        Vite::useHotFile($this->hotFile);
        Http::preventStrayRequests();
        Http::fake();

        // Kembalikan bawaan berkas config (pengaman TestCase mematikannya; di sini kita uji bawaannya sendiri).
        config(['inertia.ssr.enabled' => $this->defaultSsrFlagFromConfigFile()]);

        $response = $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $sy->id])->get(route('dashboard'));

        $response->assertOk();
        Http::assertNothingSent();
        $this->assertStringContainsString('data-page', $response->getContent());
    }

    public function test_config_file_default_is_disabled_when_the_environment_variable_is_absent(): void
    {
        $this->assertFalse($this->defaultSsrFlagFromConfigFile());
        $this->assertStringContainsString('INERTIA_SSR_ENABLED=false', file_get_contents(base_path('.env.example')));
    }

    /**
     * Membaca `ssr.enabled` dari berkas config dengan env `INERTIA_SSR_ENABLED` dikosongkan sementara lalu
     * dikembalikan persis, supaya hasilnya tidak bergantung pada `.env` mesin dan test lain tidak terganggu.
     */
    private function defaultSsrFlagFromConfigFile(): bool
    {
        $key = 'INERTIA_SSR_ENABLED';
        $hadEnv = array_key_exists($key, $_ENV);
        $hadServer = array_key_exists($key, $_SERVER);
        $envValue = $_ENV[$key] ?? null;
        $serverValue = $_SERVER[$key] ?? null;
        $putenv = getenv($key);

        unset($_ENV[$key], $_SERVER[$key]);
        putenv($key);

        try {
            return (bool) (require config_path('inertia.php'))['ssr']['enabled'];
        } finally {
            if ($hadEnv) {
                $_ENV[$key] = $envValue;
            }
            if ($hadServer) {
                $_SERVER[$key] = $serverValue;
            }
            if ($putenv !== false) {
                putenv("{$key}={$putenv}");
            }
        }
    }
}
