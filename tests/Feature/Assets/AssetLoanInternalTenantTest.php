<?php

namespace Tests\Feature\Assets;

use App\Exceptions\AssetLoanException;
use App\Models\Asset;
use App\Models\AssetLoan;
use App\Models\Borrower;
use App\Models\InterTenantTransfer;
use App\Models\MasterStatus;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Assets\AssetLoanPayload;
use App\Support\Assets\AssetLoanRecorder;
use App\Support\Assets\AssetLoanReturner;
use App\Support\Loans\BorrowerSummary;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterStatusSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsTenantRoles;
use Tests\Concerns\LoadsDeferredInertiaProps;
use Tests\TestCase;

/**
 * Checkpoint 5.5b -- pinjam ke Peminjam Internal yang tenant sasarannya nonaktif atau terhapus
 * lunak DITOLAK (keputusan pemilik 12 Oktober 2026, G-168 butir 1); pengembalian tetap selalu
 * boleh (G-86). Satu aturan, dua bentuk: `Borrower::scopeUsableAsLoanTarget()` (kueri, dialog)
 * dan `Borrower::hasUsableLoanTarget()` (per baris, pencatat).
 */
class AssetLoanInternalTenantTest extends TestCase
{
    use BuildsTenantRoles, LoadsDeferredInertiaProps, RefreshDatabase;

    private Tenant $sy;

