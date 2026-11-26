import { useId, useRef, useState } from 'react';
import { PoCompleteDialog } from '@/components/purchase-orders/po-complete-dialog';
import type {
    CrosscheckAssetRow,
    CrosscheckData,
} from '@/components/purchase-orders/types';
import { Button } from '@/components/ui/button';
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

type Props = {
    order: {
        id: string;
        po_number: string;
        revision: number;
        status: string;
        mitra: string;
    };
    assetCount: number;
    crosscheck: CrosscheckData;
    /** Policy `complete` DAN status Dalam Pengerjaan (server); tombol hanya dirender bila true. */
    canComplete: boolean;
    /** Teks alasan tombol nonaktif dari server; null bila boleh. */
    completeBlockedReason: string | null;
};

/**
 * Isi tab Crosscheck Detail PO (SCR-G14, checkpoint 6.11b, FR-14, BR-46). Klien HANYA menampilkan: angka, `passes`, dan
 * `has_open_session` datang dari server (tanpa menghitung ulang, tanpa mengurutkan, tanpa tanggal sendiri). Teks vendor
 * (`work_note`, `urgent_note`) dirender sebagai TEKS React (`whitespace-pre-wrap break-words`), tidak pernah HTML. Tanpa foto
 * (penyaji foto petugas milik tab Usulan Status). Tombol Nyatakan Selesai (cadangan Q-G1) hanya bagi `canComplete`, nonaktif
 * beralasan (`aria-disabled` + alasan terlihat) bila crosscheck belum lolos atau ada sesi terbuka; dialognya sama dengan header.
 * Daftar per aset: tabel (md ke atas) dan kartu (di bawahnya) sebagai dua set DOM yang disembunyikan CSS selama baris tanpa
 * dialog atau menu.
 */
