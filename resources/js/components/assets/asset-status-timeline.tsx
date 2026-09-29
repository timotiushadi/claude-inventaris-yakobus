import { useTranslation } from '@/lib/translations';

export type StatusHistoryEntry = {
    id: string;
    created_at: string;
    from_status: string;
    to_status: string;
    source: string;
    changed_by: string;
    note: string | null;
};

const dateTime = new Intl.DateTimeFormat('id-ID', {
    dateStyle: 'long',
    timeStyle: 'short',
    timeZone: 'Asia/Jakarta',
});

const dateOnly = new Intl.DateTimeFormat('id-ID', {
    dateStyle: 'long',
    timeZone: 'Asia/Jakarta',
});

/**
 * Linimasa Riwayat Status (SCR-C14), hanya-tambah (BR-20, S-04): tanpa
 * tombol, tanpa ikon pensil, tanpa menu tiga titik. Terbaru di atas; baris
 * terbawah adalah penanda tanggal pencatatan aset, karena aset baru tidak
 * punya baris riwayat awal.
 */
export function AssetStatusTimeline({
    history,
    recordedAt,
}: {
    history: StatusHistoryEntry[];
    recordedAt: string | null;
}) {
    const t = useTranslation();

    return (
        <div className="grid gap-3">
            <p className="bg-surface text-foreground px-3 py-2.5 text-[13px]">
                {t('asset_status_history.append_only')}
            </p>

            {history.length === 0 && (
                <p className="text-foreground py-4 text-sm">
                    {t('asset_status_history.empty')}
                </p>
            )}

            <ol className="border-divider ml-2 border-l">
                {history.map((entry) => (
                    <li key={entry.id} className="relative pb-5 pl-5">
                        <span
                            aria-hidden="true"
                            className="bg-foreground absolute top-1.5 -left-[5px] size-2.5"
                        />
                        <p className="text-foreground/70 text-xs">
                            <time dateTime={entry.created_at}>
                                {dateTime.format(new Date(entry.created_at))}
                            </time>
                        </p>
                        <p className="text-foreground text-sm font-bold">
                            {t('asset_status_history.transition', {
                                from: entry.from_status,
                                to: entry.to_status,
                            })}
                        </p>
                        <p className="text-foreground text-[13px]">
                            {t('asset_status_history.by', {
                                name: entry.changed_by,
                            })}
                            {' · '}
                            {t('asset_status_history.source_label')}:{' '}
                            {t(`asset_status_history.source.${entry.source}`)}
                        </p>
                        {entry.note && (
                            <p className="text-foreground mt-1 text-[13px]">
                                <span className="font-bold">
                                    {t('asset_status_history.note_label')}:
                                </span>{' '}
                                {entry.note}
                            </p>
                        )}
                    </li>
                ))}
            </ol>

            {recordedAt && (
                <p className="text-foreground/70 text-xs">
                    {t('asset_status_history.recorded', {
                        date: dateOnly.format(new Date(recordedAt)),
                    })}
                </p>
            )}
        </div>
    );
}
