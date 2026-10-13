import { Link } from '@inertiajs/react';
import { ArrowDownLeft, ArrowUpRight } from 'lucide-react';
import IncomingGrantController from '@/actions/App/Http/Controllers/Movements/IncomingGrantController';
import { ReceiveGrantButton } from '@/components/grants/receive-grant-button';
import {
    HeldMarker,
    LedgerSteps,
} from '@/components/transfer-ledger/ledger-steps';
import {
    isIncomingGrantRow,
    isOutgoingGrantRow,
    ledgerRowKey,
} from '@/components/transfer-ledger/types';
import type { LedgerRow } from '@/components/transfer-ledger/types';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatCalendarDate, formatDateTimeWib } from '@/lib/format';
import { useTranslation } from '@/lib/translations';

type Props = {
    rows: LedgerRow[];
};

const COLUMNS = [
    'date',
    'number',
    'type',
    'direction',
    'asset',
    'room',
    'status',
    'steps',
] as const;

/** Arah dengan ikon panah (dekoratif) dan teks "Keluar ke {Kode}"/"Masuk dari {Kode}". */
function Direction({ row }: { row: LedgerRow }) {
    const t = useTranslation();
    const Icon = row.direction === 'out' ? ArrowUpRight : ArrowDownLeft;

    return (
        <span className="inline-flex items-center gap-1.5">
            <Icon className="size-4 shrink-0" aria-hidden="true" />
            {t(`transfer_ledger.direction.${row.direction}`, {
                code: row.counterparty_code,
            })}
        </span>
    );
}

/**
 * Nomor aset dan uraian. Tertaut ke Detail Aset HANYA di sisi asal bila server
 * mengirim `asset_href` (butuh `asset.view`); sisi tujuan tidak pernah menerimanya (BR-145).
 */
function AssetCell({ row }: { row: LedgerRow }) {
    const content = (
        <>
            <span className="block font-mono text-xs">{row.asset_number}</span>
            <span className="block text-sm whitespace-normal">
                {row.item_description}
            </span>
        </>
    );

    if (row.direction === 'out' && row.asset_href !== null) {
        return (
            <Link
                href={row.asset_href}
                className="inline-block min-h-11 underline-offset-2 hover:underline md:min-h-0"
            >
                {content}
            </Link>
        );
    }

    return <span>{content}</span>;
}

/** Ruangan asal hanya untuk sisi asal; sisi tujuan diberi strip dan teks pembaca layar. */
function RoomCell({ row }: { row: LedgerRow }) {
    const t = useTranslation();

    if (row.direction === 'in') {
        return (
            <>
                <span aria-hidden="true">—</span>
                <span className="sr-only">
                    {t('transfer_ledger.columns.room_hidden')}
                </span>
            </>
        );
    }

    return (
        <>
            {row.from_room_text}
            {row.note !== null && row.note !== '' && (
                <span className="text-foreground/70 block text-xs whitespace-normal">
                    {row.note}
                </span>
            )}
        </>
    );
}

/**
 * Tanggal dicatat = waktu langkah pertama. Payload tidak membawa `created_at`; langkah
 * pertama (Diajukan) ditulis bersama baris Buku, jadi tanggalnya setara. Baris isi mundur
 * memakai waktu peminjaman asli (G-167 butir 3).
 */
function RecordedAt({ row }: { row: LedgerRow }) {
    const t = useTranslation();
    const first = row.steps[0];

    if (first === undefined) {
        return <span aria-hidden="true">—</span>;
    }

    return (
        <>
            <time dateTime={first.occurred_at}>
                {row.direction === 'out'
                    ? formatDateTimeWib(first.occurred_at)
                    : formatCalendarDate(first.occurred_at)}
            </time>
            {row.direction === 'out' && row.backfilled && (
                <span className="text-foreground/70 block text-xs">
                    {t('transfer_ledger.backfilled')}
                </span>
            )}
        </>
    );
}

/**
 * Blok BA baris Hibah SISI ASAL (5.6a): status dan nomor BA, nomor aset di tujuan (teks, tanpa
 * tautan), alasan batal, dan tautan "Buka BA Hibah" (SCR-F12) hanya bila server mengirim
 * `grant_href`. Sisi tujuan dan baris Pinjam tidak merendernya sama sekali.
 */
function GrantDetails({ row }: { row: LedgerRow }) {
    const t = useTranslation();

    if (!isOutgoingGrantRow(row)) {
        return null;
    }

    return (
        <span
            data-grant-details
            className="text-foreground grid justify-items-start gap-0.5 text-xs whitespace-normal"
        >
            {row.ba_status !== null && (
                <span>
                    {t('transfer_ledger.grant.ba_label')}
                    {': '}
                    {t(`transfer_ledger.grant.ba_status.${row.ba_status}`)}
                    {row.ba_number !== null &&
                        ` · ${t('transfer_ledger.grant.ba_number')} ${row.ba_number}`}
                </span>
            )}
            {row.to_asset_number !== null && (
                <span>
                    {t('transfer_ledger.grant.to_asset_number')}
                    {': '}
                    <span className="font-mono">{row.to_asset_number}</span>
                </span>
            )}
            {row.cancel_reason !== null && (
                <span>
                    {t('transfer_ledger.grant.cancel_reason')}
                    {': '}
                    {row.cancel_reason}
                </span>
            )}
            {row.grant_href !== null && (
                <Link
                    href={row.grant_href}
                    className="inline-flex min-h-11 items-center font-bold underline underline-offset-2 md:min-h-0"
                >
                    {t('transfer_ledger.grant.open_ba')}
                </Link>
            )}
        </span>
    );
}

