<?php

namespace App\Http\Controllers\Movements;

use App\Exceptions\AssetTransferException;
use App\Http\Controllers\Controller;
use App\Models\AssetLoan;
use App\Models\AssetTransfer;
use App\Support\Assets\AssetMover;
use App\Support\Assets\AssetTransferOptions;
use App\Support\Assets\Loans\LoanTiming;
use App\Support\Authorization\AbilityResolver;
use App\Support\Loans\BorrowerSummary;
use App\Support\Movements\MovementHistoryQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SCR-F01 Riwayat Pemindahan (`movement_history`), checkpoint 5.1b. Layar baca:
 * tanpa rute tulis, ubah, atau hapus (BR-20, S-04). Wewenang `movement.view`
 * di rute. Memuat pemindahan (`type = transfer`) dan, sejak 5.4b, peminjaman
 * (`type = loan`, tanpa ruangan, tanpa koreksi); hibah antar tenant (5.5)
 * menambah jenis barisnya sendiri (G-78).
 */
class MovementController extends Controller
{
    public function __construct(
        protected MovementHistoryQuery $query,
        protected AbilityResolver $abilities,
        protected AssetMover $mover,
        protected AssetTransferOptions $options,
        protected LoanTiming $loanTiming,
    ) {}

    public function index(Request $request): Response|RedirectResponse
    {
        // Query string bukan formulir: nilai tak valid diabaikan, bukan galat.
        $filters = Validator::make($request->query(), MovementHistoryQuery::rules())->valid();
        $user = $request->user();
        $canCorrect = $this->abilities->has($user, 'asset.move');
        $page = (int) ($filters['page'] ?? 1);

        // Halaman di luar jangkauan (mis. ?page=99) bukan "tidak ada hasil":
        // arahkan ke halaman terakhir supaya layar tidak menuduh ada filter. Baris dimuat
        // tertunda, jadi jumlahnya dihitung lewat total() (union yang sama dengan paginate())
        // HANYA bila page > 1; halaman 1 tanpa COUNT tambahan (G-191).
        if ($page > 1) {
            $total = $this->query->total($filters);
            $lastPage = max(1, (int) ceil($total / MovementHistoryQuery::PER_PAGE));

            if ($total > 0 && $page > $lastPage) {
                return redirect()->to($request->fullUrlWithQuery(['page' => $lastPage]));
            }
        }

        return Inertia::render('movements/index', [
            // Seluruh kerja baris (union, hydrate, payload, petunjuk koreksi per baris) DI DALAM
            // closure supaya kerangka tampil lebih dulu (ST-P1, G-191).
            'movements' => Inertia::defer(function () use ($filters, $canCorrect): array {
                $rows = $this->query->paginate($filters);

                return [
                    'data' => $rows->getCollection()->map(fn (AssetTransfer|AssetLoan $entry): array => $entry instanceof AssetLoan ? $this->loanRow($entry) : $this->row($entry, $canCorrect))->values()->all(),
                    'current_page' => $rows->currentPage(),
                    'last_page' => $rows->lastPage(),
                    'per_page' => $rows->perPage(),
                    'total' => $rows->total(),
                    'from' => $rows->firstItem(),
                    'to' => $rows->lastItem(),
                    'prev_url' => $rows->previousPageUrl(),
                    'next_url' => $rows->nextPageUrl(),
                ];
            }, rescue: true),
            'filters' => array_filter(array_intersect_key($filters, array_flip(['from', 'to', 'kind'])), fn (mixed $value): bool => filled($value)),
            // Berkuery: dibungkus fn supaya permintaan parsial tidak menjalankannya lagi.
            'has_any' => fn (): bool => $this->query->hasAny(),
            // Pilihan Alasan dialog Koreksi (SCR-F09): hanya bagi pemegang `asset.move` (S-01).
            'correction_options' => fn (): ?array => $canCorrect ? ['reasons' => $this->options->reasons()] : null,
            'can' => [
                'move_cta' => $this->abilities->has($user, 'asset.move') && $this->abilities->has($user, 'asset.scan-qr'),
                'view_asset' => $this->abilities->has($user, 'asset.view'),
                // Tombol Pemindahan Massal (5.3): cukup `asset.move`; keranjang bisa diisi dari Daftar Aset tanpa scan.
                'move' => $this->abilities->has($user, 'asset.move'),
            ],
        ]);
    }

