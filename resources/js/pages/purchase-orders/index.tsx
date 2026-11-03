import { Head, Link, router } from '@inertiajs/react';
import PurchaseOrderScreenController from '@/actions/App/Http/Controllers/PurchaseOrders/PurchaseOrderScreenController';
import {
    DeferredList,
    OutOfRangeNotice,
    useRememberListRows,
} from '@/components/deferred-list';
import { PaginationBar } from '@/components/pagination-bar';
import { PurchaseOrderTable } from '@/components/purchase-orders/po-table';
import type { PurchaseOrderRow } from '@/components/purchase-orders/po-table';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/lib/translations';

type Filters = { status?: string; type?: string; year?: string | number };

type PurchaseOrdersProp = {
    data: PurchaseOrderRow[];
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
    prev_url: string | null;
    next_url: string | null;
};

type Props = {
    /** Tertunda (G-191): undefined sampai permintaan kedua selesai; dibungkus `<Deferred>`. */
    purchase_orders?: PurchaseOrdersProp;
    filters: Filters;
    year_options: number[];
    /** Wewenang membuat Draft (`PurchaseOrderPolicy::create`): tombol Buat PO Rutin dan Insidental. */
    can: { create: boolean };
};

const STATUSES = [
    'draft',
    'terbit',
    'dalam_pengerjaan',
    'selesai',
    'ditutup',
    'dibatalkan',
];
const TYPES = ['rutin', 'insidental'];

const selectClass =
    'border-input bg-background h-9 w-full rounded-md border px-2 text-sm';

function FilterSelect({
    id,
    label,
    value,
    all,
    options,
    onChange,
}: {
    id: string;
    label: string;
    value: string;
    all: string;
    options: { id: string; label: string }[];
    onChange: (value: string) => void;
}) {
    return (
        <div className="grid gap-1.5">
            <Label htmlFor={id}>{label}</Label>
            <select
                id={id}
                className={selectClass}
                value={value}
                onChange={(event) => onChange(event.target.value)}
            >
                <option value="">{all}</option>
                {options.map((option) => (
                    <option key={option.id} value={option.id}>
                        {option.label}
                    </option>
                ))}
            </select>
        </div>
    );
}

/**
 * SCR-G03 Daftar PO (`purchase-orders.index`), checkpoint 6.5b. Pola ST-P1: baris dimuat tertunda dan semua yang
 * membaca baris ada di dalam `<DeferredList>`. Filter status, jenis, dan periode (tahun nomor) dikirim lewat query
 * string; penyaringan dan paginasi di server. Nilai ditampilkan dari string server tanpa menghitung ulang.
 */
