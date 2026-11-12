<?php

namespace Tests\Concerns;

use App\Enums\PurchaseOrderStatus;
use App\Models\Asset;
use App\Models\PurchaseOrder;
use App\Models\WorkSession;
use Illuminate\Testing\TestResponse;

/**
 * Dunia uji pekerjaan vendor lewat HTTP (checkpoint 6.8b): dunia Portal ({@see BuildsPortalWorld}) ditambah dunia pekerjaan vendor
 * ({@see BuildsVendorWork}). PO Terbit berisi beberapa aset (harga, catatan PO, catatan baris, dan merek terisi supaya test
 * kebocoran punya data larangan yang NYATA), satu sesi yang dibuka lewat penulis resmi, dan peramban tiruan yang sudah masuk.
 * Sesudah permintaan peramban `TenantContext` kosong (F3): panggil {@see BuildsPortalWorld::restoreTestTenant()} sebelum memakai
 * penulis atau model langsung di test.
 */
trait BuildsPortalWork
{
    use BuildsPortalWorld, BuildsVendorWork;

    /** Teks larangan: tidak boleh muncul di badan portal mana pun. */
    protected const SECRET_PO_NOTE = 'Catatan-PO-rahasia-xyz';

    protected const SECRET_ROW_NOTE = 'Catatan-baris-rahasia-xyz';

    protected const SECRET_PROBLEM = 'Masalah-rahasia-xyz';

    protected const SECRET_SPK = 'SPK/RAHASIA-777';

    /**
     * @return array{order: PurchaseOrder, session: WorkSession, token: string, numbers: list<string>, assets: list<Asset>}
     */
    protected function portalWorkWorld(int $count = 2, string $spk = self::SECRET_SPK): array
    {
        $this->restoreTestTenant();
        $assets = [];

        for ($i = 0; $i < $count; $i++) {
            $assets[] = $this->poAsset(overrides: ['brand' => 'MerekUji', 'model_type' => 'TipeUji']);
        }

        $draft = $this->makeDraft($assets, [
            'note' => self::SECRET_PO_NOTE,
            'problem_description' => self::SECRET_PROBLEM,
            'items' => array_map(fn ($asset): array => ['asset_id' => $asset->id, 'unit_price' => '1500000.00', 'quantity' => 1, 'note' => self::SECRET_ROW_NOTE], $assets),
        ]);
        $order = $this->probe()->move($draft, PurchaseOrderStatus::Terbit, $this->poUser());
        $link = $this->openSession($order, spk: $spk);

        return [
            'order' => $order,
            'session' => $link->session,
            'token' => $link->reveal(),
            'numbers' => array_map(fn ($asset): string => $asset->asset_number, $assets),
            'assets' => $assets,
        ];
    }

    /**
     * Masuk sebagai peramban baru (penukaran token lalu H01 yang membawa cookie CSRF portal).
     */
    protected function portalSignIn(string $token): void
    {
        $this->resetBrowser();
        $this->exchange($token)->assertRedirect();
        $this->browseGet('/portal')->assertOk();
    }

    /**
     * @param  array<string, mixed>  $body
     */
    protected function portalJsonPost(string $path, array $body = []): TestResponse
    {
        return $this->browseJson('POST', $path, $body);
    }

    protected function portalStart(string $number): TestResponse
    {
        return $this->portalJsonPost("/portal/aset/{$number}/mulai");
    }

    protected function portalPhoto(string $number, string $kind = 'before'): TestResponse
    {
        return $this->browseUpload("/portal/aset/{$number}/foto", ['kind' => $kind], ['photo' => $this->jpegUpload()]);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    protected function portalFinish(string $number, array $body = ['is_unrepairable' => false]): TestResponse
    {
        return $this->portalJsonPost("/portal/aset/{$number}/selesai", $body);
    }

    /**
     * Jalur kunci (`a.b[].c`) dari struktur larik: daftar tersortir; larik kosong dihitung sebagai daun.
     *
     * @return list<string>
     */
    protected function keyPaths(mixed $value, string $prefix = ''): array
    {
        if (! is_array($value) || $value === []) {
            return [$prefix];
        }

        $paths = [];

        foreach ($value as $key => $child) {
            $paths = array_merge($paths, $this->keyPaths($child, array_is_list($value) ? $prefix.'[]' : ($prefix === '' ? (string) $key : "{$prefix}.{$key}")));
        }

        $paths = array_values(array_unique($paths));
        sort($paths);

        return $paths;
    }

    /**
     * Prop halaman portal tanpa `translations` (teks bersama bukan payload).
     *
     * @return array<string, mixed>
     */
    protected function portalProps(TestResponse $response): array
    {
        $props = $this->portalPage($response)['props'];
        unset($props['translations']);

        return $props;
    }
}
