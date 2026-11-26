import { Link } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import { useId } from 'react';
import AssetController from '@/actions/App/Http/Controllers/Assets/AssetController';
import PurchaseOrderScreenController from '@/actions/App/Http/Controllers/PurchaseOrders/PurchaseOrderScreenController';
import { StatusBadge } from '@/components/assets/status-badge';
import type { FollowUpCan, FollowUpRow } from '@/components/follow-ups/types';
import { Button } from '@/components/ui/button';
import { formatDateTimeWib } from '@/lib/format';
import { useTranslation } from '@/lib/translations';

type Translate = ReturnType<typeof useTranslation>;

/** Ringkasan baris yang DIBEKUKAN saat tombol Tutup diklik (dialog tidak membaca baris dari prop sesudahnya). */
export type CloseTarget = {
    id: string;
    assetNumber: string;
    assetName: string;
    originLabel: string;
    proposedStatusName: string;
};

/**
 * Label asal baris (DA-6.10-11): `auto_rejection` dari server menentukan penolakan otomatis; selain itu asal dari
 * `origin`. Semua kunci literal supaya penjaga teks (K23) dapat memeriksanya.
 */
export function originLabel(t: Translate, row: FollowUpRow): string {
    if (row.auto_rejection === 'po_dibatalkan') {
        return t('status_proposal.auto_rejected.po_dibatalkan');
    }

    if (row.auto_rejection === 'po_ditutup') {
        return t('status_proposal.auto_rejected.po_ditutup');
    }

    return row.origin === 'disetujui'
        ? t('follow_up.row.origin_approved')
        : t('follow_up.row.origin_rejected');
}

export function closeTargetFor(t: Translate, row: FollowUpRow): CloseTarget {
    return {
        id: row.id,
        assetNumber: row.asset.asset_number,
        assetName: row.asset.name,
        originLabel: originLabel(t, row),
        proposedStatusName: row.proposal.proposed_status.name,
    };
}

