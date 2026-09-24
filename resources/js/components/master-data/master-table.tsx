import type { ColumnDef, Row as TableRowModel } from '@tanstack/react-table';
import {
    columnFilteringFeature,
    createFilteredRowModel,
    createSortedRowModel,
    globalFilteringFeature,
    rowSelectionFeature,
    rowSortingFeature,
    tableFeatures,
    useTable,
} from '@tanstack/react-table';
import { ArrowDown, ArrowUp, ArrowUpDown, Pencil } from 'lucide-react';
import type { ReactNode } from 'react';
import { useMemo, useState } from 'react';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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

export type MasterTableColumn<Row> = {
    key: string;
    header: string;
    cell: (row: Row) => ReactNode;
    /** Kolom bisa diurutkan bila nilai urutnya diberikan. */
    sortValue?: (row: Row) => string | number;
};

type Props<Row extends { id: string }> = {
    rows: Row[];
    columns: MasterTableColumn<Row>[];
    /** Teks tempat pencarian dicocokkan, per baris. */
    searchText: (row: Row) => string;
    searchPlaceholder: string;
    /** Nama baris untuk pembaca layar pada kotak centang. */
    rowLabel: (row: Row) => string;
    /** Tombol di kanan bilah alat, mis. "Tambah Satuan". */
    action?: ReactNode;
    /** Pilihan baris + bar hapus hanya aktif bila pengguna boleh membuang. */
    onDiscard?: (ids: string[]) => void;
    /**
     * Baris yang boleh dipilih untuk dibuang, mis. bukan status bawaan.
     * Baris lain tidak diberi kotak centang.
     */
    isRowSelectable?: (row: Row) => boolean;
    /**
     * Jalan ubah per baris (keputusan pemilik proyek 3.2, pilihan F): isi
     * kolom pertama menjadi tautan bergaris bawah tipis dengan ikon pensil
     * kecil yang selalu tampil -- tetap terlihat di ponsel yang tidak punya
     * kursor. Tanpa `onEdit` (pengguna hanya boleh melihat) kolom itu tampil
     * sebagai teks biasa.
     */
    onEdit?: (row: Row) => void;
};

/**
 * Fitur TanStack Table yang dipakai tabel master -- hanya yang dibutuhkan
 * (v9 mendaftarkan fitur secara eksplisit).
 */
const features = tableFeatures({
    columnFilteringFeature,
    globalFilteringFeature,
    filteredRowModel: createFilteredRowModel(),
    rowSortingFeature,
    sortedRowModel: createSortedRowModel(),
    rowSelectionFeature,
});

type Features = typeof features;

/** Kolom tersembunyi tempat pencarian dicocokkan. */
const SEARCH_COLUMN = '__search';

const collator = new Intl.Collator('id', {
    numeric: true,
    sensitivity: 'base',
});

/**
 * Tabel master baku (checkpoint 3.1, pola Figma Grup L): pencarian, centang
 * + pilih semua, urut per kolom, bar "N dipilih — Hapus", dan keadaan kosong.
 *
 * Dibangun di atas `Table` shadcn + TanStack Table sesuai FOUNDATION.md
 * (baris "Tabel daftar", keputusan pemilik proyek 24 September 2026).
 * Pencarian dan pengurutan berjalan di browser: isi master hanya puluhan
 * baris dan seluruhnya dikirim sekaligus. Tidak ada ubah nilai langsung di
 * sel -- perubahan lewat form masing-masing master.
 *
 * Membuang tidak dilakukan di sini; komponen hanya menyerahkan id terpilih
 * ke `onDiscard` sesudah dikonfirmasi. Server yang menolak baris yang masih
 * dipakai (BR-09).
 */
