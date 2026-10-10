import { ImageOff, TriangleAlert } from 'lucide-react';
import { useId, useMemo } from 'react';
import { ZoomablePhoto } from '@/components/photos/photo-zoom-dialog';
import { Button } from '@/components/ui/button';
import { SearchableSelect } from '@/components/ui/searchable-select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';

/** Satu baris keranjang sebagaimana dikirim `BulkTransferController::create`. */
export type BulkTransferRow = {
    id: string;
    asset_number: string;
    name: string;
    photo_url: string | null;
    /** Lokasi saat data dimuat; dikirim kembali sebagai `expected_location_id`. */
    location_id: string;
    location_label: string;
    /** Terisi = baris akan dilewati (tidak dikirim). Hanya petunjuk tanpa kunci (S-01). */
    blocked_reason: string | null;
};

export type BulkTransferRoom = {
    id: string;
    label: string;
    main_location: string | null;
};

export type BulkTransferReason = { id: string; name: string };

export type BulkTransferChoice = { to: string; reason: string };

type Props = {
    rows: BulkTransferRow[];
    rooms: BulkTransferRoom[];
    reasons: BulkTransferReason[];
    choices: Record<string, BulkTransferChoice | undefined>;
    disabled: boolean;
    onChoose: (id: string, patch: Partial<BulkTransferChoice>) => void;
    onRemove: (id: string) => void;
};

const selectClass =
    'bg-surface border-divider text-foreground focus-visible:border-primary min-h-11 w-full border px-2.5 py-1.5 text-sm md:min-h-9';

function Thumbnail({ row }: { row: BulkTransferRow }) {
    const t = useTranslation();

    if (row.photo_url) {
        return (
            <ZoomablePhoto
                photos={[{ url: row.photo_url }]}
                title={row.asset_number}
                label={t('photo_zoom.open_asset', { name: row.name })}
                className="size-10 shrink-0"
                imgClassName="size-10 object-cover"
            />
        );
    }

    return (
        <span className="bg-surface text-foreground/70 flex size-10 shrink-0 items-center justify-center">
            <ImageOff aria-hidden="true" className="size-4" />
            <span className="sr-only">{t('asset_list.no_photo')}</span>
        </span>
    );
}

function AssetCell({ row }: { row: BulkTransferRow }) {
    return (
        <div className="flex items-center gap-3">
            <Thumbnail row={row} />
            <div className="min-w-0">
                <span className="block font-mono text-xs">
                    {row.asset_number}
                </span>
                <span className="block text-sm">{row.name}</span>
            </div>
        </div>
    );
}

/**
 * Pita "akan dilewati" (peringatan yang tidak memblokir, amber): teks, bukan
 * hanya warna. Alasan datang dari server (`blocked_reason`).
 */
function SkippedRibbon({ reason }: { reason: string }) {
    const t = useTranslation();

    return (
        <p className="border-warning-600 bg-warning-200 text-warning-800 dark:border-warning-500 dark:bg-warning-900 dark:text-warning-200 flex gap-2 border-y-2 px-3 py-2 text-[13px]">
            <TriangleAlert
                aria-hidden="true"
                className="mt-0.5 size-4 shrink-0"
            />
            <span className="grid gap-0.5">
                <span className="font-bold">
                    {t('movement_bulk.skipped_badge')}
                </span>
                <span>{reason}</span>
                <span>{t('movement_bulk.skipped_note')}</span>
            </span>
        </p>
    );
}

function DestinationSelect({
    row,
    rooms,
    value,
    disabled,
    onChange,
}: {
    row: BulkTransferRow;
    rooms: BulkTransferRoom[];
    value: string;
    disabled: boolean;
    onChange: (value: string) => void;
}) {
    const t = useTranslation();
    const id = useId();

    // Lokasi sekarang disembunyikan dari pilihan baris ini; server tetap menolak `same_location`.
    const options = useMemo(
        () =>
            rooms
                .filter((room) => room.id !== row.location_id)
                .map((room) => ({
                    value: room.id,
                    label: room.label,
                    searchText: room.main_location ?? undefined,
                })),
        [rooms, row.location_id],
    );

    return (
        <div
            role="group"
            aria-label={t('movement_bulk.destination_for', {
                number: row.asset_number,
            })}
            className={cn(disabled && 'opacity-45')}
            inert={disabled}
        >
            <SearchableSelect
                id={id}
                label={t('asset_transfer.destination_placeholder')}
                value={value}
                options={options}
                onChange={onChange}
                texts={{
                    searchPlaceholder: t(
                        'asset_transfer.destination_search.placeholder',
                    ),
                    allOption: t('asset_transfer.destination_placeholder'),
                    empty: t('asset_transfer.destination_search.empty'),
                    emptyDetail: t(
                        'asset_transfer.destination_search.empty_detail',
                    ),
                    hint: (count) =>
                        t('asset_transfer.destination_search.hint', { count }),
                    results: (count) =>
                        t('asset_transfer.destination_search.results', {
                            count,
                        }),
                    selected: (room) =>
                        t('asset_transfer.destination_search.selected', {
                            room,
                        }),
                }}
            />
        </div>
    );
}

