<?php

namespace Tests\Feature\Transfers;

use App\Enums\AssetStatusChangeSource;
use App\Enums\InterTenantTransferSide as Side;
use App\Enums\InterTenantTransferStatus as S;
use App\Enums\InterTenantTransferType as T;
use App\Exceptions\InterTenantTransferException;
use App\Exceptions\TenantContextMissingException;
use App\Models\InterTenantTransfer;
use App\Models\InterTenantTransferStep;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsGrantWorld;
use Tests\TestCase;

/**
 * Peta transisi, pemilik langkah per sisi, dan penjaga pembuatan langkah (G-171).
 */
class GrantStatusMapAndStepsTest extends TestCase
{
    use BuildsGrantWorld, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTenants();
    }

    public function test_every_transition_pair_matches_the_map(): void
    {
        $hibah = [
            'diajukan' => ['ditutup_di_asal', 'dibatalkan'],
            'ditutup_di_asal' => ['selesai'],
        ];
        $pinjam = [
            'diajukan' => ['berjalan', 'dikembalikan', 'selesai'],
            'berjalan' => ['dikembalikan', 'selesai'],
            'dikembalikan' => ['selesai'],
        ];

        foreach ([T::Hibah->value => $hibah, T::Pinjam->value => $pinjam] as $type => $expected) {
            foreach (S::cases() as $from) {
                foreach (S::cases() as $to) {
                    $this->assertSame(
                        in_array($to->value, $expected[$from->value] ?? [], true),
                        in_array($to, $from->allowedNext(T::from($type)), true),
                        "{$type}: {$from->value} -> {$to->value}",
                    );
                }
            }
        }
    }

    public function test_terminal_statuses(): void
    {
        $this->assertTrue(S::Selesai->isTerminal(T::Hibah));
        $this->assertTrue(S::Dibatalkan->isTerminal(T::Hibah));
        $this->assertFalse(S::Diajukan->isTerminal(T::Hibah));
        $this->assertFalse(S::DitutupDiAsal->isTerminal(T::Hibah));
        $this->assertTrue(S::Selesai->isTerminal(T::Pinjam));
        $this->assertFalse(S::Berjalan->isTerminal(T::Pinjam));
    }

    /**
     * @return iterable<string, array{0: S, 1: T, 2: ?Side}>
     */
    public static function writerSides(): iterable
    {
        foreach ([S::Diajukan, S::Berjalan, S::Dikembalikan, S::Selesai] as $step) {
            yield "pinjam/{$step->value}" => [$step, T::Pinjam, Side::Asal];
        }
        foreach ([S::DitutupDiAsal, S::TerbitDiTujuan, S::Dibatalkan] as $step) {
            yield "pinjam/{$step->value} bukan langkah" => [$step, T::Pinjam, null];
        }
        foreach ([S::Diajukan, S::DitutupDiAsal, S::Dibatalkan] as $step) {
            yield "hibah/{$step->value}" => [$step, T::Hibah, Side::Asal];
        }
        foreach ([S::TerbitDiTujuan, S::Selesai] as $step) {
            yield "hibah/{$step->value}" => [$step, T::Hibah, Side::Tujuan];
        }
        foreach ([S::Berjalan, S::Dikembalikan] as $step) {
            yield "hibah/{$step->value} bukan langkah" => [$step, T::Hibah, null];
        }
    }

    #[DataProvider('writerSides')]
    public function test_writer_side(S $step, T $type, ?Side $expected): void
    {
        $this->assertSame($expected, $step->writerSide($type));
        $this->assertSame($expected !== null, $step->isStepOf($type));
    }

    public function test_the_step_rank_sql_equals_the_enum_exactly(): void
    {
        $expected = 'case step';

        foreach (S::cases() as $case) {
            $expected .= " when '{$case->value}' then {$case->sequenceRank()}";
        }

        $this->assertSame($expected.' else 99 end', InterTenantTransfer::STEP_RANK_SQL);
        $this->assertSame(7, S::Dibatalkan->sequenceRank());
        $this->assertCount(count(S::cases()), array_unique(array_map(fn (S $s) => $s->sequenceRank(), S::cases())));
    }

    public function test_the_grant_step_ranks_are_monotone(): void
    {
        $this->assertLessThan(S::TerbitDiTujuan->sequenceRank(), S::DitutupDiAsal->sequenceRank());
        $this->assertLessThan(S::Selesai->sequenceRank(), S::TerbitDiTujuan->sequenceRank());
        $this->assertLessThan(S::Dibatalkan->sequenceRank(), S::Diajukan->sequenceRank());
    }

    public function test_the_grant_status_source_exists_and_fits_the_column(): void
    {
        $this->assertSame('inter_tenant_grant', AssetStatusChangeSource::InterTenantGrant->value);
        $this->assertLessThanOrEqual(30, strlen(AssetStatusChangeSource::InterTenantGrant->value));
    }

    /**
     * @return iterable<string, array{0: S, 1: string, 2: bool}>
     */
    public static function grantSteps(): iterable
    {
        yield 'asal menulis diajukan' => [S::Diajukan, 'asal', true];
        yield 'asal menulis ditutup_di_asal' => [S::DitutupDiAsal, 'asal', true];
        yield 'asal menulis dibatalkan' => [S::Dibatalkan, 'asal', true];
        yield 'asal menulis terbit_di_tujuan' => [S::TerbitDiTujuan, 'asal', false];
        yield 'asal menulis selesai' => [S::Selesai, 'asal', false];
        yield 'tujuan menulis terbit_di_tujuan' => [S::TerbitDiTujuan, 'tujuan', true];
        yield 'tujuan menulis selesai' => [S::Selesai, 'tujuan', true];
        yield 'tujuan menulis diajukan' => [S::Diajukan, 'tujuan', false];
        yield 'tujuan menulis ditutup_di_asal' => [S::DitutupDiAsal, 'tujuan', false];
        yield 'tujuan menulis dibatalkan' => [S::Dibatalkan, 'tujuan', false];
        yield 'asal menulis berjalan (bukan langkah hibah)' => [S::Berjalan, 'asal', false];
        yield 'tujuan menulis dikembalikan (bukan langkah hibah)' => [S::Dikembalikan, 'tujuan', false];
    }

    #[DataProvider('grantSteps')]
    public function test_grant_step_creation_by_side(S $step, string $side, bool $accepted): void
    {
        $transfer = $this->grantAt();
        $this->actAs($side === 'asal' ? $this->origin : $this->destination);

        $build = fn () => InterTenantTransferStep::factory()->create([
            'inter_tenant_transfer_id' => $transfer->id,
            'step' => $step,
        ]);

        if ($accepted) {
            $this->assertSame($step, $build()->step);

            return;
        }

        $this->expectException(InterTenantTransferException::class);
        $build();
    }

    public function test_a_loan_step_is_written_only_by_the_origin(): void
    {
        $loan = InterTenantTransfer::factory()->create([
            'from_tenant_id' => $this->origin->id,
            'to_tenant_id' => $this->destination->id,
        ]);

        $this->assertSame(S::Berjalan, InterTenantTransferStep::factory()->create(['inter_tenant_transfer_id' => $loan->id])->step);

        $this->actAs($this->destination);
        $this->expectException(InterTenantTransferException::class);
        InterTenantTransferStep::factory()->create(['inter_tenant_transfer_id' => $loan->id, 'step' => S::Selesai]);
    }

    public function test_a_hibah_step_is_not_written_for_a_loan_and_vice_versa(): void
    {
        $loan = InterTenantTransfer::factory()->create([
            'from_tenant_id' => $this->origin->id,
            'to_tenant_id' => $this->destination->id,
        ]);

        $this->expectException(InterTenantTransferException::class);
        InterTenantTransferStep::factory()->create(['inter_tenant_transfer_id' => $loan->id, 'step' => S::DitutupDiAsal]);
    }

    public function test_a_third_tenant_cannot_write_a_step(): void
    {
        $transfer = $this->grantAt();
        $this->actAs($this->outsider);

        $this->expectException(InterTenantTransferException::class);
        (new InterTenantTransferStep([
            'inter_tenant_transfer_id' => $transfer->id,
            'from_tenant_id' => $this->origin->id,
            'to_tenant_id' => $this->destination->id,
            'step' => S::Diajukan,
            'actor_id' => $transfer->created_by,
            'occurred_at' => now(),
        ]))->save();
    }

    public function test_copied_tenants_must_equal_the_parent(): void
    {
        $transfer = $this->grantAt();

        $this->expectException(InterTenantTransferException::class);
        (new InterTenantTransferStep([
            'inter_tenant_transfer_id' => $transfer->id,
            'from_tenant_id' => $this->origin->id,
            'to_tenant_id' => $this->outsider->id,
            'step' => S::Diajukan,
            'actor_id' => $transfer->created_by,
            'occurred_at' => now(),
        ]))->save();
    }

    public function test_writing_a_step_without_an_active_tenant_throws(): void
    {
        $transfer = $this->grantAt();
        $this->context->forget(remember: false);

        $this->expectException(TenantContextMissingException::class);
        (new InterTenantTransferStep([
            'inter_tenant_transfer_id' => $transfer->id,
            'from_tenant_id' => $this->origin->id,
            'to_tenant_id' => $this->destination->id,
            'step' => S::Diajukan,
            'actor_id' => $transfer->created_by,
            'occurred_at' => now(),
        ]))->save();
    }

    public function test_the_destination_sees_the_steps_of_a_grant_and_a_third_tenant_does_not(): void
    {
        $transfer = $this->grantAt();
        InterTenantTransferStep::factory()->create(['inter_tenant_transfer_id' => $transfer->id, 'step' => S::Diajukan]);

        $this->actAs($this->destination);
        $this->assertSame(1, InterTenantTransferStep::query()->count());

        $this->actAs($this->outsider);
        $this->assertSame(0, InterTenantTransferStep::query()->count());
    }
}
