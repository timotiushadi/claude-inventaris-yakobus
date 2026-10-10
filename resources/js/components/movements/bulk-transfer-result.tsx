import { Link } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import MovementController from '@/actions/App/Http/Controllers/Movements/MovementController';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/lib/translations';

/** `bulk_transfer_result` dari `BulkTransferController::store` (flash). */
export type BulkTransferResultData = {
    batch_id: string | null;
    moved: {
        asset_id: string;
        asset_number: string;
        name: string;
        to_room: string;
    }[];
    rejected: {
        asset_id: string;
        asset_number: string | null;
        name: string | null;
        reason: string;
        message: string;
    }[];
};

type Props = {
    result: BulkTransferResultData;
    /** Baris terhalang yang tidak dikirim saat simpan (dihitung "dilewati"). */
    skipped: number;
    canViewHistory: boolean;
};

/**
 * Hasil Pemindahan Massal (SCR-F03, ST-P6): jumlah berhasil / dilewati /
 * ditolak, daftar yang ditolak beserta alasannya. Penolakan per aset tidak
 * menggagalkan aset lain (S-03); alasan ditulis sebagai teks, bukan hanya
 * warna. Panel penegas netral (`bg-surface`), tanpa warna sukses.
 */
export function BulkTransferResult({ result, skipped, canViewHistory }: Props) {
    const t = useTranslation();
    const headingRef = useRef<HTMLHeadingElement>(null);

    // Fokus pindah pada setiap objek hasil baru (batch_id bisa null berturut-turut).
    useEffect(() => {
        headingRef.current?.focus();
    }, [result]);

    return (
        <section
            aria-labelledby="bulk-result-title"
            className="bg-surface grid gap-3 px-4 py-3.5"
        >
            <h2
                id="bulk-result-title"
                ref={headingRef}
                tabIndex={-1}
                className="text-foreground text-[15px] font-extrabold outline-none"
            >
                {t('movement_bulk.result.title')}
            </h2>

            <ul className="text-foreground flex flex-wrap gap-x-6 gap-y-1 text-sm font-bold">
                <li>
                    {t('movement_bulk.result.moved', {
                        count: result.moved.length,
                    })}
                </li>
                <li>{t('movement_bulk.result.skipped', { count: skipped })}</li>
                <li>
                    {t('movement_bulk.result.rejected', {
                        count: result.rejected.length,
                    })}
                </li>
            </ul>

            {result.rejected.length > 0 && (
                <div className="grid gap-2">
                    <h3 className="text-foreground text-[13px] font-bold">
                        {t('movement_bulk.result.rejected_title')}
                    </h3>
                    <ul className="grid gap-2">
                        {result.rejected.map((item) => (
                            <li
                                key={item.asset_id}
                                className="border-divider grid gap-0.5 border-l-2 pl-3 text-[13px]"
                            >
                                <span>
                                    <span className="font-mono text-xs">
                                        {item.asset_number ??
                                            t(
                                                'movement_bulk.result.unknown_asset',
                                            )}
                                    </span>
                                    {item.name && ` · ${item.name}`}
                                </span>
                                <span className="text-destructive">
                                    <span className="font-bold">
                                        {t(
                                            'movement_bulk.result.rejected_label',
                                        )}
                                        {': '}
                                    </span>
                                    {item.message}
                                </span>
                            </li>
                        ))}
                    </ul>
                    <p className="text-foreground text-xs">
                        {t('movement_bulk.result.rejected_note')}
                    </p>
                </div>
            )}

            {result.moved.length > 0 && (
                <details className="text-[13px]">
                    <summary className="min-h-11 cursor-pointer py-2.5 font-bold md:min-h-0 md:py-0">
                        {t('movement_bulk.result.moved_title')}
                    </summary>
                    <ul className="mt-2 grid gap-1">
                        {result.moved.map((item) => (
                            <li key={item.asset_id}>
                                {t('movement_bulk.result.moved_to', {
                                    asset: `${item.asset_number} · ${item.name}`,
                                    room: item.to_room,
                                })}
                            </li>
                        ))}
                    </ul>
                </details>
            )}

            {canViewHistory && (
                <div>
                    <Button asChild variant="outline" className="min-h-11">
                        <Link
                            href={MovementController.index({
                                query: { kind: 'massal' },
                            })}
                        >
                            {t('movement_bulk.result.history_link')}
                        </Link>
                    </Button>
                </div>
            )}
        </section>
    );
}