function ReasonSelect({
    row,
    reasons,
    value,
    disabled,
    onChange,
}: {
    row: BulkTransferRow;
    reasons: BulkTransferReason[];
    value: string;
    disabled: boolean;
    onChange: (value: string) => void;
}) {
    const t = useTranslation();

    return (
        <select
            aria-label={t('movement_bulk.reason_for', {
                number: row.asset_number,
            })}
            value={reasons.some((reason) => reason.id === value) ? value : ''}
            disabled={disabled}
            onChange={(event) => onChange(event.target.value)}
            className={cn(selectClass, 'disabled:opacity-45')}
        >
            <option value="">{t('asset_transfer.reason_placeholder')}</option>
            {reasons.map((reason) => (
                <option key={reason.id} value={reason.id}>
                    {reason.name}
                </option>
            ))}
        </select>
    );
}

function RemoveButton({
    row,
    disabled,
    onRemove,
}: {
    row: BulkTransferRow;
    disabled: boolean;
    onRemove: (id: string) => void;
}) {
    const t = useTranslation();

    return (
        <Button
            type="button"
            variant="outline"
            disabled={disabled}
            aria-label={t('movement_bulk.remove_label', {
                number: row.asset_number,
            })}
            onClick={() => onRemove(row.id)}
            className="min-h-11 disabled:opacity-45 md:min-h-9"
        >
            {t('movement_bulk.remove')}
        </Button>
    );
}

/**
 * Isian keranjang Pemindahan Massal (SCR-F03): Ruangan tujuan dan Alasan per
 * aset (BR-136). Di desktop berupa tabel; di ponsel menjadi kartu vertikal
 * (FOUNDATION §7), pola `MovementTable`. Baris yang ditandai terhalang oleh
 * server tampil dengan pita "akan dilewati" dan tanpa isian: baris itu tidak
 * dikirim (G-125). Status isian dipegang pemanggil.
 */
export function BulkTransferRows({
    rows,
    rooms,
    reasons,
    choices,
    disabled,
    onChoose,
    onRemove,
}: Props) {
    const t = useTranslation();

    return (
        <>
            <div className="hidden md:block">
                <Table>
                    <caption className="sr-only">
                        {t('movement_bulk.caption')}
                    </caption>
                    <TableHeader>
                        <TableRow>
                            <TableHead>
                                {t('movement_bulk.columns.asset')}
                            </TableHead>
                            <TableHead>
                                {t('movement_bulk.columns.current')}
                            </TableHead>
                            <TableHead>
                                {t('movement_bulk.columns.destination')}
                            </TableHead>
                            <TableHead>
                                {t('movement_bulk.columns.reason')}
                            </TableHead>
                            <TableHead>
                                {t('movement_bulk.columns.actions')}
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {rows.map((row) => {
                            const choice = choices[row.id];

                            return (
                                <TableRow key={row.id}>
                                    <TableCell>
                                        <AssetCell row={row} />
                                    </TableCell>
                                    <TableCell>{row.location_label}</TableCell>
                                    {row.blocked_reason === null ? (
                                        <>
                                            <TableCell className="min-w-56">
                                                <DestinationSelect
                                                    row={row}
                                                    rooms={rooms}
                                                    value={choice?.to ?? ''}
                                                    disabled={disabled}
                                                    onChange={(to) =>
                                                        onChoose(row.id, {
                                                            to,
                                                        })
                                                    }
                                                />
                                            </TableCell>
                                            <TableCell className="min-w-44">
                                                <ReasonSelect
                                                    row={row}
                                                    reasons={reasons}
                                                    value={choice?.reason ?? ''}
                                                    disabled={disabled}
                                                    onChange={(reason) =>
                                                        onChoose(row.id, {
                                                            reason,
                                                        })
                                                    }
                                                />
                                            </TableCell>
                                        </>
                                    ) : (
                                        <TableCell colSpan={2}>
                                            <SkippedRibbon
                                                reason={row.blocked_reason}
                                            />
                                        </TableCell>
                                    )}
                                    <TableCell>
                                        <RemoveButton
                                            row={row}
                                            disabled={disabled}
                                            onRemove={onRemove}
                                        />
                                    </TableCell>
                                </TableRow>
                            );
                        })}
                    </TableBody>
                </Table>
            </div>

            <ul className="grid gap-3 md:hidden">
                {rows.map((row) => {
                    const choice = choices[row.id];

                    return (
                        <li
                            key={row.id}
                            className="border-divider grid gap-3 border p-3"
                        >
                            <AssetCell row={row} />
                            <p className="text-foreground text-[13px]">
                                <span className="font-semibold">
                                    {t('movement_bulk.columns.current')}
                                </span>
                                {': '}
                                {row.location_label}
                            </p>
                            {row.blocked_reason === null ? (
                                <>
                                    <DestinationSelect
                                        row={row}
                                        rooms={rooms}
                                        value={choice?.to ?? ''}
                                        disabled={disabled}
                                        onChange={(to) =>
                                            onChoose(row.id, { to })
                                        }
                                    />
                                    <ReasonSelect
                                        row={row}
                                        reasons={reasons}
                                        value={choice?.reason ?? ''}
                                        disabled={disabled}
                                        onChange={(reason) =>
                                            onChoose(row.id, { reason })
                                        }
                                    />
                                </>
                            ) : (
                                <SkippedRibbon reason={row.blocked_reason} />
                            )}
                            <RemoveButton
                                row={row}
                                disabled={disabled}
                                onRemove={onRemove}
                            />
                        </li>
                    );
                })}
            </ul>
        </>
    );
}
