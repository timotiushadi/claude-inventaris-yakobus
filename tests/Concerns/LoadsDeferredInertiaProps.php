<?php

namespace Tests\Concerns;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Throwable;

/**
 * Memuat prop Inertia yang dikirim tertunda (`Inertia::defer`, G-191) seperti yang dilakukan
 * klien: permintaan awal, lalu permintaan parsial ke URL yang sama (`X-Inertia-Partial-*`).
 *
 * Sengaja tidak memakai `assertInertia(... loadDeferredProps ...)`: itu memanggil `app()` tanpa
 * pengguna dan sesi tenant. Di sini pengguna dan sesi DITERAPKAN ULANG eksplisit pada tiap
 * permintaan, jadi isolasi tenant benar-benar terukur pada respons tertunda. Hasilnya = prop
 * awal + prop tertunda; respons awal sendiri tidak boleh memuat kunci tertunda (jaga lulus
 * palsu: asersi yang membaca respons AWAL untuk "tidak ada X" selalu lulus).
 *
 * KONVENSI TEST layar tertunda:
 * - `rescue: true` membuat closure yang GAGAL tetap menghasilkan 200 dengan `rescuedProps`.
 *   {@see self::loadScreen()} menggagalkan test dengan galat aslinya; jangan mengukur permintaan
 *   parsial tanpa memastikan `rescuedProps` kosong dan jumlah baris sesuai harapan.
 * - Rute menyimpan instance controller setelah permintaan pertama (`Route::$controller`):
 *   mengganti binding (spy/partialMock) di tengah test WAJIB diikuti `flushController()`.
 * - Kode `LocationFactory` hanya punya 10 nilai unik: untuk lebih dari 25 baris pakai satu
 *   Ruangan bersama (`location_id` eksplisit), jangan membuat Ruangan per aset.
 */
trait LoadsDeferredInertiaProps
{
    /**
     * @param  list<string>  $deferredKeys  kunci yang HARUS tertunda di layar ini
     * @param  array<string, mixed>  $session  mis. [TenantContext::SESSION_KEY => $tenant->id]
     * @return array{initial: TestResponse, partial: TestResponse, page: array<string, mixed>, props: array<string, mixed>, deferred: array<string, mixed>}
     */
    protected function loadScreen(string $url, ?Authenticatable $user, array $session, array $deferredKeys): array
    {
        $initial = $this->asActor($user, $session)->get($url);
        $initial->assertOk();

        /** @var array<string, mixed> $page */
        $page = $initial->viewData('page');

        foreach ($deferredKeys as $key) {
            $this->assertArrayNotHasKey($key, $page['props'], "Respons awal tidak boleh memuat kunci tertunda [{$key}].");
        }

        $this->assertSame(['default' => $deferredKeys], $page['deferredProps'] ?? null, 'deferredProps respons awal.');

        // Tangkap galat asli yang di-rescue supaya pesan gagal menyebutnya, bukan sekadar "kunci tidak ada".
        $rescued = null;
        app(ExceptionHandler::class)->reportable(function (Throwable $e) use (&$rescued): void {
            $rescued ??= $e;
        });

        // URL dari respons awal (beserta query), bukan yang diketik ulang.
        $partial = $this->partialRequest($page['url'], $page['component'], $page['version'], $deferredKeys, $user, $session);
        $partial->assertOk();

        /** @var array<string, mixed> $body */
        $body = $partial->json();

        $this->assertArrayNotHasKey(
            'rescuedProps',
            $body,
            'Closure tertunda gagal dan di-rescue: '.($rescued !== null ? $rescued::class.': '.$rescued->getMessage() : '(galat tidak tertangkap)'),
        );

        return [
            'initial' => $initial,
            'partial' => $partial,
            'page' => $page,
            'props' => [...$page['props'], ...($body['props'] ?? [])],
            'deferred' => $body['props'] ?? [],
        ];
    }

    /** Pengguna dan sesi terakhir dari {@see self::rememberActor()}. */
    protected ?Authenticatable $deferredActor = null;

    /** @var array<string, mixed> */
    protected array $deferredSession = [];

    /**
     * Respons parsial dari {@see self::getScreen()} terakhir. Asersi "nilai X tidak bocor" HARUS
     * membaca ini (isi tertunda), bukan `getContent()` respons awal yang selalu lulus.
     */
    protected ?TestResponse $lastDeferredPartial = null;

    /**
     * Kunci tertunda layar yang diuji kelas ini (isi di kelas test).
     *
     * @var list<string>
     */
    protected array $deferredScreenKeys = [];

