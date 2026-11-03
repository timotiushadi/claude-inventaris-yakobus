import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import AssetController from '@/actions/App/Http/Controllers/Assets/AssetController';
import MaintenanceRecommendationController from '@/actions/App/Http/Controllers/Maintenance/MaintenanceRecommendationController';
import PurchaseOrderScreenController from '@/actions/App/Http/Controllers/PurchaseOrders/PurchaseOrderScreenController';
import {
    DeferredList,
    OutOfRangeNotice,
    useRememberListRows,
} from '@/components/deferred-list';
import { RecommendationTable } from '@/components/maintenance/recommendation-table';
import type {
    RecommendationRow,
    RecommendationSelection,
} from '@/components/maintenance/recommendation-table';
import { PaginationBar } from '@/components/pagination-bar';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/lib/translations';

type PartProp = {
    data: RecommendationRow[];
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
    prev_url: string | null;
    next_url: string | null;
};

type Props = {
    /** Tertunda (G-191): undefined sampai permintaan kedua selesai. */
    due_this_month?: PartProp;
    overdue?: PartProp;
    can: { view_asset: boolean; create_po: boolean };
};

type Part = 'month' | 'overdue';

/**
 * Batas aset per PO. Server tetap menegakkannya (`PurchaseOrderRules::MAX_ITEMS`, dan form memotong
 * `?ids[]=`); angka ini hanya menahan pilihan di layar.
 */
const MAX_PO_ITEMS = 100;

/**
 * SCR-G01 Rekomendasi Pemeliharaan Rutin (`maintenance.recommendations.index`), checkpoint 6.4b.
 * Layar baca: dua bagian (Bulan Berjalan, Terlewat Jadwal), masing-masing dimuat tertunda dengan
 * paginasi sendiri. Halaman hanya MENAMPILKAN keadaan dari server (`MaintenanceDueTiming`, 6.4a);
 * tidak ada perhitungan tanggal di klien. Aset tanpa jadwal tidak pernah muncul.
 *
 * 6.5b: bagi yang berwenang membuat PO (`can.create_po`) tiap baris punya kotak centang dan ada bar aksi
 * "Buat PO Rutin" (tautan ke form dengan `?ids[]=`). Pilihan hanya berlaku untuk baris yang SEDANG dimuat
 * (kedua bagian, halaman berjalan, maksimal 100; tanpa keranjang lintas halaman): id yang tidak lagi dimuat
 * dibuang dari pilihan. Aset dalam PO aktif tidak dapat dipilih.
 */
export default function MaintenanceRecommendations({
    due_this_month: dueThisMonth,
    overdue,
    can,
}: Props) {
    const t = useTranslation();
    const [picked, setPicked] = useState<ReadonlySet<string>>(new Set());

    // Baris yang sedang dimuat dan boleh dipilih (bukan dalam PO aktif); pilihan lain dibuang.
    const loaded = new Set(
        [...(dueThisMonth?.data ?? []), ...(overdue?.data ?? [])]
            .filter((row) => !row.asset.in_active_purchase_order)
            .map((row) => row.asset.id),
    );
    const selected = new Set([...picked].filter((id) => loaded.has(id)));
    const selection: RecommendationSelection = {
        enabled: can.create_po,
        selected,
        atLimit: selected.size >= MAX_PO_ITEMS,
        maxItems: MAX_PO_ITEMS,
        onToggle: (assetId) => {
            const next = new Set(selected);

            if (next.has(assetId)) {
                next.delete(assetId);
            } else if (next.size < MAX_PO_ITEMS) {
                next.add(assetId);
            }

            setPicked(next);
        },
    };

    return (
        <>
            <Head title={t('maintenance_recommendation.title')} />

            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <div className="grid gap-1">
                    <h1 className="text-h5 text-foreground font-extrabold">
                        {t('maintenance_recommendation.title')}
                    </h1>
                    <p className="text-foreground text-[13px]">
                        {t('maintenance_recommendation.subtitle')}
                    </p>
                </div>

                <p
                    role="note"
                    className="bg-surface text-foreground px-3 py-2.5 text-[13px]"
                >
                    {t('maintenance_recommendation.intro')}
                </p>

                {can.create_po && (
                    <div
                        role="region"
                        aria-label={t(
                            'maintenance_recommendation.action_bar_label',
                        )}
                        className="bg-surface flex flex-wrap items-center justify-between gap-3 px-3 py-2.5"
                    >
                        <p
                            role="status"
                            aria-live="polite"
                            className="text-foreground text-[13px]"
                        >
                            {selected.size === 0
                                ? t('maintenance_recommendation.select_hint')
                                : t(
                                      'maintenance_recommendation.selected_count',
                                      {
                                          count: selected.size,
                                          max: MAX_PO_ITEMS,
                                      },
                                  )}
                        </p>
                        {selected.size > 0 ? (
                            <Button asChild className="min-h-11">
                                <Link
                                    href={PurchaseOrderScreenController.create(
                                        'rutin',
                                        { query: { ids: [...selected] } },
                                    )}
                                >
                                    {t('maintenance_recommendation.create_po')}
                                </Link>
                            </Button>
                        ) : (
                            <Button
                                type="button"
                                aria-disabled="true"
                                onClick={(event) => event.preventDefault()}
                                className="min-h-11 aria-disabled:opacity-45"
                            >
                                {t('maintenance_recommendation.create_po')}
                            </Button>
                        )}
                    </div>
                )}

                <PartSection
                    part="month"
                    data="due_this_month"
                    prop={dueThisMonth}
                    canViewAsset={can.view_asset}
                    selection={selection}
                />
                <PartSection
                    part="overdue"
                    data="overdue"
                    prop={overdue}
                    canViewAsset={can.view_asset}
                    selection={selection}
                />
            </div>
        </>
    );
}

