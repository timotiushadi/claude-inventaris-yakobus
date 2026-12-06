<?php

namespace App\Support\DemoData\Steps;

use App\Exceptions\AssetLoanException;
use App\Exceptions\AssetTransferException;
use App\Exceptions\DemoDataException;
use App\Models\AssetLoan;
use App\Models\AssetTransfer;
use App\Support\Assets\AssetLoanRecorder;
use App\Support\Assets\AssetLoanReturner;
use App\Support\Assets\AssetMover;
use App\Support\DemoData\DemoCatalog;
use App\Support\DemoData\DemoLookup;
use App\Support\DemoData\DemoResult;
use App\Support\DemoData\DemoRun;
use App\Support\DemoData\DemoTenantRun;

/**
 * Pemindahan, Pemindahan Massal, koreksi pemindahan, peminjaman, dan pengembalian data contoh (jalur D,
 * checkpoint D.3d, G-360). Semuanya lewat penulis resmi ({@see AssetMover}, {@see AssetLoanRecorder},
 * {@see AssetLoanReturner}) yang membuka transaksinya sendiri; tahap ini tidak membungkus transaksi dan tidak
 * menulis tabel mana pun.
 *
 * Urutan: pemindahan dulu, baru peminjaman (aset yang sedang dipinjam tidak boleh dipindah). Himpunan aset
 * pindah dan aset pinjam dipilih terpisah di katalog. Peminjaman HANYA ke Peminjam eksternal, jadi Buku
 * Perpindahan Antar Tenant tidak pernah tersentuh selain baris penghitungnya. Tanggal bisnis mundur sah:
 * pinjam dan kembali dihitung dari "hari ini WIB" yang dibekukan sekali per jalan ({@see DemoRun}); hanya
 * rencana kembali yang sudah lewat membuat peminjaman TERLAMBAT (dihitung saat dibaca oleh `LoanTiming`, tidak
 * disimpan). `created_at` tidak dipalsukan.
 *
 * Idempotensi: pemindahan tunggal dikenali dari ada atau tidaknya baris riwayat pemindahan (bukan pembatalan)
 * pada aset itu; koreksi dari baris pembatalan atasnya; Pemindahan Massal per unit (unit yang sudah punya
 * riwayat dilewati); peminjaman dari `note` berpenanda {@see DemoCatalog::MARKER} pada aset itu; pengembalian
 * dari `actual_return_date` yang masih kosong.
 *
 * @phpstan-import-type MoveSpec from DemoCatalog
 * @phpstan-import-type BulkMoveSpec from DemoCatalog
 * @phpstan-import-type LoanSpec from DemoCatalog
 */
final class DemoMovementStep implements DemoStep
{
    public function __construct(
        private readonly AssetMover $mover,
        private readonly AssetLoanRecorder $loans,
        private readonly AssetLoanReturner $returns,
        private readonly DemoLookup $lookup,
    ) {}

    public function name(): string
    {
        return 'gerak';
    }

    public function run(DemoTenantRun $tenant, DemoRun $demo, DemoResult $result): void
    {
        foreach ($tenant->spec['moves'] as $spec) {
            $this->move($tenant, $spec, $result);
        }

        foreach ($tenant->spec['bulk_moves'] as $spec) {
            $this->moveBulk($tenant, $spec, $result);
        }

        foreach ($tenant->spec['loans'] as $spec) {
            $this->loan($tenant, $demo, $spec, $result);
        }
    }

    /**
     * @param  MoveSpec  $spec
     */
    private function move(DemoTenantRun $tenant, array $spec, DemoResult $result): void
    {
        $code = $tenant->code();
        $subject = "pemindahan {$spec['asset']}";

        try {
            $asset = $tenant->asset($spec['asset'])->refresh();
            $move = AssetTransfer::query()->where('asset_id', $asset->id)->where('is_cancellation', false)->first();

            if ($move === null) {
                $move = $this->mover->move(
                    $asset,
                    $tenant->room($spec['to'])->id,
                    $this->reasonId($tenant, $spec['reason']),
                    $asset->location_id,
                    $tenant->actor,
                );
                $result->created($code, 'pemindahan');
            } else {
                $result->existing($code, 'pemindahan');
            }

            if ($spec['cancel_reason'] === null) {
                return;
            }

            if (AssetTransfer::query()->where('cancels_transfer_id', $move->id)->exists()) {
                $result->existing($code, 'pemindahan');

                return;
            }

            $this->mover->cancelTransfer($move, $this->reasonId($tenant, $spec['cancel_reason']), $tenant->actor);
            $result->created($code, 'pemindahan');
        } catch (AssetTransferException $e) {
            throw DemoDataException::stepFailed($code, 'gerak', $subject, $e->getMessage());
        }
    }

    /**
     * @param  BulkMoveSpec  $spec
     */
    private function moveBulk(DemoTenantRun $tenant, array $spec, DemoResult $result): void
    {
        $code = $tenant->code();
        $reasonId = $this->reasonId($tenant, $spec['reason']);
        $destinationId = $tenant->room($spec['to'])->id;
        $pending = [];
        $skipped = 0;

        foreach (array_slice($tenant->assetUnits($spec['asset']), 0, $spec['take']) as $unit) {
            if (AssetTransfer::query()->where('asset_id', $unit->id)->exists()) {
                $skipped++;

                continue;
            }

            $pending[] = [
                'asset_id' => $unit->id,
                'to_location_id' => $destinationId,
                'master_transfer_reason_id' => $reasonId,
                'expected_location_id' => $unit->refresh()->location_id,
            ];
        }

        $result->existing($code, 'pemindahan', $skipped);

        if ($pending === []) {
            return;
        }

        $batch = $this->mover->moveMany($pending, $tenant->actor);

        if ($batch->rejected !== []) {
            throw DemoDataException::stepFailed($code, 'gerak', "pemindahan massal {$spec['asset']}", 'ditolak per aset: '.implode(', ', array_unique(array_values($batch->rejected))));
        }

        $result->created($code, 'pemindahan', count($batch->moved));
    }

    /**
     * @param  LoanSpec  $spec
     */
    private function loan(DemoTenantRun $tenant, DemoRun $demo, array $spec, DemoResult $result): void
    {
        $code = $tenant->code();
        $subject = "peminjaman {$spec['asset']}";

        try {
            $asset = $tenant->asset($spec['asset'])->refresh();
            $loan = AssetLoan::query()->where('asset_id', $asset->id)->where('note', $spec['note'])->first();

            if ($loan === null) {
                $loan = $this->loans->record(
                    $asset,
                    $tenant->borrower($spec['borrower'])->id,
                    $demo->date($spec['loan_offset']),
                    $demo->date($spec['planned_offset']),
                    $spec['note'],
                    $tenant->actor,
                );
                $result->created($code, 'peminjaman');
            } else {
                $result->existing($code, 'peminjaman');
            }

            $return = $spec['return'];

            if ($return === null) {
                return;
            }

            if ($loan->actual_return_date !== null) {
                $result->existing($code, 'pengembalian');

                return;
            }

            $this->returns->returnLoan($loan, $demo->date($return['offset']), $return['by'], $return['note'], $tenant->actor);
            $result->created($code, 'pengembalian');
        } catch (AssetLoanException $e) {
            throw DemoDataException::stepFailed($code, 'gerak', $subject, $e->getMessage());
        }
    }

    private function reasonId(DemoTenantRun $tenant, string $name): string
    {
        $reason = $this->lookup->transferReason($name);

        return $reason->id ?? throw DemoDataException::stepFailed($tenant->code(), 'gerak', "Alasan Pemindahan {$name}", 'tidak ada');
    }
}
