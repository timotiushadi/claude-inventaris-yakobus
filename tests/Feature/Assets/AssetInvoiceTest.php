<?php

namespace Tests\Feature\Assets;

use App\Enums\AcquisitionSource;
use App\Enums\TaxGroup;
use App\Models\Asset;
use App\Models\AssetDraft;
use App\Models\Division;
use App\Models\Location;
use App\Models\MasterCategory;
use App\Models\MasterItem;
use App\Models\MasterStatus;
use App\Models\Partner;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Invoice\InvoiceDraftBuilder;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * Checkpoint 4.2b -- SCR-C07 Unggah Invoice & Hasil Baca dan SCR-C08
 * Pemilahan Item Invoice (FR-05 tahap 2-4, BR-110, BR-115, BR-116, BR-117,
 * BR-118, BR-157, ADR-0011). Gemini selalu dialihkan lewat `Http::fake`.
 */
class AssetInvoiceTest extends TestCase
{
    use BuildsTenantRoles, RefreshDatabase;

    private const GEMINI = 'https://generativelanguage.googleapis.com/v1beta/interactions';

    private Tenant $tenant;

    private Tenant $other;

    private User $inventaris;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-09-25 10:00:00');
        Storage::fake('local');
        Storage::fake('public');
        config(['gemini.api_key' => 'kunci-uji', 'gemini.reads_per_minute' => 3]);

