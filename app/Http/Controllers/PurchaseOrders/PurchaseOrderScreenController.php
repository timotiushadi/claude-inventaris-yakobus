<?php

namespace App\Http\Controllers\PurchaseOrders;

use App\Enums\PurchaseOrderStatus;
use App\Enums\PurchaseOrderType;
use App\Http\Controllers\Controller;
use App\Models\PurchaseOrder;
use App\Policies\PurchaseOrderPolicy;
use App\Support\PurchaseOrders\ConfirmationPrintPayload;
use App\Support\PurchaseOrders\Payments\PurchaseOrderPaymentPayload;
use App\Support\PurchaseOrders\PurchaseOrderDetailPayload;
use App\Support\PurchaseOrders\PurchaseOrderFormPayload;
use App\Support\PurchaseOrders\PurchaseOrderListQuery;
use App\Support\PurchaseOrders\PurchaseOrderPrintPayload;
use App\Support\PurchaseOrders\PurchaseOrderRowPayload;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SCR-G03 Daftar PO, SCR-G06 Detail PO, form SCR-G04 (Buat) dan SCR-G05 (Ubah Draft) (checkpoint 6.5b, FR-13), serta
 * SCR-G07 Cetak PO (6.6b). Layar ini hanya MEMBACA: penulisan Draft tetap di {@see PurchaseOrderController} (6.5a)
 * lewat penulis tunggal `PurchaseOrderWriter`; pintu Terbit dan Batal (6.6a) di controller yang sama.
 * Wewenang di rute lewat {@see PurchaseOrderPolicy} (`viewAny`, `view`: `maintenance.view`). PO tenant lain 404
 * (binding rute dengan TenantScope, urutan middleware 3.3b).
 *
 * Daftar: baris dimuat tertunda (`Inertia::defer(..., rescue: true)`), SELURUH paginate dan payload di dalam
 * closure; pengalihan "halaman di luar jangkauan" memakai `total()` pembangun kueri yang sama, hanya bila
 * `page > 1`.
 */
class PurchaseOrderScreenController extends Controller
{
    public function __construct(
        protected PurchaseOrderListQuery $query,
        protected PurchaseOrderRowPayload $rows,
        protected PurchaseOrderDetailPayload $detail,
        protected PurchaseOrderFormPayload $form,
        protected PurchaseOrderPrintPayload $printPayload,
        protected ConfirmationPrintPayload $confirmationPrint,
        protected PurchaseOrderPaymentPayload $paymentScreen,
    ) {}

    public function index(Request $request): Response|RedirectResponse
    {
        // Query string bukan formulir: nilai tak sah (status/jenis/tahun) diabaikan, bukan galat.
        $filters = Validator::make($request->query(), PurchaseOrderListQuery::rules())->valid();
        $page = (int) ($filters['page'] ?? 1);

        if ($page > 1) {
            $total = $this->query->total($filters);
            $lastPage = max(1, (int) ceil($total / PurchaseOrderListQuery::PER_PAGE));

            if ($total > 0 && $page > $lastPage) {
                return redirect()->to($request->fullUrlWithQuery(['page' => $lastPage]));
            }
        }

        return Inertia::render('purchase-orders/index', [
            'purchase_orders' => Inertia::defer(function () use ($filters, $request): array {
                $orders = $this->query->paginate($filters);
                // 6.11d: status pembayaran hanya bagi pemegang `viewPayments`; SATU kueri `whereIn` untuk seluruh halaman di DALAM closure
                // ini (null TANPA kueri bagi yang lain, dan kolom `payment_status` tidak dikirim).
                $paymentStatuses = $this->paymentScreen->statusesFor($request->user(), $orders->getCollection());

                return [
                    'data' => $orders->getCollection()->map(function (PurchaseOrder $order) use ($paymentStatuses): array {
                        $row = $this->rows->row($order);

                        return $paymentStatuses === null ? $row : [...$row, 'payment_status' => $paymentStatuses[(string) $order->getKey()] ?? null];
                    })->values()->all(),
                    'current_page' => $orders->currentPage(),
                    'last_page' => $orders->lastPage(),
                    'per_page' => $orders->perPage(),
                    'total' => $orders->total(),
                    'from' => $orders->firstItem(),
                    'to' => $orders->lastItem(),
                    'prev_url' => $orders->previousPageUrl(),
                    'next_url' => $orders->nextPageUrl(),
                ];
            }, rescue: true),
            'filters' => array_filter(
                array_intersect_key($filters, array_flip(['status', 'type', 'year'])),
                fn (mixed $value): bool => filled($value),
            ),
            // Berkuery: dibungkus fn supaya permintaan parsial (hanya `purchase_orders`) tidak menjalankannya lagi.
            'year_options' => fn (): array => $this->query->years(),
            'can' => [
                'create' => $request->user()->can('create', PurchaseOrder::class),
            ],
        ]);
    }

