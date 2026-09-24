import { Head, router } from '@inertiajs/react';
import TaxGroupController from '@/actions/App/Http/Controllers/MasterData/TaxGroupController';
import type { MasterTableColumn } from '@/components/master-data/master-table';
import { MasterTable } from '@/components/master-data/master-table';
import { Checkbox } from '@/components/ui/checkbox';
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

type TaxGroup = { value: string; years: number };

type CategoryReview = {
    id: string;
    name: string;
    level: number;
    tax_group: string | null;
    inherited: boolean;
    reviewed: boolean;
};

type Props = {
    taxGroups: TaxGroup[];
    categories: CategoryReview[];
    canManage: boolean;
};

/**
 * SCR-L12 Referensi Kelompok Pajak, checkpoint 3.3a (Figma halaman 3
 * "SCR-L12"). Dua bagian:
 *
 * 1. Kelompok Pajak I-IV dan masa manfaatnya -- daftar tetap (3.2-A1).
 * 2. Tinjauan per kategori (AC-06, D-10): baca saja bagi selain Admin,
 *    kategori yang belum ditinjau ditandai; Admin mencentang langsung.
 */
export default function TaxGroups({ taxGroups, categories, canManage }: Props) {
    const t = useTranslation();

    const review = (category: CategoryReview, reviewed: boolean) =>
        router.put(
            TaxGroupController.review(category.id).url,
            { tax_group_reviewed: reviewed },
            { preserveScroll: true },
        );

    const columns: MasterTableColumn<CategoryReview>[] = [
        {
            key: 'name',
            header: t('master_data.tax_groups.category'),
            sortValue: (category) => category.name,
            cell: (category) =>
                category.level === 1 ? (
                    <span className="font-bold">{category.name}</span>
                ) : (
                    category.name
                ),
        },
        {
            key: 'tax_group',
            header: t('master_data.tax_groups.group'),
            sortValue: (category) => category.tax_group ?? '',
            cell: (category) => {
                const years = taxGroups.find(
                    (group) => group.value === category.tax_group,
                )?.years;
                const label = `${category.tax_group ?? '-'} · ${t(
                    'master_data.tax_groups.years',
                    { count: years ?? '-' },
                )}`;

                return category.inherited ? (
                    <span className="text-foreground/55">
                        {label} {t('master_data.tax_groups.inherited_mark')}
                    </span>
                ) : (
                    label
                );
            },
        },
        {
            key: 'reviewed',
            header: t('master_data.tax_groups.reviewed'),
            sortValue: (category) => (category.reviewed ? 1 : 0),
            cell: (category) =>
                canManage ? (
                    <Checkbox
                        checked={category.reviewed}
                        onCheckedChange={(checked) =>
                            review(category, checked === true)
                        }
                        aria-label={t('master_data.tax_groups.review_label', {
                            name: category.name,
                        })}
                    />
                ) : category.reviewed ? (
                    t('master_data.tax_groups.reviewed_yes')
                ) : (
                    <span className="font-bold">
                        {t('master_data.tax_groups.reviewed_no')}
                    </span>
                ),
        },
    ];

    return (
        <>
            <Head title={t('master_data.tax_groups.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div className="flex flex-col gap-1">
                    <h1 className="text-h5 text-foreground font-extrabold">
                        {t('master_data.tax_groups.title')}
                    </h1>
                    <p className="text-foreground text-[13px]">
                        {t('master_data.tax_groups.subtitle')}
                    </p>
                </div>

                <div className="border-divider w-full border">
                    <Table className="text-[13px]">
                        <TableHeader className="bg-surface">
                            <TableRow className="border-divider hover:bg-transparent">
                                <TableHead
                                    scope="col"
                                    className="px-3 font-bold"
                                >
                                    {t('master_data.tax_groups.group')}
                                </TableHead>
                                <TableHead
                                    scope="col"
                                    className="px-3 font-bold"
                                >
                                    {t('master_data.tax_groups.useful_life')}
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {taxGroups.map((group) => (
                                <TableRow
                                    key={group.value}
                                    className="border-divider"
                                >
                                    <TableCell className="px-3 py-2.5">
                                        {t(
                                            'master_data.tax_groups.group_name',
                                            {
                                                group: group.value,
                                            },
                                        )}
                                    </TableCell>
                                    <TableCell className="px-3 py-2.5">
                                        {t('master_data.tax_groups.years', {
                                            count: group.years,
                                        })}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>

                <div className="flex flex-col gap-1 pt-2">
                    <h2 className="text-foreground text-[15px] font-extrabold">
                        {t('master_data.tax_groups.review_title')}
                    </h2>
                    <p className="text-foreground text-[13px]">
                        {t('master_data.tax_groups.review_subtitle')}
                    </p>
                </div>

                <MasterTable
                    rows={categories}
                    columns={columns}
                    searchText={(category) => category.name}
                    searchPlaceholder={t('master_data.tax_groups.search')}
                    rowLabel={(category) => category.name}
                />

                <p className="text-foreground text-xs">
                    {t('master_data.tax_groups.footer')}
                </p>
            </div>
        </>
    );
}

TaxGroups.layout = {
    breadcrumbs: [
        { title: 'Master Data', href: masterDataIndex() },
        { title: 'Kelompok Pajak', href: TaxGroupController.index() },
    ],
};
