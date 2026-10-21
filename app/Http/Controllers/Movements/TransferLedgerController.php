<?php

namespace App\Http\Controllers\Movements;

use App\Http\Controllers\Controller;
use App\Models\InterTenantTransfer;
use App\Support\Authorization\AbilityResolver;
use App\Support\Tenancy\TenantContext;
use App\Support\Transfers\TransferLedgerListQuery;
use App\Support\Transfers\TransferLedgerRowPayload;
use App\Support\Transfers\TransferLedgerState;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SCR-F11 Buku Perpindahan Antar Tenant (`transfer-ledger.index`), checkpoint 5.5b.
 * Layar baca: tanpa rute tulis, ubah, atau hapus (BR-20, BR-175, S-04). Wewenang
 * `movement.view` di rute. Tiap tenant hanya melihat sisinya sendiri (ADR-0012 butir 5);
 * payload dibangun {@see TransferLedgerRowPayload} (daftar putih), sehingga sisi tujuan
 * tidak pernah menerima ruangan asal, catatan, nama pelaku, atau id aset/peminjaman.
 */
class TransferLedgerController extends Controller
{
    public function __construct(
        protected TransferLedgerListQuery $query,
        protected TransferLedgerRowPayload $payload,
        protected AbilityResolver $abilities,
        protected TenantContext $context,
    ) {}

    public function index(Request $request): Response|RedirectResponse
    {
        // Query string bukan formulir: nilai tak valid diabaikan, bukan galat.
        $filters = Validator::make($request->query(), TransferLedgerListQuery::rules())->valid();
        $user = $request->user();
        $page = (int) ($filters['page'] ?? 1);
        $canViewAsset = $this->abilities->has($user, 'asset.view');

        // Halaman di luar jangkauan: arahkan ke halaman terakhir (pola LoanController). Baris
        // dimuat tertunda, jadi jumlahnya dihitung lewat total() (pembangun kueri yang sama
        // dengan paginate()) HANYA bila page > 1; halaman 1 tanpa COUNT tambahan (G-191).
        if ($page > 1) {
            $total = $this->query->total($filters);
            $lastPage = max(1, (int) ceil($total / TransferLedgerListQuery::PER_PAGE));

            if ($total > 0 && $page > $lastPage) {
                return redirect()->to($request->fullUrlWithQuery(['page' => $lastPage]));
            }
        }

        return Inertia::render('transfer-ledger/index', [
            // SELURUH kerja baris DI DALAM closure (kueri, penanda Tertahan, kode tenant, nama
            // pelaku, `can` per baris): kerangka tampil lebih dulu (ST-P1, G-191). Isolasi dua sisi
            // tidak berubah: kueri tetap lewat TransferLedgerSideScope dan payload daftar putih.
            'transfers' => Inertia::defer(function () use ($filters, $user, $canViewAsset): array {
                $rows = $this->query->paginate($filters);
                $activeId = $this->context->id();
                $transfers = $rows->getCollection();

                // Jumlah query tetap: satu untuk penanda Tertahan seluruh halaman, satu untuk kode
                // tenant, satu untuk nama pelaku SISI ASAL saja.
                $heldIds = array_flip($this->query->heldIds($transfers->pluck('id')->all()));
                $codes = $this->query->tenantCodes();
                $actorIds = $transfers
                    ->filter(fn (InterTenantTransfer $transfer): bool => $transfer->from_tenant_id === $activeId)
                    ->flatMap(fn (InterTenantTransfer $transfer) => $transfer->steps->pluck('actor_id'))
                    ->all();
                $actorNames = $this->query->actorNames($actorIds)->all();

                return [
                    'data' => $transfers->map(function (InterTenantTransfer $transfer) use ($activeId, $heldIds, $codes, $actorNames, $canViewAsset, $user): array {
                        $held = isset($heldIds[$transfer->id]);
                        // Langkah yang belum selesai diturunkan dari rumus tunggal TransferLedgerState; tanpa query.
                        $heldStep = $held ? TransferLedgerState::heldStep($transfer->status, $transfer->type)?->value : null;

                        return $transfer->from_tenant_id === $activeId
                            ? $this->payload->forOrigin($transfer, (string) $codes->get($transfer->to_tenant_id), $held, $heldStep, $actorNames, $canViewAsset, $user->can('viewGrantDocument', $transfer))
                            : $this->payload->forDestination($transfer, (string) $codes->get($transfer->from_tenant_id), $held, $heldStep, $user->can('receiveGrant', $transfer), $canViewAsset);
                    })->values()->all(),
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
            'filters' => array_filter(array_intersect_key($filters, array_flip(['type', 'direction', 'status', 'from', 'to'])), fn (mixed $value): bool => filled($value)),
            // Berkuery: dibungkus fn supaya permintaan parsial tidak menjalankannya lagi.
            'has_any' => fn (): bool => $this->query->hasAny(),
            'held_count' => fn (): int => $this->query->heldCount(),
            'can' => [
                // Hanya petunjuk tautan sisi asal; tujuan tidak pernah menerima tautan aset (BR-145).
                'view_asset' => $canViewAsset,
                // Tautan balik ke SCR-F13 Terima Hibah (5.6b); rutenya menuntut `asset.manage`.
                'receive_grant' => $this->abilities->has($user, 'asset.manage'),
            ],
        ]);
    }
}