export function FollowUpAssetCell({
    row,
    canViewAsset,
}: {
    row: FollowUpRow;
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

export function FollowUpSourceCell({ row }: { row: FollowUpRow }) {
    const t = useTranslation();

    return (
        <div className="grid gap-0.5 text-[13px]">
            <span className="font-bold">{t('follow_up.row.source')}</span>
            <span className="text-foreground/70">{originLabel(t, row)}</span>
        </div>
    );
}

export function FollowUpProposalCell({ row }: { row: FollowUpRow }) {
    const t = useTranslation();

    return (
        <div className="grid gap-1">
            <div className="flex flex-wrap items-center gap-2">
                <StatusBadge status={row.proposal.status_at_proposal} />
                <ArrowRight aria-hidden="true" className="size-4 shrink-0" />
                <span className="sr-only">
                    {t('status_proposal.row.becomes')}
                </span>
                <StatusBadge status={row.proposal.proposed_status} />
            </div>
            <p className="text-foreground/70 text-xs break-words">
                {t('follow_up.row.current_status', {
                    status: row.current_status.name,
                })}
            </p>
        </div>
    );
}

export function FollowUpPoCell({
    row,
    canViewPurchaseOrder,
}: {
    row: FollowUpRow;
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

export function FollowUpEnteredCell({ row }: { row: FollowUpRow }) {
    const t = useTranslation();

    return (
        <div className="grid gap-0.5 text-[13px]">
            <span>{formatDateTimeWib(row.created_at)}</span>
            {row.age_days !== null && (
                <span className="text-foreground/70 text-xs">
                    {t('follow_up.row.age', { count: row.age_days })}
                </span>
            )}
        </div>
    );
}

/** Teks biasa (bukan `StatusBadge`): status Tindak Lanjut bukan Kanal 1. */
export function FollowUpHandlingCell({ row }: { row: FollowUpRow }) {
    const t = useTranslation();

    if (row.status === 'terbuka') {
        return <span className="text-[13px]">{t('follow_up.row.open')}</span>;
    }

    return (
        <span className="text-[13px] break-words">
            {t('follow_up.row.closed_by', {
                name:
                    row.closed_by_name ?? t('status_proposal.row.empty_value'),
                time:
                    row.closed_at !== null
                        ? formatDateTimeWib(row.closed_at)
                        : t('status_proposal.row.empty_value'),
            })}
        </span>
    );
}

/** Semua teks bebas dirender sebagai TEKS React (`whitespace-pre-wrap break-words`), tidak pernah HTML. */
export function FollowUpDetails({ row }: { row: FollowUpRow }) {
    const t = useTranslation();
    const empty = t('status_proposal.row.empty_value');
    const automatic = row.auto_rejection !== null;
    const decidedBy = row.proposal.decided_by_name ?? empty;

    return (
        <dl className="text-foreground grid gap-2 text-[13px]">
            <div className="grid gap-0.5">
                <dt className="text-foreground/70">
                    {t('status_proposal.row.vendor_note')}
                </dt>
                <dd className="break-words whitespace-pre-wrap">
                    {row.proposal.vendor_note ?? empty}
                </dd>
            </div>
            <div className="grid gap-0.5">
                <dt className="text-foreground/70">
                    {t('follow_up.row.decision')}
                </dt>
                <dd className="grid gap-0.5 break-words">
                    <span>
                        {automatic
                            ? t(
                                  row.auto_rejection === 'po_ditutup'
                                      ? 'status_proposal.row.closer'
                                      : 'status_proposal.row.canceller',
                                  { name: decidedBy },
                              )
                            : t('status_proposal.row.decided_by', {
                                  name: decidedBy,
                              })}
                    </span>
                    {row.proposal.decided_at !== null && (
                        <span className="text-foreground/70 text-xs">
                            {formatDateTimeWib(row.proposal.decided_at)}
                        </span>
                    )}
                    <span className="whitespace-pre-wrap">
                        {automatic
                            ? t(
                                  row.auto_rejection === 'po_ditutup'
                                      ? 'status_proposal.row.closing_note'
                                      : 'status_proposal.row.cancel_reason',
                                  { note: row.proposal.decision_note ?? empty },
                              )
                            : t('status_proposal.row.decision_note', {
                                  note: row.proposal.decision_note ?? empty,
                              })}
                    </span>
                </dd>
            </div>
            {row.status === 'ditutup' && (
                <div className="grid gap-0.5">
                    <dt className="text-foreground/70">
                        {t('follow_up.row.closed_note')}
                    </dt>
                    <dd className="break-words whitespace-pre-wrap">
                        {row.closed_note ?? empty}
                    </dd>
                </div>
            )}
        </dl>
    );
}

/**
 * Aksi baris TERBUKA (DA-6.10b-8): Tutup (bila `row.can.close`), Pindahkan (tautan ke Detail Aset, hanya bila boleh melihat DAN
 * memindahkan), Penghapusan dan Penggantian (belum ada fiturnya: `aria-disabled` + alasan terlihat, bukan atribut nonaktif).
 */
export function FollowUpRowActions({
    row,
    can,
    onClose,
}: {
    row: FollowUpRow;
    can: FollowUpCan;
    onClose: (row: FollowUpRow) => void;
}) {
    const t = useTranslation();
    const reasonId = useId();

    if (row.status !== 'terbuka') {
        return null;
    }

    return (
        <div
            role="group"
            aria-label={t('follow_up.row.actions_label', {
                asset: row.asset.asset_number,
            })}
            className="grid gap-1.5"
        >
            <div className="flex flex-wrap gap-2">
                {row.can.close && (
                    <Button
                        type="button"
                        id={`follow-up-close-${row.id}`}
                        onClick={() => onClose(row)}
                        className="min-h-11"
                    >
                        {t('follow_up.actions.close')}
                    </Button>
                )}
                {can.view_asset && can.move && (
                    <Button asChild variant="outline" className="min-h-11">
                        <Link href={AssetController.show(row.asset.id)}>
                            {t('follow_up.actions.move')}
                        </Link>
                    </Button>
                )}
                <Button
                    type="button"
                    variant="outline"
                    aria-disabled="true"
                    aria-describedby={`${reasonId}-dispose`}
                    className="min-h-11 aria-disabled:opacity-45"
                >
                    {t('follow_up.actions.dispose')}
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    aria-disabled="true"
                    aria-describedby={`${reasonId}-replace`}
                    className="min-h-11 aria-disabled:opacity-45"
                >
                    {t('follow_up.actions.replace')}
                </Button>
            </div>
            <p id={`${reasonId}-dispose`} className="text-foreground text-xs">
                {t('follow_up.row.unavailable_dispose')}
            </p>
            <p id={`${reasonId}-replace`} className="text-foreground text-xs">
                {t('follow_up.row.unavailable_replace')}
            </p>
        </div>
    );
}
