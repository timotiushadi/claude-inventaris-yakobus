import type { ReactNode } from 'react';
import type { GrantDraftSummary } from '@/components/grants/types';
import { formatCalendarDate, formatRupiahExact } from '@/lib/format';
import { useTranslation } from '@/lib/translations';

type Props = {
    grant: GrantDraftSummary;
    /** Tampilkan blok pratinjau nilai (wizard dan C09 keduanya menampilkannya). */
    showValuation?: boolean;
};

function Row({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="grid gap-0.5">
            <dt className="text-foreground/70 text-xs">{label}</dt>
            <dd className="text-foreground text-sm font-bold">{children}</dd>
        </div>
    );
}

/**
 * Blok baca-saja "Data hibah" draft penerima hibah (SCR-C04 dan SCR-C09, checkpoint 5.6b, ADR-0012,
 * BR-145): nomor perpindahan, tenant asal, nomor aset asal, dan uraian asal, ditambah PRATINJAU nilai
 * dari server (`GiftValuationResolver`, G-97) dengan label kebijakan yang berlaku. Klien tidak menghitung
 * nilai, tanggal, maupun umur; semuanya dikirim server dan hanya diformat di sini. Nilai akhir dihitung
 * ulang saat Finalkan. Bila nilai tidak dapat dihitung (potret hilang / kebijakan salah), kotak galat
 * menjelaskan dan tidak ada angka palsu yang ditampilkan.
 */
export function GrantDataPanel({ grant, showValuation = true }: Props) {
    const t = useTranslation();
    const valuation = grant.valuation;

    return (
        <section
            data-grant-panel
            aria-label={t('grant_wizard.title')}
            className="bg-surface text-foreground grid gap-3 px-3 py-3"
        >
            <div className="grid gap-1">
                <h2 className="text-sm font-extrabold">
                    {t('grant_wizard.title')}
                </h2>
                <p className="text-[13px]">{t('grant_wizard.intro')}</p>
            </div>

            <dl className="grid gap-2 sm:grid-cols-2">
                <Row label={t('grant_wizard.transfer_number')}>
                    <span className="font-mono">{grant.transfer_number}</span>
                </Row>
                <Row label={t('grant_wizard.origin_tenant')}>
                    {grant.origin_tenant_code}
                </Row>
                <Row label={t('grant_wizard.origin_asset_number')}>
                    <span className="font-mono">
                        {grant.origin_asset_number}
                    </span>
                </Row>
                <Row label={t('grant_wizard.origin_description')}>
                    {grant.origin_item_description}
                </Row>
            </dl>

            {showValuation && (
                <div className="grid gap-2">
                    <h3 className="text-sm font-extrabold">
                        {t('grant_wizard.value_title')}
                    </h3>
                    {valuation === null ? (
                        <p
                            role="alert"
                            className="border-destructive text-destructive border-y-2 px-3 py-2.5 text-[13px]"
                        >
                            {t('grant_wizard.valuation_error')}
                        </p>
                    ) : (
                        <>
                            <p className="text-[13px]">
                                {t(
                                    `grant_wizard.value_intro.${valuation.policy}`,
                                )}
                            </p>
                            <p className="text-[13px] font-bold">
                                {t(`grant_wizard.policy.${valuation.policy}`)}
                            </p>
                            <dl className="grid gap-2 sm:grid-cols-2">
                                <Row
                                    label={t(
                                        'grant_wizard.valuation.purchase_price',
                                    )}
                                >
                                    {formatRupiahExact(
                                        valuation.purchase_price,
                                    )}
                                </Row>
                                <Row
                                    label={t(
                                        'grant_wizard.valuation.other_costs',
                                    )}
                                >
                                    {formatRupiahExact(valuation.other_costs)}
                                </Row>
                                <Row
                                    label={t(
                                        'grant_wizard.valuation.acquisition_value',
                                    )}
                                >
                                    {formatRupiahExact(
                                        valuation.acquisition_value,
                                    )}
                                </Row>
                                <Row
                                    label={t(
                                        'grant_wizard.valuation.acquired_date',
                                    )}
                                >
                                    {formatCalendarDate(
                                        valuation.acquired_date,
                                    )}
                                </Row>
                                <Row
                                    label={t(
                                        'grant_wizard.valuation.useful_life',
                                    )}
                                >
                                    {valuation.useful_life_years === null
                                        ? '—'
                                        : t('grant_wizard.valuation.years', {
                                              count: valuation.useful_life_years,
                                          })}
                                </Row>
                                <Row
                                    label={t(
                                        'grant_wizard.valuation.tax_group',
                                    )}
                                >
                                    {valuation.tax_group ?? '—'}
                                </Row>
                            </dl>
                            <p className="text-foreground/70 text-xs">
                                {t('grant_wizard.preview_note')}
                            </p>
                        </>
                    )}
                </div>
            )}
        </section>
    );
}
