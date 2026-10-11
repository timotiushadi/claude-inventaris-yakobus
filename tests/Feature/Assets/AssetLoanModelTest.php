<?php

namespace Tests\Feature\Assets;

use App\Exceptions\AssetLoanException;
use App\Models\Asset;
use App\Models\AssetLoan;
use App\Models\Borrower;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterStatusSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Checkpoint 5.4a -- skema dan penjaga model `AssetLoan` (BR-20, BR-133, G-85,
 * G-87): UNIQUE kolom turunan `open_asset_id`, kolom definisi tetap, kolom
 * pengembalian diisi sekali dan hanya di dalam `unlocking()`.
 */
class AssetLoanModelTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterStatusSeeder::class);
        $this->tenant = Tenant::factory()->create(['code' => 'SY']);
        app(TenantContext::class)->set($this->tenant);
    }

    private function asset(): Asset
    {
        return Asset::factory()->create(['tenant_id' => $this->tenant->id]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function loan(?Asset $asset = null, array $overrides = []): AssetLoan
    {
        return AssetLoan::factory()->create(['asset_id' => ($asset ?? $this->asset())->id, ...$overrides]);
    }

    /**
     * @return array<string, mixed>
     */
    private function closeColumns(): array
    {
        return [
            'actual_return_date' => '2026-10-10',
            'returned_by_name' => 'Pak Budi',
            'return_condition_note' => 'Baik',
            'returned_by' => User::factory()->create()->id,
        ];
    }

    public function test_the_factory_builds_a_coherent_open_row(): void
    {
        $loan = $this->loan()->fresh();

        $this->assertSame($loan->asset->tenant_id, $loan->tenant_id);
        $this->assertSame($loan->tenant_id, $loan->borrower->tenant_id);
        $this->assertNull($loan->actual_return_date);
        $this->assertSame($loan->asset_id, $loan->open_asset_id);
        $this->assertSame('2026-10-01', $loan->loan_date->toDateString());
        $this->assertFalse($loan->asset->is_on_loan, 'pabrik tidak mengubah is_on_loan');
    }

    public function test_the_returned_state_closes_the_row_and_clears_the_generated_column(): void
    {
        $loan = AssetLoan::factory()->returned()->create(['asset_id' => $this->asset()->id])->fresh();

        $this->assertNotNull($loan->actual_return_date);
        $this->assertNull($loan->open_asset_id);
    }

    public function test_a_second_open_loan_for_the_same_asset_is_rejected_by_the_database(): void
    {
        $asset = $this->asset();
        $this->loan($asset);

        $this->expectException(UniqueConstraintViolationException::class);
        $this->expectExceptionMessageMatches('/open_asset_id/');

        $this->loan($asset);
    }

    public function test_a_new_loan_is_accepted_after_the_previous_one_is_closed(): void
    {
        $asset = $this->asset();
        $first = $this->loan($asset);

        AssetLoan::unlocking(AssetLoan::RETURN_COLUMNS, function () use ($first): void {
            $first->forceFill($this->closeColumns())->save();
        });

        $second = $this->loan($asset)->fresh();

        $this->assertSame($asset->id, $second->open_asset_id);
        $this->assertNull($first->fresh()->open_asset_id);
    }

    public function test_many_closed_rows_for_one_asset_are_allowed(): void
    {
        $asset = $this->asset();

        AssetLoan::factory()->returned()->count(3)->create(['asset_id' => $asset->id]);

        $this->assertSame(3, AssetLoan::query()->where('asset_id', $asset->id)->count());
    }

    public function test_open_loans_of_different_assets_coexist(): void
    {
        $this->loan();
        $this->loan();

        $this->assertSame(2, AssetLoan::query()->count());
    }

    public function test_the_generated_column_cannot_be_written_directly(): void
    {
        $loan = $this->loan();

        $this->expectException(QueryException::class);

        DB::table('asset_loans')->where('id', $loan->id)->update(['open_asset_id' => (string) Str::uuid()]);
    }

    public function test_inserting_into_the_generated_column_is_rejected(): void
    {
        $loan = $this->loan();
        $row = (array) DB::table('asset_loans')->where('id', $loan->id)->first();
        unset($row['open_asset_id']);

        $this->expectException(QueryException::class);

        DB::table('asset_loans')->insert([
            ...$row,
            'id' => (string) Str::uuid(),
            'asset_id' => $this->asset()->id,
            'open_asset_id' => (string) Str::uuid(),
        ]);
    }

    public function test_a_model_carrying_the_generated_column_is_rejected_before_it_reaches_the_database(): void
    {
        $loan = $this->loan()->fresh();
        $copy = $loan->replicate();
        $copy->asset_id = $this->asset()->id;
        $copy->setAttribute('open_asset_id', $loan->open_asset_id);

        $this->expectException(AssetLoanException::class);

        $copy->save();
    }

    public function test_changing_a_definition_column_is_rejected_even_inside_unlocking(): void
    {
        $loan = $this->loan();

        foreach (['loan_date' => '2026-09-01', 'planned_return_date' => '2026-12-01', 'note' => 'ubah', 'borrower_id' => Borrower::factory()->create(['tenant_id' => $this->tenant->id])->id, 'asset_id' => $this->asset()->id] as $column => $value) {
            try {
                AssetLoan::unlocking(AssetLoan::RETURN_COLUMNS, function () use ($loan, $column, $value): void {
                    $loan->$column = $value;
                    $loan->save();
                });
                $this->fail("Kolom definisi [{$column}] seharusnya ditolak.");
            } catch (AssetLoanException $e) {
                $this->assertNull($e->reason);
                $loan->refresh();
            }
        }
    }

    public function test_changing_a_return_column_outside_unlocking_is_rejected(): void
    {
        $loan = $this->loan();

        foreach ($this->closeColumns() as $column => $value) {
            $loan->$column = $value;

            try {
                $loan->save();
                $this->fail("Kolom pengembalian [{$column}] di luar unlocking() seharusnya ditolak.");
            } catch (AssetLoanException) {
                $loan->refresh();
            }
        }

        $this->assertNull($loan->fresh()->actual_return_date);
    }

    public function test_unlocking_accepts_only_return_columns(): void
    {
        $this->expectException(AssetLoanException::class);

        AssetLoan::unlocking(['loan_date'], fn () => null);
    }

    public function test_unlocking_is_restored_after_an_exception(): void
    {
        try {
            AssetLoan::unlocking(['actual_return_date'], function (): void {
                throw new \RuntimeException('gagal');
            });
        } catch (\RuntimeException) {
        }

        $this->assertFalse(AssetLoan::isUnlocked('actual_return_date'));
    }

    public function test_closing_a_loan_inside_unlocking_works_and_bumps_updated_at(): void
    {
        $loan = $this->loan();
        $before = $loan->fresh()->updated_at;
        $this->travel(5)->minutes();

        AssetLoan::unlocking(AssetLoan::RETURN_COLUMNS, function () use ($loan): void {
            $loan->forceFill($this->closeColumns())->save();
        });

        $fresh = $loan->fresh();
        $this->assertSame('2026-10-10', $fresh->actual_return_date->toDateString());
        $this->assertSame('Pak Budi', $fresh->returned_by_name);
        $this->assertTrue($fresh->updated_at->greaterThan($before));
    }

    public function test_a_second_close_is_rejected_even_inside_unlocking(): void
    {
        $loan = $this->loan();

        AssetLoan::unlocking(AssetLoan::RETURN_COLUMNS, function () use ($loan): void {
            $loan->forceFill($this->closeColumns())->save();
        });

        $this->expectException(AssetLoanException::class);

        AssetLoan::unlocking(AssetLoan::RETURN_COLUMNS, function () use ($loan): void {
            $loan->returned_by_name = 'Orang Lain';
            $loan->save();
        });
    }

    public function test_touch_is_rejected(): void
    {
        $loan = $this->loan();
        $this->travel(5)->minutes();

        $this->expectException(AssetLoanException::class);

        $loan->touch();
    }

    public function test_delete_is_rejected(): void
    {
        $loan = $this->loan();

        try {
            $loan->delete();
            $this->fail('delete() seharusnya ditolak.');
        } catch (AssetLoanException) {
        }

        $this->assertNotNull(AssetLoan::query()->find($loan->id));
    }

    public function test_the_builder_rejects_every_bulk_write(): void
    {
        $asset = $this->asset();
        $this->loan($asset);

        $attempts = [
            'update' => fn () => AssetLoan::query()->update(['note' => 'x']),
            'update lewat relasi' => fn () => $asset->loans()->update(['note' => 'x']),
            'delete' => fn () => AssetLoan::query()->delete(),
            'forceDelete' => fn () => AssetLoan::query()->forceDelete(),
            'upsert' => fn () => AssetLoan::query()->upsert([['id' => (string) Str::uuid()]], ['id']),
            'increment' => fn () => AssetLoan::query()->increment('id'),
            'decrement' => fn () => AssetLoan::query()->decrement('id'),
            'incrementEach' => fn () => AssetLoan::query()->incrementEach(['id' => 1]),
            'decrementEach' => fn () => AssetLoan::query()->decrementEach(['id' => 1]),
            'touch' => fn () => AssetLoan::query()->touch(),
        ];

        foreach ($attempts as $name => $attempt) {
            try {
                $attempt();
                $this->fail("Penulisan massal [{$name}] seharusnya ditolak.");
            } catch (AssetLoanException) {
            }
        }

        $this->assertNull(AssetLoan::query()->firstOrFail()->note);
    }

    public function test_a_bulk_update_stays_rejected_even_inside_unlocking(): void
    {
        $asset = $this->asset();
        $this->loan($asset);

        $attempts = [
            'lewat builder' => fn () => AssetLoan::query()->update(['returned_by_name' => 'x']),
            'lewat relasi' => fn () => $asset->loans()->update(['returned_by_name' => 'x']),
        ];

        foreach ($attempts as $name => $attempt) {
            try {
                AssetLoan::unlocking(AssetLoan::RETURN_COLUMNS, $attempt);
                $this->fail("Update massal [{$name}] di dalam unlocking() seharusnya ditolak.");
            } catch (AssetLoanException) {
            }
        }

        $this->assertNull(AssetLoan::query()->firstOrFail()->returned_by_name);
    }

    public function test_an_updated_observer_cannot_run_a_bulk_update_while_a_row_is_being_saved(): void
    {
        $loan = $this->loan();

        AssetLoan::updated(function (): void {
            AssetLoan::query()->update(['note' => 'disusupkan']);
        });

        try {
            AssetLoan::unlocking(AssetLoan::RETURN_COLUMNS, function () use ($loan): void {
                $loan->forceFill($this->closeColumns())->save();
            });
            $this->fail('Update massal dari observer `updated` seharusnya ditolak.');
        } catch (AssetLoanException) {
        }

        $this->assertNull(AssetLoan::query()->firstOrFail()->note);
    }

    public function test_creating_with_an_asset_of_another_tenant_is_rejected(): void
    {
        $other = Tenant::factory()->create(['code' => 'JP']);
        $foreignAsset = Asset::factory()->create(['tenant_id' => $other->id]);
        $borrower = Borrower::factory()->create(['tenant_id' => $this->tenant->id]);

        $this->expectException(AssetLoanException::class);

        $loan = new AssetLoan(['asset_id' => $foreignAsset->id, 'borrower_id' => $borrower->id, 'loan_date' => '2026-10-01', 'planned_return_date' => '2026-10-15', 'created_by' => User::factory()->create()->id]);
        $loan->save();
    }

    public function test_creating_with_a_borrower_of_another_tenant_is_rejected(): void
    {
        $other = Tenant::factory()->create(['code' => 'JP']);
        $foreignBorrower = Borrower::factory()->create(['tenant_id' => $other->id]);

        try {
            $loan = new AssetLoan(['asset_id' => $this->asset()->id, 'borrower_id' => $foreignBorrower->id, 'loan_date' => '2026-10-01', 'planned_return_date' => '2026-10-15', 'created_by' => User::factory()->create()->id]);
            $loan->save();
            $this->fail('Peminjam tenant lain seharusnya ditolak.');
        } catch (AssetLoanException) {
        }

        $this->assertSame(0, AssetLoan::query()->count());
    }

    public function test_the_borrower_relation_still_reads_a_discarded_borrower(): void
    {
        $loan = AssetLoan::factory()->returned()->create(['asset_id' => $this->asset()->id]);
        $loan->borrower->discard();

        $this->assertNotNull($loan->fresh()->borrower);
        $this->assertTrue($loan->fresh()->borrower->trashed());
    }

    public function test_the_asset_relations_split_open_from_all(): void
    {
        $asset = $this->asset();
        AssetLoan::factory()->returned()->create(['asset_id' => $asset->id]);
        $open = $this->loan($asset);

        $this->assertSame(2, $asset->loans()->count());
        $this->assertSame($open->id, $asset->openLoan()->value('id'));
    }
}
