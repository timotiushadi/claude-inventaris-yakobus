import { Link } from '@inertiajs/react';
import AssetController from '@/actions/App/Http/Controllers/Assets/AssetController';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatDateTimeWib } from '@/lib/format';
import { useTranslation } from '@/lib/translations';

/**
 * Baris Riwayat Pemindahan (SCR-F01). `type` membedakan jenis baris: baru
 * `transfer`; peminjaman (5.4) dan hibah antar tenant (5.5) menambah jenisnya
 * sendiri. `during_audit_period` dan `is_cancellation` ikut dikirim tetapi baru
 * dirender di 5.2 dan Fase 7.
 */
export type MovementRow = {
    id: string;
    type: string;
    kind: string;
    occurred_at: string;
    asset: { id: string; asset_number: string; name: string };
    from_room: string;
    to_room: string;
    reason: string;
    actor: string;
    during_audit_period: boolean;
    is_cancellation: boolean;
};

type Props = {
    rows: MovementRow[];
    /** `can.view_asset`: nomor aset menjadi tautan ke Detail Aset. */
    canViewAsset: boolean;
};

function AssetCell({
    row,
    canViewAsset,
}: {
    row: MovementRow;
    canViewAsset: boolean;
}) {
    const content = (
        <>
            <span className="block font-mono text-xs">
                {row.asset.asset_number}
            </span>
            <span className="block text-sm">{row.asset.name}</span>
        </>
    );

    return canViewAsset ? (
        <Link
            href={AssetController.show(row.asset.id)}
            className="inline-block min-h-11 underline-offset-2 hover:underline md:min-h-0"
        >
            {content}
        </Link>
    ) : (
        <span>{content}</span>
    );
}

/**
 * Tabel Riwayat Pemindahan (SCR-F01), hanya-tambah (BR-20, S-04). Di desktop
 * berupa tabel; di ponsel menjadi kartu vertikal, tidak pernah tabel yang
 * digulir menyamping (FOUNDATION §7). Tanpa tombol ubah, hapus, atau menu
 * tiga titik; tombol Koreksi menyusul di 5.2. Tanggal diformat WIB.
 */
export function MovementTable({ rows, canViewAsset }: Props) {
    const t = useTranslation();

    return (
        <>
            <div className="hidden md:block">
                <Table>
                    <caption className="sr-only">
                        {t('movement_history.caption')}
                    </caption>
                    <TableHeader>
                        <TableRow>
                            <TableHead>
                                {t('movement_history.columns.date')}
                            </TableHead>
                            <TableHead>
                                {t('movement_history.columns.asset')}
                            </TableHead>
                            <TableHead>
                                {t('movement_history.columns.route')}
                            </TableHead>
                            <TableHead>
                                {t('movement_history.columns.reason')}
                            </TableHead>
                            <TableHead>
                                {t('movement_history.columns.actor')}
                            </TableHead>
                            <TableHead>
                                {t('movement_history.columns.kind')}
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {rows.map((row) => (
                            <TableRow key={row.id}>
                                <TableCell className="whitespace-nowrap">
                                    <time dateTime={row.occurred_at}>
                                        {formatDateTimeWib(row.occurred_at)}
                                    </time>
                                </TableCell>
                                <TableCell>
                                    <AssetCell
                                        row={row}
                                        canViewAsset={canViewAsset}
                                    />
                                </TableCell>
                                <TableCell>
                                    {t('movement_history.transition', {
                                        from: row.from_room,
                                        to: row.to_room,
                                    })}
                                </TableCell>
                                <TableCell>{row.reason}</TableCell>
                                <TableCell>{row.actor}</TableCell>
                                <TableCell>
                                    {t(`movement_history.kind.${row.kind}`)}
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
                        className="border-divider grid gap-1.5 border p-3"
                    >
                        <AssetCell row={row} canViewAsset={canViewAsset} />
                        <p className="text-foreground text-[13px] font-bold">
                            {t('movement_history.transition', {
                                from: row.from_room,
                                to: row.to_room,
                            })}
                        </p>
                        <p className="text-foreground text-[13px]">
                            {row.reason}
                            {' · '}
                            {t('movement_history.by', { name: row.actor })}
                            {' · '}
                            {t(`movement_history.kind.${row.kind}`)}
                        </p>
                        <p className="text-foreground/70 text-xs">
                            <time dateTime={row.occurred_at}>
                                {formatDateTimeWib(row.occurred_at)}
                            </time>
                        </p>
                    </li>
                ))}
            </ul>
        </>
    );
}
