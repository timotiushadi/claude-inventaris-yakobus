import { Head } from '@inertiajs/react';
import { ChevronDown, ChevronRight, Pencil, Plus } from 'lucide-react';
import type { ReactNode } from 'react';
import { useMemo, useState } from 'react';
import CategoryController from '@/actions/App/Http/Controllers/MasterData/CategoryController';
import { WarningBanner } from '@/components/dashboard/warning-banner';
import type {
    CategoryRow,
    ParentCategory,
    TaxGroupOption,
    Unit,
} from '@/components/master-data/category-dialogs';
import {
    ParentCategoryDialog,
    SubcategoryDialog,
} from '@/components/master-data/category-dialogs';
import { ScopeNotice } from '@/components/master-data/scope-notice';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useTranslation } from '@/lib/translations';
import { index as masterDataIndex } from '@/routes/master-data';

type Props = {
    categories: ParentCategory[];
    units: Unit[];
    taxGroups: TaxGroupOption[];
    canManage: boolean;
    usingFixtureData: boolean;
};

type Editing =
    | { kind: 'parent'; category: ParentCategory | null }
    | { kind: 'sub'; parent: ParentCategory; subcategory: CategoryRow | null };

const COLUMNS = [
    'name',
    'unit',
    'requires_photo',
    'useful_life',
    'tax_group',
    'reviewed',
    'maintenance',
    'usage',
] as const;

function matches(text: string, query: string): boolean {
    return text.toLocaleLowerCase('id').includes(query);
}

/**
 * SCR-L01 Master Kategori -- pohon dua level pertama (FR-01), checkpoint
 * 3.3a. Figma halaman 3 "SCR-L01 · Master Kategori (Pohon 3 Level)".
 *
 * Pohon, bukan `MasterTable`: Sub-kategori tampil di bawah induknya, jadi
 * urutan tetap kode lalu nama, tanpa urut per kolom. Pencarian mencocokkan
 * kode dan nama; induk yang anaknya cocok ikut tampil dan terbuka.
 *
 * Nilai Sub-kategori yang diwarisi tampil samar dengan tanda "(induk)"
 * (BR-174). Ubah dan hapus lewat form (klik nama); tidak ada pilihan massal,
 * karena membuang induk dan anaknya sekaligus bergantung urutan.
 */
