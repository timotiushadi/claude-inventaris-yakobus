import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowRightLeft,
    Printer,
    SlidersHorizontal,
    TriangleAlert,
    X,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import AssetController from '@/actions/App/Http/Controllers/Assets/AssetController';
import AssetDraftController from '@/actions/App/Http/Controllers/Assets/AssetDraftController';
import AssetStickerController from '@/actions/App/Http/Controllers/Assets/AssetStickerController';
import BulkTransferController from '@/actions/App/Http/Controllers/Movements/BulkTransferController';
import { AssetTable } from '@/components/assets/asset-table';
import type { AssetRow, SortColumn } from '@/components/assets/asset-table';
import {
    DeferredList,
    OutOfRangeNotice,
    useRememberListRows,
} from '@/components/deferred-list';
import { PaginationBar } from '@/components/pagination-bar';
import { Button } from '@/components/ui/button';
import { SearchField } from '@/components/search-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { SearchableSelect } from '@/components/ui/searchable-select';
import { useMoveCart } from '@/hooks/use-move-cart';
import { useTranslation } from '@/lib/translations';

type Option = { id: string; label: string };

type Filters = {
    q?: string;
    category?: string;
    subcategory?: string;
    item?: string;
    room?: string;
    division?: string;
    status?: string;
    source?: string;
    unit?: string;
    condition?: string;
    year_from?: string;
    year_to?: string;
    sort?: string;
    dir?: string;
};

type AssetsProp = {
    data: AssetRow[];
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
    assets?: AssetsProp;
    filters: Filters;
    options: {
        categories: {
            id: string;
            name: string;
            subcategories: {
                id: string;
                name: string;
                items: { id: string; name: string }[];
            }[];
        }[];
        rooms: Option[];
        divisions: Option[];
        statuses: Option[];
    };
    has_any_asset: boolean;
    draft_count: number | null;
    can: { create: boolean; print_sticker: boolean; move_bulk: boolean };
};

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
    options: Option[];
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
 * SCR-C01 Daftar Aset (`asset_list`), checkpoint 4.4a. Pola ST-P1.
 * Pencarian, filter, urutan, dan paginasi dijalankan di server
 * (`AssetListQuery`); halaman ini hanya mengirim parameter lewat query
 * string. Filter tersimpan di URL sehingga dapat dibagikan dan bertahan saat
 * halaman dimuat ulang. Pilih-banyak (per halaman) membuka bar aksi: Cetak
 * Stiker (`can.print_sticker`) dan Pindahkan Massal (`can.move_bulk`, 5.3):
 * pilihan ditambahkan ke keranjang (`useMoveCart`, lintas halaman) lalu
 * pengguna dibawa ke SCR-F03. Tombol Ekspor menyusul bersama fitur pemiliknya
 * dan tidak dirender sekarang.
 */
