import { createPortal } from 'react-dom';
import { PO_PRINT_CSS } from '@/components/purchase-orders/po-sheet';
import type { ConfirmationSheetData } from '@/components/purchase-orders/types';
import { formatCalendarDate } from '@/lib/format';
import { useTranslation } from '@/lib/translations';

/**
 * Lembar Draft Konfirmasi Penyelesaian Pemeliharaan (SCR-G12, checkpoint 6.11b): A4, hitam di atas putih, huruf Archivo,
 * pola `PoSheet` (CSS cetak dan portal di luar `#app` dipakai bersama lewat `PO_PRINT_CSS` dan atribut `data-po-print-root`).
 * Isi: logo/nama Penerbit, judul, nomor PO, Perihal, Vendor, tanggal terbit, nama petugas M&E yang diketik penerbit, daftar
 * aset (nomor, nama, ruangan), dan TIGA blok tanda tangan (Vendor, Petugas M&E, Sie Sarpras) berlabel peran saja. Tanpa harga.
 * Logo tanpa `loading="lazy"` (salinan cetak ada di portal `display: none` di layar).
 */
export function ConfirmationSheet({ sheet }: { sheet: ConfirmationSheetData }) {
    const t = useTranslation();
    const empty = t('purchase_order.confirmation.sheet.empty_value');

    return (
        <article
            data-po-sheet
            aria-label={t('purchase_order.confirmation.sheet.heading')}
            className="grid gap-4 bg-white p-6 text-[13px] text-black"
        >
            <header data-po-header className="grid gap-4">
                <div className="grid grid-cols-2 items-start gap-4">
                    <div>
                        {sheet.issuer.logo_url !== null ? (
                            <img
                                src={sheet.issuer.logo_url}
                                alt={t(
                                    'purchase_order.confirmation.sheet.logo_alt',
                                    { name: sheet.issuer.name },
                                )}
                                className="h-[2.2cm] w-auto"
                            />
                        ) : (
                            <p className="text-base font-extrabold">
                                {sheet.issuer.name}
                            </p>
                        )}
                    </div>
                    <div className="grid justify-items-end gap-0.5 text-right">
                        <h2 className="text-xl font-extrabold">
                            {t('purchase_order.confirmation.sheet.heading')}
                        </h2>
                        <p className="font-bold">
                            {t('purchase_order.confirmation.sheet.no')}{' '}
                            <span className="font-mono break-all">
                                {sheet.po_number}
                            </span>
                        </p>
                    </div>
                </div>

                <dl className="grid grid-cols-[auto_auto_1fr] gap-x-2 gap-y-1">
                    <MetaRow
                        label={t('purchase_order.confirmation.sheet.date')}
                    >
                        {sheet.issued_on === null
                            ? empty
                            : formatCalendarDate(sheet.issued_on)}
                    </MetaRow>
                    <MetaRow
                        label={t('purchase_order.confirmation.sheet.subject')}
                    >
                        {sheet.subject ?? empty}
                    </MetaRow>
                    <MetaRow
                        label={t('purchase_order.confirmation.sheet.mitra')}
                    >
                        {sheet.mitra_name}
                    </MetaRow>
                    <MetaRow label={t('purchase_order.confirmation.sheet.me')}>
                        {sheet.me_name ?? empty}
                    </MetaRow>
                </dl>
            </header>

            <p>{t('purchase_order.confirmation.sheet.statement')}</p>

            <section className="grid gap-1">
                <h3 className="text-xs font-bold uppercase">
                    {t('purchase_order.confirmation.sheet.assets_title')}
                </h3>
                <table className="w-full border-collapse text-left text-xs">
                    <thead>
                        <tr className="border-y border-black">
                            <Th>
                                {t(
                                    'purchase_order.confirmation.sheet.columns.asset_number',
                                )}
                            </Th>
                            <Th>
                                {t(
                                    'purchase_order.confirmation.sheet.columns.name',
                                )}
                            </Th>
                            <Th>
                                {t(
                                    'purchase_order.confirmation.sheet.columns.room',
                                )}
                            </Th>
                        </tr>
                    </thead>
                    <tbody>
                        {sheet.items.map((item) => (
                            <tr
                                key={item.asset_number}
                                className="border-b border-black/40 align-top"
                            >
                                <td className="px-1.5 py-1 font-mono">
                                    {item.asset_number}
                                </td>
                                <td className="px-1.5 py-1">{item.name}</td>
                                <td className="px-1.5 py-1">{item.room}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </section>

            <section
                data-po-signatures
                aria-label={t(
                    'purchase_order.confirmation.sheet.signatures_title',
                )}
                className="grid gap-2"
            >
                <h3 className="text-xs font-bold uppercase">
                    {t('purchase_order.confirmation.sheet.signatures_title')}
                </h3>
                <div className="grid grid-cols-3 gap-4">
                    {(
                        [
                            [
                                'vendor',
                                'purchase_order.confirmation.sheet.sign_vendor',
                            ],
                            ['me', 'purchase_order.confirmation.sheet.sign_me'],
                            [
                                'sarpras',
                                'purchase_order.confirmation.sheet.sign_sarpras',
                            ],
                        ] as const
                    ).map(([key, label]) => (
                        <div
                            key={key}
                            data-signature={key}
                            className="grid min-h-28 content-between gap-10 border border-black p-3"
                        >
                            <span className="font-bold">{t(label)}</span>
                            <span className="border-t border-black" />
                        </div>
                    ))}
                </div>
            </section>
        </article>
    );
}

function MetaRow({ label, children }: { label: string; children: string }) {
    return (
        <>
            <dt className="font-bold">{label}</dt>
            <dd aria-hidden="true">:</dd>
            <dd>{children}</dd>
        </>
    );
}

function Th({ children }: { children: string }) {
    return (
        <th scope="col" className="px-1.5 py-1 font-bold">
            {children}
        </th>
    );
}

/** Salinan lembar yang TERCETAK: portal ke `document.body` di luar `#app`, disembunyikan dari pembaca layar (`aria-hidden`). */
export function ConfirmationPrintPortal({
    sheet,
}: {
    sheet: ConfirmationSheetData;
}) {
    if (typeof document === 'undefined') {
        return null;
    }

    return createPortal(
        <div data-po-print-root aria-hidden="true">
            <style>{PO_PRINT_CSS}</style>
            <ConfirmationSheet sheet={sheet} />
        </div>,
        document.body,
    );
}
