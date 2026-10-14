import { Link } from '@inertiajs/react';
import { ArrowDown, ArrowUp, ArrowUpDown, ImageOff } from 'lucide-react';
import AssetController from '@/actions/App/Http/Controllers/Assets/AssetController';
import { ConditionChip } from '@/components/assets/condition-chip';
import type { GrantConditions } from '@/components/grants/types';
import { ZoomablePhoto } from '@/components/photos/photo-zoom-dialog';
import { StatusBadge } from '@/components/assets/status-badge';
import type { AssetStatus } from '@/components/assets/status-badge';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatRupiah } from '@/lib/format';
import { useTranslation } from '@/lib/translations';

export type AssetRow = {
    id: string;
    asset_number: string;
    name: string;
    name_note: string | null;
    category: string;
    room: string;
    division: string;
    status: AssetStatus;
    is_on_loan: boolean;
    /** Peminjaman terbuka sudah lewat rencana kembali (dari server, `LoanTiming`). */
    loan_overdue?: boolean;
    /** Kondisi Dalam Proses Hibah / Tertahan dari server (5.6a); tidak dihitung di klien. */
    conditions?: GrantConditions;
    imported_without_photo: boolean;
    unit_type: string;
    book_value_accounting: string | null;
    photo_url: string | null;
};

export type SortColumn = 'number' | 'name' | 'status' | 'value';

type Props = {
    rows: AssetRow[];
    selectable: boolean;
    selectedIds?: string[];
    onToggle?: (id: string) => void;
    onTogglePage?: () => void;
    sort?: string;
    dir?: 'asc' | 'desc';
    onSort?: (column: SortColumn) => void;
    /** false = judul kolom tanpa tombol urut (daftar tetap, mis. aset satu Ruangan di SCR-D02/E03). Bawaan true. */
    sortable?: boolean;
    /** false = kolom Ruangan dibuang (semua baris di Ruangan yang sama). Bawaan true. */
    showRoom?: boolean;
};

const NO_SELECTION: string[] = [];
const noop = () => {};

function value(row: AssetRow): string {
    return row.book_value_accounting === null
        ? '—'
        : formatRupiah(Number(row.book_value_accounting));
}

/**
 * Thumbnail foto. Tombol zoom berdiri sendiri: thumbnail bukan anak `<a>`
 * dan baris tidak bisa diklik, jadi tidak ada tombol-dalam-tautan dan klik
 * tidak bocor ke navigasi. `ZoomablePhoto` hanya merender dialog saat dibuka.
 */
function Thumbnail({
    row,
    sizeClassName = 'size-10',
}: {
    row: AssetRow;
    sizeClassName?: string;
}) {
    const t = useTranslation();

    if (row.photo_url) {
        return (
            <ZoomablePhoto
                photos={[{ url: row.photo_url }]}
                title={row.asset_number}
                label={t('photo_zoom.open_asset', { name: row.name })}
                className={`${sizeClassName} shrink-0`}
                imgClassName={`${sizeClassName} object-cover`}
            />
        );
    }

    return (
        <span
            className={`bg-surface text-foreground/70 flex ${sizeClassName} shrink-0 items-center justify-center`}
            title={t('asset_list.no_photo')}
        >
            <ImageOff aria-hidden="true" className="size-4" />
            <span className="sr-only">{t('asset_list.no_photo')}</span>
        </span>
    );
}

function Markers({ row }: { row: AssetRow }) {
    return (
        <div className="grid justify-items-start gap-1.5">
            <StatusBadge status={row.status} />
            {(row.is_on_loan ||
                row.loan_overdue ||
                row.conditions?.grant_in_process ||
                row.imported_without_photo) && (
                <div className="flex flex-wrap gap-1.5">
                    {(row.is_on_loan || row.loan_overdue) && (
                        <ConditionChip
                            kind="on_loan"
                            variant={row.loan_overdue ? 'overdue' : undefined}
                        />
                    )}
                    {row.conditions?.grant_in_process && (
                        <ConditionChip
                            kind="grant_in_process"
                            variant={row.conditions.held ? 'held' : undefined}
                        />
                    )}
                    {row.imported_without_photo && (
                        <ConditionChip kind="imported_without_photo" />
                    )}
                </div>
            )}
        </div>
    );
}

function SortHeader({
    column,
    label,
    sort,
    dir,
    onSort,
}: {
    column: SortColumn;
    label: string;
    sort: string;
    dir: 'asc' | 'desc';
    onSort: (column: SortColumn) => void;
}) {
    const t = useTranslation();
    const Icon =
        sort === column ? (dir === 'asc' ? ArrowUp : ArrowDown) : ArrowUpDown;

    return (
        <button
            type="button"
            onClick={() => onSort(column)}
            aria-label={t('asset_list.sort_by', { column: label })}
            className="inline-flex items-center gap-1 font-medium"
        >
            {label}
            <Icon aria-hidden="true" className="size-3.5" />
        </button>
    );
}

/**
 * Tabel Daftar Aset (SCR-C01). Di desktop berupa tabel; di ponsel menjadi
 * kartu vertikal, tidak pernah tabel yang digulir menyamping. Urutan kartu
 * dikunci FOUNDATION.md §7: nomor aset (mono) -> nama -> Kanal 1 -> Kanal 2
 * -> ruangan dan nilai. Kolom yang dibuang saat menyempit, berurutan: nilai
 * buku -> divisi -> kategori. Kanal 1 dan Kanal 2 ditumpuk di baris berbeda.
 * Tanpa ubah nilai langsung di sel: perubahan hanya lewat transaksi resmi
 * (BR-19).
 */
