import { Head, Link } from '@inertiajs/react';
import GrantController from '@/actions/App/Http/Controllers/Movements/GrantController';
import TransferLedgerController from '@/actions/App/Http/Controllers/Movements/TransferLedgerController';
import { GrantCancelDialog } from '@/components/grants/grant-cancel-dialog';
import { GrantSheet } from '@/components/grants/grant-sheet';
import { GrantUploadForm } from '@/components/grants/grant-upload-form';
import type { GrantPageProps, GrantValuation } from '@/components/grants/types';
import { Button } from '@/components/ui/button';
import {
    formatCalendarDate,
    formatDateTimeWib,
    formatRupiahExact,
} from '@/lib/format';
import { useTranslation } from '@/lib/translations';

/** Tanggal perolehan potret nilai sebagai tanggal kalender murni (tanpa `new Date`). */
function acquiredDate(valuation: GrantValuation): string {
    const {
        acquired_year: year,
        acquired_month: month,
        acquired_day: day,
    } = valuation;

    if (year === null || month === null || day === null) {
        return '—';
    }

    return formatCalendarDate(
        `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`,
    );
}

/**
 * SCR-F12 Cetak & Unggah BA Hibah (`grant_document`), checkpoint 5.6a, SISI ASAL saja. Pola
 * dokumen ST-P5: pratinjau BA dengan tiga kolom tanda tangan, Cetak, lalu Unggah BA final
 * (Admin dan Inventaris). Blok unggah dan tombol Batalkan HANYA dirender bagi yang berwenang dan
 * selama Diajukan; bagi yang lain tidak ada di DOM (bukan nonaktif). Linimasa langkah hanya
 * dibaca (hanya-tambah, S-04). Tanggal BA = tanggal langkah Ditutup di Asal. Berkas BA hanya
 * lewat rute berkas (controller + Policy), tidak pernah URL publik.
 */
