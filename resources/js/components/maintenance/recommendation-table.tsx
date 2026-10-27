import { Link } from '@inertiajs/react';
import AssetController from '@/actions/App/Http/Controllers/Assets/AssetController';
import { ScheduleDueMarker } from '@/components/maintenance/schedule-due-marker';
import type { MaintenanceDueStateValue } from '@/components/maintenance/schedule-due-marker';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatCalendarDate } from '@/lib/format';
import { useTranslation } from '@/lib/translations';

/** Satu baris rekomendasi (SCR-G01): persis daftar putih `MaintenanceRecommendationRowPayload`. */
export type RecommendationRow = {
    asset: { id: string; asset_number: string; name: string };
    room_label: string;
    last_maintained_at: string | null;
    next_due_at: string | null;
    due_state: MaintenanceDueStateValue;
    days_remaining: number | null;
    days_overdue: number | null;
};

type Props = {
    rows: RecommendationRow[];
    /** `can.view_asset`: tautan "Buka aset" dirender. */
    canViewAsset: boolean;
    /** Teks keterangan tabel (khusus pembaca layar), berbeda per bagian. */
    caption: string;
};

/** Tautan ke Detail Aset langsung di tab Riwayat Pemeliharaan (K-7). */
function OpenAssetLink({ row }: { row: RecommendationRow }) {
    const t = useTranslation();

    return (
        <Button asChild variant="outline" className="min-h-11">
            <Link
                href={AssetController.show(row.asset.id, {
                    query: { tab: 'maintenance_history' },
                })}
                aria-label={t('maintenance_recommendation.open_asset_label', {
                    number: row.asset.asset_number,
                })}
            >
                {t('maintenance_recommendation.open_asset')}
            </Link>
        </Button>
    );
}

function Due({ row }: { row: RecommendationRow }) {
    return (
        <span className="grid justify-items-start gap-1">
            <span className="whitespace-nowrap">
                {formatCalendarDate(row.next_due_at)}
            </span>
            <ScheduleDueMarker
                dueState={row.due_state}
                isActive
                daysRemaining={row.days_remaining}
                daysOverdue={row.days_overdue}
            />
        </span>
    );
}

/**
 * Tabel rekomendasi pemeliharaan (SCR-G01, checkpoint 6.4b), hanya baca: tanpa checkbox, tanpa
 * tombol PO (milik 6.5b), tanpa dialog di baris. Satu-satunya aksi adalah tautan "Buka aset"
 * ke tab Riwayat Pemeliharaan, hanya bagi pemegang `asset.view`. Di desktop berupa tabel; di ponsel
 * menjadi kartu vertikal, tidak pernah tabel yang digulir menyamping (FOUNDATION §7). Keadaan dan hari
 * datang dari server; tidak ada perhitungan tanggal di sini.
 */
export function RecommendationTable({ rows, canViewAsset, caption }: Props) {
    const t = useTranslation();

    return (
        <>
            <div className="hidden md:block">
                <Table>
                    <caption className="sr-only">{caption}</caption>
                    <TableHeader>
                        <TableRow>
                            <TableHead>
                                {t('maintenance_recommendation.columns.asset')}
                            </TableHead>
                            <TableHead>
                                {t('maintenance_recommendation.columns.room')}
                            </TableHead>
                            <TableHead>
                                {t(
                                    'maintenance_recommendation.columns.last_maintained_at',
                                )}
                            </TableHead>
                            <TableHead>
                                {t('maintenance_recommendation.columns.due')}
                            </TableHead>
                            {canViewAsset && (
                                <TableHead>
                                    {t(
                                        'maintenance_recommendation.columns.actions',
                                    )}
                                </TableHead>
                            )}
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {rows.map((row) => (
                            <TableRow key={row.asset.id}>
                                <TableCell>
                                    <span className="block font-mono text-xs">
                                        {row.asset.asset_number}
                                    </span>
                                    <span className="block text-sm">
                                        {row.asset.name}
                                    </span>
                                </TableCell>
                                <TableCell>{row.room_label}</TableCell>
                                <TableCell className="whitespace-nowrap">
                                    {formatCalendarDate(row.last_maintained_at)}
                                </TableCell>
                                <TableCell>
                                    <Due row={row} />
                                </TableCell>
                                {canViewAsset && (
                                    <TableCell>
                                        <OpenAssetLink row={row} />
                                    </TableCell>
                                )}
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>

            <ul className="grid gap-3 md:hidden">
                {rows.map((row) => (
                    <li
                        key={row.asset.id}
                        className="border-divider grid min-h-11 gap-1.5 border-b pb-2.5"
                    >
                        <p>
                            <span className="block font-mono text-xs">
                                {row.asset.asset_number}
                            </span>
                            <span className="block text-sm">
                                {row.asset.name}
                            </span>
                        </p>
                        <p className="text-foreground text-[13px]">
                            {row.room_label}
                        </p>
                        <Due row={row} />
                        <p className="text-foreground/70 text-xs">
                            {t(
                                'maintenance_recommendation.columns.last_maintained_at',
                            )}
                            {': '}
                            {formatCalendarDate(row.last_maintained_at)}
                        </p>
                        {canViewAsset && (
                            <div>
                                <OpenAssetLink row={row} />
                            </div>
                        )}
                    </li>
                ))}
            </ul>
        </>
    );
}