/**
 * Blok Hibah SISI TUJUAN (5.6b): tombol Terima selama Ditutup di Asal (hanya bila server mengirim
 * `receive_href`) dan, sesudah Selesai, nomor aset BARU milik tenant ini dengan tautan ke Detail-nya
 * (`to_asset_href`, hanya bila boleh melihat aset). Tombol Terima adalah pengecualian atas "tanpa tombol":
 * ia membuat draft baru dan tidak mengubah baris Buku (S-04). Tetap tanpa BA, alasan batal, ruangan asal,
 * pelaku, dan tautan ke aset ASAL (BR-145).
 */
function IncomingGrantDetails({ row }: { row: LedgerRow }) {
    const t = useTranslation();

    if (!isIncomingGrantRow(row)) {
        return null;
    }

    if (row.receive_href === null && row.to_asset_number === null) {
        return null;
    }

    return (
        <span
            data-incoming-grant-details
            className="text-foreground grid justify-items-start gap-1.5 text-xs whitespace-normal"
        >
            {row.to_asset_number !== null && (
                <span>
                    {t('transfer_ledger.grant.to_asset_number')}
                    {': '}
                    {row.to_asset_href !== null ? (
                        <Link
                            href={row.to_asset_href}
                            className="inline-flex min-h-11 items-center font-mono font-bold underline underline-offset-2 md:min-h-0"
                            aria-label={`${t('transfer_ledger.grant.open_to_asset')}: ${row.to_asset_number}`}
                        >
                            {row.to_asset_number}
                        </Link>
                    ) : (
                        <span className="font-mono">{row.to_asset_number}</span>
                    )}
                </span>
            )}
            {row.receive_href !== null &&
                (row.held ? (
                    <Link
                        href={IncomingGrantController.index()}
                        className="inline-flex min-h-11 items-center font-bold underline underline-offset-2 md:min-h-0"
                    >
                        {t('transfer_ledger.grant.continue_in_receive')}
                    </Link>
                ) : (
                    <ReceiveGrantButton
                        transferNumber={row.transfer_number}
                        errorTitle={t('grant_receive.error_title')}
                    />
                ))}
        </span>
    );
}

function StatusCell({ row }: { row: LedgerRow }) {
    const t = useTranslation();

    return (
        <span className="grid justify-items-start gap-1.5 whitespace-normal">
            <span>{t(`transfer_ledger.status.${row.status}`)}</span>
            <HeldMarker row={row} />
            <GrantDetails row={row} />
            <IncomingGrantDetails row={row} />
        </span>
    );
}

/**
 * Tabel Buku Perpindahan Antar Tenant (SCR-F11, checkpoint 5.5b), hanya-tambah (BR-20,
 * S-04): tanpa kolom Aksi, tanpa tombol, tanpa menu tiga titik. Di desktop berupa tabel;
 * di ponsel menjadi kartu vertikal, tidak pernah tabel yang digulir menyamping
 * (FOUNDATION §7), urutan: nomor aset, uraian, jenis dan arah, status dan Tertahan,
 * nomor perpindahan, ruangan (sisi asal saja), langkah. Status sengaja TEKS biasa, bukan
 * StatusBadge (Kanal 1 milik status aset). Kunci baris sisi tujuan adalah `transfer_number`.
 */
export function LedgerTable({ rows }: Props) {
    const t = useTranslation();

    return (
        <>
            <div className="hidden md:block">
                <Table>
                    <caption className="sr-only">
                        {t('transfer_ledger.caption')}
                    </caption>
                    <TableHeader>
                        <TableRow>
                            {COLUMNS.map((column) => (
                                <TableHead key={column} scope="col">
                                    {t(`transfer_ledger.columns.${column}`)}
                                </TableHead>
                            ))}
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {rows.map((row) => (
                            <TableRow
                                key={ledgerRowKey(row)}
                                className="min-h-11"
                            >
                                <TableCell className="align-top whitespace-nowrap">
                                    <RecordedAt row={row} />
                                </TableCell>
                                <TableCell className="align-top font-mono text-xs">
                                    {row.transfer_number}
                                </TableCell>
                                <TableCell className="align-top">
                                    {t(`transfer_ledger.type.${row.type}`)}
                                </TableCell>
                                <TableCell className="align-top">
                                    <Direction row={row} />
                                </TableCell>
                                <TableCell className="align-top">
                                    <AssetCell row={row} />
                                </TableCell>
                                <TableCell className="align-top whitespace-normal">
                                    <RoomCell row={row} />
                                </TableCell>
                                <TableCell className="align-top">
                                    <StatusCell row={row} />
                                </TableCell>
                                <TableCell className="align-top whitespace-normal">
                                    <LedgerSteps row={row} />
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>

            <ul className="grid gap-3 md:hidden">
                {rows.map((row) => (
                    <li
                        key={ledgerRowKey(row)}
                        className="border-divider grid min-h-11 gap-1.5 border-b pb-2.5"
                    >
                        <AssetCell row={row} />
                        <p className="text-foreground text-[13px]">
                            {t(`transfer_ledger.type.${row.type}`)}
                            {' · '}
                            <Direction row={row} />
                        </p>
                        <StatusCell row={row} />
                        <p className="text-foreground/70 font-mono text-xs">
                            {row.transfer_number}
                        </p>
                        {row.direction === 'out' && (
                            <p className="text-foreground text-[13px]">
                                {t('transfer_ledger.columns.room')}
                                {': '}
                                <RoomCell row={row} />
                            </p>
                        )}
                        <LedgerSteps row={row} />
                    </li>
                ))}
            </ul>
        </>
    );
}