        $this->tenant = Tenant::factory()->create(['code' => 'SY']);
        $this->other = Tenant::factory()->create(['code' => 'JP']);
        $this->inventaris = $this->userWithRole($this->tenant, $this->roleWith('inventaris', ['asset.manage', 'asset.bulk-draft']));
    }

    private function asInventaris(): static
    {
        return $this->actingAs($this->inventaris)->withSession([TenantContext::SESSION_KEY => $this->tenant->id]);
    }

    private function geminiReturns(array $data): void
    {
        Http::fake([self::GEMINI => Http::response([
            'status' => 'completed',
            'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => json_encode($data)]]]],
        ])]);
    }

    private function storedInvoice(?Tenant $tenant = null): string
    {
        $path = 'invoices/'.($tenant ?? $this->tenant)->id.'/'.fake()->uuid().'.pdf';
        Storage::disk('local')->put($path, '%PDF-1.4 contoh');

        return $path;
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return array<string, mixed>
     */
    private function payload(string $path, array $lines, string $total): array
    {
        return [
            'invoice_path' => $path,
            'invoice_number' => 'NOTA-77',
            'purchase_date' => '2026-09-10',
            'total' => $total,
            'lines' => $lines,
        ];
    }

    private function drafts(): Collection
    {
        app(TenantContext::class)->set($this->tenant, remember: false);

        return AssetDraft::query()->oldest()->get();
    }

    // -- Unggah & baca (SCR-C07) -----------------------------------------------

    public function test_the_upload_page_reports_whether_reading_is_enabled(): void
    {
        $this->asInventaris()->get(route('assets.invoice.create'))->assertInertia(fn (Assert $page) => $page
            ->component('assets/invoice')
            ->where('readingEnabled', true)
            ->where('maxUnits', 100)
        );

        config(['gemini.api_key' => '']);
        $this->asInventaris()->get(route('assets.invoice.create'))->assertInertia(fn (Assert $page) => $page->where('readingEnabled', false));
    }

    public function test_an_upload_is_stored_privately_under_the_tenant_and_read_by_gemini(): void
    {
        $this->geminiReturns(['invoice_number' => 'A-1', 'total' => 500000, 'lines' => [['name' => 'Kursi', 'quantity' => 2, 'amount' => 500000]]]);

        $response = $this->asInventaris()->post(route('assets.invoice.upload'), ['invoice' => UploadedFile::fake()->create('nota.pdf', 200, 'application/pdf')]);

        $response->assertOk()
            ->assertJsonPath('reading.invoice_number', 'A-1')
            ->assertJsonPath('reading.total_cents', 50000000)
            ->assertJsonPath('reading.lines.0.quantity', 2)
            ->assertJsonPath('is_pdf', true);

        $path = $response->json('invoice_path');
        $this->assertStringStartsWith('invoices/'.$this->tenant->id.'/', $path);
        Storage::disk('local')->assertExists($path);
        $this->assertSame([], Storage::disk('public')->allFiles());
        // Hasil mentah tidak disimpan (BR-117): tidak ada draft, tidak ada aset.
        $this->assertSame(0, AssetDraft::withoutGlobalScopes()->count());
    }

    public function test_when_gemini_fails_the_upload_still_succeeds_with_no_reading(): void
    {
        Http::fake([self::GEMINI => Http::response('kuota', 429)]);

        $response = $this->asInventaris()->post(route('assets.invoice.upload'), ['invoice' => UploadedFile::fake()->image('nota.jpg')]);

        $response->assertOk()->assertJsonPath('reading', null)->assertJsonPath('is_pdf', false);
        Storage::disk('local')->assertExists($response->json('invoice_path'));
    }

    public function test_a_stored_invoice_can_be_read_again_without_uploading_twice(): void
    {
        $path = $this->storedInvoice();
        $this->geminiReturns(['invoice_number' => 'ULANG-1', 'total' => 100000, 'lines' => [['name' => 'Meja', 'quantity' => 1, 'amount' => 100000]]]);

        $this->asInventaris()->postJson(route('assets.invoice.read'), ['invoice_path' => $path])
            ->assertOk()
            ->assertJsonPath('reading.invoice_number', 'ULANG-1')
            ->assertJsonPath('reading.lines.0.name', 'Meja');

        $this->assertCount(1, Storage::disk('local')->allFiles());
    }

    public function test_reading_again_fails_softly_and_refuses_files_of_another_tenant(): void
    {
        Http::fake([self::GEMINI => Http::response('sibuk', 503)]);
        config(['gemini.retry_delay_ms' => 0]);

        $this->asInventaris()->postJson(route('assets.invoice.read'), ['invoice_path' => $this->storedInvoice()])
            ->assertOk()->assertJsonPath('reading', null);

        Http::fake();
        $this->asInventaris()->postJson(route('assets.invoice.read'), ['invoice_path' => $this->storedInvoice($this->other)])
            ->assertStatus(422);
        Http::assertNothingSent();
    }

    public function test_without_an_api_key_the_upload_falls_back_to_manual(): void
    {
        config(['gemini.api_key' => '']);
        Http::fake();

        $this->asInventaris()->post(route('assets.invoice.upload'), ['invoice' => UploadedFile::fake()->image('nota.png')])
            ->assertOk()->assertJsonPath('reading', null);
        Http::assertNothingSent();
    }

    public function test_other_file_types_and_oversized_files_are_refused(): void
    {
        Http::fake();
        config(['gemini.max_upload_kb' => 100]);

        $this->asInventaris()->postJson(route('assets.invoice.upload'), ['invoice' => UploadedFile::fake()->create('virus.exe', 10, 'application/octet-stream')])
            ->assertUnprocessable()->assertJsonValidationErrors('invoice');
        $this->asInventaris()->postJson(route('assets.invoice.upload'), ['invoice' => UploadedFile::fake()->create('besar.pdf', 500, 'application/pdf')])
            ->assertUnprocessable()->assertJsonValidationErrors('invoice');
        Http::assertNothingSent();
    }

    public function test_reads_are_throttled_per_officer(): void
    {
        $this->geminiReturns(['lines' => []]);

        foreach (range(1, 3) as $ignored) {
            $this->asInventaris()->post(route('assets.invoice.upload'), ['invoice' => UploadedFile::fake()->image('a.jpg')])->assertOk();
        }

        $this->asInventaris()->post(route('assets.invoice.upload'), ['invoice' => UploadedFile::fake()->image('a.jpg')])->assertTooManyRequests();
    }

    public function test_only_officers_who_may_enter_assets_can_use_the_invoice_flow(): void
    {
        $bendahara = $this->userWithRole($this->tenant, $this->roleWith('bendahara', ['asset.view']));
        $session = [TenantContext::SESSION_KEY => $this->tenant->id];

        $this->actingAs($bendahara)->withSession($session)->get(route('assets.invoice.create'))->assertForbidden();
        $this->actingAs($bendahara)->withSession($session)->post(route('assets.invoice.upload'), [])->assertForbidden();
        $this->actingAs($bendahara)->withSession($session)->post(route('assets.invoice.drafts.store'), [])->assertForbidden();
    }

    public function test_the_invoice_file_is_only_served_to_its_own_tenant(): void
    {
        $own = $this->storedInvoice();
        $foreign = $this->storedInvoice($this->other);

        $this->asInventaris()->get(route('assets.invoice.file', basename($own)))->assertOk();
        // Berkas tenant lain tidak terjangkau lewat nama berkasnya.
        $this->asInventaris()->get(route('assets.invoice.file', basename($foreign)))->assertNotFound();
        $this->asInventaris()->get(route('assets.invoice.file', 'nama-sembarang.pdf'))->assertNotFound();
    }

    // -- Pilah & buat draft (SCR-C08) ------------------------------------------

    public function test_each_unit_becomes_its_own_draft_with_the_costs_split_evenly(): void
    {
        $path = $this->storedInvoice();

        $this->asInventaris()->post(route('assets.invoice.drafts.store'), $this->payload($path, [
            ['name' => 'Kursi Lipat', 'quantity' => 3, 'amount' => '1500000', 'kind' => 'asset'],
            ['name' => 'Meja Rapat', 'quantity' => 1, 'amount' => '700000', 'kind' => 'asset'],
            ['name' => 'Ongkos kirim', 'quantity' => 1, 'amount' => '100000', 'kind' => 'other_cost'],
        ], '2300000'))->assertRedirect(route('assets.drafts.index'));

        $drafts = $this->drafts();
        $this->assertCount(4, $drafts);
        $this->assertSame(['Kursi Lipat', 'Kursi Lipat', 'Kursi Lipat', 'Meja Rapat'], $drafts->map(fn ($d) => $d->payload['name_note'])->all());
        $this->assertSame(['500000.00', '500000.00', '500000.00', '700000.00'], $drafts->map(fn ($d) => $d->payload['purchase_price'])->all());
        $this->assertSame(['25000.00', '25000.00', '25000.00', '25000.00'], $drafts->map(fn ($d) => $d->payload['other_costs'])->all());

        $first = $drafts->first();
        $this->assertSame($path, $first->payload['invoice_path']);
        $this->assertSame('NOTA-77', $first->payload['invoice_number']);
        $this->assertSame('2026-09-10', $first->payload['purchase_date']);
        $this->assertSame(AcquisitionSource::Pembelian->value, $first->payload['acquisition_source']);
        $this->assertSame($this->inventaris->id, $first->created_by);
        $this->assertNull($first->master_item_id);
        $this->assertSame(0, Asset::withoutGlobalScopes()->count());
    }

    public function test_brand_model_and_serial_numbers_land_in_the_drafts_of_asset_lines(): void
    {
        $this->asInventaris()->post(route('assets.invoice.drafts.store'), $this->payload($this->storedInvoice(), [
            ['name' => 'Laptop', 'quantity' => 2, 'amount' => '20000000', 'kind' => 'asset', 'brand' => 'Asus', 'model_type' => 'Vivobook 14', 'serial_numbers' => 'SN-1, SN-2'],
            ['name' => 'Printer', 'quantity' => 2, 'amount' => '2000000', 'kind' => 'asset', 'brand' => 'Epson', 'serial_numbers' => 'SN-9'],
            ['name' => 'Meja', 'quantity' => 1, 'amount' => '500000', 'kind' => 'asset', 'serial_numbers' => "SN-M\n"],
            ['name' => 'Ongkos kirim', 'quantity' => 1, 'amount' => '100000', 'kind' => 'other_cost', 'brand' => 'diabaikan'],
        ], '22600000'))->assertRedirect(route('assets.drafts.index'));

        $drafts = $this->drafts();

        $this->assertSame(['Asus', 'Asus', 'Epson', 'Epson', null], $drafts->map(fn ($d) => $d->payload['brand'])->all());
        $this->assertSame(['Vivobook 14', 'Vivobook 14', null, null, null], $drafts->map(fn ($d) => $d->payload['model_type'])->all());
        // Cocok jumlah unit -> dibagi; tidak cocok (1 nomor untuk 2 unit) -> dikosongkan.
        $this->assertSame(['SN-1', 'SN-2', null, null, 'SN-M'], $drafts->map(fn ($d) => $d->payload['serial_number'])->all());
    }

    public function test_rounding_leftovers_go_to_the_first_unit_so_totals_stay_exact(): void
    {
        $this->asInventaris()->post(route('assets.invoice.drafts.store'), $this->payload($this->storedInvoice(), [
            ['name' => 'Kursi', 'quantity' => 3, 'amount' => '1000000', 'kind' => 'asset'],
            ['name' => 'Ongkos', 'quantity' => 1, 'amount' => '10000', 'kind' => 'other_cost'],
        ], '1010000'));

        $drafts = $this->drafts();
        $price = $drafts->sum(fn ($d) => (float) $d->payload['purchase_price']);
        $other = $drafts->sum(fn ($d) => (float) $d->payload['other_costs']);

        $this->assertSame(['333333.34', '333333.33', '333333.33'], $drafts->map(fn ($d) => $d->payload['purchase_price'])->all());
        $this->assertSame(['3333.34', '3333.33', '3333.33'], $drafts->map(fn ($d) => $d->payload['other_costs'])->all());
        $this->assertEqualsWithDelta(1010000.0, $price + $other, 0.001);
    }

    public function test_the_sum_of_the_lines_must_equal_the_invoice_total(): void
    {
        $this->asInventaris()->post(route('assets.invoice.drafts.store'), $this->payload($this->storedInvoice(), [
            ['name' => 'Kursi', 'quantity' => 1, 'amount' => '500000', 'kind' => 'asset'],
        ], '600000'))->assertSessionHasErrors('total');

        $this->assertCount(0, $this->drafts());
    }

    public function test_at_least_one_line_must_become_an_asset(): void
    {
        $this->asInventaris()->post(route('assets.invoice.drafts.store'), $this->payload($this->storedInvoice(), [
            ['name' => 'Ongkos', 'quantity' => 1, 'amount' => '10000', 'kind' => 'other_cost'],
        ], '10000'))->assertSessionHasErrors('lines');
    }

    public function test_one_submission_creates_at_most_one_hundred_units(): void
    {
        $tooMany = $this->payload($this->storedInvoice(), [['name' => 'Kursi', 'quantity' => InvoiceDraftBuilder::MAX_UNITS + 1, 'amount' => '101000', 'kind' => 'asset']], '101000');
        $this->asInventaris()->post(route('assets.invoice.drafts.store'), $tooMany)->assertSessionHasErrors('lines');

        $exactly = $this->payload($this->storedInvoice(), [['name' => 'Kursi', 'quantity' => InvoiceDraftBuilder::MAX_UNITS, 'amount' => '100000', 'kind' => 'asset']], '100000');
        $this->asInventaris()->post(route('assets.invoice.drafts.store'), $exactly)->assertSessionHasNoErrors();
        $this->assertCount(100, $this->drafts());
    }

    public function test_an_invoice_file_of_another_tenant_or_a_missing_one_is_refused(): void
    {
        $line = [['name' => 'Kursi', 'quantity' => 1, 'amount' => '1000', 'kind' => 'asset']];

        $this->asInventaris()->post(route('assets.invoice.drafts.store'), $this->payload($this->storedInvoice($this->other), $line, '1000'))->assertSessionHasErrors('invoice_path');
        $this->asInventaris()->post(route('assets.invoice.drafts.store'), $this->payload('invoices/'.$this->tenant->id.'/'.fake()->uuid().'.pdf', $line, '1000'))->assertSessionHasErrors('invoice_path');
        $this->asInventaris()->post(route('assets.invoice.drafts.store'), $this->payload('../../.env', $line, '1000'))->assertSessionHasErrors('invoice_path');
    }

    public function test_the_invoice_date_cannot_be_in_the_future(): void
    {
        $payload = $this->payload($this->storedInvoice(), [['name' => 'Kursi', 'quantity' => 1, 'amount' => '1000', 'kind' => 'asset']], '1000');
        $payload['purchase_date'] = '2026-09-26';

        $this->asInventaris()->post(route('assets.invoice.drafts.store'), $payload)->assertSessionHasErrors('purchase_date');
    }

    // -- Berkas invoice mengikuti draft dan aset (BR-116) ----------------------

    /**
     * @return array<string, mixed>
     */
    private function completeWizardInput(): array
    {
        $tenantModels = fn () => app(TenantContext::class)->set($this->tenant, remember: false);
        $tenantModels();

        MasterStatus::factory()->create(['code' => 'BAIK', 'name' => 'Baik']);
        $parent = MasterCategory::factory()->create(['code' => '070', 'default_useful_life_years' => 5, 'default_tax_group' => TaxGroup::II, 'requires_photo' => false]);
        $sub = MasterCategory::factory()->sub($parent)->create();
        $item = MasterItem::factory()->create(['tenant_id' => $this->tenant->id, 'master_category_id' => $sub->id]);
        $room = Location::factory()->room(Location::factory()->create(['tenant_id' => $this->tenant->id]))->create();
        $division = Division::factory()->create(['tenant_id' => $this->tenant->id]);
        $supplier = Partner::factory()->create(['role' => Partner::ROLE_SUPPLIER]);

        return [
            'master_item_id' => $item->id, 'acquired_day' => '10', 'acquired_month' => '9', 'acquired_year' => '2026',
            'location_id' => $room->id, 'division_id' => $division->id, 'unit_type' => Asset::UNIT_BENDA_SENDIRI,
            'useful_life_years' => '5', 'tax_group' => 'II', 'acquisition_source' => AcquisitionSource::Pembelian->value,
            'invoice_number' => 'NOTA-77', 'purchase_date' => '2026-09-10', 'mitra_id' => $supplier->id,
            'purchase_price' => '500000', 'other_costs' => '0',
        ];
    }

    public function test_editing_a_draft_in_the_wizard_keeps_its_invoice_file(): void
    {
        $path = $this->storedInvoice();
        $this->asInventaris()->post(route('assets.invoice.drafts.store'), $this->payload($path, [['name' => 'Kursi', 'quantity' => 1, 'amount' => '1000', 'kind' => 'asset']], '1000'));
        $draft = $this->drafts()->sole();

        $this->asInventaris()->post(route('assets.drafts.update', $draft->id), ['brand' => 'Chitose'])->assertRedirect();

        $this->assertSame($path, $draft->fresh()->payload['invoice_path']);
        $this->assertSame('Chitose', $draft->fresh()->payload['brand']);
    }

    public function test_finalizing_copies_the_invoice_to_each_asset_and_frees_the_upload_after_the_last_one(): void
    {
        $path = $this->storedInvoice();
        $this->asInventaris()->post(route('assets.invoice.drafts.store'), $this->payload($path, [['name' => 'Kursi', 'quantity' => 2, 'amount' => '1000000', 'kind' => 'asset']], '1000000'));
        $input = $this->completeWizardInput();
        [$first, $second] = $this->drafts()->all();

        foreach ([$first, $second] as $draft) {
            $this->asInventaris()->post(route('assets.drafts.update', $draft->id), $input);
        }

        $this->asInventaris()->post(route('assets.drafts.finalize.store', $first->id))->assertSessionHasNoErrors();
        $firstAsset = Asset::query()->sole();
        $this->assertSame('invoices/'.$this->tenant->id.'/assets/'.$firstAsset->id.'.pdf', $firstAsset->invoice_path);
        Storage::disk('local')->assertExists($firstAsset->invoice_path);
        // Draft kedua masih memakai unggahan asal, jadi belum dibuang.
        Storage::disk('local')->assertExists($path);

        $this->asInventaris()->post(route('assets.drafts.finalize.store', $second->id))->assertSessionHasNoErrors();
        $assets = Asset::query()->orderBy('asset_number')->get();
        $this->assertCount(2, $assets);
        $this->assertNotSame($assets[0]->invoice_path, $assets[1]->invoice_path);
        Storage::disk('local')->assertMissing($path);
        foreach ($assets as $asset) {
            Storage::disk('local')->assertExists($asset->invoice_path);
        }
    }

    public function test_discarding_the_last_draft_of_an_invoice_removes_the_upload(): void
    {
        $path = $this->storedInvoice();
        $this->asInventaris()->post(route('assets.invoice.drafts.store'), $this->payload($path, [['name' => 'Kursi', 'quantity' => 2, 'amount' => '2000', 'kind' => 'asset']], '2000'));
        [$first, $second] = $this->drafts()->all();

        $this->asInventaris()->delete(route('assets.drafts.destroy', $first->id));
        Storage::disk('local')->assertExists($path);

        $this->asInventaris()->delete(route('assets.drafts.destroy', $second->id));
        Storage::disk('local')->assertMissing($path);
    }
}
