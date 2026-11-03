import { Head, Link } from '@inertiajs/react';
import { useId, useRef, useState } from 'react';
import type { KeyboardEvent } from 'react';
import AssetController from '@/actions/App/Http/Controllers/Assets/AssetController';
import PurchaseOrderScreenController from '@/actions/App/Http/Controllers/PurchaseOrders/PurchaseOrderScreenController';
import { TabStrip } from '@/components/tab-strip';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatRupiahExact } from '@/lib/format';
import { useTranslation } from '@/lib/translations';

type PurchaseOrderDetail = {
    id: string;
    po_number: string;
    po_type: string;
    status: string;
    revision: number;
    mitra: { name: string };
    problem_description: string | null;
    note: string | null;
    has_offer: boolean;
    /** String desimal dari server; tidak pernah diubah ke angka di klien. */
    total_value: string;
    created_at: string | null;
};

type Item = {
    asset: { id: string; asset_number: string; name: string; room: string };
    unit_price: string;
    quantity: number;
    total_price: string;
    note: string | null;
};

type Props = {
    purchase_order: PurchaseOrderDetail;
    items: Item[];
    /** Tab yang boleh dilihat (DA-2); Pembayaran hanya bagi pemegang `po.payment.view`. */
    tabs: string[];
    can: { update_draft: boolean; view_asset: boolean };
    /** Alasan "Ubah Draft" nonaktif (PO bukan Draft); null bila tidak berlaku. */
    update_draft_blocked_reason: string | null;
};

const PLACEHOLDER_TABS = ['work_sessions', 'status_proposals', 'payments'];

/**
 * SCR-G06 Detail PO (`purchase-orders.show`), checkpoint 6.5b. Layar baca: header (nomor, jenis, Mitra, status
 * teks, nilai), panel penegas netral tentang perpindahan status otomatis (DA-10), lima tab (DA-2): Daftar Aset
 * berisi, Dokumen hanya menandai ada-tidaknya berkas penawaran (unduh = 6.6), tab lain placeholder. Tombol Cetak PO,
 * Unggah ber-TTD, dan Batalkan PO TIDAK dirender (6.6). Semua nilai uang dari string server.
 */
export default function PurchaseOrdersShow({
    purchase_order: order,
    items,
    tabs,
    can,
    update_draft_blocked_reason: editBlockedReason,
}: Props) {
    const t = useTranslation();
    const [tab, setTab] = useState(tabs[0] ?? 'assets');
    const tabRefs = useRef<Record<string, HTMLButtonElement | null>>({});
    const blockedId = useId();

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

                    {can.update_draft && (
                        <Button asChild className="h-11">
                            <Link
                                href={PurchaseOrderScreenController.edit(
                                    order.id,
                                )}
                            >
                                {t('purchase_order.detail.edit_draft')}
                            </Link>
                        </Button>
                    )}

                    {editBlockedReason !== null && (
                        <div className="grid max-w-64 justify-items-start gap-1">
                            <Button
                                type="button"
                                variant="outline"
                                aria-disabled="true"
                                aria-describedby={blockedId}
                                onClick={(event) => event.preventDefault()}
                                className="h-11 aria-disabled:opacity-45"
                            >
                                {t('purchase_order.detail.edit_draft')}
                            </Button>
                            <p
                                id={blockedId}
                                className="text-foreground text-xs"
                            >
                                {editBlockedReason}
                            </p>
                        </div>
                    )}
                </div>

                <p
                    role="note"
                    className="bg-surface text-foreground px-3 py-2.5 text-[13px]"
                >
                    {t('purchase_order.detail.status_note')}
                </p>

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
                            {t(`purchase_order.detail.tabs.${value}`)}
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
                        <div className="text-foreground grid gap-1 text-[13px]">
                            <p>
                                {order.has_offer
                                    ? t(
                                          'purchase_order.detail.documents.offer_stored',
                                      )
                                    : t(
                                          'purchase_order.detail.documents.offer_none',
                                      )}
                            </p>
                            <p className="text-foreground/70 text-xs">
                                {t('purchase_order.detail.documents.note')}
                            </p>
                        </div>
                    )}

                    {PLACEHOLDER_TABS.includes(tab) && (
                        <p className="bg-surface text-foreground px-3 py-2.5 text-[13px]">
                            {t(`purchase_order.detail.placeholder.${tab}`)}
                        </p>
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
