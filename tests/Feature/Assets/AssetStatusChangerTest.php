<?php

namespace Tests\Feature\Assets;

use App\Enums\AssetStatusChangeSource;
use App\Exceptions\AppendOnlyRecordException;
use App\Exceptions\AssetStatusException;
use App\Models\Asset;
use App\Models\AssetStatusHistory;
use App\Models\MasterStatus;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Assets\AssetStatusChanger;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterStatusSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use RuntimeException;
use Tests\TestCase;

/**
 * Checkpoint 4.4a -- riwayat status hanya-tambah (BR-20, BR-21, S-04), penulis
 * tunggal `AssetStatusChanger`, dan penjaga kolom terkunci di `Asset` (BR-19).
 */
class AssetStatusChangerTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $user;

    private MasterStatus $baik;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterStatusSeeder::class);
        $this->baik = $this->statusOf('BAIK');
        $this->tenant = Tenant::factory()->create(['code' => 'SY']);
        $this->user = User::factory()->create();
        app(TenantContext::class)->set($this->tenant);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function statusOf(string $code): MasterStatus
    {
        return MasterStatus::query()->where('code', $code)->firstOrFail();
    }

    private function asset(?MasterStatus $status = null): Asset
    {
        return Asset::factory()->create([
            'tenant_id' => $this->tenant->id,
            'master_status_id' => ($status ?? $this->baik)->id,
        ]);
    }

    private function changer(): AssetStatusChanger
    {
        return app(AssetStatusChanger::class);
    }

    public function test_history_rows_can_be_neither_updated_nor_deleted(): void
    {
        $history = AssetStatusHistory::factory()->create();

        try {
            $history->note = 'diubah';
            $history->save();
            $this->fail('Perubahan baris riwayat seharusnya ditolak.');
        } catch (AppendOnlyRecordException) {
            $this->assertNotSame('diubah', $history->fresh()->note);
        }

        $this->expectException(AppendOnlyRecordException::class);
        $history->delete();
    }

    public function test_history_has_no_updated_at_column(): void
    {
        $history = AssetStatusHistory::factory()->create();

        $this->assertNull($history::UPDATED_AT);
        $this->assertNotNull($history->created_at);
        $this->assertArrayNotHasKey('updated_at', $history->getAttributes());
    }

    public function test_an_asset_with_history_cannot_be_hard_deleted(): void
    {
        $history = AssetStatusHistory::factory()->create(['asset_id' => $this->asset()->id]);

        $this->expectException(QueryException::class);
        Asset::query()->whereKey($history->asset_id)->delete();
    }

    public function test_bulk_update_and_delete_on_history_are_refused_including_through_the_relation(): void
    {
        $asset = $this->asset();
        $history = AssetStatusHistory::factory()->create(['asset_id' => $asset->id, 'note' => 'asli']);

        $attempts = [
            'update massal' => fn () => AssetStatusHistory::query()->update(['note' => 'diubah']),
            'delete massal' => fn () => AssetStatusHistory::query()->delete(),
            'forceDelete massal' => fn () => AssetStatusHistory::query()->forceDelete(),
            'delete tanpa scope' => fn () => AssetStatusHistory::query()->withoutGlobalScopes()->whereKey($history->id)->delete(),
            'delete lewat relasi' => fn () => $asset->statusHistories()->delete(),
            'update lewat relasi' => fn () => $asset->statusHistories()->update(['note' => 'diubah']),
        ];

        foreach ($attempts as $label => $attempt) {
            try {
                $attempt();
                $this->fail("{$label} seharusnya ditolak.");
            } catch (AppendOnlyRecordException) {
                $this->assertSame('asli', $history->fresh()->note, $label);
            }
        }

        $this->assertSame(1, AssetStatusHistory::query()->count());
    }

    public function test_the_append_only_builder_still_allows_inserting_and_reading(): void
    {
        $asset = $this->asset();

        $first = AssetStatusHistory::factory()->create(['asset_id' => $asset->id]);
        $second = new AssetStatusHistory($first->only(['asset_id', 'from_status_id', 'to_status_id', 'fiscal_year', 'changed_by']) + ['source_type' => AssetStatusChangeSource::Manual, 'note' => 'kedua']);
        $second->tenant_id = $first->tenant_id;
        $second->save();

        $this->assertSame(2, $asset->statusHistories()->count());
        $this->assertSame(1, AssetStatusHistory::query()->where('note', 'kedua')->count());
    }

    public function test_refusals_carry_a_reason_mapped_to_lang_text_without_requirement_numbers(): void
    {
        $cases = [
            [fn () => $this->changer()->changeManually($this->asset(), $this->baik, $this->user, 'Uji'), 'same_status'],
            [fn () => $this->changer()->changeManually($this->asset(), $this->statusOf('HILANG'), $this->user, 'Uji'), 'owned_by_process_target'],
            [fn () => $this->changer()->changeManually($this->asset($this->statusOf('DIHAPUS')), $this->baik, $this->user, 'Uji'), 'owned_by_process_source'],
            [fn () => $this->changer()->changeManually($this->asset(), MasterStatus::factory()->create(['is_active' => false]), $this->user, 'Uji'), 'target_inactive'],
        ];

        foreach ($cases as [$attempt, $reason]) {
            try {
                $attempt();
                $this->fail("Alasan {$reason} seharusnya ditolak.");
            } catch (AssetStatusException $exception) {
                $this->assertSame($reason, $exception->reason);
                $this->assertSame('status_id', $exception->field());
                $this->assertSame("validation.custom.status_id.{$reason}", $exception->translationKey());
                $this->assertNotSame($exception->translationKey(), __($exception->translationKey()));
                $this->assertStringNotContainsString('BR-', __($exception->translationKey()));
            }
        }
    }

    public function test_a_manual_change_writes_history_and_updates_the_asset(): void
    {
        $asset = $this->asset();
        $rusak = $this->statusOf('RUSAK_RINGAN');

        $history = $this->changer()->changeManually($asset, $rusak, $this->user, 'Layar retak');

        $this->assertSame($rusak->id, $asset->master_status_id);
        $this->assertSame($this->baik->id, $history->from_status_id);
        $this->assertSame($rusak->id, $history->to_status_id);
        $this->assertSame(AssetStatusChangeSource::Manual, $history->source_type);
        $this->assertNull($history->source_id);
        $this->assertSame('Layar retak', $history->note);
        $this->assertSame($this->user->id, $history->changed_by);
        $this->assertSame($this->tenant->id, $history->tenant_id);
        $this->assertSame($this->user->id, $asset->updated_by);
    }

    public function test_the_fiscal_year_follows_wib_not_utc(): void
    {
        // 31 Des 2026 18:00 UTC = 1 Jan 2027 01:00 WIB.
        Carbon::setTestNow(Carbon::parse('2026-12-31 18:00:00', 'UTC'));

        $history = $this->changer()->changeManually($this->asset(), $this->statusOf('RUSAK_BERAT'), $this->user, 'Retak berat');

        $this->assertSame(2027, $history->fiscal_year);
    }

    public function test_two_consecutive_changes_chain_from_status_correctly(): void
    {
        $asset = $this->asset();
        $ringan = $this->statusOf('RUSAK_RINGAN');
        $berat = $this->statusOf('RUSAK_BERAT');

        $first = $this->changer()->changeManually($asset, $ringan, $this->user, 'Satu');
        $second = $this->changer()->changeManually($asset, $berat, $this->user, 'Dua');

        $this->assertSame($this->baik->id, $first->from_status_id);
        $this->assertSame($ringan->id, $second->from_status_id);
        $this->assertSame($berat->id, $asset->fresh()->master_status_id);
        $this->assertSame(2, $asset->statusHistories()->count());
    }

    public function test_the_current_status_is_read_from_the_locked_row_not_a_stale_instance(): void
    {
        $asset = $this->asset();
        $stale = Asset::query()->findOrFail($asset->id);
        $ringan = $this->statusOf('RUSAK_RINGAN');

        $this->changer()->changeManually($asset, $ringan, $this->user, 'Satu');
        $second = $this->changer()->changeManually($stale, $this->statusOf('RUSAK_BERAT'), $this->user, 'Dua');

        $this->assertSame($ringan->id, $second->from_status_id);
    }

    public function test_the_same_status_is_refused_without_writing_anything(): void
    {
        $asset = $this->asset();

        try {
            $this->changer()->changeManually($asset, $this->baik, $this->user, 'Tetap');
            $this->fail('Status yang sama seharusnya ditolak.');
        } catch (AssetStatusException) {
            $this->assertSame(0, AssetStatusHistory::query()->count());
        }
    }

    public function test_an_inactive_or_discarded_target_is_refused(): void
    {
        $inactive = MasterStatus::factory()->create(['is_active' => false]);
        $discarded = MasterStatus::factory()->create();
        $discarded->discard();

        foreach ([$inactive, $discarded] as $target) {
            try {
                $this->changer()->changeManually($this->asset(), $target, $this->user, 'Uji');
                $this->fail('Status tujuan tidak aktif/dibuang seharusnya ditolak.');
            } catch (AssetStatusException) {
                $this->assertSame(0, AssetStatusHistory::query()->count());
            }
        }
    }

    public function test_a_note_is_required_for_a_manual_change(): void
    {
        $this->expectException(AssetStatusException::class);

        $this->changer()->changeManually($this->asset(), $this->statusOf('RUSAK_RINGAN'), $this->user, '   ');
    }

    public function test_process_owned_statuses_cannot_be_chosen_manually(): void
    {
        foreach (['HILANG', 'DALAM_PROSES_PENGHAPUSAN', 'DIHAPUS', 'DIHIBAHKAN', 'NONAKTIF_DIGANTI'] as $code) {
            try {
                $this->changer()->changeManually($this->asset(), $this->statusOf($code), $this->user, 'Uji');
                $this->fail("Status {$code} seharusnya tidak dapat dipilih manual.");
            } catch (AssetStatusException) {
                $this->assertSame(0, AssetStatusHistory::query()->count());
            }
        }
    }

    public function test_an_asset_held_by_a_process_status_cannot_be_changed_manually(): void
    {
        foreach (['HILANG', 'DALAM_PROSES_PENGHAPUSAN', 'DIHAPUS', 'DIHIBAHKAN', 'NONAKTIF_DIGANTI'] as $code) {
            try {
                $this->changer()->changeManually($this->asset($this->statusOf($code)), $this->baik, $this->user, 'Uji');
                $this->fail("Aset berstatus {$code} seharusnya tidak dapat diubah manual.");
            } catch (AssetStatusException) {
                $this->assertSame(0, AssetStatusHistory::query()->count());
            }
        }
    }

    public function test_an_admin_made_locking_status_is_still_a_manual_choice(): void
    {
        $custom = MasterStatus::factory()->create(['mengunci_transaksi' => true]);

        $history = $this->changer()->changeManually($this->asset(), $custom, $this->user, 'Dipinjam ke luar');

        $this->assertSame($custom->id, $history->to_status_id);
    }

    public function test_the_asset_status_cannot_be_changed_outside_the_changer(): void
    {
        $asset = $this->asset();

        $asset->master_status_id = $this->statusOf('RUSAK_RINGAN')->id;

        $this->expectException(AssetStatusException::class);
        $asset->save();
    }

    public function test_location_and_book_values_are_locked_after_the_asset_exists(): void
    {
        $asset = $this->asset();
        $other = Asset::factory()->create(['tenant_id' => $this->tenant->id]);

        foreach ([
            ['location_id', $other->location_id],
            ['book_value_accounting', '1.00'],
            ['book_value_tax', '1.00'],
        ] as [$column, $value]) {
            $fresh = Asset::query()->findOrFail($asset->id);
            $fresh->{$column} = $value;

            try {
                $fresh->save();
                $this->fail("Kolom {$column} seharusnya terkunci.");
            } catch (AssetStatusException) {
                $this->assertNotSame($value, (string) Asset::query()->findOrFail($asset->id)->{$column});
            }
        }
    }

    public function test_other_columns_stay_editable_and_the_lock_closes_after_the_changer(): void
    {
        $asset = $this->asset();

        $asset->update(['name_note' => 'Catatan baru']);
        $this->changer()->changeManually($asset, $this->statusOf('RUSAK_RINGAN'), $this->user, 'Uji');

        $this->assertSame('Catatan baru', $asset->fresh()->name_note);

        $asset->master_status_id = $this->baik->id;
        $this->expectException(AssetStatusException::class);
        $asset->save();
    }

    public function test_the_lock_is_released_even_when_the_callback_throws(): void
    {
        $asset = $this->asset();

        try {
            Asset::unlocking(['master_status_id'], fn () => throw new RuntimeException('gagal'));
        } catch (RuntimeException) {
            // Yang diuji: kunci tertutup lagi sesudahnya.
        }

        $asset->master_status_id = $this->statusOf('RUSAK_RINGAN')->id;
        $this->expectException(AssetStatusException::class);
        $asset->save();
    }

    public function test_history_of_another_tenant_stays_out_of_the_query(): void
    {
        $this->changer()->changeManually($this->asset(), $this->statusOf('RUSAK_RINGAN'), $this->user, 'Uji');
        $other = Tenant::factory()->create(['code' => 'JP']);
        app(TenantContext::class)->set($other);

        $this->assertSame(0, AssetStatusHistory::query()->count());
    }
}