    /**
     * Baris peminjaman (5.4b, default arsitek): tanpa ruangan dan tanpa koreksi; telepon dan
     * alamat Peminjam tidak pernah dikirim.
     *
     * @return array<string, mixed>
     */
    protected function loanRow(AssetLoan $loan): array
    {
        $timing = $this->loanTiming->evaluate($loan);

        return [
            'id' => $loan->id,
            'type' => 'loan',
            'kind' => 'peminjaman',
            'occurred_at' => $loan->created_at->toIso8601String(),
            'asset' => [
                'id' => $loan->asset->id,
                'asset_number' => $loan->asset->asset_number,
                'name' => $loan->asset->item->name,
            ],
            'borrower' => BorrowerSummary::for($loan->borrower),
            'loan_date' => $loan->loan_date->toDateString(),
            'planned_return_date' => $loan->planned_return_date->toDateString(),
            'actual_return_date' => $loan->actual_return_date?->toDateString(),
            'state' => $timing->state->value,
            'actor' => $loan->creator->name,
        ];
    }

    /**
     * Baris riwayat. `during_audit_period` ikut dikirim tetapi baru dirender di Fase 7.
     *
     * Koreksi (SCR-F09, checkpoint 5.2): `cancels` (baris pembatalan menunjuk asalnya) dan
     * `cancelled_at` (baris asal yang sudah dibatalkan) menjadi penanda; `correction` hanya
     * terisi untuk pemegang `asset.move` pada baris biasa yang belum dibatalkan (S-01), dengan
     * `blocked_reason` dari aturan tunggal {@see AssetMover::correctionBlockingReason()} --
     * hanya petunjuk tanpa kunci; yang menentukan tetap pembatalan itu sendiri.
     *
     * @return array<string, mixed>
     */
    protected function row(AssetTransfer $transfer, bool $canCorrect): array
    {
        $cancelledBy = $transfer->cancellation;
        $correction = null;

        if ($canCorrect && ! $transfer->is_cancellation && $cancelledBy === null) {
            $blocked = $this->mover->correctionBlockingReason($transfer, $transfer->asset, $transfer->asset->transfers->first());
            $correction = ['blocked_reason' => $blocked === null ? null : AssetTransferException::messageFor($blocked)];
        }

        return [
            'id' => $transfer->id,
            'type' => 'transfer',
            'kind' => $transfer->kind->value,
            'occurred_at' => $transfer->created_at->toIso8601String(),
            'asset' => [
                'id' => $transfer->asset->id,
                'asset_number' => $transfer->asset->asset_number,
                'name' => $transfer->asset->item->name,
            ],
            'from_room' => "{$transfer->fromLocation->room_number} · {$transfer->fromLocation->name}",
            'to_room' => "{$transfer->toLocation->room_number} · {$transfer->toLocation->name}",
            'reason' => $transfer->reason->name,
            'actor' => $transfer->creator->name,
            'during_audit_period' => $transfer->during_audit_period,
            'is_cancellation' => $transfer->is_cancellation,
            'cancels' => $transfer->cancelledTransfer === null ? null : [
                'id' => $transfer->cancelledTransfer->id,
                'occurred_at' => $transfer->cancelledTransfer->created_at->toIso8601String(),
            ],
            'cancelled_at' => $cancelledBy?->created_at->toIso8601String(),
            'correction' => $correction,
        ];
    }
}