    private Tenant $jp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([TenantSeeder::class, RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class, MasterStatusSeeder::class]);
        $this->sy = Tenant::query()->where('code', 'SY')->firstOrFail();
        $this->jp = Tenant::query()->where('code', 'JP')->firstOrFail();
        app(TenantContext::class)->set($this->sy);
        Carbon::setTestNow('2026-10-11 03:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function asset(): Asset
    {
        return Asset::factory()->create([
            'tenant_id' => $this->sy->id,
            'master_status_id' => MasterStatus::query()->where('code', 'BAIK')->firstOrFail()->id,
        ]);
    }

    private function internalBorrower(?Tenant $target = null): Borrower
    {
        return Borrower::factory()->create(['tenant_id' => $this->sy->id, 'internal_tenant_id' => ($target ?? $this->jp)->id]);
    }

    private function admin(): User
    {
        return $this->userWithRole($this->sy, Role::query()->where('code', 'admin')->firstOrFail());
    }

    private function postLoan(Asset $asset, Borrower $borrower): TestResponse
    {
        return $this->actingAs($this->admin())->withSession([TenantContext::SESSION_KEY => $this->sy->id])
            ->from(route('assets.show', $asset))
            ->post(route('assets.loans.store', $asset), [
                'borrower_id' => $borrower->id,
                'loan_date' => '2026-10-10',
                'planned_return_date' => '2026-10-20',
            ]);
    }

    private function assertNothingWritten(Asset $asset): void
    {
        $this->assertSame(0, AssetLoan::query()->count());
        $this->assertSame(0, InterTenantTransfer::query()->count());
        $this->assertFalse($asset->fresh()->is_on_loan);
    }

    public function test_an_inactive_target_tenant_rejects_the_loan_on_the_borrower_field_and_writes_nothing(): void
    {
        $this->jp->forceFill(['is_active' => false])->save();
        $asset = $this->asset();

        $this->postLoan($asset, $this->internalBorrower())
            ->assertRedirect(route('assets.show', $asset))
            ->assertSessionHasErrors(['borrower_id' => __('validation.custom.asset_loan.internal_tenant_inactive')]);

        $this->assertSame(
            'Tenant tujuan Peminjam Internal ini sedang nonaktif; peminjaman tidak dapat dicatat. Pilih Peminjam lain.',
            __('validation.custom.asset_loan.internal_tenant_inactive'),
        );
        $this->assertNothingWritten($asset);
    }

    public function test_a_soft_deleted_target_tenant_is_rejected_too(): void
    {
        $this->jp->delete();
        $asset = $this->asset();

        $this->postLoan($asset, $this->internalBorrower())
            ->assertSessionHasErrors(['borrower_id' => __('validation.custom.asset_loan.internal_tenant_inactive')]);

        $this->assertNothingWritten($asset);
    }

    public function test_an_active_target_tenant_is_accepted_and_writes_the_loan_and_the_ledger(): void
    {
        $asset = $this->asset();

        $this->postLoan($asset, $this->internalBorrower())->assertSessionHasNoErrors();

        $this->assertSame(1, AssetLoan::query()->count());
        $this->assertSame(1, InterTenantTransfer::query()->count());
        $this->assertTrue($asset->fresh()->is_on_loan);
    }

    public function test_a_plain_borrower_is_never_affected_by_any_tenant_state(): void
    {
        $this->jp->forceFill(['is_active' => false])->save();
        $asset = $this->asset();
        $plain = Borrower::factory()->create(['tenant_id' => $this->sy->id]);

        $this->postLoan($asset, $plain)->assertSessionHasNoErrors();

        $this->assertSame(1, AssetLoan::query()->count());
    }

    public function test_the_recorder_throws_the_dedicated_reason_with_the_borrower_field(): void
    {
        $this->jp->forceFill(['is_active' => false])->save();
        $asset = $this->asset();
        $borrower = $this->internalBorrower();

        try {
            app(AssetLoanRecorder::class)->record($asset, $borrower->id, '2026-10-10', '2026-10-20', null, $this->admin());
            $this->fail('Peminjaman ke tenant nonaktif harus ditolak.');
        } catch (AssetLoanException $e) {
            $this->assertSame(AssetLoanException::REASON_INTERNAL_TENANT_INACTIVE, $e->reason);
            $this->assertSame('borrower_id', $e->field());
            $this->assertFalse(in_array($e->reason, AssetLoanException::CONFLICT_REASONS, true));
        }
    }

    public function test_the_return_still_succeeds_after_the_target_tenant_is_deactivated(): void
    {
        $asset = $this->asset();
        $borrower = $this->internalBorrower();
        $user = $this->admin();
        $loan = app(AssetLoanRecorder::class)->record($asset, $borrower->id, '2026-10-10', '2026-10-20', null, $user);

        $this->jp->forceFill(['is_active' => false])->save();

        $returned = app(AssetLoanReturner::class)->returnLoan($loan, '2026-10-11', 'Pak Budi', null, $user);

        $this->assertNotNull($returned->actual_return_date);
        $this->assertFalse($asset->fresh()->is_on_loan);
        $this->assertSame('selesai', InterTenantTransfer::query()->sole()->status->value);
    }

    public function test_the_return_still_succeeds_after_the_target_tenant_is_soft_deleted(): void
    {
        $asset = $this->asset();
        $borrower = $this->internalBorrower();
        $user = $this->admin();
        $loan = app(AssetLoanRecorder::class)->record($asset, $borrower->id, '2026-10-10', '2026-10-20', null, $user);

        $this->jp->delete();

        $returned = app(AssetLoanReturner::class)->returnLoan($loan, '2026-10-11', 'Pak Budi', null, $user);

        $this->assertNotNull($returned->actual_return_date);
        $this->assertFalse($asset->fresh()->is_on_loan);
    }

    public function test_loan_options_hide_the_borrower_of_an_inactive_target_and_keep_the_rest(): void
    {
        $ag = Tenant::query()->where('code', 'AG')->firstOrFail();
        $plain = Borrower::factory()->create(['tenant_id' => $this->sy->id]);
        $toJp = $this->internalBorrower($this->jp);
        $toAg = $this->internalBorrower($ag);
        $asset = $this->asset();
        $payload = fn (): array => app(AssetLoanPayload::class)->for($this->admin(), Asset::query()->findOrFail($asset->id));
        $offered = fn (): array => collect($payload()['loan_options']['borrowers'])->pluck('id')->all();

        $this->assertEqualsCanonicalizing([$plain->id, $toJp->id, $toAg->id], $offered());

        $this->jp->forceFill(['is_active' => false])->save();
        $this->assertEqualsCanonicalizing([$plain->id, $toAg->id], $offered());

        $ag->delete();
        $this->assertSame([$plain->id], $offered());

        // Pilihan Internal membawa kode tenant sasaran (penanda "Internal · {kode}").
        $this->jp->forceFill(['is_active' => true])->save();
        $internal = collect($payload()['loan_options']['borrowers'])->firstWhere('id', $toJp->id);
        $this->assertSame(['code' => 'JP'], $internal['internal_tenant']);
    }

    public function test_the_query_scope_and_the_per_row_check_are_the_same_rule(): void
    {
        $ag = Tenant::query()->where('code', 'AG')->firstOrFail();
        $ag->forceFill(['is_active' => false])->save();
        $deleted = Tenant::factory()->create();
        $deleted->delete();

        $borrowers = [
            'plain' => Borrower::factory()->create(['tenant_id' => $this->sy->id]),
            'active' => $this->internalBorrower($this->jp),
            'inactive' => $this->internalBorrower($ag),
            'deleted' => $this->internalBorrower($deleted),
        ];

        $byScope = Borrower::query()->usableAsLoanTarget()->pluck('id')->all();

        foreach ($borrowers as $name => $borrower) {
            $this->assertSame(
                $borrower->hasUsableLoanTarget(),
                in_array($borrower->id, $byScope, true),
                "Bentuk kueri dan per baris berbeda untuk [{$name}].",
            );
        }

        $this->assertEqualsCanonicalizing([$borrowers['plain']->id, $borrowers['active']->id], $byScope);
    }

    public function test_every_borrower_carrier_shares_one_summary_shape_with_the_internal_tenant_code(): void
    {
        $asset = $this->asset();
        $user = $this->admin();
        $loan = app(AssetLoanRecorder::class)->record($asset, $this->internalBorrower()->id, '2026-10-10', '2026-10-20', null, $user);
        $expected = ['name' => $loan->borrower->name, 'institution' => $loan->borrower->institution, 'internal_tenant' => ['code' => 'JP']];

        // Tenant sasaran yang kelak terhapus lunak: kodenya tetap terbaca (bukan diam-diam null).
        $this->jp->delete();

        $payload = app(AssetLoanPayload::class);
        $fresh = Asset::query()->findOrFail($asset->id);
        $this->assertSame($expected, $payload->for($user, $fresh)['current_loan']['borrower']);
        $this->assertSame($expected, $payload->history($fresh)[0]['borrower']);

        $session = [TenantContext::SESSION_KEY => $this->sy->id];
        // Baris kedua layar dimuat tertunda: dibaca dari respons TERTUNDA (G-191).
        $this->rememberActor($user, $session);
        $listed = $this->getScreen(route('loans.index'))->viewData('page')['props'];
        $this->assertSame($expected, $listed['loans']['data'][0]['borrower']);

        $history = $this->getScreen(route('movements.index'))->viewData('page')['props'];
        $this->assertSame($expected, collect($history['movements']['data'])->firstWhere('type', 'loan')['borrower']);

        // Telepon dan alamat tetap tidak pernah ikut.
        $this->assertStringNotContainsString($loan->borrower->phone, json_encode([$listed, $history], JSON_THROW_ON_ERROR));
    }

    public function test_the_summary_refuses_an_internal_borrower_whose_tenant_relation_was_not_loaded(): void
    {
        $internal = $this->internalBorrower();
        $plain = Borrower::factory()->create(['tenant_id' => $this->sy->id]);

        // Peminjam biasa tidak butuh relasi; Internal tanpa relasi dimuat melempar, bukan diam-diam null.
        $this->assertNull(BorrowerSummary::for($plain)['internal_tenant']);
        $this->assertSame(['code' => 'JP'], BorrowerSummary::for($internal->load('internalTenant:id,code'))['internal_tenant']);

        $this->expectException(\LogicException::class);
        BorrowerSummary::for(Borrower::query()->findOrFail($internal->id));
    }

    public function test_a_borrower_of_another_tenant_keeps_the_generic_unavailable_message(): void
    {
        $asset = $this->asset();
        $foreign = Borrower::factory()->create(['tenant_id' => $this->jp->id]);

        $this->postLoan($asset, $foreign)
            ->assertSessionHasErrors(['borrower_id' => __('validation.custom.asset_loan.borrower_unavailable')]);
    }
}
