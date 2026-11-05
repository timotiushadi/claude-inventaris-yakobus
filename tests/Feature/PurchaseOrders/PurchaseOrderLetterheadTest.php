<?php

namespace Tests\Feature\PurchaseOrders;

use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantLetterhead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsPurchaseOrders;
use Tests\TestCase;

/**
 * Checkpoint 6.6c-3, E20 sampai E25 dan N4 -- identitas Penerbit lembar PO: kunci `sheet` persis, isolasi tenant
 * (penanda unik per tenant, bukan nama), pembangun logo yang hanya menerima jalur sah ber-berkas, tanggal dokumen WIB,
 * jumlah kueri konstan, `active_tenant` tetap empat kunci, dan telepon Mitra dibaca saat cetak.
 */
class PurchaseOrderLetterheadTest extends TestCase
{
    use BuildsPurchaseOrders, RefreshDatabase;

    private string $originalPublicPath;

    /** @var list<string> direktori `public/` sementara yang dibuang di tearDown */
    private array $temporaryRoots = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPurchaseOrders();
        Storage::fake(PurchaseOrderFiles::disk());
        $this->originalPublicPath = public_path();
    }

    protected function tearDown(): void
    {
        app()->usePublicPath($this->originalPublicPath);

        foreach ($this->temporaryRoots as $root) {
            File::deleteDirectory($root);
        }
        $this->tearDownPurchaseOrders();

        parent::tearDown();
    }

    /**
     * @return array<string, mixed>
     */
    private function sheetOf(PurchaseOrder $order, ?User $user = null, ?Tenant $tenant = null): array
    {
        $response = $this->actingAs($user ?? $this->poUser())
            ->withSession([TenantContext::SESSION_KEY => ($tenant ?? $this->tenant)->id])
            ->get(route('purchase-orders.print', $order))->assertOk();

        return $response->viewData('page')['props']['sheet'];
    }

    /**
     * Direktori `public/` sementara berisi berkas pada jalur relatif yang diberikan (tidak menulis ke `public/` sungguhan).
     *
     * @param  list<string>  $files
     */
    private function temporaryPublic(array $files): string
    {
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'po-public-'.bin2hex(random_bytes(4));

        foreach ($files as $relative) {
            File::ensureDirectoryExists(dirname($root.DIRECTORY_SEPARATOR.$relative));
            File::put($root.DIRECTORY_SEPARATOR.$relative, 'x');
        }

        File::ensureDirectoryExists($root);
        $this->temporaryRoots[] = $root;
        app()->usePublicPath($root);

        return $root;
    }

    /**
     * E20.
     */
    public function test_e20_the_sheet_keys_are_exactly_the_documented_ones_and_the_issuer_has_four_keys(): void
    {
        DB::table('tenants')->where('id', $this->tenant->id)->update(['address' => "Jl. Penerbit 1\nSurabaya", 'phone' => '0317412800', 'logo_path' => null]);
        DB::table('partners')->where('id', $this->vendor->id)->update(['bank_account' => 'REK-E20-RAHASIA', 'phone' => '0812-555', 'address' => 'Jl. Mitra 2', 'contact_pic' => 'Bu Mitra']);
        $order = $this->makeDraft([$this->poAsset()], ['subject' => 'Perawatan AC', 'planned_start_date' => '2025-12-08', 'planned_end_date' => '2025-12-19']);

        $sheet = $this->sheetOf($order);
        $keys = array_keys($sheet);
        sort($keys);

        $this->assertSame(['document_date', 'issued_by', 'issuer', 'items', 'mitra', 'note', 'planned_end_date', 'planned_start_date', 'po_number', 'po_type', 'problem_description', 'revision', 'status', 'subject', 'total_value'], $keys);
        $this->assertSame(['address', 'logo_url', 'name', 'phone'], $this->sorted(array_keys($sheet['issuer'])));
        $this->assertSame(['address', 'contact_pic', 'name', 'phone'], $this->sorted(array_keys($sheet['mitra'])));
        $this->assertSame(["Jl. Penerbit 1\nSurabaya", '0317412800', $this->tenant->name, null], [$sheet['issuer']['address'], $sheet['issuer']['phone'], $sheet['issuer']['name'], $sheet['issuer']['logo_url']]);
        $this->assertSame([$this->tenant->name, 'Perawatan AC', '2025-12-08', '2025-12-19'], [$sheet['issued_by'], $sheet['subject'], $sheet['planned_start_date'], $sheet['planned_end_date']]);
        $this->assertSame(['Bu Mitra', '0812-555', 'Jl. Mitra 2'], [$sheet['mitra']['contact_pic'], $sheet['mitra']['phone'], $sheet['mitra']['address']]);

        $json = json_encode($sheet, JSON_THROW_ON_ERROR);

        foreach (['REK-E20-RAHASIA', 'bank_account', 'logo_path', 'tenant_name', 'tenant_id', $this->tenant->id] as $secret) {
            $this->assertStringNotContainsString($secret, $json, "bocor: {$secret}");
        }
    }

    /**
     * @param  array<int|string, mixed>  $values
     * @return list<mixed>
     */
    private function sorted(array $values): array
    {
        sort($values);

        return $values;
    }

    /**
     * E21: pengguna berperan di SY dan JP; yang tercetak hanya identitas tenant AKTIF.
     */
    public function test_e21_only_the_active_tenants_identity_is_in_the_response(): void
    {
        DB::table('tenants')->where('id', $this->tenant->id)->update(['address' => 'ALAMAT-SY-UNIK-91', 'phone' => 'TELP-SY-UNIK-91', 'logo_path' => 'images/tenant-logos/sy.png']);
        DB::table('tenants')->where('id', $this->other->id)->update(['address' => 'ALAMAT-JP-UNIK-77', 'phone' => 'TELP-JP-UNIK-77', 'logo_path' => 'images/tenant-logos/jp.png']);
        $this->temporaryPublic(['images/tenant-logos/sy.png', 'images/tenant-logos/jp.png']);
        $this->withoutVite();

        $admin = Role::query()->where('code', 'admin')->firstOrFail();
        $user = $this->userWithRole($this->tenant, $admin);
        $this->userWithRole($this->other, $admin, $user);
        $order = $this->makeDraft([$this->poAsset()]);

        $response = $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->get(route('purchase-orders.print', $order))->assertOk();
        $props = $response->viewData('page')['props'];

        $this->assertSame(['ALAMAT-SY-UNIK-91', 'TELP-SY-UNIK-91', asset('images/tenant-logos/sy.png')], [$props['sheet']['issuer']['address'], $props['sheet']['issuer']['phone'], $props['sheet']['issuer']['logo_url']]);

        $page = json_encode($response->viewData('page'), JSON_THROW_ON_ERROR);

        foreach (['ALAMAT-JP-UNIK-77', 'TELP-JP-UNIK-77', 'tenant-logos\\/jp.png'] as $marker) {
            $this->assertStringNotContainsString($marker, $page, "identitas tenant lain bocor: {$marker}");
        }
    }

    /**
     * E22: pembangun logo.
     */
    public function test_e22_the_logo_url_is_built_only_for_a_matching_path_with_an_existing_file(): void
    {
        $this->temporaryPublic([
            'images/tenant-logos/sy.png',
            'images/tenant-logos/SY-UPPER.png',
            'images/tenant-logos/sy.svg',
            'images/other/sy.png',
            'secret.png',
            '.env',
        ]);
        $logo = fn (?string $path): ?string => TenantLetterhead::for(new Tenant(['name' => 'T', 'logo_path' => $path]))['logo_url'];

        $this->assertSame(asset('images/tenant-logos/sy.png'), $logo('images/tenant-logos/sy.png'));

        foreach ([
            '../.env', 'images/tenant-logos/../../.env', 'images/tenant-logos/..%2f.env', 'images/other/sy.png', 'images/tenant-logos/sy.svg',
            'images/tenant-logos/SY-UPPER.png', 'images/tenant-logos/hilang.png', 'secret.png', '/images/tenant-logos/sy.png', 'images/tenant-logos/sy.png ', '', null,
        ] as $rejected) {
            $this->assertNull($logo($rejected), 'Harus ditolak: '.var_export($rejected, true));
        }
    }

    /**
     * E23.
     */
    public function test_e23_the_document_date_is_the_wib_day_the_draft_was_created(): void
    {
        $order = $this->makeDraft([$this->poAsset()]);
        DB::table('purchase_orders')->where('id', $order->id)->update(['created_at' => '2025-12-03 17:30:00']);

        $this->assertSame('2025-12-04', $this->sheetOf($order->fresh())['document_date']);

        DB::table('purchase_orders')->where('id', $order->id)->update(['created_at' => '2025-12-03 16:59:59']);
        $this->assertSame('2025-12-03', $this->sheetOf($order->fresh())['document_date']);
    }

    /**
     * E24: jumlah kueri tidak tumbuh menurut jumlah baris, dengan identitas terisi.
     */
    public function test_e24_the_query_count_stays_constant_with_a_filled_letterhead(): void
    {
        DB::table('tenants')->where('id', $this->tenant->id)->update(['address' => 'Jl. A', 'phone' => '1', 'logo_path' => 'images/tenant-logos/sy.png']);
        $one = $this->makeDraft([$this->poAsset()]);
        $many = $this->makeDraft(array_map(fn () => $this->poAsset(), range(1, 10)));
        $count = function (PurchaseOrder $order): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->sheetOf($order);
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $this->assertSame($count($one), $count($many));
    }

    /**
     * E25: identitas Penerbit tidak masuk props bersama.
     */
    public function test_e25_active_tenant_keeps_exactly_four_keys(): void
    {
        DB::table('tenants')->where('id', $this->tenant->id)->update(['address' => 'ALAMAT-E25-UNIK', 'phone' => 'TELP-E25-UNIK', 'logo_path' => 'images/tenant-logos/sy.png']);

        $response = $this->actingAs($this->poUser())->withSession([TenantContext::SESSION_KEY => $this->tenant->id])->get(route('dashboard'))->assertOk();
        $props = $response->viewData('page')['props'];

        $this->assertSame(['code', 'id', 'name', 'type'], $this->sorted(array_keys($props['auth']['active_tenant'])));
        $this->assertStringNotContainsString('ALAMAT-E25-UNIK', json_encode($response->viewData('page'), JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('TELP-E25-UNIK', json_encode($response->viewData('page'), JSON_THROW_ON_ERROR));
    }

    /**
     * N4 (Q-11): telepon Mitra dibaca saat cetak, jadi perubahan terbaru ikut tercetak ulang.
     */
    public function test_n4_a_changed_mitra_phone_appears_on_the_next_print(): void
    {
        DB::table('partners')->where('id', $this->vendor->id)->update(['phone' => '0811-LAMA']);
        $order = $this->makeDraft([$this->poAsset()]);
        $this->assertSame('0811-LAMA', $this->sheetOf($order)['mitra']['phone']);

        DB::table('partners')->where('id', $this->vendor->id)->update(['phone' => '0822-BARU']);
        $this->assertSame('0822-BARU', $this->sheetOf($order)['mitra']['phone']);

        DB::table('partners')->where('id', $this->vendor->id)->update(['phone' => null]);
        $this->assertNull($this->sheetOf($order)['mitra']['phone']);
    }
}