    public function show(Request $request, PurchaseOrder $purchaseOrder): Response
    {
        // "Sekarang" dibekukan SEKALI: penutupan otomatis dan payload sesi kerja memakai instan yang sama (6.7c).
        $now = CarbonImmutable::now('UTC');
        $this->detail->closeExpiredSessions($request->user(), $purchaseOrder, $now);

        $purchaseOrder->load([
            'mitra',
            'items.asset.item',
            'items.asset.location',
            // Hanya event Terbit/Dibatalkan (waktu terbit dan info pembatalan): satu kueri.
            'statusEvents' => fn ($query) => $query->whereIn('to_status', [PurchaseOrderStatus::Terbit->value, PurchaseOrderStatus::Dibatalkan->value]),
        ]);

        return Inertia::render('purchase-orders/show', $this->detail->for($request->user(), $purchaseOrder, $now));
    }

    /**
     * SCR-G07 Cetak PO (6.6b, Q1 = A: HTML + `window.print`). Terbuka di SEMUA status bagi pemegang `maintenance.view`
     * (`can:print`, Q9); isinya daftar putih {@see PurchaseOrderPrintPayload}.
     */
    public function print(PurchaseOrder $purchaseOrder): Response
    {
        $purchaseOrder->load(['mitra', 'items.asset.item', 'items.asset.location']);

        return Inertia::render('purchase-orders/print', $this->printPayload->for($purchaseOrder));
    }

    /**
     * SCR-G12 Cetak Draft Konfirmasi (6.11b): HANYA bila Draft Konfirmasi sudah terbit, selain itu 404 (belum ada yang dicetak).
     * Wewenang di rute: `can:print` (`maintenance.view`, UI Blueprint SCR-G12). Isinya daftar putih {@see ConfirmationPrintPayload}.
     */
    public function confirmationPrint(PurchaseOrder $purchaseOrder): Response
    {
        abort_unless($purchaseOrder->confirmation_issued_at !== null, 404);

        $purchaseOrder->load(['mitra', 'items.asset.item', 'items.asset.location']);

        return Inertia::render('purchase-orders/confirmation-print', $this->confirmationPrint->for($purchaseOrder));
    }

    /**
     * Form Buat Draft (jenis di URL). `?ids[]=` datang dari pilih-banyak Rekomendasi; `?asset_q=` hanya dibaca
     * prop `asset_candidates` pada partial reload kotak cari.
     */
    public function create(Request $request, string $type): Response
    {
        $ids = $request->query('ids');

        return Inertia::render('purchase-orders/form', $this->form->forCreate(
            $request->user(),
            PurchaseOrderType::from($type),
            is_array($ids) ? array_values(array_filter($ids, 'is_string')) : [],
            $this->assetQuery($request),
        ));
    }

    /**
     * Form Ubah Draft. PO yang sudah bukan Draft isinya membeku (G-195): dialihkan 303 ke Detail PO dengan toast info.
     */
    public function edit(Request $request, PurchaseOrder $purchaseOrder): Response|RedirectResponse
    {
        if ($purchaseOrder->status !== PurchaseOrderStatus::Draft) {
            Inertia::flash('toast', ['type' => 'info', 'message' => __('ui.purchase_order.flash.not_draft')]);

            return redirect()->route('purchase-orders.show', $purchaseOrder, 303);
        }

        return Inertia::render('purchase-orders/form', $this->form->forEdit($request->user(), $purchaseOrder, $this->assetQuery($request)));
    }

    protected function assetQuery(Request $request): ?string
    {
        $query = $request->query('asset_q');

        return is_string($query) ? $query : null;
    }
}
