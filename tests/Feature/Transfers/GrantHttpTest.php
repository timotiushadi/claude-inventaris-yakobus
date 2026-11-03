<?php

namespace Tests\Feature\Transfers;

use App\Enums\GrantBaStatus;
use App\Enums\InterTenantTransferStatus as S;
use App\Exceptions\InterTenantGrantException as Ex;
use App\Models\Asset;
use App\Models\AssetLoan;
use App\Models\InterTenantTransfer;
use App\Models\InterTenantTransferStep;
use App\Models\MasterStatus;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use App\Support\Transfers\GrantDocumentFiles;
use App\Support\Transfers\InterTenantGrantor;
use Database\Seeders\MasterStatusSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TenantSeeder;
use Illuminate\Database\DeadlockException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * Hibah Antar Tenant sisi asal, lapisan HTTP (checkpoint 5.6a tahap A3): kapabilitas per role
 * dengan matriks seed sungguhan, isolasi sisi (tujuan dan tenant ketiga 404), validasi per kolom,
 * perlakuan penolakan Grantor (409 / 422), berkas BA privat, dan kegagalan proses (S8).
 * Komponen React ada sejak A4 (5.6a): argumen `false` pada `component()` sudah dihapus.
 */
class GrantHttpTest extends TestCase
{
    use BuildsTenantRoles, RefreshDatabase;

    private Tenant $sy;

    private Tenant $jp;