export default function GrantShow({
    transfer,
    signers,
    can,
    document_href: documentHref,
    max_kb: maxKb,
    accepted_extensions: acceptedExtensions,
}: GrantPageProps) {
    const t = useTranslation();
    const cancelled = transfer.status === 'dibatalkan';
    const stateKey = cancelled ? null : transfer.status;

    return (
        <>
            <Head
                title={t('grant_document.title', {
                    number: transfer.transfer_number,
                })}
            />

            <div className="flex h-full max-w-[860px] flex-1 flex-col gap-5 p-4">
                <div className="flex flex-wrap items-start justify-between gap-2">
                    <div className="grid gap-1">
                        <h1 className="text-h5 text-foreground font-extrabold">
                            {t('grant_document.title', {
                                number: transfer.transfer_number,
                            })}
                        </h1>
                        <p className="text-foreground text-[13px]">
                            {t('grant_document.subtitle')}
                        </p>
                    </div>
                    <div className="flex flex-wrap items-start gap-2">
                        <Button asChild variant="outline" className="min-h-11">
                            <Link href={transfer.asset_href}>
                                {t('grant_document.asset_link')}
                            </Link>
                        </Button>
                        <Button asChild variant="outline" className="min-h-11">
                            <Link href={TransferLedgerController.index()}>
                                {t('grant_document.ledger_link')}
                            </Link>
                        </Button>
                    </div>
                </div>

                <section
                    aria-label={t('grant_document.status_label')}
                    className="bg-surface text-foreground grid gap-1 px-3 py-2.5 text-[13px]"
                    aria-live="polite"
                >
                    <p className="font-bold">
                        {t('grant_document.status_label')}:{' '}
                        {t(`transfer_ledger.status.${transfer.status}`)}
                    </p>
                    {cancelled ? (
                        <>
                            <p className="font-bold">
                                {t('grant_document.state.dibatalkan_title')}
                            </p>
                            <p>
                                {t('grant_document.state.dibatalkan', {
                                    reason: transfer.cancel_reason ?? '—',
                                })}
                            </p>
                        </>
                    ) : (
                        <p>{t(`grant_document.state.${stateKey}`)}</p>
                    )}
                    {transfer.to_asset_number !== null && (
                        <p>
                            {t('grant_document.preview.to_asset_number')}:{' '}
                            <span className="font-mono">
                                {transfer.to_asset_number}
                            </span>
                        </p>
                    )}
                </section>

                <div className="flex flex-wrap items-center gap-2">
                    {can.print && (
                        <Button asChild className="min-h-11">
                            <Link href={GrantController.print(transfer.id)}>
                                {t('grant_document.print.open')}
                            </Link>
                        </Button>
                    )}
                    {documentHref !== null && (
                        <Button asChild variant="outline" className="min-h-11">
                            <a
                                href={documentHref}
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                {t('grant_document.file.link')}
                            </a>
                        </Button>
                    )}
                    {can.cancel && transfer.awaiting_ba && (
                        <GrantCancelDialog
                            transferId={transfer.id}
                            transferNumber={transfer.transfer_number}
                        />
                    )}
                </div>

                <GrantSheet transfer={transfer} signers={signers} />

                {can.upload && transfer.awaiting_ba && (
                    <GrantUploadForm
                        transferId={transfer.id}
                        maxKb={maxKb}
                        acceptedExtensions={acceptedExtensions}
                    />
                )}

                {transfer.valuation !== null && (
                    <section
                        aria-label={t('grant_document.valuation.title')}
                        className="grid gap-2"
                    >
                        <h2 className="text-foreground text-sm font-extrabold">
                            {t('grant_document.valuation.title')}
                        </h2>
                        <dl className="grid gap-2 sm:grid-cols-2">
                            {(
                                [
                                    [
                                        'acquisition_value',
                                        formatRupiahExact(
                                            transfer.valuation
                                                .acquisition_value,
                                        ),
                                    ],
                                    [
                                        'book_value_accounting',
                                        formatRupiahExact(
                                            transfer.valuation
                                                .book_value_accounting,
                                        ),
                                    ],
                                    [
                                        'book_value_tax',
                                        formatRupiahExact(
                                            transfer.valuation.book_value_tax,
                                        ),
                                    ],
                                    [
                                        'acquired',
                                        acquiredDate(transfer.valuation),
                                    ],
                                    [
                                        'useful_life',
                                        transfer.valuation.useful_life_years ===
                                        null
                                            ? '—'
                                            : t(
                                                  'grant_document.valuation.years',
                                                  {
                                                      count: transfer.valuation
                                                          .useful_life_years,
                                                  },
                                              ),
                                    ],
                                ] as const
                            ).map(([key, value]) => (
                                <div key={key} className="grid gap-0.5">
                                    <dt className="text-foreground/70 text-xs">
                                        {t(`grant_document.valuation.${key}`)}
                                    </dt>
                                    <dd className="text-sm">{value}</dd>
                                </div>
                            ))}
                        </dl>
                    </section>
                )}

                <section
                    aria-label={t('grant_document.steps.title')}
                    className="grid gap-2"
                >
                    <h2 className="text-foreground text-sm font-extrabold">
                        {t('grant_document.steps.title')}
                    </h2>
                    <ol className="grid gap-1 text-[13px]">
                        {transfer.steps.map((step) => (
                            <li key={step.step}>
                                <span className="font-bold">
                                    {t(`transfer_ledger.status.${step.step}`)}
                                </span>
                                {' · '}
                                <time dateTime={step.occurred_at}>
                                    {formatDateTimeWib(step.occurred_at)}
                                </time>
                                {step.actor !== null &&
                                    ` · ${t('grant_document.steps.by', { name: step.actor })}`}
                            </li>
                        ))}
                    </ol>
                </section>
            </div>
        </>
    );
}

GrantShow.layout = (props: GrantPageProps) => ({
    breadcrumbs: [
        {
            titleKey: 'transfer_ledger.title',
            href: TransferLedgerController.index(),
        },
        {
            titleKey: 'grant_document.breadcrumb',
            href: GrantController.show(props.transfer.id),
        },
    ],
});
