import { Head } from '@inertiajs/react';
import { DeferredBlock } from '@/components/dashboard/deferred-block';
import { Level1Panel } from '@/components/dashboard/level1-panel';
import { OptionalLink } from '@/components/dashboard/optional-link';
import { WarningBanner } from '@/components/dashboard/warning-banner';
import { useTranslation } from '@/lib/translations';
import { dashboard } from '@/routes';
import type { DashboardData } from '@/types/dashboard';

type Props = {
    dashboard: DashboardData;
};

/**
 * SCR-B01 — Dashboard Tenant Aktif (FR-18, checkpoint 2.11). Susunan blok
 * (Level 1/2/3) diputuskan sepenuhnya di server ({@see
 * \App\Support\Dashboard\DashboardComposer}); halaman ini hanya merender apa
 * yang dikirim, tidak pernah memutuskan sendiri blok mana yang tampil untuk
 * role tertentu.
 *
 * Wireframe: Figma node `45:29` "SCR-B01 · Dashboard Tenant Aktif" (file
 * `imqvNls3MUlzaPLksTmrua`) -- kartu generik `bg-surface`/`border-divider`,
 * tanpa varian per role di frame itu sendiri; susunan per role di sini
 * murni dari `DASHBOARD_BLOCK_MAPPING.md`.
 */
export default function Dashboard({ dashboard: data }: Props) {
    const t = useTranslation();

    return (
        <>
            <Head title={t('dashboard.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto p-4">
                {data.usingFixtureData && (
                    <WarningBanner>
                        {t('dashboard.fixture_notice')}
                    </WarningBanner>
                )}

                {data.banners.auditPeriod && (
                    <WarningBanner>
                        {t('dashboard.banners.audit_period', {
                            audited: data.banners.auditPeriod.roomsAudited,
                            total: data.banners.auditPeriod.roomsTotal,
                        })}
                    </WarningBanner>
                )}

                {data.banners.pendingTenantTransfers && (
                    <WarningBanner>
                        <span>
                            {t('dashboard.banners.pending_transfers', {
                                count: data.banners.pendingTenantTransfers
                                    .count,
                            })}
                        </span>
                        <OptionalLink
                            href={data.banners.pendingTenantTransfers.href}
                            className="shrink-0 font-semibold underline"
                        >
                            {t('dashboard.banners.see_detail')}
                        </OptionalLink>
                    </WarningBanner>
                )}

                <Level1Panel level1={data.level1} />

                {(data.level2Blocks.length > 0 ||
                    data.level3Blocks.length > 0) && (
                    <div className="grid auto-rows-min gap-4 md:grid-cols-3">
                        {data.level2Blocks.map((key) => (
                            <DeferredBlock key={key} blockKey={key} />
                        ))}
                        {data.level3Blocks.map((key) => (
                            <DeferredBlock key={key} blockKey={key} />
                        ))}
                    </div>
                )}
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
    ],
};
