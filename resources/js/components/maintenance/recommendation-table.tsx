import { Link } from '@inertiajs/react';
import { useId } from 'react';
import AssetController from '@/actions/App/Http/Controllers/Assets/AssetController';
import { ConditionChip } from '@/components/assets/condition-chip';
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
    asset: {
        id: string;
        asset_number: string;
        name: string;
        /** Dalam PO aktif (BR-170): tidak dapat dipilih untuk PO baru. */
        in_active_purchase_order: boolean;
    };
    room_label: string;
    last_maintained_at: string | null;
    next_due_at: string | null;
    due_state: MaintenanceDueStateValue;
    days_remaining: number | null;
    days_overdue: number | null;
};

/** Pilih-banyak "Buat PO Rutin" (6.5b); diatur halaman, yang memegang keadaan pilihan lintas dua bagian. */
export type RecommendationSelection = {
    /** Kotak centang dirender hanya bagi yang berwenang membuat PO (`can.create_po`). */
    enabled: boolean;
    selected: ReadonlySet<string>;
    /** Batas pilihan tercapai: baris yang belum dipilih nonaktif beralasan. */
    atLimit: boolean;
    maxItems: number;
    onToggle: (assetId: string) => void;
};

type Props = {
    rows: RecommendationRow[];
    selection?: RecommendationSelection;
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

/**
 * Kotak centang pilih baris. Aset dalam PO aktif, atau baris yang belum dipilih saat batas tercapai, memakai
 * `aria-disabled` dengan alasan terhubung lewat `aria-describedby` (bukan `disabled`, supaya tetap dapat difokus
 * dan alasannya terbaca); perubahannya diabaikan.
 */
function SelectBox({
    row,
    selection,
}: {
    row: RecommendationRow;
    selection: RecommendationSelection;
}) {
    const t = useTranslation();
    const reasonId = `${useId()}-reason`;
    const inPurchaseOrder = row.asset.in_active_purchase_order;
    const checked = !inPurchaseOrder && selection.selected.has(row.asset.id);
    const blocked = inPurchaseOrder || (!checked && selection.atLimit);

    return (
        <span className="inline-flex min-h-11 min-w-11 items-center justify-center">
            <input
                type="checkbox"
                className="accent-primary size-5"
                checked={checked}
                aria-label={t('maintenance_recommendation.select_row', {
                    number: row.asset.asset_number,
                })}
                aria-disabled={blocked ? true : undefined}
                aria-describedby={blocked ? reasonId : undefined}
                onChange={() => {
                    if (!blocked) {
                        selection.onToggle(row.asset.id);
                    }
                }}
            />
            {blocked && (
                <span id={reasonId} className="sr-only">
                    {inPurchaseOrder
                        ? t('maintenance_recommendation.in_po_reason')
                        : t('maintenance_recommendation.max_selected', {
                              max: selection.maxItems,
                          })}
                </span>
            )}
        </span>
    );
}

/** Nomor, nama, dan (bila ada) chip kompak "Dalam PO Aktif". */
function AssetCell({ row }: { row: RecommendationRow }) {
    return (
        <>
            <span className="flex items-center gap-1.5">
                <span className="font-mono text-xs">
                    {row.asset.asset_number}
                </span>
                {row.asset.in_active_purchase_order && (
                    <ConditionChip kind="in_active_purchase_order" compact />
                )}
            </span>
            <span className="block text-sm">{row.asset.name}</span>
        </>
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
 * Tabel rekomendasi pemeliharaan (SCR-G01, checkpoint 6.4b), tanpa dialog di baris. Aksi per baris:
 * tautan "Buka aset" ke tab Riwayat Pemeliharaan (hanya bagi pemegang `asset.view`) dan, sejak 6.5b,
 * kotak centang pilih-banyak untuk "Buat PO Rutin" (hanya bila `selection.enabled`; aset dalam PO aktif
 * nonaktif beralasan dengan chip kompak). Di desktop berupa tabel; di ponsel
 * menjadi kartu vertikal, tidak pernah tabel yang digulir menyamping (FOUNDATION §7). Keadaan dan hari
 * datang dari server; tidak ada perhitungan tanggal di sini.
 */
export function RecommendationTable({
    rows,
    selection,
    canViewAsset,
    caption,
}: Props) {
    const t = useTranslation();

    return (
        <>
            <div className="hidden md:block">
                <Table>
                    <caption className="sr-only">{caption}</caption>
                    <TableHeader>
                        <TableRow>
                            {selection?.enabled && (
                                <TableHead className="w-12">
                                    <span className="sr-only">
                                        {t(
                                            'maintenance_recommendation.select_column',
                                        )}
                                    </span>
                                </TableHead>
                            )}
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
                                {selection?.enabled && (
                                    <TableCell>
                                        <SelectBox
                                            row={row}
                                            selection={selection}
                                        />
                                    </TableCell>
                                )}
                                <TableCell>
                                    <AssetCell row={row} />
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
                        <div className="flex items-start gap-2">
                            {selection?.enabled && (
                                <SelectBox row={row} selection={selection} />
                            )}
                            <p>
                                <AssetCell row={row} />
                            </p>
                        </div>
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
