<?php

namespace Tests\Feature\Assets;

use App\Exceptions\AssetLoanException;
use App\Models\Asset;
use App\Models\AssetLoan;
use App\Models\Borrower;
use App\Models\MasterStatus;
use App\Models\Role;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterStatusSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TenantSeeder;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsTenantRoles;
use Tests\Concerns\CapturesLogRecords;
use Tests\TestCase;

/**
 * Checkpoint 5.4a -- `POST assets/{asset}/loans` (SCR-F04) dan
 * `POST assets/{asset}/loans/{loan}/return` (SCR-F05/F06) dengan matriks
 * kewenangan sungguhan: `asset.loan.record` per role, isolasi tenant, validasi per
 * kolom, dan perlakuan penolakan: konflik = toast info (Inertia) atau 409 (JSON),
 * larangan dan isian salah = galat validasi, keduanya BUKAN galat di log.
 */
class AssetLoanHttpTest extends TestCase
{
    use BuildsTenantRoles, CapturesLogRecords, RefreshDatabase;

    private Tenant $tenant;

    private Tenant $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([TenantSeeder::class, RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class, MasterStatusSeeder::class]);
        $this->tenant = Tenant::query()->where('code', 'SY')->firstOrFail();
        $this->other = Tenant::query()->where('code', 'JP')->firstOrFail();
        app(TenantContext::class)->set($this->tenant);
        Carbon::setTestNow('2026-10-11 03:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function actingAsRole(string $roleCode, ?Tenant $tenant = null): static
    {
        $tenant ??= $this->tenant;
        $user = $this->userWithRole($tenant, Role::query()->where('code', $roleCode)->firstOrFail());

        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $tenant->id]);
    }

    private function asset(?Tenant $tenant = null, string $statusCode = 'BAIK'): Asset
    {
        return Asset::factory()->create([
            'tenant_id' => ($tenant ?? $this->tenant)->id,
            'master_status_id' => MasterStatus::query()->where('code', $statusCode)->firstOrFail()->id,
        ]);
    }

    /**
     * Peminjaman terbuka sungguhan: baris terbuka dan penanda menyala.
     */
    private function openLoan(?Asset $asset = null): AssetLoan
    {
        $asset ??= $this->asset();
        $loan = AssetLoan::factory()->create(['asset_id' => $asset->id]);
        Asset::unlocking(['is_on_loan'], fn () => $asset->forceFill(['is_on_loan' => true])->save());

        return $loan;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function loanPayload(Asset $asset, array $overrides = []): array
    {
        return [
            'borrower_id' => Borrower::factory()->create(['tenant_id' => $asset->tenant_id])->id,
            'loan_date' => '2026-10-10',
            'planned_return_date' => '2026-10-20',
            'note' => 'Untuk misa',
            ...$overrides,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function returnPayload(array $overrides = []): array
    {
        return [
            'actual_return_date' => '2026-10-11',
            'returned_by_name' => 'Pak Budi',
            'return_condition_note' => 'Baik',
            ...$overrides,
        ];
    }

    private function returnUrl(AssetLoan $loan, ?Asset $asset = null): string
    {
        return route('assets.loans.return.store', [$asset ?? $loan->asset_id, $loan]);
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function roles(): array
    {
        return [
            'admin' => ['admin', true],
            'inventaris' => ['inventaris', true],
            'sarpras' => ['sarpras', true],
            'bendahara' => ['bendahara', false],
            'sekretariat' => ['sekretariat', false],
            'romo' => ['romo', false],
            'auditor' => ['auditor', false],
        ];
    }

    public function test_a_loan_redirects_to_the_asset_with_a_success_toast(): void
    {
        $asset = $this->asset();
        $payload = $this->loanPayload($asset);

        $this->actingAsRole('inventaris')->post(route('assets.loans.store', $asset), $payload)
            ->assertRedirect(route('assets.show', $asset))
            ->assertSessionHas('inertia.flash_data.toast.type', 'success')
            ->assertSessionHas('inertia.flash_data.toast.message', __('ui.asset_loan.flash.recorded'));

        $loan = AssetLoan::query()->sole();
        $this->assertSame($payload['borrower_id'], $loan->borrower_id);
        $this->assertSame('Untuk misa', $loan->note);
        $this->assertTrue($asset->fresh()->is_on_loan);
    }

    public function test_the_note_is_optional(): void
    {
        $asset = $this->asset();
        $payload = $this->loanPayload($asset);
        unset($payload['note']);

        $this->actingAsRole('admin')->post(route('assets.loans.store', $asset), $payload)
            ->assertRedirect(route('assets.show', $asset));

        $this->assertNull(AssetLoan::query()->sole()->note);
    }

    public function test_an_uppercase_borrower_id_is_accepted(): void
    {
        $asset = $this->asset();
        $payload = $this->loanPayload($asset);
        $payload['borrower_id'] = strtoupper($payload['borrower_id']);

        $this->actingAsRole('admin')->post(route('assets.loans.store', $asset), $payload)
            ->assertRedirect(route('assets.show', $asset));

        $this->assertSame(1, AssetLoan::query()->count());
    }

    #[DataProvider('roles')]
    public function test_only_roles_with_the_loan_capability_may_record_a_loan(string $role, bool $allowed): void
    {
        $asset = $this->asset();

        $response = $this->actingAsRole($role)->post(route('assets.loans.store', $asset), $this->loanPayload($asset));

        if ($allowed) {
            $response->assertRedirect(route('assets.show', $asset));
            $this->assertSame(1, AssetLoan::query()->count());
            $this->assertTrue($asset->fresh()->is_on_loan);
        } else {
            $response->assertForbidden();
            $this->assertSame(0, AssetLoan::query()->count());
            $this->assertFalse($asset->fresh()->is_on_loan);
        }
    }

    #[DataProvider('roles')]
    public function test_only_roles_with_the_loan_capability_may_return_a_loan(string $role, bool $allowed): void
    {
        $loan = $this->openLoan();

        $response = $this->actingAsRole($role)->post($this->returnUrl($loan), $this->returnPayload());

        if ($allowed) {
            $response->assertRedirect(route('assets.show', $loan->asset_id))
                ->assertSessionHas('inertia.flash_data.toast.message', __('ui.asset_loan.flash.returned'));
            $this->assertNotNull($loan->fresh()->actual_return_date);
            $this->assertFalse($loan->asset->fresh()->is_on_loan);
        } else {
            $response->assertForbidden();
            $this->assertNull($loan->fresh()->actual_return_date);
            $this->assertTrue($loan->asset->fresh()->is_on_loan);
        }
    }

    public function test_a_custom_role_without_the_loan_capability_is_forbidden(): void
    {
        $asset = $this->asset();
        $loan = $this->openLoan();
        $role = $this->roleWith('pelihat_aset', ['asset.view', 'movement.view']);
        $user = $this->userWithRole($this->tenant, $role);

        $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->post(route('assets.loans.store', $asset), $this->loanPayload($asset))
            ->assertForbidden();
        $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->post($this->returnUrl($loan), $this->returnPayload())
            ->assertForbidden();

        $this->assertSame(1, AssetLoan::query()->count());
        $this->assertNull($loan->fresh()->actual_return_date);
    }

    public function test_a_guest_is_sent_to_login(): void
    {
        $asset = $this->asset();
        $loan = $this->openLoan();

        $this->post(route('assets.loans.store', $asset), [])->assertRedirect(route('login'));
        $this->post($this->returnUrl($loan), [])->assertRedirect(route('login'));
    }

    public function test_the_asset_of_another_tenant_is_404(): void
    {
        $foreign = $this->asset($this->other);
        $foreignLoan = $this->openLoan($this->asset($this->other));

        $this->actingAsRole('admin')->post(route('assets.loans.store', $foreign), $this->loanPayload($foreign))->assertNotFound();
        $this->actingAsRole('admin')->post($this->returnUrl($foreignLoan), $this->returnPayload())->assertNotFound();

        $this->assertSame(1, AssetLoan::query()->withoutGlobalScopes()->count());
        $this->assertNull(AssetLoan::query()->withoutGlobalScopes()->sole()->actual_return_date);
    }

    public function test_a_loan_that_belongs_to_another_asset_in_the_url_is_404(): void
    {
        $asset = $this->asset();
        $otherLoan = $this->openLoan();

        $this->actingAsRole('admin')->post($this->returnUrl($otherLoan, $asset), $this->returnPayload())->assertNotFound();

        $this->assertNull($otherLoan->fresh()->actual_return_date);
    }

    public function test_a_loan_of_another_tenant_under_an_own_asset_in_the_url_is_404(): void
    {
        $asset = $this->asset();
        $foreignLoan = $this->openLoan($this->asset($this->other));

        $this->actingAsRole('admin')->post($this->returnUrl($foreignLoan, $asset), $this->returnPayload())->assertNotFound();

        $this->assertNull(AssetLoan::query()->withoutGlobalScopes()->sole()->actual_return_date);
    }

    public function test_a_borrower_of_another_tenant_is_a_validation_error_on_the_borrower(): void
    {
        $asset = $this->asset();
        $payload = $this->loanPayload($asset, ['borrower_id' => Borrower::factory()->create(['tenant_id' => $this->other->id])->id]);

        $this->actingAsRole('admin')->from(route('assets.show', $asset))
            ->post(route('assets.loans.store', $asset), $payload)
            ->assertRedirect(route('assets.show', $asset))
            ->assertSessionHasErrors(['borrower_id' => __('validation.custom.asset_loan.borrower_unavailable')]);

        $this->assertSame(0, AssetLoan::query()->count());
    }

    public function test_an_inactive_borrower_is_a_validation_error_on_the_borrower(): void
    {
        $asset = $this->asset();
        $payload = $this->loanPayload($asset);
        Borrower::query()->whereKey($payload['borrower_id'])->update(['is_active' => false]);

        $this->actingAsRole('admin')->from(route('assets.show', $asset))
            ->post(route('assets.loans.store', $asset), $payload)
            ->assertSessionHasErrors(['borrower_id' => __('validation.custom.asset_loan.borrower_unavailable')]);
    }

    public function test_date_rules_are_validation_errors_on_the_right_field(): void
    {
        $asset = $this->asset();
        $cases = [
            'tanggal pinjam di masa depan' => [['loan_date' => '2026-10-12', 'planned_return_date' => '2026-10-20'], 'loan_date', 'loan_date_in_future'],
            'rencana sebelum pinjam' => [['loan_date' => '2026-10-10', 'planned_return_date' => '2026-10-09'], 'planned_return_date', 'planned_before_loan'],
            'di luar rentang' => [['loan_date' => '1999-12-31', 'planned_return_date' => '2026-10-20'], 'loan_date', 'date_out_of_range'],
        ];

        foreach ($cases as $name => [$overrides, $field, $key]) {
            $this->actingAsRole('admin')->from(route('assets.show', $asset))
                ->post(route('assets.loans.store', $asset), $this->loanPayload($asset, $overrides))
                ->assertSessionHasErrors([$field => __("validation.custom.asset_loan.{$key}")], null, 'default');
        }

        $this->assertSame(0, AssetLoan::query()->count());
    }

    public function test_malformed_dates_and_missing_fields_are_refused_with_indonesian_attribute_names(): void
    {
        $asset = $this->asset();

        $this->actingAsRole('admin')->from(route('assets.show', $asset))
            ->post(route('assets.loans.store', $asset), [])
            ->assertSessionHasErrors([
                'borrower_id' => __('validation.required', ['attribute' => 'Peminjam']),
                'loan_date' => __('validation.required', ['attribute' => 'Tanggal pinjam']),
                'planned_return_date' => __('validation.required', ['attribute' => 'Tanggal rencana kembali']),
            ]);

        foreach (['2026-02-30', '2026-13-45', '11/10/2026', 'bukan tanggal'] as $bad) {
            $this->actingAsRole('admin')->from(route('assets.show', $asset))
                ->post(route('assets.loans.store', $asset), $this->loanPayload($asset, ['loan_date' => $bad]))
                ->assertSessionHasErrors('loan_date');
        }

        $this->actingAsRole('admin')->from(route('assets.show', $asset))
            ->post(route('assets.loans.store', $asset), $this->loanPayload($asset, ['borrower_id' => 'bukan-uuid', 'note' => str_repeat('a', 1001)]))
            ->assertSessionHasErrors(['borrower_id', 'note']);

        $this->assertSame(0, AssetLoan::query()->count());
    }

    public function test_a_deadlock_on_record_and_return_answers_with_a_retry_toast_and_changes_nothing(): void
    {
        $logs = $this->captureLogRecords();
        $asset = $this->asset();
        $loan = $this->openLoan();
        $payload = $this->loanPayload($asset);
        $deadlock = fn () => throw new DeadlockException('Deadlock found when trying to get lock');

        AssetLoan::creating($deadlock);
        AssetLoan::updating($deadlock);

        $this->actingAsRole('admin')->from(route('assets.index'))
            ->post(route('assets.loans.store', $asset), $payload)
            ->assertStatus(303)
            ->assertSessionHas('inertia.flash_data.toast.type', 'error')
            ->assertSessionHas('inertia.flash_data.toast.message', __('ui.asset_loan.flash.concurrency_retry'));

        $this->actingAsRole('admin')->from(route('assets.index'))
            ->post($this->returnUrl($loan), $this->returnPayload())
            ->assertStatus(303)
            ->assertSessionHas('inertia.flash_data.toast.type', 'error')
            ->assertSessionHas('inertia.flash_data.toast.message', __('ui.asset_loan.flash.concurrency_retry'));

        $this->assertSame(1, AssetLoan::query()->count());
        $this->assertNull($loan->fresh()->actual_return_date);
        $this->assertFalse($asset->fresh()->is_on_loan);
        $this->assertTrue($loan->asset->fresh()->is_on_loan);
        $this->assertCount(2, array_filter($logs->getRecords(), fn ($record): bool => $record->level->name === 'Warning'));
        $this->assertTrue($logs->hasWarningThatContains('dibatalkan karena kegagalan proses'));
        $this->assertFalse($logs->hasErrorRecords());
    }

    public function test_a_non_concurrency_query_exception_on_record_and_return_is_still_thrown(): void
    {
        $asset = $this->asset();
        $loan = $this->openLoan();
        $failure = fn () => throw new QueryException('mysql', 'insert into `asset_loans`', [], new PDOException('Syntax error', 42000));

        $this->withoutExceptionHandling();
        AssetLoan::creating($failure);
        AssetLoan::updating($failure);

        try {
            $this->actingAsRole('admin')->post(route('assets.loans.store', $asset), $this->loanPayload($asset));
            $this->fail('QueryException non-konkurensi pada pencatatan harus dilempar.');
        } catch (QueryException) {
            $this->assertSame(1, AssetLoan::query()->count());
        }

        try {
            $this->actingAsRole('admin')->post($this->returnUrl($loan), $this->returnPayload());
            $this->fail('QueryException non-konkurensi pada pengembalian harus dilempar.');
        } catch (QueryException) {
            $this->assertNull($loan->fresh()->actual_return_date);
        }
    }

    public function test_a_locking_status_is_refused(): void
    {
        $locked = $this->asset(statusCode: 'DALAM_PROSES_PENGHAPUSAN');

        $this->actingAsRole('admin')->from(route('assets.show', $locked))
            ->post(route('assets.loans.store', $locked), $this->loanPayload($locked))
            ->assertSessionHasErrors(['asset' => __('validation.custom.asset_loan.status_locked')]);

        $this->assertSame(0, AssetLoan::query()->count());
    }

    public function test_a_second_loan_for_an_asset_on_loan_asking_for_json_gets_409(): void
    {
        $loan = $this->openLoan();
        $asset = $loan->asset;

        $this->actingAsRole('admin')->postJson(route('assets.loans.store', $asset), $this->loanPayload($asset))
            ->assertStatus(409)
            ->assertJsonPath('reason', AssetLoanException::REASON_ALREADY_ON_LOAN)
            ->assertJsonPath('message', __('ui.asset_loan.flash.already_on_loan'));

        $this->assertSame(1, AssetLoan::query()->count());
    }

    public function test_a_second_loan_for_an_asset_on_loan_redirects_with_an_info_toast(): void
    {
        $loan = $this->openLoan();
        $asset = $loan->asset;

        $this->actingAsRole('admin')->from(route('assets.index'))
            ->post(route('assets.loans.store', $asset), $this->loanPayload($asset))
            ->assertRedirect(route('assets.show', $asset))
            ->assertSessionHas('inertia.flash_data.toast.type', 'info')
            ->assertSessionHas('inertia.flash_data.toast.message', __('ui.asset_loan.flash.already_on_loan'));

        $this->assertSame(1, AssetLoan::query()->count());
    }

    public function test_returning_twice_asking_for_json_gets_409_and_keeps_the_first_values(): void
    {
        $loan = $this->openLoan();

        $this->actingAsRole('admin')->post($this->returnUrl($loan), $this->returnPayload(['returned_by_name' => 'Pertama']))
            ->assertRedirect(route('assets.show', $loan->asset_id));

        $this->actingAsRole('admin')->postJson($this->returnUrl($loan), $this->returnPayload(['returned_by_name' => 'Kedua']))
            ->assertStatus(409)
            ->assertJsonPath('reason', AssetLoanException::REASON_ALREADY_RETURNED)
            ->assertJsonPath('message', __('ui.asset_loan.flash.already_returned'));

        $this->assertSame('Pertama', $loan->fresh()->returned_by_name);
    }

    public function test_returning_twice_redirects_with_an_info_toast(): void
    {
        $loan = $this->openLoan();
        $this->actingAsRole('admin')->post($this->returnUrl($loan), $this->returnPayload());

        $this->actingAsRole('admin')->from(route('assets.index'))
            ->post($this->returnUrl($loan), $this->returnPayload())
            ->assertRedirect(route('assets.show', $loan->asset_id))
            ->assertSessionHas('inertia.flash_data.toast.type', 'info')
            ->assertSessionHas('inertia.flash_data.toast.message', __('ui.asset_loan.flash.already_returned'));
    }

    public function test_returning_is_allowed_even_for_a_locking_status_and_an_inactive_borrower(): void
    {
        $loan = $this->openLoan();
        $loan->asset->forceFill(['master_status_id' => MasterStatus::query()->where('code', 'DALAM_PROSES_PENGHAPUSAN')->firstOrFail()->id])->saveQuietly();
        $loan->borrower->forceFill(['is_active' => false])->save();

        $this->actingAsRole('sarpras')->post($this->returnUrl($loan), $this->returnPayload())
            ->assertRedirect(route('assets.show', $loan->asset_id));

        $this->assertNotNull($loan->fresh()->actual_return_date);
        $this->assertFalse($loan->asset->fresh()->is_on_loan);
    }

    public function test_return_input_rules_are_validation_errors(): void
    {
        $loan = $this->openLoan();
        $url = $this->returnUrl($loan);
        $show = route('assets.show', $loan->asset_id);

        $this->actingAsRole('admin')->from($show)->post($url, [])
            ->assertSessionHasErrors([
                'actual_return_date' => __('validation.required', ['attribute' => 'Tanggal kembali']),
                'returned_by_name' => __('validation.required', ['attribute' => 'Nama pengembali']),
            ]);

        // Spasi saja menjadi null oleh TrimStrings + ConvertEmptyStringsToNull, lalu `required` menolaknya.
        $this->actingAsRole('admin')->from($show)->post($url, $this->returnPayload(['returned_by_name' => '   ']))
            ->assertSessionHasErrors('returned_by_name');

        $this->actingAsRole('admin')->from($show)->post($url, $this->returnPayload(['returned_by_name' => str_repeat('a', 101)]))
            ->assertSessionHasErrors('returned_by_name');

        $this->actingAsRole('admin')->from($show)->post($url, $this->returnPayload(['actual_return_date' => '2026-02-30']))
            ->assertSessionHasErrors('actual_return_date');

        $this->actingAsRole('admin')->from($show)->post($url, $this->returnPayload(['return_condition_note' => str_repeat('a', 1001)]))
            ->assertSessionHasErrors('return_condition_note');

        $this->assertNull($loan->fresh()->actual_return_date);
    }

    public function test_a_hundred_character_name_is_accepted(): void
    {
        $loan = $this->openLoan();

        $this->actingAsRole('admin')->post($this->returnUrl($loan), $this->returnPayload(['returned_by_name' => str_repeat('a', 100)]))
            ->assertRedirect(route('assets.show', $loan->asset_id));

        $this->assertSame(100, mb_strlen($loan->fresh()->returned_by_name));
    }

    public function test_return_date_rules_are_validation_errors_on_the_return_date(): void
    {
        $loan = $this->openLoan();
        $show = route('assets.show', $loan->asset_id);

        $this->actingAsRole('admin')->from($show)->post($this->returnUrl($loan), $this->returnPayload(['actual_return_date' => '2026-10-12']))
            ->assertSessionHasErrors(['actual_return_date' => __('validation.custom.asset_loan.return_in_future')]);

        $this->actingAsRole('admin')->from($show)->post($this->returnUrl($loan), $this->returnPayload(['actual_return_date' => '2026-09-30']))
            ->assertSessionHasErrors(['actual_return_date' => __('validation.custom.asset_loan.return_before_loan')]);

        $this->assertNull($loan->fresh()->actual_return_date);
        $this->assertTrue($loan->asset->fresh()->is_on_loan);
    }

    public function test_handled_rejections_are_logged_as_info_and_never_as_errors(): void
    {
        $loan = $this->openLoan();
        $asset = $loan->asset;
        $logs = $this->captureLogRecords();

        $this->actingAsRole('admin')->post(route('assets.loans.store', $asset), $this->loanPayload($asset));
        $this->actingAsRole('admin')->post($this->returnUrl($loan), $this->returnPayload());
        $this->actingAsRole('admin')->post($this->returnUrl($loan), $this->returnPayload());

        $this->assertFalse($logs->hasErrorRecords());
        $this->assertFalse($logs->hasCriticalRecords());
        $this->assertFalse($logs->hasEmergencyRecords());

        $reasons = collect($logs->getRecords())
            ->filter(fn ($record): bool => $record->level->getName() === 'INFO')
            ->map(fn ($record): mixed => $record->context['reason'] ?? null)
            ->all();

        $this->assertContains(AssetLoanException::REASON_ALREADY_ON_LOAN, $reasons);
        $this->assertContains(AssetLoanException::REASON_ALREADY_RETURNED, $reasons);
        $this->assertTrue($logs->hasInfoThatContains($asset->id));
    }

    public function test_there_is_no_route_to_update_or_delete_a_loan_and_exactly_one_list_route(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route): bool => str_contains($route->uri(), 'loans'));

        // Dua rute tulis (catat dan kembalikan) dan satu rute baca (Daftar Peminjaman Aktif, 5.4b).
        $this->assertCount(3, $routes);

        $verbs = $routes->flatMap(fn ($route) => $route->methods())->unique()->values()->all();
        $this->assertEqualsCanonicalizing(['GET', 'HEAD', 'POST'], $verbs);

        foreach (['PUT', 'PATCH', 'DELETE'] as $verb) {
            $this->assertNotContains($verb, $verbs, "Tidak boleh ada rute {$verb} untuk peminjaman (BR-20, S-04).");
        }

        $readable = $routes->filter(fn ($route): bool => in_array('GET', $route->methods(), true));
        $this->assertCount(1, $readable);
        $this->assertSame('loans.index', $readable->first()->getName());
        $this->assertTrue(Route::has('loans.index'));

        foreach ($routes->reject(fn ($route): bool => $route->getName() === 'loans.index') as $route) {
            $this->assertSame(['POST'], $route->methods(), "Rute [{$route->uri()}] hanya boleh POST (BR-20, S-04).");
        }
    }
}
