import { formatDateTimeWib } from '@/lib/format';
import { useTranslation } from '@/lib/translations';

/**
 * Satu baris riwayat pemindahan di tab Detail Aset (`transfers` dari server).
 * `during_audit_period` dan `is_cancellation` ikut dikirim tetapi baru
 * dirender di 5.2 dan Fase 7.
 */
export type TransferEntry = {
    id: string;
    created_at: string;
    kind: string;
    from_room: string;
    to_room: string;
    reason: string;
    actor: string;
    during_audit_period: boolean;
    is_cancellation: boolean;
};

/**
 * Linimasa Riwayat Pemindahan (tab SCR-C03, checkpoint 5.1b), hanya-tambah
 * (BR-20, S-04): tanpa tombol, tanpa ikon pensil, tanpa menu tiga titik.
 * Terbaru di atas; server mengirim SEMUA baris. Nama Ruangan dan Alasan yang
 * kelak dibuang tetap tampil karena server membacanya apa adanya (G-73).
 * Keadaan kosong dua varian: pemegang `can.move` diarahkan ke tombol Pindahkan,
 * pembaca saja diberi tahu siapa yang mencatat.
 */
export function AssetTransferTimeline({
    transfers,
    canMove,
}: {
    transfers: TransferEntry[];
    canMove: boolean;
}) {
    const t = useTranslation();

    return (
        <div className="grid gap-3">
            <p className="bg-surface text-foreground px-3 py-2.5 text-[13px]">
                {t('movement_history.append_only')}
            </p>

            {transfers.length === 0 && (
                <p className="text-foreground py-4 text-sm">
                    {t(
                        canMove
                            ? 'asset_detail.movement_empty'
                            : 'asset_detail.movement_empty_readonly',
                    )}
                </p>
            )}

            {transfers.length > 0 && (
                <ol className="border-divider ml-2 border-l">
                    {transfers.map((entry) => (
                        <li key={entry.id} className="relative pb-5 pl-5">
                            <span
                                aria-hidden="true"
                                className="bg-foreground absolute top-1.5 -left-[5px] size-2.5"
                            />
                            <p className="text-foreground/70 text-xs">
                                <time dateTime={entry.created_at}>
                                    {formatDateTimeWib(entry.created_at)}
                                </time>
                            </p>
                            <p className="text-foreground text-sm font-bold">
                                {t('movement_history.transition', {
                                    from: entry.from_room,
                                    to: entry.to_room,
                                })}
                            </p>
                            <p className="text-foreground text-[13px]">
                                {entry.reason}
                                {' · '}
                                {t('movement_history.by', {
                                    name: entry.actor,
                                })}
                                {' · '}
                                {t(`movement_history.kind.${entry.kind}`)}
                            </p>
                        </li>
                    ))}
                </ol>
            )}
        </div>
    );
}
