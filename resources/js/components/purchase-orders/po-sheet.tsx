import { createPortal } from 'react-dom';
import type { PoSheetData } from '@/components/purchase-orders/types';
import { formatDateTimeWib, formatRupiahExact } from '@/lib/format';
import { useTranslation } from '@/lib/translations';

/**
 * CSS cetak lembar PO (6.6b, tanpa dependensi baru). Lembar PO bisa berhalaman banyak (sampai 100 baris), jadi
 * memakai pola Stiker (`pages/assets/stickers.tsx`) dan BUKAN pola BA Hibah (`visibility` + `position: absolute`,
 * dibuat untuk SATU halaman dan memotong isi di halaman kedua): saat mencetak seluruh aplikasi (`#app`) disembunyikan
 * dan hanya salinan lembar di `document.body` yang tampil. Kepala tabel berulang tiap halaman; baris dan blok tanda
 * tangan tidak terbelah. Di layar salinan cetak disembunyikan.
 */
export const PO_PRINT_CSS = `
[data-po-print-root] { display: none; }
@media print {
    html, body { background: #fff !important; }
    #app { display: none !important; }
    [data-po-print-root] { display: block !important; }
    [data-po-print-root] thead { display: table-header-group; }
    [data-po-print-root] tr, [data-po-print-root] [data-po-signatures] { break-inside: avoid; }
    @page { size: A4; margin: 1.5cm; }
}
`;

/**
 * Lembar PO (SCR-G07, Q2): hitam di atas putih seperti kertas. Memuat nama tenant, nomor, jenis, status, "Revisi N"
 * (revisi ISI dari server, Q-A), tanggal dibuat (WIB), Mitra (nama, alamat, penanggung jawab), deskripsi masalah dan
 * catatan bila ada, tabel baris, total, dan dua blok tanda tangan berlabel peran saja (Sie Sarpras, Romo; tanpa nama
 * dan tanpa tanggal, BR-36). Rekening bank dan "terbilang" TIDAK dimuat. Uang selalu dari string server.
 */
export function PoSheet({ sheet }: { sheet: PoSheetData }) {
    const t = useTranslation();

    return (
        <article
            data-po-sheet
            aria-label={t('purchase_order.sheet.heading')}
            className="grid gap-4 bg-white p-6 text-[13px] text-black"
        >
            <header className="grid gap-1 border-b border-black pb-3">
                <p className="text-xs">{sheet.tenant_name}</p>
                <h2 className="text-lg font-extrabold">
                    {t('purchase_order.sheet.heading')}
                </h2>
                <p className="font-mono text-sm font-bold break-all">
                    {sheet.po_number}
                </p>
                <p className="text-xs font-bold">
                    {t('purchase_order.sheet.revision', {
                        number: sheet.revision,
                    })}
                </p>
            </header>

            <dl className="grid grid-cols-2 gap-x-6 gap-y-2">
                <Row label={t('purchase_order.sheet.type')}>
                    {t(`purchase_order.type.${sheet.po_type}`)}
                </Row>
                <Row label={t('purchase_order.sheet.status')}>
                    {t(`purchase_order.status.${sheet.status}`)}
                </Row>
                <Row label={t('purchase_order.sheet.created_at')}>
                    {sheet.created_at === null
                        ? '—'
                        : formatDateTimeWib(sheet.created_at)}
                </Row>
            </dl>

            <section className="grid gap-1 border-t border-black pt-3">
                <dl className="grid gap-1">
                    <Row label={t('purchase_order.sheet.mitra')}>
                        {sheet.mitra.name}
                    </Row>
                    <Row label={t('purchase_order.sheet.mitra_address')}>
                        {sheet.mitra.address}
                    </Row>
                    <Row label={t('purchase_order.sheet.mitra_pic')}>
                        {sheet.mitra.contact_pic}
                    </Row>
                </dl>
            </section>

            {sheet.problem_description !== null && (
                <section className="grid gap-0.5">
                    <h3 className="text-xs font-bold uppercase">
                        {t('purchase_order.sheet.problem')}
                    </h3>
                    <p className="whitespace-pre-line">
                        {sheet.problem_description}
                    </p>
                </section>
            )}

            {sheet.note !== null && (
                <section className="grid gap-0.5">
                    <h3 className="text-xs font-bold uppercase">
                        {t('purchase_order.sheet.note')}
                    </h3>
                    <p className="whitespace-pre-line">{sheet.note}</p>
                </section>
            )}

            <table className="w-full border-collapse text-left text-xs">
                <thead>
                    <tr className="border-y border-black">
                        <Th>
                            {t('purchase_order.sheet.columns.asset_number')}
                        </Th>
                        <Th>{t('purchase_order.sheet.columns.name')}</Th>
                        <Th>{t('purchase_order.sheet.columns.room')}</Th>
                        <Th>{t('purchase_order.sheet.columns.note')}</Th>
                        <Th right>
                            {t('purchase_order.sheet.columns.unit_price')}
                        </Th>
                        <Th right>
                            {t('purchase_order.sheet.columns.quantity')}
                        </Th>
                        <Th right>{t('purchase_order.sheet.columns.total')}</Th>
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
                            <td className="px-1.5 py-1">{item.note ?? ''}</td>
                            <td className="px-1.5 py-1 text-right whitespace-nowrap">
                                {formatRupiahExact(item.unit_price)}
                            </td>
                            <td className="px-1.5 py-1 text-right">
                                {item.quantity}
                            </td>
                            <td className="px-1.5 py-1 text-right whitespace-nowrap">
                                {formatRupiahExact(item.total_price)}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>

            <p className="flex justify-end gap-3 text-sm font-extrabold">
                <span>{t('purchase_order.sheet.total')}</span>
                <span>{formatRupiahExact(sheet.total_value)}</span>
            </p>

            <section
                data-po-signatures
                aria-label={t('purchase_order.sheet.signatures_title')}
                className="grid gap-2"
            >
                <h3 className="text-xs font-bold uppercase">
                    {t('purchase_order.sheet.signatures_title')}
                </h3>
                <div className="grid grid-cols-2 gap-6">
                    {(
                        [
                            ['sarpras', 'purchase_order.sheet.sign_sarpras'],
                            ['romo', 'purchase_order.sheet.sign_romo'],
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

function Row({ label, children }: { label: string; children: string }) {
    return (
        <div className="grid gap-0.5">
            <dt className="text-xs text-black/70">{label}</dt>
            <dd>{children}</dd>
        </div>
    );
}

function Th({
    children,
    right = false,
}: {
    children: string;
    right?: boolean;
}) {
    return (
        <th
            scope="col"
            className={`px-1.5 py-1 font-bold ${right ? 'text-right' : ''}`}
        >
            {children}
        </th>
    );
}

/**
 * Salinan lembar yang TERCETAK: portal ke `document.body` di luar `#app` (lihat {@link PO_PRINT_CSS}), disembunyikan
 * dari pembaca layar (`aria-hidden`) supaya lembar tidak terbaca dua kali. Kerangka aplikasi hanya dirender sekali
 * (issue #192), jadi satu portal aktif; trik `beforeprint` Stiker tidak diperlukan.
 */
export function PoPrintPortal({ sheet }: { sheet: PoSheetData }) {
    if (typeof document === 'undefined') {
        return null;
    }

    return createPortal(
        <div data-po-print-root aria-hidden="true">
            <style>{PO_PRINT_CSS}</style>
            <PoSheet sheet={sheet} />
        </div>,
        document.body,
    );
}