export function AssetTable({
    rows,
    selectable,
    selectedIds = NO_SELECTION,
    onToggle = noop,
    onTogglePage = noop,
    sort = 'number',
    dir = 'asc',
    onSort = noop,
    sortable = true,
    showRoom = true,
}: Props) {
    const t = useTranslation();
    const allSelected =
        rows.length > 0 && rows.every((row) => selectedIds.includes(row.id));

    return (
        <>
            <div className="hidden md:block">
                <Table>
                    <TableHeader>
                        <TableRow>
                            {selectable && (
                                <TableHead className="w-8">
                                    <Checkbox
                                        checked={allSelected}
                                        onCheckedChange={onTogglePage}
                                        aria-label={t('asset_list.select_page')}
                                    />
                                </TableHead>
                            )}
                            <TableHead className="w-12">
                                <span className="sr-only">
                                    {t('asset_list.columns.photo')}
                                </span>
                            </TableHead>
                            <TableHead>
                                {sortable ? (
                                    <SortHeader
                                        column="number"
                                        label={t('asset_list.columns.number')}
                                        sort={sort}
                                        dir={dir}
                                        onSort={onSort}
                                    />
                                ) : (
                                    t('asset_list.columns.number')
                                )}
                            </TableHead>
                            <TableHead>
                                {sortable ? (
                                    <SortHeader
                                        column="name"
                                        label={t('asset_list.columns.name')}
                                        sort={sort}
                                        dir={dir}
                                        onSort={onSort}
                                    />
                                ) : (
                                    t('asset_list.columns.name')
                                )}
                            </TableHead>
                            <TableHead>
                                {sortable ? (
                                    <SortHeader
                                        column="status"
                                        label={t('asset_list.columns.status')}
                                        sort={sort}
                                        dir={dir}
                                        onSort={onSort}
                                    />
                                ) : (
                                    t('asset_list.columns.status')
                                )}
                            </TableHead>
                            <TableHead className="hidden md:table-cell">
                                {t('asset_list.columns.category')}
                            </TableHead>
                            {showRoom && (
                                <TableHead>
                                    {t('asset_list.columns.room')}
                                </TableHead>
                            )}
                            <TableHead className="hidden lg:table-cell">
                                {t('asset_list.columns.division')}
                            </TableHead>
                            <TableHead className="hidden text-right xl:table-cell">
                                {sortable ? (
                                    <SortHeader
                                        column="value"
                                        label={t('asset_list.columns.value')}
                                        sort={sort}
                                        dir={dir}
                                        onSort={onSort}
                                    />
                                ) : (
                                    t('asset_list.columns.value')
                                )}
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {rows.map((row) => (
                            <TableRow key={row.id}>
                                {selectable && (
                                    <TableCell>
                                        <Checkbox
                                            checked={selectedIds.includes(
                                                row.id,
                                            )}
                                            onCheckedChange={() =>
                                                onToggle(row.id)
                                            }
                                            aria-label={t(
                                                'asset_list.select_row',
                                                { number: row.asset_number },
                                            )}
                                        />
                                    </TableCell>
                                )}
                                <TableCell>
                                    <Thumbnail row={row} />
                                </TableCell>
                                <TableCell className="font-mono text-xs whitespace-nowrap">
                                    <Link
                                        href={AssetController.show(row.id)}
                                        className="underline-offset-2 hover:underline"
                                    >
                                        {row.asset_number}
                                    </Link>
                                </TableCell>
                                <TableCell className="font-bold">
                                    {row.name}
                                    {row.name_note && (
                                        <span className="text-foreground/70 block text-xs font-normal">
                                            {row.name_note}
                                        </span>
                                    )}
                                </TableCell>
                                <TableCell>
                                    <Markers row={row} />
                                </TableCell>
                                <TableCell className="hidden md:table-cell">
                                    {row.category}
                                </TableCell>
                                {showRoom && <TableCell>{row.room}</TableCell>}
                                <TableCell className="hidden lg:table-cell">
                                    {row.division}
                                </TableCell>
                                <TableCell className="hidden text-right whitespace-nowrap xl:table-cell">
                                    {value(row)}
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>

            <ul className="grid gap-3 md:hidden">
                {rows.map((row) => (
                    <li
                        key={row.id}
                        className="border-divider grid min-h-11 gap-1.5 border-b pb-2.5"
                    >
                        <div className="flex items-start gap-3">
                            {selectable && (
                                /* Target sentuh 44x44px (FOUNDATION §9); kotak centangnya sendiri 16px. */
                                <label className="flex size-11 shrink-0 items-center justify-center">
                                    <Checkbox
                                        checked={selectedIds.includes(row.id)}
                                        onCheckedChange={() => onToggle(row.id)}
                                        aria-label={t('asset_list.select_row', {
                                            number: row.asset_number,
                                        })}
                                    />
                                </label>
                            )}
                            <Thumbnail row={row} sizeClassName="size-11" />
                            <div className="min-w-0 flex-1">
                                <Link
                                    href={AssetController.show(row.id)}
                                    className="font-mono text-xs underline-offset-2 hover:underline"
                                >
                                    {row.asset_number}
                                </Link>
                                <p className="text-foreground font-bold">
                                    {row.name}
                                </p>
                            </div>
                        </div>
                        <Markers row={row} />
                        <p className="text-foreground text-[13px]">
                            {showRoom && row.room}
                            <span className="text-foreground/70">
                                {showRoom && ' · '}
                                {value(row)}
                            </span>
                        </p>
                    </li>
                ))}
            </ul>
        </>
    );
}
