import { Head, Link, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { KeyboardEvent } from 'react';
import AssetController from '@/actions/App/Http/Controllers/Assets/AssetController';
import PurchaseOrderScreenController from '@/actions/App/Http/Controllers/PurchaseOrders/PurchaseOrderScreenController';
import { PoCrosscheckPanel } from '@/components/purchase-orders/crosscheck/po-crosscheck-panel';
import { PoPaymentsPanel } from '@/components/purchase-orders/payments/po-payments-panel';
import { PoDocumentsPanel } from '@/components/purchase-orders/po-documents-panel';
import { initialTab } from '@/components/purchase-orders/initial-tab';
import { PoHeaderActions } from '@/components/purchase-orders/po-header-actions';
import type {
    PoDetailItem,
    PoDetailProps,
} from '@/components/purchase-orders/types';
import { PoStatusProposalsPanel } from '@/components/purchase-orders/status-proposals/po-status-proposals-panel';
import { PoWorkSessionsPanel } from '@/components/purchase-orders/work-sessions/po-work-sessions-panel';
import { TabStrip } from '@/components/tab-strip';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import {
    formatCalendarDate,
    formatDateTimeWib,
    formatRupiahExact,
} from '@/lib/format';
import { useTranslation } from '@/lib/translations';

type Item = PoDetailItem;

/**
 * SCR-G06 Detail PO (`purchase-orders.show`), checkpoint 6.5b dan 6.6b. Header (nomor, jenis, Mitra, status teks,
 * nilai) dengan aksi `PoHeaderActions` (Ubah Draft, Cetak, Unggah ber-TTD, Batalkan; satu cabang desktop/ponsel),
 * panel penegas netral tentang perpindahan status otomatis (DA-10), panel info pembatalan di atas tab bila PO
 * dibatalkan (DA-6b-2: alasan dan waktu, tanpa pelaku), lima tab (DA-2): Daftar Aset berisi, Dokumen memuat unduh
 * penawaran dan scan bertanda tangan (`PoDocumentsPanel`), Sesi Kerja (6.7c, `PoWorkSessionsPanel`, tab hanya terkirim bagi
 * pemegang kapabilitas sesi), Usulan Status (6.9c, `PoStatusProposalsPanel`; label tab memuat `pending_proposal_count`
 * dari server), Pembayaran placeholder. Semua nilai uang dari string server.
 */
export default function PurchaseOrdersShow({
    purchase_order: order,
    items,
    tabs,
    can,
    update_draft_blocked_reason: editBlockedReason,
    issue_blocked_reason: issueBlockedReason,
    issue_limits: issueLimits,
    cancellation,
    work_sessions: workSessions,
    open_work_session: openWorkSession,
    open_blocked_reason: openBlockedReason,
    status_proposals: statusProposals,
    pending_proposal_count: pendingProposalCount,
    crosscheck,
    complete_blocked_reason: completeBlockedReason,
    confirmation,
    confirmation_limits: confirmationLimits,
    closing_schedules: closingSchedules = null,
    payments,
}: PoDetailProps) {
    const t = useTranslation();
    // `?tab=` hanya untuk MASUK (DA-6.10-15): dibaca sekali saat dipasang; mengklik tab tidak menyentuh alamat.
    const { url } = usePage();
    const [tab, setTab] = useState(() => initialTab(url, tabs));
    const tabRefs = useRef<Record<string, HTMLButtonElement | null>>({});

    // Pola tab WAI-ARIA: panah kiri/kanan, Home, dan End memindahkan tab aktif.
    const onTabKeyDown = (event: KeyboardEvent, index: number) => {
        const last = tabs.length - 1;
        const target =
            event.key === 'ArrowRight'
                ? (index + 1) % tabs.length
                : event.key === 'ArrowLeft'
                  ? (index - 1 + tabs.length) % tabs.length
                  : event.key === 'Home'
                    ? 0
                    : event.key === 'End'
                      ? last
                      : null;

        if (target === null) {
            return;
        }

        event.preventDefault();
        setTab(tabs[target]);
        tabRefs.current[tabs[target]]?.focus();
    };

    return (
        <>
            <Head
                title={`${order.po_number} · ${t('purchase_order.list.title')}`}
            />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <Link
                    href={PurchaseOrderScreenController.index()}
                    className="text-foreground text-[13px] underline-offset-2 hover:underline"
                >
                    {t('purchase_order.detail.back')}
                </Link>

                <div className="flex flex-wrap items-start justify-between gap-x-4 gap-y-2">
                    <div className="grid min-w-0 gap-1">
                        <p className="font-mono text-xs break-all">
                            {order.po_number}
                        </p>
                        <h1 className="text-h5 text-foreground font-extrabold">
                            {order.mitra.name}
                        </h1>
                        <dl className="text-foreground grid gap-0.5 text-[13px]">
                            <div className="flex gap-1.5">
                                <dt className="text-foreground/70">
                                    {t('purchase_order.detail.type')}:
                                </dt>
                                <dd>
                                    {t(`purchase_order.type.${order.po_type}`)}
                                </dd>
                            </div>
                            <div className="flex gap-1.5">
                                <dt className="text-foreground/70">
                                    {t('purchase_order.detail.status')}:
                                </dt>
                                <dd>
                                    {t(`purchase_order.status.${order.status}`)}
                                </dd>
                            </div>
                            {order.payment_status !== undefined && (
                                <div className="flex gap-1.5">
                                    <dt className="text-foreground/70">
                                        {t(
                                            'purchase_order.detail.payment_status',
                                        )}
                                        :
                                    </dt>
                                    <dd>
                                        {order.payment_status === null
                                            ? t(
                                                  'purchase_order_payment.status.none',
                                              )
                                            : t(
                                                  `purchase_order_payment.status.${order.payment_status}`,
                                              )}
                                    </dd>
                                </div>
                            )}
                            <div className="flex gap-1.5">
                                <dt className="text-foreground/70">
                                    {t('purchase_order.detail.subject')}:
                                </dt>
                                <dd>
                                    {order.subject ??
                                        t('purchase_order.detail.empty_value')}
                                </dd>
                            </div>
                            <div className="flex gap-1.5">
                                <dt className="text-foreground/70">
                                    {t('purchase_order.detail.plan')}:
                                </dt>
                                <dd>
                                    {order.planned_start_date !== null &&
                                    order.planned_end_date !== null
                                        ? t(
                                              'purchase_order.detail.plan_range',
                                              {
                                                  start: formatCalendarDate(
                                                      order.planned_start_date,
                                                  ),
                                                  end: formatCalendarDate(
                                                      order.planned_end_date,
                                                  ),
                                              },
                                          )
                                        : t(
                                              'purchase_order.detail.empty_value',
                                          )}
                                </dd>
                            </div>
                            <div className="flex gap-1.5">
                                <dt className="text-foreground/70">
                                    {t('purchase_order.detail.value')}:
                                </dt>
                                <dd className="font-bold">
                                    {formatRupiahExact(order.total_value)}
                                </dd>
                            </div>
                        </dl>
                    </div>

                    <PoHeaderActions
                        order={order}
                        assetCount={items.length}
                        can={can}
                        updateDraftBlockedReason={editBlockedReason}
                        issueBlockedReason={issueBlockedReason}
                        issueLimits={issueLimits}
                        openWorkSession={openWorkSession}
                        pendingProposalCount={pendingProposalCount}
                        paidTotal={payments?.paid_total ?? null}
                        completeBlockedReason={completeBlockedReason}
                        confirmationLimits={confirmationLimits}
                        closingSchedules={closingSchedules}
                    />
                </div>

                <p
                    role="note"
                    className="bg-surface text-foreground px-3 py-2.5 text-[13px]"
                >
                    {t('purchase_order.detail.status_note')}
                </p>

                {cancellation !== null && (
                    <section
                        aria-labelledby="po-cancellation-title"
                        className="bg-surface text-foreground grid gap-1 px-3 py-2.5 text-[13px]"
                    >
                        <h2
                            id="po-cancellation-title"
                            className="font-extrabold"
                        >
                            {t('purchase_order.detail.cancellation.title')}
                        </h2>
                        {cancellation.reason !== null && (
                            <p className="whitespace-pre-line">
                                {t(
                                    'purchase_order.detail.cancellation.reason',
                                    {
                                        reason: cancellation.reason,
                                    },
                                )}
                            </p>
                        )}
                        <p className="text-foreground/70 text-xs">
                            {t(
                                'purchase_order.detail.cancellation.cancelled_at',
                                {
                                    at: formatDateTimeWib(
                                        cancellation.cancelled_at,
                                    ),
                                },
                            )}
                        </p>
                    </section>
                )}

                {order.problem_description !== null && (
                    <div className="text-foreground grid gap-0.5 text-[13px]">
                        <p className="text-foreground/70 text-xs">
                            {t('purchase_order.detail.problem')}
                        </p>
                        <p className="whitespace-pre-line">
                            {order.problem_description}
                        </p>
                    </div>
                )}

                {order.note !== null && (
                    <div className="text-foreground grid gap-0.5 text-[13px]">
                        <p className="text-foreground/70 text-xs">
                            {t('purchase_order.detail.note')}
                        </p>
                        <p className="whitespace-pre-line">{order.note}</p>
                    </div>
                )}

                <TabStrip
                    activeValue={tab}
                    aria-label={t('purchase_order.detail.tabs_label')}
                    className="gap-1"
                >
                    {tabs.map((value, index) => (
                        <button
                            key={value}
                            ref={(element) => {
                                tabRefs.current[value] = element;
                            }}
                            id={`po-tab-${value}`}
                            type="button"
                            role="tab"
                            aria-selected={tab === value}
                            aria-controls="po-tabpanel"
                            tabIndex={tab === value ? 0 : -1}
                            onClick={() => setTab(value)}
                            onKeyDown={(event) => onTabKeyDown(event, index)}
                            className={
                                tab === value
                                    ? 'text-foreground border-foreground min-h-11 shrink-0 border-b-2 px-3 py-2 text-[13px] font-bold whitespace-nowrap focus-visible:-outline-offset-2'
                                    : 'text-foreground/70 min-h-11 shrink-0 px-3 py-2 text-[13px] whitespace-nowrap focus-visible:-outline-offset-2'
                            }
                        >
                            {value === 'status_proposals' &&
                            pendingProposalCount !== null &&
                            pendingProposalCount > 0
                                ? t('purchase_order.detail.tab_with_count', {
                                      label: t(
                                          `purchase_order.detail.tabs.${value}`,
                                      ),
                                      count: pendingProposalCount,
                                  })
                                : t(`purchase_order.detail.tabs.${value}`)}
                        </button>
                    ))}
                </TabStrip>

                <div
                    id="po-tabpanel"
                    role="tabpanel"
                    aria-labelledby={`po-tab-${tab}`}
                    className="grid gap-3"
                >
                    {tab === 'assets' && (
                        <ItemsTable
                            items={items}
                            canViewAsset={can.view_asset}
                        />
                    )}

                    {tab === 'documents' && (
                        <PoDocumentsPanel
                            order={order}
                            canViewDocuments={can.view_documents}
                            confirmation={confirmation}
                        />
                    )}

                    {tab === 'work_sessions' && workSessions !== null && (
                        <PoWorkSessionsPanel
                            order={{ id: order.id, po_number: order.po_number }}
                            sessions={workSessions}
                            openBlockedReason={openBlockedReason}
                        />
                    )}

                    {tab === 'status_proposals' && statusProposals !== null && (
                        <PoStatusProposalsPanel
                            order={{ id: order.id }}
                            proposals={statusProposals}
                            pendingCount={pendingProposalCount}
                            canViewAsset={can.view_asset}
                        />
                    )}

                    {tab === 'crosscheck' && crosscheck !== null && (
                        <PoCrosscheckPanel
                            order={{
                                id: order.id,
                                po_number: order.po_number,
                                revision: order.revision,
                                status: order.status,
                                mitra: order.mitra.name,
                            }}
                            assetCount={items.length}
                            crosscheck={crosscheck}
                            canComplete={can.complete}
                            completeBlockedReason={completeBlockedReason}
                        />
                    )}

                    {tab === 'payments' && payments !== null && (
                        <PoPaymentsPanel
                            order={{ id: order.id, po_number: order.po_number }}
                            payments={payments}
                        />
                    )}
                </div>
            </div>
        </>
    );
}

function ItemsTable({
    items,
    canViewAsset,
}: {
    items: Item[];
    canViewAsset: boolean;
}) {
    const t = useTranslation();

    if (items.length === 0) {
        return (
            <p className="text-foreground text-sm">
                {t('purchase_order.detail.assets_empty')}
            </p>
        );
    }

    const assetCell = (item: Item) =>
        canViewAsset ? (
            <Link
                href={AssetController.show(item.asset.id)}
                className="font-mono text-xs font-bold underline underline-offset-2"
            >
                {item.asset.asset_number}
            </Link>
        ) : (
            <span className="font-mono text-xs">{item.asset.asset_number}</span>
        );

    return (
        <>
            <div className="hidden md:block">
                <Table>
                    <caption className="sr-only">
                        {t('purchase_order.detail.assets_caption')}
                    </caption>
                    <TableHeader>
                        <TableRow>
                            <TableHead>
                                {t('purchase_order.detail.columns.asset')}
                            </TableHead>
                            <TableHead>
                                {t('purchase_order.detail.columns.room')}
                            </TableHead>
                            <TableHead className="text-right">
                                {t('purchase_order.detail.columns.unit_price')}
                            </TableHead>
                            <TableHead className="text-right">
                                {t('purchase_order.detail.columns.quantity')}
                            </TableHead>
                            <TableHead className="text-right">
                                {t('purchase_order.detail.columns.total')}
                            </TableHead>
                            <TableHead>
                                {t('purchase_order.detail.columns.note')}
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {items.map((item) => (
                            <TableRow key={item.asset.id}>
                                <TableCell>
                                    {assetCell(item)}
                                    <span className="block text-sm">
                                        {item.asset.name}
                                    </span>
                                </TableCell>
                                <TableCell>{item.asset.room}</TableCell>
                                <TableCell className="text-right whitespace-nowrap">
                                    {formatRupiahExact(item.unit_price)}
                                </TableCell>
                                <TableCell className="text-right">
                                    {item.quantity}
                                </TableCell>
                                <TableCell className="text-right whitespace-nowrap">
                                    {formatRupiahExact(item.total_price)}
                                </TableCell>
                                <TableCell>{item.note ?? ''}</TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>

            <ul className="grid gap-3 md:hidden">
                {items.map((item) => (
                    <li
                        key={item.asset.id}
                        className="border-divider grid gap-1 border-b pb-2.5"
                    >
                        <p>
                            {assetCell(item)}
                            <span className="block text-sm">
                                {item.asset.name}
                            </span>
                        </p>
                        <p className="text-foreground text-[13px]">
                            {item.asset.room}
                        </p>
                        <p className="text-foreground/70 text-xs">
                            {formatRupiahExact(item.unit_price)} ×{' '}
                            {item.quantity} ={' '}
                            {formatRupiahExact(item.total_price)}
                        </p>
                        {item.note !== null && (
                            <p className="text-foreground text-xs">
                                {item.note}
                            </p>
                        )}
                    </li>
                ))}
            </ul>
        </>
    );
}

PurchaseOrdersShow.layout = (props: { purchase_order: { id: string } }) => ({
    breadcrumbs: [
        {
            titleKey: 'purchase_order.list.title',
            href: PurchaseOrderScreenController.index(),
        },
        {
            titleKey: 'purchase_order.detail.breadcrumb',
            href: PurchaseOrderScreenController.show(props.purchase_order.id),
        },
    ],
});