    private Tenant $ag;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([TenantSeeder::class, RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class, MasterStatusSeeder::class]);
        $this->sy = Tenant::query()->where('code', 'SY')->firstOrFail();
        $this->jp = Tenant::query()->where('code', 'JP')->firstOrFail();
        $this->ag = Tenant::query()->where('code', 'AG')->firstOrFail();
        app(TenantContext::class)->set($this->sy, remember: false);
        Storage::fake(GrantDocumentFiles::DISK);
    }

    private function actingAsRole(string $roleCode, ?Tenant $tenant = null): static
    {
        $tenant ??= $this->sy;
        $user = $this->userWithRole($tenant, Role::query()->where('code', $roleCode)->firstOrFail());

        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $tenant->id]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function asset(array $attributes = [], string $statusCode = 'BAIK'): Asset
    {
        return Asset::factory()->create([
            'tenant_id' => $this->sy->id,
            'master_status_id' => MasterStatus::query()->where('code', $statusCode)->firstOrFail()->id,
            ...$attributes,
        ]);
    }

    /**
     * Hibah Diajukan lewat Grantor sungguhan (tenant aktif SY).
     */
    private function grant(?Asset $asset = null): InterTenantTransfer
    {
        app(TenantContext::class)->set($this->sy, remember: false);

        return app(InterTenantGrantor::class)->request($asset ?? $this->asset(), $this->jp, User::factory()->create());
    }

    private function closedGrant(): InterTenantTransfer
    {
        $grant = $this->grant();
        $file = UploadedFile::fake()->create('ba.pdf', 100, 'application/pdf');

        return app(InterTenantGrantor::class)->closeAtOriginWithUpload($grant, 'BA/001/2026', $file, User::factory()->create());
    }

    private function pdf(string $name = 'ba.pdf', int $kb = 100): UploadedFile
    {
        return UploadedFile::fake()->create($name, $kb, 'application/pdf');
    }

    /**
     * @return iterable<string, array{0: string, 1: bool, 2: bool, 3: bool, 4: bool}>
     */
    public static function roles(): iterable
    {
        // [role, ajukan (F08), lihat/cetak BA (F12), unggah BA final, batal]
        yield 'admin' => ['admin', true, true, true, true];
        yield 'inventaris' => ['inventaris', true, true, true, true];
        yield 'sarpras' => ['sarpras', false, true, false, false];
        yield 'bendahara' => ['bendahara', false, false, false, false];
        yield 'sekretariat' => ['sekretariat', false, false, false, false];
        yield 'romo' => ['romo', false, true, false, false];
        yield 'auditor' => ['auditor', false, false, false, false];
    }

    #[DataProvider('roles')]
    public function test_the_request_page_and_store_follow_the_grant_capability(string $role, bool $grantAllowed, bool $viewAllowed, bool $uploadAllowed, bool $cancelAllowed): void
    {
        $asset = $this->asset();

        $page = $this->actingAsRole($role)->get(route('assets.grants.create', $asset));

        if (! $grantAllowed) {
            $page->assertForbidden();
            $this->actingAsRole($role)->post(route('assets.grants.store', $asset), ['to_tenant_id' => $this->jp->id])->assertForbidden();
            $this->assertSame(0, InterTenantTransfer::query()->count());

            return;
        }

        $page->assertOk()->assertInertia(fn (Assert $inertia) => $inertia
            ->component('assets/grants/create')
            ->where('asset.asset_number', $asset->asset_number)
            ->where('grant_blocked_reason', null)
            ->where('target_tenants', fn ($tenants) => collect($tenants)->pluck('code')->sort()->values()->all() === ['AG', 'JP'])
            ->has('target_tenants.0', fn (Assert $row) => $row->hasAll(['id', 'code', 'name']))
            ->where('defaults.to_tenant_id', null));

        $this->actingAsRole($role)->post(route('assets.grants.store', $asset), ['to_tenant_id' => $this->jp->id])
            ->assertRedirect();

        $transfer = InterTenantTransfer::query()->firstOrFail();
        $this->assertSame(S::Diajukan, $transfer->status);
        $this->assertSame(GrantBaStatus::Draft, $transfer->ba_status);
        $this->assertSame($asset->id, $transfer->from_asset_id);
    }

    public function test_a_successful_store_redirects_to_the_document_page_with_a_flash(): void
    {
        $asset = $this->asset();

        $response = $this->actingAsRole('admin')->post(route('assets.grants.store', $asset), ['to_tenant_id' => $this->jp->id]);

        $transfer = InterTenantTransfer::query()->firstOrFail();
        $response->assertRedirect(route('grants.show', $transfer))
            ->assertSessionHas('inertia.flash_data.toast.type', 'success')
            ->assertSessionHas('inertia.flash_data.toast.message', __('ui.inter_tenant_grant.flash.requested'));
    }

    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function blockedAssets(): iterable
    {
        yield 'dihapus' => ['DIHAPUS', Ex::REASON_STATUS_NOT_GRANTABLE];
        yield 'dihibahkan' => ['DIHIBAHKAN', Ex::REASON_ALREADY_GRANTED];
        yield 'nonaktif' => ['NONAKTIF_DIGANTI', Ex::REASON_STATUS_NOT_GRANTABLE];
    }

    #[DataProvider('blockedAssets')]
    public function test_the_request_page_explains_a_prohibition_by_status(string $code, string $reason): void
    {
        $asset = $this->asset(statusCode: $code);

        $this->actingAsRole('admin')->get(route('assets.grants.create', $asset))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('grant_blocked_reason', Ex::messageFor($reason)));
    }

    public function test_the_request_page_explains_loan_open_grant_and_incomplete_date(): void
    {
        $loaned = $this->asset();
        AssetLoan::factory()->create(['asset_id' => $loaned->id]);
        $this->actingAsRole('admin')->get(route('assets.grants.create', $loaned))
            ->assertInertia(fn (Assert $page) => $page->where('grant_blocked_reason', Ex::messageFor(Ex::REASON_ON_LOAN)));

        $granted = $this->asset();
        $this->grant($granted);
        $this->actingAsRole('admin')->get(route('assets.grants.create', $granted))
            ->assertInertia(fn (Assert $page) => $page->where('grant_blocked_reason', Ex::messageFor(Ex::REASON_GRANT_ALREADY_OPEN)));

        $incomplete = $this->asset(['acquired_day' => null]);
        $this->actingAsRole('admin')->get(route('assets.grants.create', $incomplete))
            ->assertInertia(fn (Assert $page) => $page->where('grant_blocked_reason', Ex::messageFor(Ex::REASON_ACQUISITION_DATE_INCOMPLETE)));
    }

    public function test_store_rejections_land_on_the_right_field_and_write_nothing(): void
    {
        $asset = $this->asset();
        $post = fn (array $data) => $this->actingAsRole('admin')->postJson(route('assets.grants.store', $asset), $data);

        $post([])->assertStatus(422)->assertJsonValidationErrors('to_tenant_id');
        $post(['to_tenant_id' => 'bukan-uuid'])->assertStatus(422)->assertJsonValidationErrors('to_tenant_id');
        $post(['to_tenant_id' => (string) fake()->uuid()])->assertStatus(422)->assertJsonValidationErrors('to_tenant_id');
        $post(['to_tenant_id' => $this->sy->id])->assertStatus(422)->assertJsonValidationErrors('to_tenant_id');

        $this->jp->update(['is_active' => false]);
        $post(['to_tenant_id' => $this->jp->id])->assertStatus(422)->assertJsonValidationErrors('to_tenant_id')
            ->assertJsonPath('errors.to_tenant_id.0', Ex::messageFor(Ex::REASON_TARGET_TENANT_UNAVAILABLE));
        $this->jp->update(['is_active' => true]);

        $this->assertSame(0, InterTenantTransfer::query()->count());
    }

    public function test_a_prohibition_in_store_is_422_on_asset_and_a_second_open_grant_is_409(): void
    {
        $loaned = $this->asset(['is_on_loan' => false]);
        AssetLoan::factory()->create(['asset_id' => $loaned->id]);

        $this->actingAsRole('admin')->postJson(route('assets.grants.store', $loaned), ['to_tenant_id' => $this->jp->id])
            ->assertStatus(422)->assertJsonValidationErrors('asset')
            ->assertJsonPath('errors.asset.0', Ex::messageFor(Ex::REASON_ON_LOAN));

        $asset = $this->asset();
        $this->actingAsRole('admin')->postJson(route('assets.grants.store', $asset), ['to_tenant_id' => $this->jp->id])->assertRedirect();
        $this->actingAsRole('admin')->postJson(route('assets.grants.store', $asset), ['to_tenant_id' => $this->jp->id])
            ->assertStatus(409)->assertJsonPath('reason', Ex::REASON_GRANT_ALREADY_OPEN);

        $this->assertSame(1, InterTenantTransfer::query()->count());
    }

    #[DataProvider('roles')]
    public function test_the_document_page_and_print_page_follow_the_view_capability(string $role, bool $grantAllowed, bool $viewAllowed, bool $uploadAllowed, bool $cancelAllowed): void
    {
        $grant = $this->grant();

        foreach (['grants.show' => 'grants/show', 'grants.print' => 'grants/print'] as $route => $component) {
            $response = $this->actingAsRole($role)->get(route($route, $grant));

            if (! $viewAllowed) {
                $response->assertForbidden();

                continue;
            }

            $response->assertOk()->assertInertia(fn (Assert $page) => $page
                ->component($component)
                ->where('transfer.id', $grant->id)
                ->where('transfer.status', 'diajukan')
                ->where('transfer.ba_status', 'draft')
                ->where('transfer.awaiting_ba', true)
                ->where('transfer.target.code', 'JP')
                ->where('transfer.valuation', null)
                ->where('can.upload', $uploadAllowed)
                ->where('can.cancel', $cancelAllowed)
                ->where('can.print', true)
                ->where('document_href', null)
                ->where('max_kb', config('inventory.grant_document.max_kb'))
                ->has('signers', 3)
                ->where('signers.0.label', 'Inventaris')
                ->where('signers.1.label', 'Sie Sarpras')
                ->where('signers.2.label', 'Romo Kepala Paroki')
                ->has('transfer.steps', 1));
        }
    }

    public function test_the_document_page_never_carries_the_file_path_or_destination_internals(): void
    {
        $grant = $this->closedGrant();

        $props = $this->actingAsRole('admin')->get(route('grants.show', $grant))->assertOk()->original->getData()['page']['props'];
        // Hanya prop halaman ini (prop bersama memuat seluruh terjemahan).
        $json = json_encode($props['transfer'] + ['document_href' => $props['document_href']]);

        $this->assertStringNotContainsString('document_path', (string) $json);
        $this->assertStringNotContainsString(trim((string) json_encode($grant->document_path), '"'), (string) $json);
        $this->assertStringNotContainsString('grants\/'.$this->sy->id, (string) $json);
    }

    #[DataProvider('roles')]
    public function test_the_ba_file_is_served_only_to_view_capable_roles_of_the_origin(string $role, bool $grantAllowed, bool $viewAllowed, bool $uploadAllowed, bool $cancelAllowed): void
    {
        $grant = $this->closedGrant();

        $response = $this->actingAsRole($role)->get(route('grants.document.file', $grant));

        if (! $viewAllowed) {
            $response->assertForbidden();

            return;
        }

        $response->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; sandbox");
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $disposition = (string) $response->headers->get('Content-Disposition');
        $this->assertStringStartsWith('attachment;', $disposition);
        $this->assertStringContainsString('BA-'.$grant->transfer_number.'.pdf', $disposition);
    }

    public function test_the_ba_file_is_404_when_there_is_none_or_the_file_is_missing(): void
    {
        $open = $this->grant();
        $this->actingAsRole('admin')->get(route('grants.document.file', $open))->assertNotFound();

        $closed = $this->closedGrant();
        Storage::disk(GrantDocumentFiles::DISK)->delete($closed->document_path);
        $this->actingAsRole('admin')->get(route('grants.document.file', $closed))->assertNotFound();
    }

    #[DataProvider('roles')]
    public function test_the_final_upload_follows_its_own_capability(string $role, bool $grantAllowed, bool $viewAllowed, bool $uploadAllowed, bool $cancelAllowed): void
    {
        $asset = $this->asset();
        $grant = $this->grant($asset);

        $response = $this->actingAsRole($role)->post(route('grants.document.store', $grant), ['ba_number' => 'BA/7', 'document' => $this->pdf()]);

        if (! $uploadAllowed) {
            $response->assertForbidden();
            $this->assertSame(S::Diajukan, $grant->fresh()->status);
            $this->assertSame([], Storage::disk(GrantDocumentFiles::DISK)->allFiles());

            return;
        }

        $response->assertRedirect(route('grants.show', $grant))
            ->assertSessionHas('inertia.flash_data.toast.message', __('ui.inter_tenant_grant.flash.uploaded'));

        $fresh = $grant->fresh();
        $this->assertSame(S::DitutupDiAsal, $fresh->status);
        $this->assertSame(GrantBaStatus::Final, $fresh->ba_status);
        $this->assertSame('BA/7', $fresh->ba_number);
        $this->assertTrue(GrantDocumentFiles::belongsToTransfer($fresh->document_path, $this->sy->id, $grant->id));
        Storage::disk(GrantDocumentFiles::DISK)->assertExists($fresh->document_path);
        $this->assertSame('DIHIBAHKAN', $asset->fresh()->status->code);
        $this->assertSame(1, DB::table('inter_tenant_grant_valuations')->count());
    }

    public function test_a_second_upload_is_a_409_and_keeps_the_first_file(): void
    {
        $grant = $this->grant();
        $this->actingAsRole('admin')->post(route('grants.document.store', $grant), ['ba_number' => 'BA/1', 'document' => $this->pdf()])->assertRedirect();
        $first = $grant->fresh()->document_path;

        $this->actingAsRole('admin')->postJson(route('grants.document.store', $grant), ['ba_number' => 'BA/2', 'document' => $this->pdf('kedua.pdf')])
            ->assertStatus(409)->assertJsonPath('reason', Ex::REASON_GRANT_ALREADY_CLOSED);

        $this->assertSame($first, $grant->fresh()->document_path);
        $this->assertSame('BA/1', $grant->fresh()->ba_number);
        $this->assertSame([$first], Storage::disk(GrantDocumentFiles::DISK)->allFiles());
    }

    public function test_invalid_uploads_are_422_per_field_and_leave_no_file(): void
    {
        $grant = $this->grant();
        $post = fn (array $data) => $this->actingAsRole('admin')->postJson(route('grants.document.store', $grant), $data);

        $post(['document' => $this->pdf()])->assertStatus(422)->assertJsonValidationErrors('ba_number');
        $post(['ba_number' => '   ', 'document' => $this->pdf()])->assertStatus(422)->assertJsonValidationErrors('ba_number');
        $post(['ba_number' => str_repeat('a', 101), 'document' => $this->pdf()])->assertStatus(422)->assertJsonValidationErrors('ba_number');
        $post(['ba_number' => 'BA/1'])->assertStatus(422)->assertJsonValidationErrors('document');
        $post(['ba_number' => 'BA/1', 'document' => UploadedFile::fake()->create('catatan.txt', 10, 'text/plain')])
            ->assertStatus(422)->assertJsonValidationErrors('document')
            ->assertJsonPath('errors.document.0', __('validation.custom.inter_tenant_grant_form.document_invalid'));

        config(['inventory.grant_document.max_kb' => 50]);
        $post(['ba_number' => 'BA/1', 'document' => $this->pdf('besar.pdf', 100)])->assertStatus(422)->assertJsonValidationErrors('document')
            ->assertJsonPath('errors.document.0', __('validation.custom.inter_tenant_grant_form.document_too_large'));

        $this->assertSame([], Storage::disk(GrantDocumentFiles::DISK)->allFiles());
        $this->assertSame(S::Diajukan, $grant->fresh()->status);
    }

    public function test_an_upload_refused_by_the_grantor_leaves_no_file(): void
    {
        $asset = $this->asset();
        $grant = $this->grant($asset);
        DB::table('assets')->where('id', $asset->id)->update(['is_on_loan' => true]);

        $this->actingAsRole('admin')->postJson(route('grants.document.store', $grant), ['ba_number' => 'BA/1', 'document' => $this->pdf()])
            ->assertStatus(422)->assertJsonValidationErrors('asset');

        $this->assertSame([], Storage::disk(GrantDocumentFiles::DISK)->allFiles());
        $this->assertSame(S::Diajukan, $grant->fresh()->status);
    }

    #[DataProvider('roles')]
    public function test_cancel_follows_the_grant_capability(string $role, bool $grantAllowed, bool $viewAllowed, bool $uploadAllowed, bool $cancelAllowed): void
    {
        $asset = $this->asset();
        $grant = $this->grant($asset);

        $response = $this->actingAsRole($role)->post(route('grants.cancellation.store', $grant), ['cancel_reason' => 'Salah pilih aset']);

        if (! $cancelAllowed) {
            $response->assertForbidden();
            $this->assertSame(S::Diajukan, $grant->fresh()->status);

            return;
        }

        $response->assertRedirect(route('grants.show', $grant))
            ->assertSessionHas('inertia.flash_data.toast.message', __('ui.inter_tenant_grant.flash.cancelled'));
        $this->assertSame(S::Dibatalkan, $grant->fresh()->status);
        $this->assertSame('Salah pilih aset', $grant->fresh()->cancel_reason);
        $this->assertSame('BAIK', $asset->fresh()->status->code);
    }

    public function test_cancel_is_only_while_requested_and_validates_the_reason(): void
    {
        $grant = $this->grant();
        $post = fn (array $data) => $this->actingAsRole('admin')->postJson(route('grants.cancellation.store', $grant), $data);

        $post([])->assertStatus(422)->assertJsonValidationErrors('cancel_reason');
        $post(['cancel_reason' => '  '])->assertStatus(422)->assertJsonValidationErrors('cancel_reason');
        $post(['cancel_reason' => str_repeat('a', 1001)])->assertStatus(422)->assertJsonValidationErrors('cancel_reason');
        $this->assertSame(S::Diajukan, $grant->fresh()->status);

        $this->actingAsRole('inventaris')->post(route('grants.document.store', $grant), ['ba_number' => 'BA/1', 'document' => $this->pdf()])->assertRedirect();
        $post(['cancel_reason' => 'Terlambat'])->assertStatus(409)->assertJsonPath('reason', Ex::REASON_GRANT_ALREADY_CLOSED);

        $other = $this->grant();
        $this->actingAsRole('admin')->post(route('grants.cancellation.store', $other), ['cancel_reason' => 'Satu'])->assertRedirect();
        $this->actingAsRole('admin')->postJson(route('grants.cancellation.store', $other), ['cancel_reason' => 'Dua'])
            ->assertStatus(409)->assertJsonPath('reason', Ex::REASON_GRANT_ALREADY_CANCELLED);
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function grantRoutes(): iterable
    {
        foreach (['grants.show', 'grants.print', 'grants.document.file'] as $route) {
            yield "GET {$route}" => [$route];
        }
        foreach (['grants.document.store', 'grants.cancellation.store'] as $route) {
            yield "POST {$route}" => [$route];
        }
    }

    #[DataProvider('grantRoutes')]
    public function test_the_destination_and_a_third_tenant_resolve_nothing_even_with_every_capability(string $route): void
    {
        $grant = $this->closedGrant();
        $url = route($route, $grant);
        $send = fn (Tenant $tenant) => str_starts_with($route, 'grants.document.store') || str_contains($route, 'cancellation')
            ? $this->actingAsRole('admin', $tenant)->post($url, ['ba_number' => 'X', 'document' => $this->pdf(), 'cancel_reason' => 'x'])
            : $this->actingAsRole('admin', $tenant)->get($url);

        $send($this->jp)->assertNotFound();
        $send($this->ag)->assertNotFound();
        $this->assertSame(S::DitutupDiAsal, $grant->fresh()->status);
    }

    public function test_a_loan_row_and_an_unknown_id_are_404_even_for_the_origin_admin(): void
    {
        $loan = InterTenantTransfer::factory()->create(['from_tenant_id' => $this->sy->id, 'to_tenant_id' => $this->jp->id]);

        $this->actingAsRole('admin')->get(route('grants.show', $loan))->assertNotFound();
        $this->actingAsRole('admin')->get(route('grants.show', (string) fake()->uuid()))->assertNotFound();
        $this->actingAsRole('admin')->get('/grants/bukan-uuid')->assertNotFound();
    }

    public function test_the_request_routes_are_404_for_an_asset_of_another_tenant(): void
    {
        $foreign = Asset::factory()->create(['tenant_id' => $this->jp->id, 'master_status_id' => MasterStatus::query()->where('code', 'BAIK')->firstOrFail()->id]);

        $this->actingAsRole('admin')->get(route('assets.grants.create', $foreign))->assertNotFound();
        $this->actingAsRole('admin')->post(route('assets.grants.store', $foreign), ['to_tenant_id' => $this->ag->id])->assertNotFound();
    }

    public function test_guests_go_to_login_and_a_user_without_an_active_tenant_goes_to_selection(): void
    {
        $grant = $this->grant();
        $asset = $this->asset();

        $this->get(route('grants.show', $grant))->assertRedirect(route('login'));
        $this->get(route('assets.grants.create', $asset))->assertRedirect(route('login'));
        $this->post(route('grants.cancellation.store', $grant), ['cancel_reason' => 'x'])->assertRedirect(route('login'));

        $user = User::factory()->create();
        $this->userWithRole($this->sy, Role::query()->where('code', 'admin')->firstOrFail(), $user);
        $this->userWithRole($this->jp, Role::query()->where('code', 'admin')->firstOrFail(), $user);

        $this->actingAs($user)->get(route('grants.show', $grant))->assertRedirect(route('tenant.selection'));
    }

    public function test_a_deadlock_answers_with_a_retry_toast_and_leaves_no_file_or_row(): void
    {
        $deadlock = fn () => throw new DeadlockException('Deadlock found when trying to get lock');

        // Ajukan.
        $asset = $this->asset();
        InterTenantTransfer::creating($deadlock);
        $this->actingAsRole('admin')->from(route('assets.index'))->post(route('assets.grants.store', $asset), ['to_tenant_id' => $this->jp->id])
            ->assertStatus(303)
            ->assertSessionHas('inertia.flash_data.toast.type', 'error')
            ->assertSessionHas('inertia.flash_data.toast.message', __('ui.inter_tenant_grant.flash.concurrency_retry'));
        $this->assertSame(0, InterTenantTransfer::query()->count());
    }

    public function test_a_deadlock_on_upload_and_cancel_answers_with_a_retry_toast(): void
    {
        $grant = $this->grant();
        $deadlock = fn () => throw new DeadlockException('Deadlock found when trying to get lock');
        InterTenantTransferStep::creating($deadlock);

        $this->actingAsRole('admin')->from(route('grants.show', $grant))
            ->post(route('grants.document.store', $grant), ['ba_number' => 'BA/1', 'document' => $this->pdf()])
            ->assertStatus(303)
            ->assertSessionHas('inertia.flash_data.toast.message', __('ui.inter_tenant_grant.flash.concurrency_retry'));
        $this->assertSame([], Storage::disk(GrantDocumentFiles::DISK)->allFiles());

        $this->actingAsRole('admin')->from(route('grants.show', $grant))
            ->post(route('grants.cancellation.store', $grant), ['cancel_reason' => 'x'])
            ->assertStatus(303)
            ->assertSessionHas('inertia.flash_data.toast.message', __('ui.inter_tenant_grant.flash.concurrency_retry'));

        $this->assertSame(S::Diajukan, $grant->fresh()->status);
    }

    public function test_the_permission_matrix_has_the_totals_since_po_cancel(): void
    {
        $this->assertSame(58, DB::table('permissions')->count());
        $this->assertSame(183, DB::table('role_permissions')->count());
    }
}