    /**
     * Catat pengguna + sesi yang dipakai `actingAsRole()` milik kelas test, supaya {@see self::getScreen()}
     * dapat menerapkannya ulang eksplisit pada permintaan awal DAN parsial.
     *
     * @param  array<string, mixed>  $session
     */
    protected function rememberActor(Authenticatable $user, array $session): void
    {
        $this->deferredActor = $user;
        $this->deferredSession = $session;
    }

    /**
     * Seperti `get($url)->assertOk()` pada layar yang sudah tertunda: respons AWAL dikembalikan
     * dengan halaman yang prop-nya sudah digabung prop tertunda, sehingga `assertInertia()` dan
     * `viewData('page')` lama bekerja pada data tertunda tanpa mengubah asersinya. Isi HTML
     * (`getContent()`) tetap respons awal; gunakan {@see self::loadScreen()} untuk isi parsial.
     *
     * @param  list<string>|null  $deferredKeys  bawaan: {@see self::$deferredScreenKeys} milik kelas test
     */
    protected function getScreen(string $url, ?array $deferredKeys = null): TestResponse
    {
        // Tanpa rememberActor(): sesi ambient (mis. masuk lewat form login pada test integrasi).
        $screen = $this->loadScreen($url, $this->deferredActor, $this->deferredSession, $deferredKeys ?? $this->deferredKeysFor($url));
        $this->lastDeferredPartial = $screen['partial'];
        $merged = [...$screen['page'], 'props' => $screen['props']];
        $screen['initial']->original->with('page', $merged);

        return $screen['initial'];
    }

    /**
     * Terapkan pengguna + sesi eksplisit; `null` = sesi ambient yang sudah ada (login sungguhan).
     *
     * @param  array<string, mixed>  $session
     */
    protected function asActor(?Authenticatable $user, array $session): static
    {
        return $user === null ? $this : $this->actingAs($user)->withSession($session);
    }

    /**
     * Kunci tertunda untuk URL: dari nama rute keempat layar daftar (G-191), bila tidak dikenali
     * jatuh ke {@see self::$deferredScreenKeys}.
     *
     * @return list<string>
     */
    protected function deferredKeysFor(string $url): array
    {
        $map = [
            'assets.index' => ['assets'],
            'movements.index' => ['movements'],
            'loans.index' => ['loans'],
            'transfer-ledger.index' => ['transfers'],
        ];

        try {
            $name = app('router')->getRoutes()->match(Request::create($url))->getName();
        } catch (Throwable) {
            $name = null;
        }

        return $map[$name] ?? $this->deferredScreenKeys;
    }

    /**
     * Ukur permintaan TERTUNDA saja (permintaan awal tidak dicatat). Gagal bila closure gagal
     * di-rescue (respons tetap 200 walau gagal, jadi hitungan query saja bisa lulus palsu) atau
     * bila jumlah baris di `$rowsPath` (notasi titik pada `props`) tidak sama dengan `$expectedRows`.
     *
     * @param  list<string>  $deferredKeys
     * @param  array<string, mixed>  $session
     * @return list<string> SQL tiap query pada permintaan tertunda
     */
    protected function deferredQueries(string $url, array $deferredKeys, ?Authenticatable $user, array $session, string $rowsPath, int $expectedRows): array
    {
        return array_column($this->deferredQueryLog($url, $deferredKeys, $user, $session, $rowsPath, $expectedRows), 'query');
    }

    /**
     * Seperti {@see self::deferredQueries()} tetapi mengembalikan entri log lengkap (`query`, `bindings`).
     *
     * @param  list<string>  $deferredKeys
     * @param  array<string, mixed>  $session
     * @return list<array{query: string, bindings: array<int, mixed>, time: float}>
     */
    protected function deferredQueryLog(string $url, array $deferredKeys, ?Authenticatable $user, array $session, string $rowsPath, int $expectedRows): array
    {
        $page = $this->asActor($user, $session)->get($url)->assertOk()->viewData('page');

        DB::flushQueryLog();
        DB::enableQueryLog();
        $partial = $this->partialRequest($page['url'], $page['component'], $page['version'], $deferredKeys, $user, $session)->assertOk();
        $log = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertNull($partial->json('rescuedProps'), 'Closure tertunda gagal dan di-rescue.');
        $this->assertCount($expectedRows, $partial->json("props.{$rowsPath}"));

        return $log;
    }

    /**
     * Permintaan parsial ala klien (`<Deferred>`): hanya kunci yang diminta.
     *
     * @param  list<string>  $keys
     * @param  array<string, mixed>  $session
     */
    protected function partialRequest(string $url, string $component, string $version, array $keys, ?Authenticatable $user, array $session): TestResponse
    {
        return $this->asActor($user, $session)->get($url, [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => $version,
            'X-Inertia-Partial-Component' => $component,
            'X-Inertia-Partial-Data' => implode(',', $keys),
        ]);
    }
}
