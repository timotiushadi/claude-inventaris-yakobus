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
    /** Aset dalam PO aktif (6.5b, BR-170); dari server lewat kontrak kondisi, tidak dihitung di klien. */
    in_active_purchase_order?: boolean;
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
 * Tautan ke Detail Aset ada di NAMA aset dan areanya diperluas ke seluruh
 * baris (`after:absolute after:inset-0` pada tautan, baris `relative`).
 * Kontrol lain di baris (kotak centang, foto) `relative z-10` supaya berdiri
 * di atas lapisan tautan; di tabel desktop seluruh SEL centang dan SEL foto
 * yang `relative z-10` (bukan hanya kontrolnya), supaya ketukan yang meleset
 * dari kontrol tidak membuka Detail Aset.
 *
 * Cadangan bila `<tr relative>` bermasalah di Safari lama (TIDAK aktif): ganti
 * `relative` pada TableRow menjadi `relative` pada TableCell nama saja, dan
 * tautan hanya meluas ke sel nama. Selama tidak ada laporan, seluruh baris
 * desktop memang bisa diklik (disetujui pemilik).
 */
const STRETCHED_LINK = "after:absolute after:inset-0 after:content-['']";

/**
 * Thumbnail foto. Tombol zoom berdiri sendiri: thumbnail bukan anak `<a>`,
 * jadi tidak ada tombol-dalam-tautan dan klik tidak bocor ke navigasi.
 * `ZoomablePhoto` hanya merender dialog saat dibuka.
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
                className={`relative z-10 ${sizeClassName} shrink-0`}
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

/** Chip kondisi (Kanal 2); null bila tidak ada kondisi. */
function Chips({ row }: { row: AssetRow }) {
    if (
        !(
            row.is_on_loan ||
            row.loan_overdue ||
            row.conditions?.grant_in_process ||
            row.in_active_purchase_order ||
            row.imported_without_photo
        )
    ) {
        return null;
    }

    // Chip ikon (compact): label penuh di popover. Jarak 16px + area ketuk
    // yang menjorok 8px per sisi membuat tiap target 44px tanpa tumpang tindih.
    return (
        <div
            data-slot="condition-chips"
            className="flex flex-wrap items-center gap-4"
        >
            {(row.is_on_loan || row.loan_overdue) && (
                <ConditionChip
                    compact
                    kind="on_loan"
                    variant={row.loan_overdue ? 'overdue' : undefined}
                />
            )}
            {row.conditions?.grant_in_process && (
                <ConditionChip
                    compact
                    kind="grant_in_process"
                    variant={row.conditions.held ? 'held' : undefined}
                />
            )}
            {row.in_active_purchase_order && (
                <ConditionChip compact kind="in_active_purchase_order" />
            )}
            {row.imported_without_photo && (
                <ConditionChip compact kind="imported_without_photo" />
            )}
        </div>
    );
}

/** Sel Status desktop: badge Kanal 1, lalu chip ikon Kanal 2 di baris yang sama (membungkus bila sempit). */
function Markers({ row }: { row: AssetRow }) {
    return (
        <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
            <StatusBadge status={row.status} />
            <Chips row={row} />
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
 * -> ruangan dan nilai. Kartu dua baris: baris 1 (foto, nomor, nama, badge
 * status) dan baris 2 (chip Kanal 2 utuh, lalu ruangan dan nilai); chip
 * tidak pernah di baris badge (FOUNDATION §4). Tautan Detail Aset ada di
 * nama dan meluas ke seluruh baris (desktop dan ponsel). Kolom yang dibuang
 * saat menyempit, berurutan: nilai buku -> divisi -> kategori.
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
                            <TableRow key={row.id} className="relative">
                                {selectable && (
                                    <TableCell className="relative z-10">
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
                                <TableCell className="relative z-10">
                                    <Thumbnail row={row} />
                                </TableCell>
                                <TableCell className="font-mono text-xs whitespace-nowrap">
                                    {row.asset_number}
                                </TableCell>
                                <TableCell className="font-bold">
                                    <Link
                                        href={AssetController.show(row.id)}
                                        className={`underline-offset-2 hover:underline ${STRETCHED_LINK}`}
                                    >
                                        {row.name}{' '}
                                        <span className="sr-only">
                                            {row.asset_number}
                                        </span>
                                    </Link>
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

            {/* `grid-cols-1` (= minmax(0,1fr)) di ul DAN li: tanpa itu kolom
                implisit grid berukuran `auto` dan tidak mau lebih sempit dari
                isi terpendeknya (min-content). Badge status `nowrap shrink-0`
                memaksa kolom melebar melewati layar, lalu `main overflow-x-clip`
                memotongnya: kartu meluap kanan dan tidak bisa digulir. */}
            <ul className="grid min-w-0 grid-cols-1 gap-3 md:hidden">
                {rows.map((row) => (
                    <li
                        key={row.id}
                        className="border-divider relative grid min-h-11 min-w-0 grid-cols-1 gap-1.5 border-b pb-2.5"
                    >
                        <div
                            data-slot="asset-card-head"
                            className="flex min-w-0 items-start gap-3"
                        >
                            {selectable && (
                                /* Target sentuh 44x44px (FOUNDATION §9); kotak centangnya sendiri 16px. */
                                <label className="relative z-10 flex size-11 shrink-0 items-center justify-center">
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
                                <span
                                    aria-hidden="true"
                                    className="block font-mono text-xs break-all"
                                >
                                    {row.asset_number}
                                </span>
                                <Link
                                    href={AssetController.show(row.id)}
                                    className={`text-foreground block font-bold break-words underline-offset-2 hover:underline ${STRETCHED_LINK}`}
                                >
                                    {row.name}{' '}
                                    <span className="sr-only">
                                        {row.asset_number}
                                    </span>
                                </Link>
                            </div>
                            {/* Badge boleh membungkus ke beberapa baris dan menyusut
                                (maks. 45% lebar baris) alih-alih memaksa kartu melebar. */}
                            <div className="max-w-[45%] min-w-0 shrink">
                                <StatusBadge
                                    status={row.status}
                                    className="h-auto max-w-full break-words whitespace-normal"
                                />
                            </div>
                        </div>
                        <div
                            data-slot="asset-card-meta"
                            className="text-foreground flex min-w-0 flex-wrap items-center gap-x-4 gap-y-1 text-[13px]"
                        >
                            <Chips row={row} />
                            <span className="min-w-0 break-words">
                                {showRoom && row.room}
                                <span className="text-foreground/70">
                                    {showRoom && ' · '}
                                    {value(row)}
                                </span>
                            </span>
                        </div>
                    </li>
                ))}
            </ul>
        </>
    );
}