function PartSection({
    part,
    data,
    prop,
    canViewAsset,
    selection,
}: {
    part: Part;
    data: string;
    prop: PartProp | undefined;
    canViewAsset: boolean;
    selection: RecommendationSelection;
}) {
    const t = useTranslation();
    const headingId = `recommendation-${part}-heading`;

    return (
        <section aria-labelledby={headingId} className="grid gap-3">
            <div className="grid gap-0.5">
                <h2
                    id={headingId}
                    className="text-foreground text-[17px] font-bold"
                >
                    {t(`maintenance_recommendation.sections.${part}`)}
                </h2>
                <p className="text-foreground/70 text-xs">
                    {t(`maintenance_recommendation.sections.${part}_hint`)}
                </p>
            </div>

            {/* Baris dimuat tertunda (G-191): semua yang membaca prop ada di dalam. */}
            <DeferredList data={data}>
                <PartList
                    part={part}
                    listKey={data}
                    prop={prop}
                    canViewAsset={canViewAsset}
                    selection={selection}
                />
            </DeferredList>
        </section>
    );
}

/** Tabel, paginasi, dan keadaan kosong (ST-P1); hanya dirender setelah prop bagian tiba. */
function PartList({
    part,
    listKey,
    prop,
    canViewAsset,
    selection,
}: {
    part: Part;
    listKey: string;
    prop: PartProp | undefined;
    canViewAsset: boolean;
    selection: RecommendationSelection;
}) {
    const t = useTranslation();
    useRememberListRows(listKey, prop?.data.length ?? 0);

    if (prop === undefined) {
        return null;
    }

    const pagination = (
        <PaginationBar
            rangeText={t('maintenance_recommendation.range', {
                from: prop.from ?? 0,
                to: prop.to ?? 0,
                total: prop.total,
            })}
            pageText={t('maintenance_recommendation.page', {
                page: prop.current_page,
                last: prop.last_page,
            })}
            prevHref={prop.prev_url}
            nextHref={prop.next_url}
            prevLabel={t('maintenance_recommendation.previous')}
            nextLabel={t('maintenance_recommendation.next')}
            navLabel={t(`maintenance_recommendation.nav_${part}`)}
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

    if (prop.data.length === 0) {
        return (
            <div className="grid justify-items-center gap-3 py-8 text-center">
                <h3 className="text-foreground text-sm font-bold">
                    {t(`maintenance_recommendation.empty.${part}_title`)}
                </h3>
                <p className="text-foreground max-w-prose text-sm">
                    {t(`maintenance_recommendation.empty.${part}_body`)}
                </p>
                <Button asChild variant="outline" className="min-h-11">
                    <Link href={AssetController.index()}>
                        {t('maintenance_recommendation.empty.assets_link')}
                    </Link>
                </Button>
            </div>
        );
    }

    return (
        <>
            <RecommendationTable
                rows={prop.data}
                selection={selection}
                canViewAsset={canViewAsset}
                caption={t(`maintenance_recommendation.captions.${part}`)}
            />
            {pagination}
        </>
    );
}

MaintenanceRecommendations.layout = {
    breadcrumbs: [
        {
            titleKey: 'maintenance_recommendation.title',
            href: MaintenanceRecommendationController.index(),
        },
    ],
};