export function PoCrosscheckPanel({
    order,
    assetCount,
    crosscheck,
    canComplete,
    completeBlockedReason,
}: Props) {
    const t = useTranslation();
    const reasonId = useId();
    const [completeOpen, setCompleteOpen] = useState(false);
    const completeRef = useRef<HTMLButtonElement>(null);
    const { summary, assets } = crosscheck;
    const urgent = assets.filter((row) => row.is_unrepairable);
    const empty = t('purchase_order.crosscheck.empty_value');

    return (
        <section
            aria-labelledby="po-crosscheck-heading"
            className="text-foreground grid gap-4 text-[13px]"
        >
            <div className="grid gap-1">
                <h2
                    id="po-crosscheck-heading"
                    className="text-sm font-extrabold"
                >
                    {t('purchase_order.crosscheck.heading')}
                </h2>
                <p className="text-foreground/70 text-xs">
                    {t('purchase_order.crosscheck.intro')}
                </p>
            </div>

            <div
                role="group"
                aria-label={t('purchase_order.crosscheck.summary_label')}
                className="bg-surface grid gap-1 px-3 py-2.5"
            >
                <p className="font-bold">
                    {summary.passes
                        ? t('purchase_order.crosscheck.passes')
                        : t('purchase_order.crosscheck.not_passes')}
                </p>
                <p>
                    {t('purchase_order.crosscheck.finished', {
                        done: summary.finished_total,
                        total: summary.items_total,
                    })}
                </p>
                {summary.in_progress > 0 && (
                    <p>
                        {t('purchase_order.crosscheck.in_progress', {
                            count: summary.in_progress,
                        })}
                    </p>
                )}
                {summary.not_started > 0 && (
                    <p>
                        {t('purchase_order.crosscheck.not_started', {
                            count: summary.not_started,
                        })}
                    </p>
                )}
                {summary.unrepairable_count > 0 && (
                    <p>
                        {t('purchase_order.crosscheck.unrepairable', {
                            count: summary.unrepairable_count,
                        })}
                    </p>
                )}
                {crosscheck.has_open_session && (
                    <p>{t('purchase_order.crosscheck.open_session')}</p>
                )}
                {summary.incomplete.length > 0 && (
                    <p className="break-words">
                        {t('purchase_order.crosscheck.incomplete', {
                            assets: summary.incomplete.join(', '),
                        })}
                    </p>
                )}
            </div>

            {urgent.length > 0 && (
                <section
                    aria-labelledby="po-crosscheck-urgent"
                    className="bg-surface grid gap-1.5 px-3 py-2.5"
                >
                    <h3 id="po-crosscheck-urgent" className="font-extrabold">
                        {t('purchase_order.crosscheck.urgent_title')}
                    </h3>
                    <ul className="grid gap-1.5">
                        {urgent.map((row) => (
                            <li key={row.asset_number} className="grid gap-0.5">
                                <span>
                                    <span className="font-mono text-xs font-bold">
                                        {row.asset_number}
                                    </span>{' '}
                                    {row.name}
                                </span>
                                <span className="break-words whitespace-pre-wrap">
                                    {t(
                                        'purchase_order.crosscheck.urgent_note',
                                        {
                                            note: row.urgent_note ?? empty,
                                        },
                                    )}
                                </span>
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            {canComplete && (
                <div className="grid max-w-md justify-items-start gap-1.5">
                    <p className="text-foreground/70 text-xs">
                        {t('purchase_order.crosscheck.complete_ready')}
                    </p>
                    {completeBlockedReason === null ? (
                        <Button
                            ref={completeRef}
                            type="button"
                            onClick={() => setCompleteOpen(true)}
                            className="min-h-11"
                        >
                            {t('purchase_order.complete.trigger')}
                        </Button>
                    ) : (
                        <>
                            <Button
                                type="button"
                                variant="outline"
                                aria-disabled="true"
                                aria-describedby={reasonId}
                                onClick={(event) => event.preventDefault()}
                                className="min-h-11 aria-disabled:opacity-45"
                            >
                                {t('purchase_order.complete.trigger')}
                            </Button>
                            <p
                                id={reasonId}
                                className="text-foreground text-xs"
                            >
                                {completeBlockedReason}
                            </p>
                        </>
                    )}
                </div>
            )}

            {order.status !== 'dalam_pengerjaan' && (
                <p className="text-foreground/70 text-xs">
                    {t('purchase_order.crosscheck.complete_done')}
                </p>
            )}

            {assets.length > 0 && (
                <>
                    <div className="hidden md:block">
                        <Table>
                            <caption className="sr-only">
                                {t('purchase_order.crosscheck.caption')}
                            </caption>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>
                                        {t(
                                            'purchase_order.crosscheck.columns.asset',
                                        )}
                                    </TableHead>
                                    <TableHead>
                                        {t(
                                            'purchase_order.crosscheck.columns.state',
                                        )}
                                    </TableHead>
                                    <TableHead>
                                        {t(
                                            'purchase_order.crosscheck.columns.started',
                                        )}
                                    </TableHead>
                                    <TableHead>
                                        {t(
                                            'purchase_order.crosscheck.columns.finished',
                                        )}
                                    </TableHead>
                                    <TableHead>
                                        {t(
                                            'purchase_order.crosscheck.columns.photos',
                                        )}
                                    </TableHead>
                                    <TableHead>
                                        {t(
                                            'purchase_order.crosscheck.columns.note',
                                        )}
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {assets.map((row) => (
                                    <TableRow key={row.asset_number}>
                                        <TableCell>
                                            <AssetCell row={row} />
                                        </TableCell>
                                        <TableCell>
                                            {t(
                                                `purchase_order.crosscheck.state.${row.state}`,
                                            )}
                                        </TableCell>
                                        <TableCell className="whitespace-nowrap">
                                            {row.started_at === null
                                                ? empty
                                                : formatDateTimeWib(
                                                      row.started_at,
                                                  )}
                                        </TableCell>
                                        <TableCell className="whitespace-nowrap">
                                            {row.finished_at === null
                                                ? empty
                                                : formatDateTimeWib(
                                                      row.finished_at,
                                                  )}
                                        </TableCell>
                                        <TableCell className="whitespace-nowrap">
                                            <PhotoCount row={row} />
                                        </TableCell>
                                        <TableCell className="break-words whitespace-pre-wrap">
                                            {row.work_note ?? empty}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>

                    <ul className="grid gap-3 md:hidden">
                        {assets.map((row) => (
                            <li
                                key={row.asset_number}
                                className="border-divider grid gap-1 border-b pb-2.5"
                            >
                                <AssetCell row={row} />
                                <p>
                                    {t(
                                        `purchase_order.crosscheck.state.${row.state}`,
                                    )}
                                </p>
                                <p className="text-foreground/70 text-xs">
                                    {t(
                                        'purchase_order.crosscheck.columns.started',
                                    )}
                                    :{' '}
                                    {row.started_at === null
                                        ? empty
                                        : formatDateTimeWib(row.started_at)}
                                </p>
                                <p className="text-foreground/70 text-xs">
                                    {t(
                                        'purchase_order.crosscheck.columns.finished',
                                    )}
                                    :{' '}
                                    {row.finished_at === null
                                        ? empty
                                        : formatDateTimeWib(row.finished_at)}
                                </p>
                                <p className="text-xs">
                                    <PhotoCount row={row} />
                                </p>
                                {row.work_note !== null && (
                                    <p className="text-xs break-words whitespace-pre-wrap">
                                        {row.work_note}
                                    </p>
                                )}
                            </li>
                        ))}
                    </ul>
                </>
            )}

            {canComplete && (
                <PoCompleteDialog
                    open={completeOpen}
                    onOpenChange={setCompleteOpen}
                    order={{
                        id: order.id,
                        po_number: order.po_number,
                        revision: order.revision,
                        status: order.status,
                        mitra: order.mitra,
                        asset_count: assetCount,
                    }}
                    restoreFocusTo={completeRef}
                />
            )}
        </section>
    );
}

function AssetCell({ row }: { row: CrosscheckAssetRow }) {
    const t = useTranslation();

    return (
        <>
            <span className="font-mono text-xs font-bold">
                {row.asset_number}
            </span>
            <span className="block text-sm">{row.name}</span>
            {row.is_unrepairable && (
                <span className="block text-xs font-bold">
                    {t('purchase_order.crosscheck.urgent_title')}
                </span>
            )}
        </>
    );
}

function PhotoCount({ row }: { row: CrosscheckAssetRow }) {
    const t = useTranslation();

    return (
        <>
            {t('purchase_order.crosscheck.photos', {
                before: row.photos_before,
                after: row.photos_after,
            })}
        </>
    );
}