export default function Categories({
    categories,
    units,
    taxGroups,
    canManage,
    usingFixtureData,
}: Props) {
    const t = useTranslation();
    const [query, setQuery] = useState('');
    const [expanded, setExpanded] = useState<Set<string>>(new Set());
    const [editing, setEditing] = useState<Editing | null>(null);

    const needle = query.trim().toLocaleLowerCase('id');

    const visible = useMemo(
        () =>
            categories
                .map((parent) => {
                    if (needle === '') {
                        return { parent, children: parent.children };
                    }

                    const parentMatches = matches(
                        `${parent.code} ${parent.name}`,
                        needle,
                    );
                    const children = parentMatches
                        ? parent.children
                        : parent.children.filter((child) =>
                              matches(child.name, needle),
                          );

                    return parentMatches || children.length > 0
                        ? { parent, children }
                        : null;
                })
                .filter((item) => item !== null),
        [categories, needle],
    );

    const toggle = (id: string) =>
        setExpanded((current) => {
            const next = new Set(current);

            if (next.has(id)) {
                next.delete(id);
            } else {
                next.add(id);
            }

            return next;
        });

    const yesNo = (value: boolean | null) =>
        value ? t('master_data.common.yes') : t('master_data.common.no');

    /** Nilai Sub-kategori yang diwarisi: samar, bertanda "(induk)". */
    const value = (content: ReactNode, inherited: boolean) =>
        inherited ? (
            <span className="text-foreground/55">
                {content} {t('master_data.categories.inherited_mark')}
            </span>
        ) : (
            content
        );

    const cells = (row: CategoryRow) => [
        value(row.effective.unit_name ?? '-', row.inherited.master_unit_id),
        value(
            yesNo(row.effective.requires_photo),
            row.inherited.requires_photo,
        ),
        value(
            t('master_data.categories.years', {
                count: row.effective.default_useful_life_years ?? '-',
            }),
            row.inherited.default_useful_life_years,
        ),
        value(
            row.effective.default_tax_group ?? '-',
            row.inherited.default_tax_group,
        ),
        row.tax_group_reviewed
            ? t('master_data.categories.reviewed')
            : t('master_data.categories.not_reviewed'),
        value(
            yesNo(row.effective.needs_maintenance_schedule),
            row.inherited.needs_maintenance_schedule,
        ),
        row.usage,
    ];

    const nameCell = (label: string, row: CategoryRow, onEdit: () => void) => (
        <span className="inline-flex items-center gap-1.5">
            {canManage ? (
                <button
                    type="button"
                    onClick={onEdit}
                    aria-label={t('master_data.table.edit_row', { label })}
                    className="decoration-foreground/30 hover:decoration-foreground inline-flex items-center gap-1.5 text-left underline underline-offset-4"
                >
                    {label}
                    <Pencil
                        aria-hidden="true"
                        className="text-foreground/50 size-3.5 shrink-0"
                    />
                </button>
            ) : (
                label
            )}
            {!row.is_active && (
                <span className="text-foreground/55">
                    {t('master_data.categories.inactive_mark')}
                </span>
            )}
        </span>
    );

    return (
        <>
            <Head title={t('master_data.categories.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                {usingFixtureData && (
                    <WarningBanner>
                        {t('master_data.fixture_notice')}
                    </WarningBanner>
                )}

                <div className="flex flex-col gap-1">
                    <h1 className="text-h5 text-foreground font-extrabold">
                        {t('master_data.categories.title')}
                    </h1>
                    <p className="text-foreground text-[13px]">
                        {t('master_data.categories.subtitle')}
                    </p>
                </div>

                <ScopeNotice scope="mixed" />

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <Input
                        type="search"
                        value={query}
                        onChange={(event) => setQuery(event.target.value)}
                        placeholder={t('master_data.categories.search')}
                        aria-label={t('master_data.categories.search')}
                        className="w-full sm:w-60"
                    />
                    {canManage && (
                        <Button
                            type="button"
                            onClick={() =>
                                setEditing({ kind: 'parent', category: null })
                            }
                        >
                            {t('master_data.categories.add_parent')}
                        </Button>
                    )}
                </div>

                <div className="border-divider w-full border">
                    <Table className="text-[13px]">
                        <TableHeader className="bg-surface">
                            <TableRow className="border-divider hover:bg-transparent">
                                {COLUMNS.map((column) => (
                                    <TableHead
                                        key={column}
                                        scope="col"
                                        className="px-3 font-bold"
                                    >
                                        {t(
                                            `master_data.categories.columns.${column}`,
                                        )}
                                    </TableHead>
                                ))}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {visible.map(({ parent, children }) => {
                                const open =
                                    needle !== '' || expanded.has(parent.id);
                                const label = `${parent.code} · ${parent.name}`;

                                return [
                                    <TableRow
                                        key={parent.id}
                                        className="border-divider font-bold"
                                    >
                                        <TableCell className="min-w-56 px-3 py-2.5 whitespace-normal">
                                            <span className="flex items-start gap-2">
                                                {parent.children.length > 0 ? (
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            toggle(parent.id)
                                                        }
                                                        aria-expanded={open}
                                                        aria-label={t(
                                                            'master_data.categories.expand',
                                                            {
                                                                name: parent.name,
                                                            },
                                                        )}
                                                        className="hover:bg-ink/[0.07] inline-flex size-5 shrink-0 items-center justify-center"
                                                    >
                                                        {open ? (
                                                            <ChevronDown className="size-4" />
                                                        ) : (
                                                            <ChevronRight className="size-4" />
                                                        )}
                                                    </button>
                                                ) : (
                                                    <span className="size-5 shrink-0" />
                                                )}
                                                <span className="flex flex-col items-start gap-1">
                                                    {nameCell(
                                                        label,
                                                        parent,
                                                        () =>
                                                            setEditing({
                                                                kind: 'parent',
                                                                category:
                                                                    parent,
                                                            }),
                                                    )}
                                                    {canManage && (
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                setEditing({
                                                                    kind: 'sub',
                                                                    parent,
                                                                    subcategory:
                                                                        null,
                                                                })
                                                            }
                                                            aria-label={t(
                                                                'master_data.categories.add_sub_label',
                                                                {
                                                                    name: parent.name,
                                                                },
                                                            )}
                                                            className="hover:bg-ink/[0.07] -mx-1 inline-flex items-center gap-1 px-1 text-xs font-normal"
                                                        >
                                                            <Plus className="size-3.5" />
                                                            {t(
                                                                'master_data.categories.add_sub',
                                                            )}
                                                        </button>
                                                    )}
                                                </span>
                                            </span>
                                        </TableCell>
                                        {cells(parent).map((cell, index) => (
                                            <TableCell
                                                key={COLUMNS[index + 1]}
                                                className="px-3 py-2.5 font-normal whitespace-nowrap"
                                            >
                                                {cell}
                                            </TableCell>
                                        ))}
                                    </TableRow>,
                                    ...(open ? children : []).map((child) => (
                                        <TableRow
                                            key={child.id}
                                            className="border-divider"
                                        >
                                            <TableCell className="min-w-56 py-2.5 pr-3 pl-10 whitespace-normal">
                                                {nameCell(
                                                    child.name,
                                                    child,
                                                    () =>
                                                        setEditing({
                                                            kind: 'sub',
                                                            parent,
                                                            subcategory: child,
                                                        }),
                                                )}
                                            </TableCell>
                                            {cells(child).map((cell, index) => (
                                                <TableCell
                                                    key={COLUMNS[index + 1]}
                                                    className="px-3 py-2.5 whitespace-nowrap"
                                                >
                                                    {cell}
                                                </TableCell>
                                            ))}
                                        </TableRow>
                                    )),
                                ];
                            })}
                            {visible.length === 0 && (
                                <TableRow className="hover:bg-transparent">
                                    <TableCell
                                        colSpan={COLUMNS.length}
                                        className="text-muted-foreground px-3 py-6 text-center"
                                    >
                                        {categories.length === 0
                                            ? t('master_data.table.empty')
                                            : t('master_data.table.no_results')}
                                    </TableCell>
                                </TableRow>
                            )}
                        </TableBody>
                    </Table>
                </div>

                <p className="text-foreground text-xs">
                    {t('master_data.categories.footer')}
                </p>
            </div>

            {canManage && editing?.kind === 'parent' && (
                <ParentCategoryDialog
                    key={editing.category?.id ?? 'new-parent'}
                    open
                    onOpenChange={(open) => !open && setEditing(null)}
                    category={editing.category}
                    units={units}
                    taxGroups={taxGroups}
                />
            )}

            {canManage && editing?.kind === 'sub' && (
                <SubcategoryDialog
                    key={editing.subcategory?.id ?? `new-${editing.parent.id}`}
                    open
                    onOpenChange={(open) => !open && setEditing(null)}
                    parent={editing.parent}
                    subcategory={editing.subcategory}
                    units={units}
                    taxGroups={taxGroups}
                />
            )}
        </>
    );
}

Categories.layout = {
    breadcrumbs: [
        { title: 'Master Data', href: masterDataIndex() },
        { title: 'Kategori', href: CategoryController.index() },
    ],
};