export function MasterTable<Row extends { id: string }>({
    rows,
    columns,
    searchText,
    searchPlaceholder,
    rowLabel,
    action,
    onDiscard,
    isRowSelectable,
    onEdit,
}: Props<Row>) {
    const t = useTranslation();
    const [confirming, setConfirming] = useState(false);
    const selectable = onDiscard !== undefined;

    const columnDefs = useMemo<ColumnDef<Features, Row>[]>(
        () => [
            {
                id: SEARCH_COLUMN,
                accessorFn: (row) => searchText(row).toLocaleLowerCase('id'),
                enableSorting: false,
            },
            ...columns.map((column): ColumnDef<Features, Row> => ({
                id: column.key,
                header: column.header,
                accessorFn: (row) => column.sortValue?.(row) ?? '',
                enableSorting: column.sortValue !== undefined,
                sortFn: (a, b, id) => {
                    const left = a.getValue<string | number>(id);
                    const right = b.getValue<string | number>(id);

                    return typeof left === 'number' && typeof right === 'number'
                        ? left - right
                        : collator.compare(String(left), String(right));
                },
            })),
        ],
        [columns, searchText],
    );

    const table = useTable({
        features,
        columns: columnDefs,
        data: rows,
        getRowId: (row) => row.id,
        enableRowSelection: (row) =>
            selectable && (isRowSelectable?.(row.original) ?? true),
        sortDescFirst: false,
        getColumnCanGlobalFilter: (column) => column.id === SEARCH_COLUMN,
        globalFilterFn: (row, columnId, filterValue: string) =>
            row
                .getValue<string>(columnId)
                .includes(filterValue.trim().toLocaleLowerCase('id')),
    });

    const visibleRows = table.getRowModel().rows;
    const selectedIds = table
        .getSelectedRowIds()
        .filter((id) => rows.some((row) => row.id === id));
    const dataColumns = table
        .getAllLeafColumns()
        .filter((column) => column.id !== SEARCH_COLUMN);
    const columnByKey = new Map(columns.map((column) => [column.key, column]));

    const confirmDiscard = () => {
        onDiscard?.(selectedIds);
        table.resetRowSelection(true);
        setConfirming(false);
    };

    const editColumnKey = columns[0]?.key;

    const renderCell = (row: TableRowModel<Features, Row>, key: string) => {
        const content = columnByKey.get(key)?.cell(row.original);

        if (!onEdit || key !== editColumnKey) {
            return content;
        }

        return (
            <button
                type="button"
                onClick={() => onEdit(row.original)}
                aria-label={t('master_data.table.edit_row', {
                    label: rowLabel(row.original),
                })}
                className="decoration-foreground/30 hover:decoration-foreground inline-flex items-center gap-1.5 text-left underline underline-offset-4"
            >
                {content}
                <Pencil
                    aria-hidden="true"
                    className="text-foreground/50 size-3.5 shrink-0"
                />
            </button>
        );
    };

    return (
        <div className="flex w-full flex-col gap-3">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <Input
                    type="search"
                    value={String(table.state.globalFilter ?? '')}
                    onChange={(event) =>
                        table.setGlobalFilter(event.target.value)
                    }
                    placeholder={searchPlaceholder}
                    aria-label={searchPlaceholder}
                    className="w-full sm:w-60"
                />
                {action}
            </div>

            {/* Bar aksi massal FOUNDATION §5: token tema tanpa garis atas,
                tombol Hapus memakai tombol utama yang sama dengan tombol lain
                (keputusan pemilik proyek 24 September 2026). */}
            {selectable && selectedIds.length > 0 && (
                <div
                    className="bg-surface text-foreground flex items-center justify-between gap-3.5 px-3.5 py-2.5 text-[13px]"
                    role="status"
                >
                    <span>
                        {t('master_data.table.selected', {
                            count: selectedIds.length,
                        })}
                    </span>
                    <Button
                        type="button"
                        size="sm"
                        onClick={() => setConfirming(true)}
                    >
                        {t('master_data.table.discard')}
                    </Button>
                </div>
            )}

            <div className="border-divider w-full border">
                <Table className="text-[13px]">
                    <TableHeader className="bg-surface">
                        <TableRow className="border-divider hover:bg-transparent">
                            {selectable && (
                                <TableHead className="w-10 px-3">
                                    <Checkbox
                                        aria-label={t(
                                            'master_data.table.select_all',
                                        )}
                                        checked={
                                            table.getIsAllPageRowsSelected()
                                                ? true
                                                : table.getIsSomePageRowsSelected()
                                                  ? 'indeterminate'
                                                  : false
                                        }
                                        onCheckedChange={() =>
                                            table.toggleAllPageRowsSelected()
                                        }
                                        disabled={visibleRows.length === 0}
                                    />
                                </TableHead>
                            )}
                            {dataColumns.map((column) => {
                                const direction = column.getIsSorted();
                                const header =
                                    columnByKey.get(column.id)?.header ?? '';

                                return (
                                    <TableHead
                                        key={column.id}
                                        scope="col"
                                        aria-sort={
                                            direction === 'asc'
                                                ? 'ascending'
                                                : direction === 'desc'
                                                  ? 'descending'
                                                  : undefined
                                        }
                                        className="px-3 font-bold"
                                    >
                                        {column.getCanSort() ? (
                                            <button
                                                type="button"
                                                onClick={column.getToggleSortingHandler()}
                                                aria-label={t(
                                                    'master_data.table.sort_by',
                                                    {
                                                        column: header,
                                                    },
                                                )}
                                                className="hover:bg-ink/[0.07] -mx-1 inline-flex items-center gap-1.5 px-1"
                                            >
                                                {header}
                                                {direction === 'asc' ? (
                                                    <ArrowUp className="size-3.5" />
                                                ) : direction === 'desc' ? (
                                                    <ArrowDown className="size-3.5" />
                                                ) : (
                                                    <ArrowUpDown className="size-3.5" />
                                                )}
                                            </button>
                                        ) : (
                                            header
                                        )}
                                    </TableHead>
                                );
                            })}
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {visibleRows.map((row) => (
                            <TableRow
                                key={row.id}
                                data-state={
                                    row.getIsSelected() ? 'selected' : undefined
                                }
                                className="border-divider"
                            >
                                {selectable && (
                                    <TableCell className="px-3 py-2.5">
                                        {row.getCanSelect() && (
                                            <Checkbox
                                                aria-label={t(
                                                    'master_data.table.select_row',
                                                    {
                                                        label: rowLabel(
                                                            row.original,
                                                        ),
                                                    },
                                                )}
                                                checked={row.getIsSelected()}
                                                onCheckedChange={(checked) =>
                                                    row.toggleSelected(
                                                        checked === true,
                                                    )
                                                }
                                            />
                                        )}
                                    </TableCell>
                                )}
                                {dataColumns.map((column) => (
                                    <TableCell
                                        key={column.id}
                                        className="px-3 py-2.5"
                                    >
                                        {renderCell(row, column.id)}
                                    </TableCell>
                                ))}
                            </TableRow>
                        ))}
                        {visibleRows.length === 0 && (
                            <TableRow className="hover:bg-transparent">
                                <TableCell
                                    colSpan={
                                        dataColumns.length +
                                        (selectable ? 1 : 0)
                                    }
                                    className="text-muted-foreground px-3 py-6 text-center"
                                >
                                    {rows.length === 0
                                        ? t('master_data.table.empty')
                                        : t('master_data.table.no_results')}
                                </TableCell>
                            </TableRow>
                        )}
                    </TableBody>
                </Table>
            </div>

            <AlertDialog open={confirming} onOpenChange={setConfirming}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            {t('master_data.table.discard_confirm_title', {
                                count: selectedIds.length,
                            })}
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            {t('master_data.table.discard_confirm_body')}
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>
                            {t('master_data.table.cancel')}
                        </AlertDialogCancel>
                        <AlertDialogAction onClick={confirmDiscard}>
                            {t('master_data.table.discard')}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </div>
    );
}
