<?php

namespace Tests\Feature\PurchaseOrders;

use App\Enums\PurchaseOrderStatus;
use App\Enums\PurchaseOrderType;
use App\Models\Location;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\TransferReason;
use App\Models\User;
use App\Support\Assets\AssetMover;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsPurchaseOrders;
use Tests\TestCase;

/**
 * Checkpoint 6.6b, E1 sampai E6 -- SCR-G07 Cetak PO (`purchase-orders.print`): gerbang `maintenance.view` per peran
 * (himpunan PERSIS), isolasi tenant (404, bukan 403), daftar putih `sheet` (tanpa rekening, jalur, pelaku, id), urutan
 * dan uang, revisi isi (Q-A), jumlah kueri konstan, dan terbuka di semua status (Q9). Tiap penolakan memakai kontrol
 * positif supaya tidak lulus palsu karena sebab lain (mis. sesi tanpa tenant).
 */
class PurchaseOrderPrintTest extends TestCase
{
    use BuildsPurchaseOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPurchaseOrders();
        Storage::fake(PurchaseOrderFiles::disk());
    }

    protected function tearDown(): void
    {
        $this->tearDownPurchaseOrders();

        parent::tearDown();
    }

    private function as(User $user, ?string $tenantId = null): static
    {
        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $tenantId ?? $this->tenant->id]);
    }

    /**
     * @return array<string, mixed> props halaman cetak
     */
    private function printProps(PurchaseOrder $order, ?User $user = null): array
    {
        $props = [];
        $this->as($user ?? $this->poUser())->get(route('purchase-orders.print', $order))->assertOk()
            ->assertInertia(function (Assert $page) use (&$props): void {
                $props = $page->toArray()['props'];
            });

        return $props;
    }

    private function signed(): UploadedFile
    {
        return UploadedFile::fake()->create('po-ttd.pdf', 20, 'application/pdf');
    }

    private function lifecycle(): PurchaseOrderLifecycle
    {
        return app(PurchaseOrderLifecycle::class);
    }

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function printRoles(): array
    {
        return ['admin' => ['admin', 200], 'inventaris' => ['inventaris', 200], 'sarpras' => ['sarpras', 200], 'bendahara' => ['bendahara', 200], 'sekretariat' => ['sekretariat', 200], 'romo' => ['romo', 200], 'auditor' => ['auditor', 403]];
    }

    /**
     * E1
     */
    #[DataProvider('printRoles')]
    public function test_e1_the_print_route_is_open_to_everyone_with_maintenance_view_except_auditor(string $role, int $status): void
    {
        $order = $this->makeDraft([$this->poAsset()]);

        $response = $this->as($this->poUser($role))->get(route('purchase-orders.print', $order))->assertStatus($status);

        if ($status === 200) {
            $response->assertInertia(fn (Assert $page) => $page->component('purchase-orders/print')->etc());
        }
    }

    public function test_e1_a_custom_role_with_only_po_create_is_forbidden_while_maintenance_view_is_enough(): void
    {
        $order = $this->makeDraft([$this->poAsset()]);
        $onlyCreate = $this->userWithRole($this->tenant, $this->roleWith('po_saja', ['po.create']));
        $onlyView = $this->userWithRole($this->tenant, $this->roleWith('lihat_saja', ['maintenance.view']));

        $this->as($onlyCreate)->get(route('purchase-orders.print', $order))->assertForbidden();
        $this->as($onlyView)->get(route('purchase-orders.print', $order))->assertOk();
    }

    /**
     * E2
     */
    public function test_e2_an_order_of_another_tenant_is_404_even_for_a_user_of_both_tenants(): void
    {
        $user = $this->poUser('admin');
        $this->userWithRole($this->other, Role::query()->where('code', 'admin')->firstOrFail(), $user);

        $context = app(TenantContext::class);
        $context->set($this->other, remember: false);
        $foreign = $this->poWriter()->create($this->poPayload([$this->poAsset($this->other)]), null, $this->poUser('admin', $this->other));
        $context->set($this->tenant, remember: false);

        $this->as($user)->get(route('purchase-orders.print', $foreign->id))->assertNotFound();
        // Kontrol positif: pengguna yang sama di sesi tenant PO itu mencetaknya.
        $this->as($user, $this->other->id)->get(route('purchase-orders.print', $foreign->id))->assertOk();
    }

    /**
     * E3
     */
    public function test_e3_the_sheet_carries_exactly_the_whitelisted_keys_and_leaks_nothing(): void
    {
        DB::table('partners')->where('id', $this->vendor->id)->update([
            'bank_account' => 'REK-7788-UNIK',
            'address' => 'Jl. Contoh 1',
            'contact_pic' => 'Bu Contoh',
        ]);
        $creator = $this->poUser();
        DB::table('users')->where('id', $creator->id)->update(['name' => 'Pembuat Unik Xyz']);
        $asset = $this->poAsset();
        $order = $this->poWriter()->create(
            $this->poPayload([$asset], ['po_type' => PurchaseOrderType::Insidental->value, 'problem_description' => 'AC bocor']),
            UploadedFile::fake()->create('penawaran.pdf', 20, 'application/pdf'),
            $creator,
        );
        $issued = $this->lifecycle()->issueWithUpload($order, $this->signed(), 1, $creator);
        $this->assertNotNull($issued->offer_path);
        $this->assertNotNull($issued->signed_scan_path);

        $props = $this->printProps($issued);
        $sheetKeys = array_keys($props['sheet']);
        sort($sheetKeys);
        $mitraKeys = array_keys($props['sheet']['mitra']);
        sort($mitraKeys);
        $rowKeys = array_keys($props['sheet']['items'][0]);
        sort($rowKeys);

        $this->assertSame(['id', 'sheet'], array_values(array_intersect(array_keys($props), ['id', 'sheet'])));
        $this->assertSame(['document_date', 'issued_by', 'issuer', 'items', 'mitra', 'note', 'planned_end_date', 'planned_start_date', 'po_number', 'po_type', 'problem_description', 'revision', 'status', 'subject', 'total_value'], $sheetKeys);
        $this->assertSame(['address', 'contact_pic', 'name', 'phone'], $mitraKeys);
        $this->assertSame(['asset_number', 'name', 'note', 'quantity', 'room', 'total_price', 'unit_price'], $rowKeys);
        $this->assertSame('Jl. Contoh 1', $props['sheet']['mitra']['address']);
        $this->assertSame($this->tenant->name, $props['sheet']['issued_by']);

        $json = json_encode($props['sheet'], JSON_THROW_ON_ERROR);

        foreach (['REK-7788-UNIK', 'offer_path', 'signed_scan_path', (string) $issued->offer_path, (string) $issued->signed_scan_path, $this->tenant->id, 'Pembuat Unik Xyz', $creator->email, $asset->id] as $secret) {
            $this->assertStringNotContainsString($secret, $json, "bocor: {$secret}");
        }
    }

    /**
     * E4
     */
    public function test_e4_rows_follow_the_asset_number_money_is_exact_and_the_room_is_read_at_print_time(): void
    {
        $main = Location::factory()->create(['tenant_id' => $this->tenant->id]);
        $r1 = Location::factory()->room($main)->create();
        $r2 = Location::factory()->room($main)->create();
        $reason = TransferReason::factory()->create(['tenant_id' => $this->tenant->id]);

        // Id aset dibuat terbalik terhadap nomor aset: pengurutan harus menurut nomor, bukan id.
        $second = $this->poAsset(overrides: ['asset_number' => 'SY-070-000009-2026', 'location_id' => $r1->id]);
        $first = $this->poAsset(overrides: ['asset_number' => 'SY-070-000001-2026', 'location_id' => $r1->id]);
        $order = $this->poWriter()->create(
            $this->poPayload([], [
                'po_type' => PurchaseOrderType::Insidental->value,
                'problem_description' => 'AC bocor',
                'items' => [
                    ['asset_id' => $second->id, 'unit_price' => '200000.50', 'quantity' => 3, 'note' => 'catatan baris'],
                    ['asset_id' => $first->id, 'unit_price' => '1500000.00', 'quantity' => 1],
                ],
            ]),
            UploadedFile::fake()->create('penawaran.pdf', 20, 'application/pdf'),
            $this->poUser(),
        );

        // Dipindah SESUDAH Draft dibuat: lembar membaca Ruangan saat cetak.
        app(AssetMover::class)->move($first, $r2->id, $reason->id, $r1->id, $this->poUser());

        $sheet = $this->printProps($order)['sheet'];
        $room = Location::query()->findOrFail($r2->id);

        $this->assertSame(['SY-070-000001-2026', 'SY-070-000009-2026'], array_column($sheet['items'], 'asset_number'));
        $this->assertSame('2100001.50', $sheet['total_value']);
        $this->assertSame('600001.50', $sheet['items'][1]['total_price']);
        $this->assertSame('catatan baris', $sheet['items'][1]['note']);
        $this->assertNull($sheet['items'][0]['note']);
        $this->assertSame("{$room->room_number} · {$room->name}", $sheet['items'][0]['room']);
        $this->assertSame('AC bocor', $sheet['problem_description']);

        // Rutin: tanpa deskripsi masalah.
        $routine = $this->makeDraft([$this->poAsset()]);
        $this->assertNull($this->printProps($routine)['sheet']['problem_description']);
    }

    /**
     * E4b (Q-A): revisi isi = `revision` dikurangi jumlah event transisi.
     */
    public function test_e4b_the_sheet_shows_the_content_revision_not_the_raw_revision(): void
    {
        $user = $this->poUser();
        $asset = $this->poAsset();

        // Draft yang diubah tiga kali: revisi 4, tanpa transisi, jadi revisi isi = 4.
        $draft = $this->makeDraft([$asset]);

        foreach (range(1, 3) as $i) {
            $draft = $this->poWriter()->updateDraft($draft, $this->poPayload([$asset], ['note' => "ubah {$i}"]), null, $draft->revision, $user);
        }

        $this->assertSame(4, $draft->revision);
        $this->assertSame(4, $this->printProps($draft)['sheet']['revision'], 'Draft: revisi isi = revision.');

        // Terbit (satu transisi): revision 5, revisi isi tetap 4 = kertas yang ditandatangani.
        $issued = $this->lifecycle()->issueWithUpload($draft, $this->signed(), 4, $user);
        $this->assertSame(5, $issued->revision);
        $this->assertSame(4, $this->printProps($issued)['sheet']['revision'], 'Terbit: revision - 1.');

        // Dibatalkan dari Terbit (dua transisi): revision 6, revisi isi tetap 4.
        $cancelled = $this->lifecycle()->cancel($issued, 'salah vendor', 5, $user);
        $this->assertSame(6, $cancelled->revision);
        $this->assertSame(4, $this->printProps($cancelled)['sheet']['revision'], 'Dibatalkan dari Terbit: revision - 2.');

        // Dibatalkan dari Draft (satu transisi): revision 2, revisi isi 1.
        $other = $this->lifecycle()->cancel($this->makeDraft([$this->poAsset()]), 'batal', 1, $user);
        $this->assertSame(2, $other->revision);
        $this->assertSame(1, $this->printProps($other)['sheet']['revision']);
    }

    /**
     * E5
     */
    public function test_e5_the_query_count_does_not_grow_with_the_number_of_rows(): void
    {
        $one = $this->makeDraft([$this->poAsset()]);
        $many = $this->makeDraft(array_map(fn () => $this->poAsset(), range(1, 10)));
        $count = function (PurchaseOrder $order): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->as($this->poUser('admin'))->get(route('purchase-orders.print', $order))->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $this->assertSame($count($one), $count($many));
    }

    /**
     * E6
     */
    public function test_e6_the_print_page_is_open_in_every_status_and_shows_that_status(): void
    {
        $user = $this->poUser();
        $orders = [
            PurchaseOrderStatus::Draft->value => $this->makeDraft([$this->poAsset()]),
            PurchaseOrderStatus::Terbit->value => $this->makeActivePo([$this->poAsset()], PurchaseOrderStatus::Terbit),
            PurchaseOrderStatus::DalamPengerjaan->value => $this->makeActivePo([$this->poAsset()], PurchaseOrderStatus::DalamPengerjaan),
            PurchaseOrderStatus::Selesai->value => $this->makeActivePo([$this->poAsset()], PurchaseOrderStatus::Selesai),
        ];
        $orders[PurchaseOrderStatus::Ditutup->value] = $this->probe()->move($this->makeActivePo([$this->poAsset()], PurchaseOrderStatus::Selesai), PurchaseOrderStatus::Ditutup, $user);
        $orders[PurchaseOrderStatus::Dibatalkan->value] = $this->probe()->move($this->makeDraft([$this->poAsset()]), PurchaseOrderStatus::Dibatalkan, $user, note: 'batal');

        $this->assertCount(6, $orders);

        foreach ($orders as $status => $order) {
            $this->assertSame($status, $this->printProps($order, $user)['sheet']['status'], $status);
        }
    }
}
