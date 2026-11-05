import { createPortal } from 'react-dom';
import type { PoSheetData } from '@/components/purchase-orders/types';
import { formatCalendarDate, formatRupiahExact } from '@/lib/format';
import { useTranslation } from '@/lib/translations';

/**
 * CSS cetak lembar PO (6.6b, tanpa dependensi baru). Lembar PO bisa berhalaman banyak (sampai 100 baris), jadi
 * memakai pola Stiker (`pages/assets/stickers.tsx`) dan BUKAN pola BA Hibah (`visibility` + `position: absolute`,
 * dibuat untuk SATU halaman dan memotong isi di halaman kedua): saat mencetak seluruh aplikasi (`#app`) disembunyikan
 * dan hanya salinan lembar di `document.body` yang tampil. Kepala tabel berulang tiap halaman; baris dan blok tanda
 * tangan tidak terbelah; header hanya di halaman pertama dan tidak terbelah. Di layar salinan cetak disembunyikan.
 */
export const PO_PRINT_CSS = `
[data-po-print-root] { display: none; }
@media print {
    html, body { background: #fff !important; }
    #app { display: none !important; }
    [data-po-print-root] { display: block !important; }
    [data-po-print-root] thead { display: table-header-group; }
    [data-po-print-root] tr, [data-po-print-root] [data-po-signatures] { break-inside: avoid; }
    [data-po-print-root] [data-po-header] { break-inside: avoid; }
    @page { size: A4; margin: 1.5cm; }
}
`;

/**
 * Lembar PO (SCR-G07, Q2; header 6.6c): hitam di atas putih seperti kertas, huruf Archivo (Design Foundation, tanpa
 * serif). Baris atas: logo Penerbit (atau nama tenant bila belum ada) di kiri; "Purchase Order", "No. : ...", dan
 * "Jenis · Status · Revisi N" (revisi ISI dari server, Q-A) di kanan. Lalu meta (Tanggal, Diterbitkan oleh, Perihal,
 * Rencana Pengerjaan), dua kolom Penerbit dan Tujuan (Mitra), deskripsi masalah dan catatan bila ada, tabel baris,
 * total, dan dua blok tanda tangan berlabel peran saja (Sie Sarpras, Romo; tanpa nama dan tanpa tanggal, BR-36).
 * Rekening bank dan "terbilang" TIDAK dimuat. Uang selalu dari string server.
 *
 * Logo TANPA `loading="lazy"`: salinan cetak ada di portal yang `display: none` di layar, dan gambar lazy tidak
 * dimuat di sana sehingga logo hilang dari cetakan.
 */
export function PoSheet({ sheet }: { sheet: PoSheetData }) {
    const t = useTranslation();
    const empty = '—';
    const hasPlan =
        sheet.planned_start_date !== null && sheet.planned_end_date !== null;

    return (
        <article
            data-po-sheet
            aria-label={t('purchase_order.sheet.heading')}
            className="grid gap-4 bg-white p-6 text-[13px] text-black"
        >
            <header data-po-header className="grid gap-4">
                <div className="grid grid-cols-2 items-start gap-4">
                    <div>
                        {sheet.issuer.logo_url !== null ? (
                            <img
                                src={sheet.issuer.logo_url}
                                alt={t('purchase_order.sheet.logo_alt', {
                                    name: sheet.issuer.name,
                                })}
                                className="h-[2.2cm] w-auto"
                            />
                        ) : (
                            <p className="text-base font-extrabold">
                                {sheet.issuer.name}
                            </p>
                        )}
                    </div>
                    <div className="grid justify-items-end gap-0.5 text-right">
                        <h2 className="text-2xl font-extrabold">
                            {t('purchase_order.sheet.heading')}
                        </h2>
                        <p className="font-bold">
                            {t('purchase_order.sheet.no')}{' '}
                            <span className="font-mono break-all">
                                {sheet.po_number}
                            </span>
                        </p>
                        <p className="text-xs">
                            {t(`purchase_order.type.${sheet.po_type}`)}
                            {' · '}
                            {t(`purchase_order.status.${sheet.status}`)}
                            {' · '}
                            {t('purchase_order.sheet.revision', {
                                number: sheet.revision,
                            })}
                        </p>
                    </div>
                </div>

                <dl className="grid grid-cols-[auto_auto_1fr] gap-x-2 gap-y-1">
                    <MetaRow label={t('purchase_order.sheet.date')}>
                        {formatCalendarDate(sheet.document_date)}
                    </MetaRow>
                    <MetaRow label={t('purchase_order.sheet.issued_by')}>
                        {sheet.issued_by}
                    </MetaRow>
                    <MetaRow label={t('purchase_order.sheet.subject')}>
                        {sheet.subject ?? empty}
                    </MetaRow>
                    <MetaRow label={t('purchase_order.sheet.plan')}>
                        {hasPlan
                            ? t('purchase_order.sheet.plan_range', {
                                  start: formatCalendarDate(
                                      sheet.planned_start_date,
                                  ),
                                  end: formatCalendarDate(
                                      sheet.planned_end_date,
                                  ),
                              })
                            : empty}
                    </MetaRow>
                </dl>

                <div className="grid grid-cols-2 gap-6">
                    <Party
                        title={t('purchase_order.sheet.issuer')}
                        name={sheet.issuer.name}
                        address={sheet.issuer.address}
                        phone={sheet.issuer.phone}
                    />
                    <Party
                        title={t('purchase_order.sheet.recipient')}
                        name={sheet.mitra.name}
                        address={sheet.mitra.address}
                        pic={sheet.mitra.contact_pic}
                        phone={sheet.mitra.phone}
                    />
                </div>
            </header>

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

function MetaRow({ label, children }: { label: string; children: string }) {
    return (
        <>
            <dt className="font-bold">{label}</dt>
            <dd aria-hidden="true">:</dd>
            <dd>{children}</dd>
        </>
    );
}

/** Kolom Penerbit atau Tujuan: judul dengan garis ganda, nama, alamat, (PIC), baris kosong, "Telp : ...". */
function Party({
    title,
    name,
    address,
    pic,
    phone,
}: {
    title: string;
    name: string;
    address: string | null;
    pic?: string;
    phone: string | null;
}) {
    const t = useTranslation();

    return (
        <section className="grid content-start gap-0.5">
            <h3 className="mb-1 border-b-[3px] border-double border-black pb-1 font-bold">
                {title}
            </h3>
            <p className="font-bold">{name}</p>
            <p className="whitespace-pre-line">{address ?? '—'}</p>
            {pic !== undefined && (
                <p>{t('purchase_order.sheet.pic', { value: pic })}</p>
            )}
            <p aria-hidden="true">&nbsp;</p>
            <p>{t('purchase_order.sheet.phone', { value: phone ?? '—' })}</p>
        </section>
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
