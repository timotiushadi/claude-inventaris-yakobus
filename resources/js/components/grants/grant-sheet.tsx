import type { GrantSigner, GrantTransfer } from '@/components/grants/types';
import { useTranslation } from '@/lib/translations';

/**
 * CSS cetak lembar BA Hibah (tanpa dependensi baru, pola `stickers.tsx`): selama mencetak hanya
 * lembar `[data-grant-sheet]` yang terlihat, sehingga sidebar dan kepala halaman tidak ikut
 * tercetak. Margin halaman ditetapkan di sini.
 */
export const GRANT_PRINT_CSS = `
@media print {
    html, body { background: #fff !important; }
    body * { visibility: hidden; }
    [data-grant-sheet], [data-grant-sheet] * { visibility: visible; }
    [data-grant-sheet] { position: absolute; left: 0; top: 0; width: 100%; }
    @page { size: A4; margin: 1.5cm; }
}
`;

/**
 * Lembar pratinjau/cetak Berita Acara Hibah (BR-154, SCR-F12): data catatan Buku, tiga kolom
 * tanda tangan (Inventaris, Sie Sarpras tenant asal, Romo Kepala Paroki), dan penegasan bahwa
 * tenant tujuan bukan penandatangan. Tanggal BA tidak diketik: tanggal BA adalah tanggal
 * langkah Ditutup di Asal. Dipakai halaman F12 dan halaman cetak.
 */
export function GrantSheet({
    transfer,
    signers,
}: {
    transfer: GrantTransfer;
    signers: GrantSigner[];
}) {
    const t = useTranslation();
    const rows: [string, string][] = [
        [t('grant_document.preview.transfer_number'), transfer.transfer_number],
        [
            t('grant_document.preview.ba_number'),
            transfer.ba_number ?? t('grant_document.preview.ba_number_empty'),
        ],
        [t('grant_document.preview.asset_number'), transfer.asset_number],
        [t('grant_document.preview.description'), transfer.item_description],
        [t('grant_document.preview.room'), transfer.from_room_text],
        [
            t('grant_document.preview.target'),
            [transfer.target.code, transfer.target.name]
                .filter(Boolean)
                .join(' · '),
        ],
    ];

    return (
        <>
            <style>{GRANT_PRINT_CSS}</style>
            <article
                data-grant-sheet
                aria-label={t('grant_document.preview.heading')}
                className="border-divider bg-ground text-foreground grid gap-4 border p-4 print:border-0"
            >
                <header className="grid gap-1">
                    <h2 className="text-base font-extrabold">
                        {t('grant_document.preview.heading')}
                    </h2>
                    <p className="text-[13px]">
                        {t('grant_document.preview.intro')}
                    </p>
                </header>

                <dl className="grid gap-2 sm:grid-cols-2">
                    {rows.map(([label, value]) => (
                        <div key={label} className="grid gap-0.5">
                            <dt className="text-foreground/70 text-xs">
                                {label}
                            </dt>
                            <dd className="text-sm">{value}</dd>
                        </div>
                    ))}
                </dl>

                <section
                    aria-label={t('grant_document.signers.title')}
                    className="grid gap-2"
                >
                    <h3 className="text-sm font-extrabold">
                        {t('grant_document.signers.title')}
                    </h3>
                    <ul className="grid gap-3 sm:grid-cols-3">
                        {signers.map((signer) => (
                            <li
                                key={signer.key}
                                data-signer={signer.key}
                                className="border-divider grid min-h-32 content-between gap-6 border p-3 text-[13px]"
                            >
                                <span className="font-bold">
                                    {signer.label}
                                </span>
                                <span className="grid gap-1">
                                    <span className="text-foreground/70">
                                        {t('grant_document.signers.sign')}
                                    </span>
                                    <span className="border-foreground border-t pt-1">
                                        {t('grant_document.signers.name')}
                                        {': '}
                                    </span>
                                    <span>
                                        {t('grant_document.signers.date')}
                                        {': '}
                                    </span>
                                </span>
                            </li>
                        ))}
                    </ul>
                    <p className="text-foreground/70 text-xs">
                        {t('grant_document.signers.target_not_signer')}
                    </p>
                </section>
            </article>
        </>
    );
}