export default function AssetsIndex({
    assets,
    filters,
    options,
    has_any_asset: hasAnyAsset,
    draft_count: draftCount,
    can,
}: Props) {
    const t = useTranslation();
    const cart = useMoveCart();
    const [search, setSearch] = useState(filters.q ?? '');
    const [selected, setSelected] = useState<string[]>([]);
    const [yearFrom, setYearFrom] = useState(filters.year_from ?? '');
    const [yearTo, setYearTo] = useState(filters.year_to ?? '');
    // null = ikuti ada-tidaknya filter (terbuka bila ada filter); true/false = pilihan pengguna.
    const [filterPanel, setFilterPanel] = useState<boolean | null>(null);

    const sort = filters.sort ?? 'created';
    const dir: 'asc' | 'desc' = filters.dir === 'asc' ? 'asc' : 'desc';
    // Hanya filter sungguhan: urutan, halaman, dan kata cari (q) bukan filter,
    // jadi mencari saja tidak membuka panel dan tidak menambah penanda jumlah.
    const activeFilterCount = Object.entries(filters).filter(
        ([key, value]) =>
            !['sort', 'dir', 'page', 'q'].includes(key) && Boolean(value),
    ).length;
    const hasFilter = activeFilterCount > 0;
    const filtersOpen = filterPanel ?? hasFilter;

    const visit = (next: Filters) => {
        const params = Object.fromEntries(
            Object.entries(next).filter(([, value]) => value),
        );

        setSelected([]);
        router.get(AssetController.index().url, params, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const change = (patch: Filters) => visit({ ...filters, ...patch });

    const submitSearch = () => {
        change({ q: search.trim() });
    };

    const reset = () => {
        setSearch('');
        setYearFrom('');
        setYearTo('');
        setFilterPanel(null);
        visit({});
    };

    const onSort = (column: SortColumn) => {
        change({
            sort: column,
            dir: sort === column && dir === 'asc' ? 'desc' : 'asc',
        });
    };

    const category = options.categories.find(
        (item) => item.id === filters.category,
    );
    const subcategory = category?.subcategories.find(
        (item) => item.id === filters.subcategory,
    );

    const toggle = (id: string) =>
        setSelected((current) =>
            current.includes(id)
                ? current.filter((item) => item !== id)
                : [...current, id],
        );

    // Ids halaman diberikan anak (yang membaca baris); induk tidak pernah menyentuh `assets`.
    const togglePageIds = (ids: string[]) => {
        setSelected((current) =>
            ids.every((id) => current.includes(id))
                ? current.filter((id) => !ids.includes(id))
                : [...new Set([...current, ...ids])],
        );
    };

    const moveBulk = () => {
        const result = cart.add(selected);

        if (result.overflow > 0) {
            toast.info(
                t('asset_list.move_bulk_overflow', {
                    count: result.overflow,
                    max: cart.max,
                }),
            );
        }

        // Isi keranjang sesudah penambahan (urutan dan batas sama dengan `add`).
        const ids = [...new Set([...cart.ids, ...selected])].slice(0, cart.max);

        router.get(BulkTransferController.create().url, { ids });
    };

    const stickerUrl = `${AssetStickerController.index().url}?${selected
        .map((id) => `ids[]=${encodeURIComponent(id)}`)
        .join('&')}`;

    return (
        <>
            <Head title={t('asset_list.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h1 className="text-h5 text-foreground font-extrabold">
                        {t('asset_list.title')}
                    </h1>
                    {can.create && (
                        <Button asChild>
                            <Link href={AssetDraftController.create()}>
                                {t('asset_list.create')}
                            </Link>
                        </Button>
                    )}
                </div>

                {draftCount !== null && draftCount > 0 && (
                    <p
                        role="status"
                        className="border-warning-600 bg-warning-200 text-warning-800 dark:border-warning-500 dark:bg-warning-900 dark:text-warning-200 flex flex-wrap items-center gap-2 border-y-2 px-3 py-2.5 text-[13px]"
                    >
                        <TriangleAlert aria-hidden="true" className="size-4" />
                        {t('asset_list.draft_ribbon', { count: draftCount })}
                        <Link
                            href={AssetDraftController.index()}
                            className="font-bold underline"
                        >
                            {t('asset_list.draft_ribbon_link')}
                        </Link>
                    </p>
                )}

                {/* Satu baris: kolom pencarian (tombol cari = ikon di dalamnya)
                    dan pemicu panel Filter. */}
                <div className="flex items-center gap-2">
                    <SearchField
                        id="asset-search"
                        className="min-w-0 flex-1"
                        value={search}
                        maxLength={100}
                        label={t('asset_list.search_label')}
                        placeholder={t('asset_list.search')}
                        onChange={setSearch}
                        onSubmit={submitSearch}
                    />
                    <Button
                        type="button"
                        variant="outline"
                        className="h-11 shrink-0 md:h-9"
                        aria-expanded={filtersOpen}
                        aria-controls="asset-filter-panel"
                        onClick={() => setFilterPanel(!filtersOpen)}
                    >
                        <SlidersHorizontal aria-hidden="true" />
                        {hasFilter
                            ? t('asset_list.filters.title_active', {
                                  count: activeFilterCount,
                              })
                            : t('asset_list.filters.title')}
                    </Button>
                </div>

                <div
                    id="asset-filter-panel"
                    className="border-divider border p-3"
                    hidden={!filtersOpen}
                >
                    {hasFilter && (
                        <Button
                            type="button"
                            variant="outline"
                            className="mb-3 h-11 md:h-9"
                            onClick={reset}
                        >
                            {t('asset_list.filters.reset')}
                        </Button>
                    )}
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <FilterSelect
                            id="filter-category"
                            label={t('asset_list.filters.category')}
                            value={filters.category ?? ''}
                            all={t('asset_list.filters.all')}
                            options={options.categories.map((item) => ({
                                id: item.id,
                                label: item.name,
                            }))}
                            onChange={(value) =>
                                change({
                                    category: value,
                                    subcategory: '',
                                    item: '',
                                })
                            }
                        />
                        <FilterSelect
                            id="filter-subcategory"
                            label={t('asset_list.filters.subcategory')}
                            value={filters.subcategory ?? ''}
                            all={t('asset_list.filters.all')}
                            options={(category?.subcategories ?? []).map(
                                (item) => ({ id: item.id, label: item.name }),
                            )}
                            onChange={(value) =>
                                change({ subcategory: value, item: '' })
                            }
                        />
                        <FilterSelect
                            id="filter-item"
                            label={t('asset_list.filters.item')}
                            value={filters.item ?? ''}
                            all={t('asset_list.filters.all')}
                            options={(subcategory?.items ?? []).map((item) => ({
                                id: item.id,
                                label: item.name,
                            }))}
                            onChange={(value) => change({ item: value })}
                        />
                        <div className="flex items-end">
                            <SearchableSelect
                                id="filter-room"
                                label={t('asset_list.filters.room')}
                                value={filters.room ?? ''}
                                options={options.rooms.map((room) => ({
                                    value: room.id,
                                    label: room.label,
                                }))}
                                onChange={(value) => change({ room: value })}
                                texts={{
                                    searchPlaceholder: t(
                                        'asset_list.filters.room_search',
                                    ),
                                    allOption: t('asset_list.filters.room_all'),
                                    empty: t('asset_list.filters.room_empty'),
                                    emptyDetail: t(
                                        'asset_list.filters.room_empty_detail',
                                    ),
                                    hint: (count) =>
                                        t('asset_list.filters.room_hint', {
                                            count,
                                        }),
                                    selected: (room) =>
                                        t('asset_list.filters.room_selected', {
                                            room,
                                        }),
                                    results: (count) =>
                                        t('asset_list.filters.room_results', {
                                            count,
                                        }),
                                }}
                            />
                        </div>
                        <FilterSelect
                            id="filter-division"
                            label={t('asset_list.filters.division')}
                            value={filters.division ?? ''}
                            all={t('asset_list.filters.all')}
                            options={options.divisions}
                            onChange={(value) => change({ division: value })}
                        />
                        <FilterSelect
                            id="filter-status"
                            label={t('asset_list.filters.status')}
                            value={filters.status ?? ''}
                            all={t('asset_list.filters.all')}
                            options={options.statuses}
                            onChange={(value) => change({ status: value })}
                        />
                        <FilterSelect
                            id="filter-source"
                            label={t('asset_list.filters.source')}
                            value={filters.source ?? ''}
                            all={t('asset_list.filters.all')}
                            options={[
                                'pembelian',
                                'donasi',
                                'hibah_antar_tenant',
                            ].map((id) => ({
                                id,
                                label: t(`asset_list.source.${id}`),
                            }))}
                            onChange={(value) => change({ source: value })}
                        />
                        <FilterSelect
                            id="filter-unit"
                            label={t('asset_list.filters.unit')}
                            value={filters.unit ?? ''}
                            all={t('asset_list.filters.all')}
                            options={['benda_sendiri', 'wadah_set'].map(
                                (id) => ({
                                    id,
                                    label: t(`asset_list.unit.${id}`),
                                }),
                            )}
                            onChange={(value) => change({ unit: value })}
                        />
                        <FilterSelect
                            id="filter-condition"
                            label={t('asset_list.filters.condition')}
                            value={filters.condition ?? ''}
                            all={t('asset_list.filters.all')}
                            options={[
                                'on_loan',
                                'on_loan_overdue',
                                'imported_without_photo',
                                'grant_in_process',
                                'in_active_purchase_order',
                            ].map((id) => ({
                                id,
                                label: t(`condition_chip.${id}`),
                            }))}
                            onChange={(value) => change({ condition: value })}
                        />
                        <div className="grid gap-1.5">
                            <Label htmlFor="filter-year-from">
                                {t('asset_list.filters.year_from')}
                            </Label>
                            <Input
                                id="filter-year-from"
                                inputMode="numeric"
                                maxLength={4}
                                value={yearFrom}
                                onChange={(event) =>
                                    setYearFrom(event.target.value)
                                }
                                onBlur={(event) =>
                                    change({ year_from: event.target.value })
                                }
                            />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="filter-year-to">
                                {t('asset_list.filters.year_to')}
                            </Label>
                            <Input
                                id="filter-year-to"
                                inputMode="numeric"
                                maxLength={4}
                                value={yearTo}
                                onChange={(event) =>
                                    setYearTo(event.target.value)
                                }
                                onBlur={(event) =>
                                    change({ year_to: event.target.value })
                                }
                            />
                        </div>
                    </div>
                </div>

                {/* Wilayah status yang SELALU terpasang (bukan ikut muncul bersama
                    bilah), supaya perubahan jumlah terpilih diumumkan ke pembaca layar. */}
                <p
                    role="status"
                    data-slot="selection-announcer"
                    className="sr-only"
                >
                    {selected.length > 0
                        ? t('asset_list.selected_count', {
                              count: selected.length,
                          })
                        : ''}
                </p>

                {/* Bilah aksi pilihan: SATU baris (jumlah terpilih + tiga ikon
                    44px), tanpa membungkus; ikon dijelaskan aria-label + title. */}
                {selected.length > 0 &&
                    (can.print_sticker || can.move_bulk) && (
                        <div
                            data-slot="selection-bar"
                            className="bg-surface flex flex-nowrap items-center gap-2 px-3 py-1"
                        >
                            <span className="min-w-0 flex-1 truncate text-sm font-bold">
                                {t('asset_list.selected_count', {
                                    count: selected.length,
                                })}
                            </span>
                            {can.print_sticker && (
                                <Button
                                    asChild
                                    size="icon"
                                    className="size-11 shrink-0 md:size-9"
                                >
                                    <Link
                                        href={stickerUrl}
                                        aria-label={t(
                                            'asset_list.print_sticker',
                                        )}
                                        title={t('asset_list.print_sticker')}
                                    >
                                        <Printer aria-hidden="true" />
                                    </Link>
                                </Button>
                            )}
                            {can.move_bulk && (
                                <Button
                                    type="button"
                                    size="icon"
                                    className="size-11 shrink-0 md:size-9"
                                    aria-label={t('asset_list.move_bulk')}
                                    title={t('asset_list.move_bulk')}
                                    onClick={moveBulk}
                                >
                                    <ArrowRightLeft aria-hidden="true" />
                                </Button>
                            )}
                            <Button
                                type="button"
                                size="icon"
                                variant="outline"
                                className="size-11 shrink-0 md:size-9"
                                aria-label={t('asset_list.clear_selection')}
                                title={t('asset_list.clear_selection')}
                                onClick={() => setSelected([])}
                            >
                                <X aria-hidden="true" />
                            </Button>
                        </div>
                    )}

                {/* Baris dimuat tertunda (G-191): tabel, paginasi, status kosong, dan kotak
                    pilih semua (membaca baris) ada di dalam; `selected` dan bilahnya tetap di induk. */}
                <DeferredList data="assets">
                    <AssetsList
                        assets={assets}
                        hasAnyAsset={hasAnyAsset}
                        can={can}
                        selected={selected}
                        onToggle={toggle}
                        onTogglePageIds={togglePageIds}
                        sort={sort}
                        dir={dir}
                        onSort={onSort}
                    />
                </DeferredList>
            </div>
        </>
    );
}

/** Tabel, paginasi, dan status kosong (ST-P1); hanya dirender setelah `assets` tiba. */
function AssetsList({
    assets,
    hasAnyAsset,
    can,
    selected,
    onToggle,
    onTogglePageIds,
    sort,
    dir,
    onSort,
}: {
    assets: AssetsProp | undefined;
    hasAnyAsset: boolean;
    can: Props['can'];
    selected: string[];
    onToggle: (id: string) => void;
    onTogglePageIds: (ids: string[]) => void;
    sort: string;
    dir: 'asc' | 'desc';
    onSort: (column: SortColumn) => void;
}) {
    const t = useTranslation();
    useRememberListRows('assets', assets?.data.length ?? 0);

    if (assets === undefined) {
        return null;
    }

    const pagination = (
        <PaginationBar
            rangeText={t('asset_list.range', {
                from: assets.from ?? 0,
                to: assets.to ?? 0,
                total: assets.total,
            })}
            pageText={t('asset_list.page', {
                page: assets.current_page,
                last: assets.last_page,
            })}
            prevHref={assets.prev_url}
            nextHref={assets.next_url}
            prevLabel={t('asset_list.previous')}
            nextLabel={t('asset_list.next')}
            note={t('asset_list.value_note')}
            noteLabel={t('asset_list.value_note_label')}
        />
    );

    // Halaman di luar jangkauan (layar ini tidak mengalihkan): bukan "tidak ada hasil".
    if (assets.data.length === 0 && assets.total > 0) {
        return (
            <>
                <OutOfRangeNotice />
                {pagination}
            </>
        );
    }

    if (assets.data.length === 0) {
        return (
            <p className="text-foreground py-8 text-center text-sm">
                {hasAnyAsset
                    ? t('asset_list.no_results')
                    : can.create
                      ? t('asset_list.empty')
                      : t('asset_list.empty_readonly')}
            </p>
        );
    }

    return (
        <>
            <AssetTable
                rows={assets.data}
                selectable={can.print_sticker || can.move_bulk}
                selectedIds={selected}
                onToggle={onToggle}
                onTogglePage={() =>
                    onTogglePageIds(assets.data.map((row) => row.id))
                }
                sort={sort}
                dir={dir}
                onSort={onSort}
            />
            {pagination}
        </>
    );
}

AssetsIndex.layout = {
    breadcrumbs: [
        { titleKey: 'asset_breadcrumb.asset', href: AssetController.index() },
        { titleKey: 'asset_breadcrumb.list', href: AssetController.index() },
    ],
};
