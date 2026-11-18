import { Link } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import AssetController from '@/actions/App/Http/Controllers/Assets/AssetController';
import PurchaseOrderScreenController from '@/actions/App/Http/Controllers/PurchaseOrders/PurchaseOrderScreenController';
import { StatusBadge } from '@/components/assets/status-badge';
import type { PendingProposalRow } from '@/components/follow-ups/types';
import { formatDateTimeWib } from '@/lib/format';
import { useTranslation } from '@/lib/translations';

export type PendingProposalCan = {
    view_asset: boolean;
    view_purchase_order: boolean;
};

export function PendingAssetCell({
    row,
    canViewAsset,
}: {
    row: PendingProposalRow;
    canViewAsset: boolean;
}) {
    return (
        <div className="grid gap-0.5">
            {canViewAsset ? (
                <Link
                    href={AssetController.show(row.asset.id)}
                    className="font-mono text-xs font-bold break-all underline underline-offset-2"
                >
                    {row.asset.asset_number}
                </Link>
            ) : (
                <span className="font-mono text-xs font-bold break-all">
                    {row.asset.asset_number}
                </span>
            )}
            <span className="text-foreground text-sm break-words">
                {row.asset.name}
            </span>
        </div>
    );
}

export function PendingStatusCell({ row }: { row: PendingProposalRow }) {
    const t = useTranslation();

    return (
        <div className="flex flex-wrap items-center gap-2">
            <StatusBadge status={row.current_status} />
            <ArrowRight aria-hidden="true" className="size-4 shrink-0" />
            <span className="sr-only">{t('status_proposal.row.becomes')}</span>
            <StatusBadge status={row.proposed_status} />
        </div>
    );
}

export function PendingSessionCell({ row }: { row: PendingProposalRow }) {
    const t = useTranslation();

    return (
        <div className="grid gap-0.5 text-[13px]">
            <span className="break-all">
                {t('status_proposal.row.session', { spk: row.session_label })}
            </span>
            <span className="text-foreground/70 text-xs">
                {t('status_proposal.row.proposed_at', {
                    time: formatDateTimeWib(row.created_at),
                })}
            </span>
        </div>
    );
}

export function PendingPoCell({
    row,
    canViewPurchaseOrder,
}: {
    row: PendingProposalRow;
    canViewPurchaseOrder: boolean;
}) {
    const t = useTranslation();

    return (
        <div className="grid gap-0.5 text-[13px]">
            <span className="font-mono text-xs break-all">
                {row.purchase_order.po_number}
            </span>
            {canViewPurchaseOrder && (
                <Link
                    href={PurchaseOrderScreenController.show(
                        row.purchase_order.id,
                        { query: { tab: 'status_proposals' } },
                    )}
                    className="underline underline-offset-2"
                >
                    {t('follow_up.row.view_proposal')}
                </Link>
            )}
        </div>
    );
}