export default function PurchaseOrdersIndex({
    purchase_orders: purchaseOrders,
    filters,
    year_options: yearOptions,
    can,
}: Props) {
    const t = useTranslation();
    const hasFilter = Object.values(filters).some((value) => Boolean(value));

    const visit = (next: Filters) => {
        const params = Object.fromEntries(
            Object.entries(next).filter(([, value]) => value),
        );

        router.get(PurchaseOrderScreenController.index().url, params, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const change = (patch: Filters) => visit({ ...filters, ...patch });

    return (
        <>
            <Head title={t('purchase_order.list.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-start justify-between gap-x-4 gap-y-3">
                    <div className="grid gap-1">
                        <h1 className="text-h5 text-foreground font-extrabold">
                            {t('purchase_order.list.title')}
                        </h1>
                        <p className="text-foreground text-[13px]">
                            {t('purchase_order.list.subtitle')}
                        </p>
                    </div>

                    {/* Hanya bagi yang berwenang membuat Draft (`PurchaseOrderPolicy::create`). */}
                    {can.create && (
                        <div className="flex flex-wrap gap-2">
                            <Button
                                asChild
                                className="min-h-11 md:h-9 md:min-h-0"
                            >
                                <Link
                                    href={PurchaseOrderScreenController.create(
                                        'rutin',
                                    )}
                                >
                                    {t('purchase_order.list.create_routine')}
                                </Link>
                            </Button>
                            <Button
                                asChild
                                variant="outline"
                                className="min-h-11 md:h-9 md:min-h-0"
                            >
                                <Link
                                    href={PurchaseOrderScreenController.create(
                                        'insidental',
                                    )}
                                >
                                    {t('purchase_order.list.create_incidental')}
                                </Link>
                            </Button>
                        </div>
                    )}
                </div>

                <div className="border-divider grid gap-3 border p-3 sm:grid-cols-2 lg:grid-cols-4">
                    <FilterSelect
                        id="po-filter-status"
                        label={t('purchase_order.list.filters.status')}
                        value={filters.status ?? ''}
                        all={t('purchase_order.list.filters.all')}
                        options={STATUSES.map((id) => ({
                            id,
                            label: t(`purchase_order.status.${id}`),
                        }))}
                        onChange={(value) => change({ status: value })}
                    />
                    <FilterSelect
                        id="po-filter-type"
                        label={t('purchase_order.list.filters.type')}
                        value={filters.type ?? ''}
                        all={t('purchase_order.list.filters.all')}
                        options={TYPES.map((id) => ({
                            id,
                            label: t(`purchase_order.type.${id}`),
                        }))}
                        onChange={(value) => change({ type: value })}
                    />
                    <FilterSelect
                        id="po-filter-year"
                        label={t('purchase_order.list.filters.year')}
                        value={filters.year ? String(filters.year) : ''}
                        all={t('purchase_order.list.filters.all')}
                        options={yearOptions.map((year) => ({
                            id: String(year),
                            label: String(year),
                        }))}
                        onChange={(value) => change({ year: value })}
                    />
                    {hasFilter && (
                        <div className="flex items-end">
                            <Button
                                type="button"
                                variant="outline"
                                className="min-h-11 md:h-9 md:min-h-0"
                                onClick={() => visit({})}
                            >
                                {t('purchase_order.list.filters.reset')}
                            </Button>
                        </div>
                    )}
                </div>

                {/* Baris dimuat tertunda (G-191): semua yang membaca prop ada di dalam. */}
                <DeferredList data="purchase_orders">
                    <PurchaseOrderList
                        prop={purchaseOrders}
                        hasFilter={hasFilter}
                        canCreate={can.create}
                        onReset={() => visit({})}
                    />
                </DeferredList>
            </div>
        </>
    );
}

/** Tabel, paginasi, dan dua keadaan kosong; hanya dirender setelah prop baris tiba. */
function PurchaseOrderList({
    prop,
    hasFilter,
    canCreate,
    onReset,
}: {
    prop: PurchaseOrdersProp | undefined;
    hasFilter: boolean;
    canCreate: boolean;
    onReset: () => void;
}) {
    const t = useTranslation();
    useRememberListRows('purchase_orders', prop?.data.length ?? 0);

    if (prop === undefined) {
        return null;
    }

    const pagination = (
        <PaginationBar
            rangeText={t('purchase_order.list.range', {
                from: prop.from ?? 0,
                to: prop.to ?? 0,
                total: prop.total,
            })}
            pageText={t('purchase_order.list.page', {
                page: prop.current_page,
                last: prop.last_page,
            })}
            prevHref={prop.prev_url}
            nextHref={prop.next_url}
            prevLabel={t('purchase_order.list.previous')}
            nextLabel={t('purchase_order.list.next')}
            navLabel={t('purchase_order.list.nav')}
            preserveScroll
        />
    );

    if (prop.data.length === 0 && prop.total > 0) {
        return (
            <>
                <OutOfRangeNotice />
                {pagination}
            </>
        );
    }

    if (prop.data.length === 0 && hasFilter) {
        return (
            <div className="grid justify-items-center gap-3 py-8 text-center">
                <h2 className="text-foreground text-sm font-bold">
                    {t('purchase_order.list.empty.filtered_title')}
                </h2>
                <p className="text-foreground max-w-prose text-sm">
                    {t('purchase_order.list.empty.filtered_body')}
                </p>
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11"
                    onClick={onReset}
                >
                    {t('purchase_order.list.filters.reset')}
                </Button>
            </div>
        );
    }

    if (prop.data.length === 0) {
        return (
            <div className="grid justify-items-center gap-3 py-8 text-center">
                <h2 className="text-foreground text-sm font-bold">
                    {t('purchase_order.list.empty.none_title')}
                </h2>
                <p className="text-foreground max-w-prose text-sm">
                    {canCreate
                        ? t('purchase_order.list.empty.none_body_can')
                        : t('purchase_order.list.empty.none_body')}
                </p>
            </div>
        );
    }

    return (
        <>
            <PurchaseOrderTable rows={prop.data} />
            {pagination}
        </>
    );
}

PurchaseOrdersIndex.layout = {
    breadcrumbs: [
        {
            titleKey: 'purchase_order.list.title',
            href: PurchaseOrderScreenController.index(),
        },
    ],
};
