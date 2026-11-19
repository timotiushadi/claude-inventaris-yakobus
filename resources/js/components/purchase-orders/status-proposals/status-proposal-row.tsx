import { Link } from '@inertiajs/react';
import { ArrowRight, TriangleAlert } from 'lucide-react';
import { useId } from 'react';
import type { MouseEvent } from 'react';
import AssetController from '@/actions/App/Http/Controllers/Assets/AssetController';
import { StatusBadge } from '@/components/assets/status-badge';
import type { StatusProposalRow } from '@/components/purchase-orders/types';
import { Button } from '@/components/ui/button';
import { ZoomablePhoto } from '@/components/photos/photo-zoom-dialog';
import { formatDateTimeWib } from '@/lib/format';
import { useTranslation } from '@/lib/translations';

type Props = {
    row: StatusProposalRow;
    canViewAsset: boolean;
    onApprove: (event: MouseEvent<HTMLElement>) => void;
    onReject: (event: MouseEvent<HTMLElement>) => void;
};

/**
 * Satu kartu usulan status vendor (6.9c, DA-6.9c-3/-6). Semua teks bebas (catatan vendor, catatan pengerjaan, nama
 * pelaku, alasan) dirender sebagai TEKS React. Status: menunggu = sekarang -> diusulkan + "saat diusulkan"; final =
 * saat diusulkan -> diusulkan (status sekarang tidak ditampilkan). Foto: `url` dari server apa adanya, gambar kecil
 * malas dimuat. Aksi hanya pada baris menunggu; boleh-tidaknya dibaca dari `can.*` dan `approve_blocked_reason`.
 */
export function StatusProposalRowCard({
    row,
    canViewAsset,
    onApprove,
    onReject,
}: Props) {
    const t = useTranslation();
    const reasonId = useId();
    const pending = row.decision === 'menunggu';
    const approveBlocked = !row.can.approve;
    const empty = t('status_proposal.row.empty_value');

    const assetNumber = canViewAsset ? (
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
    );

    const fromStatus = pending ? row.current_status : row.status_at_proposal;

    return (
        <li className="border-divider grid gap-2 border-b pb-3">
            <div className="grid gap-0.5">
                <p>{assetNumber}</p>
                <p className="text-foreground text-sm break-words">
                    {row.asset.name}
                </p>
            </div>

            <div className="flex flex-wrap items-center gap-2">
                <StatusBadge status={fromStatus} />
                <ArrowRight aria-hidden="true" className="size-4 shrink-0" />
                <span className="sr-only">
                    {t('status_proposal.row.becomes')}
                </span>
                <StatusBadge status={row.proposed_status} />
            </div>
            {pending && (
                <p className="text-foreground/70 text-xs">
                    {t('status_proposal.row.at_proposal', {
                        status: row.status_at_proposal.name,
                    })}
                </p>
            )}

            <dl className="text-foreground grid gap-1 text-[13px]">
                <div className="grid gap-0.5">
                    <dt className="text-foreground/70">
                        {t('status_proposal.row.vendor_note')}
                    </dt>
                    <dd className="break-words whitespace-pre-wrap">
                        {row.vendor_note ?? empty}
                    </dd>
                </div>
                <div className="grid gap-0.5">
                    <dt className="text-foreground/70">
                        {t('status_proposal.row.work_note')}
                    </dt>
                    <dd className="break-words whitespace-pre-wrap">
                        {row.work.work_note ?? empty}
                    </dd>
                </div>
            </dl>

            {row.work.is_unrepairable && (
                <div className="bg-surface text-foreground grid gap-1 px-3 py-2 text-[13px]">
                    <p className="inline-flex items-center gap-2 font-bold">
                        <TriangleAlert aria-hidden="true" className="size-4" />
                        {t('status_proposal.row.unrepairable')}
                    </p>
                    {row.work.urgent_note !== null && (
                        <p className="break-words whitespace-pre-wrap">
                            {t('status_proposal.row.urgent_note', {
                                note: row.work.urgent_note,
                            })}
                        </p>
                    )}
                </div>
            )}

            <PhotoStrip
                kind="before"
                photos={row.photos.before}
                assetNumber={row.asset.asset_number}
            />
            <PhotoStrip
                kind="after"
                photos={row.photos.after}
                assetNumber={row.asset.asset_number}
            />

            <p className="text-foreground/70 text-xs">
                <span className="break-all">
                    {t('status_proposal.row.session', {
                        spk: row.session_label,
                    })}
                </span>
                {' · '}
                {t('status_proposal.row.proposed_at', {
                    time: formatDateTimeWib(row.created_at),
                })}
            </p>

            {pending ? (
                <div
                    role="group"
                    aria-label={t('status_proposal.row.actions_label', {
                        asset: row.asset.asset_number,
                    })}
                    className="grid gap-1"
                >
                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            variant={approveBlocked ? 'outline' : 'default'}
                            aria-disabled={approveBlocked || undefined}
                            aria-describedby={
                                approveBlocked && row.approve_blocked_reason
                                    ? reasonId
                                    : undefined
                            }
                            onClick={(event) => {
                                if (approveBlocked) {
                                    event.preventDefault();

                                    return;
                                }

                                onApprove(event);
                            }}
                            className="min-h-11 aria-disabled:opacity-45"
                        >
                            {t('status_proposal.actions.approve')}
                        </Button>
                        {row.can.reject && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={onReject}
                                className="min-h-11"
                            >
                                {t('status_proposal.actions.reject')}
                            </Button>
                        )}
                    </div>
                    {approveBlocked && row.approve_blocked_reason !== null && (
                        <p id={reasonId} className="text-foreground text-xs">
                            {row.approve_blocked_reason}
                        </p>
                    )}
                </div>
            ) : (
                <FinalState row={row} />
            )}
        </li>
    );
}

function FinalState({ row }: { row: StatusProposalRow }) {
    const t = useTranslation();
    const empty = t('status_proposal.row.empty_value');
    const decided = row.decided_at;

    if (row.auto_rejection !== null) {
        return (
            <div className="text-foreground grid gap-0.5 text-[13px]">
                <p className="font-bold">
                    {t(`status_proposal.auto_rejected.${row.auto_rejection}`)}
                </p>
                <p className="break-words">
                    {t(
                        row.auto_rejection === 'po_ditutup'
                            ? 'status_proposal.row.closer'
                            : 'status_proposal.row.canceller',
                        { name: row.decided_by_name ?? empty },
                    )}
                </p>
                {decided !== null && (
                    <p className="text-foreground/70 text-xs">
                        {formatDateTimeWib(decided)}
                    </p>
                )}
                {row.decision_note !== null && (
                    <p className="break-words whitespace-pre-wrap">
                        {t(
                            row.auto_rejection === 'po_ditutup'
                                ? 'status_proposal.row.closing_note'
                                : 'status_proposal.row.cancel_reason',
                            { note: row.decision_note },
                        )}
                    </p>
                )}
            </div>
        );
    }

    return (
        <div className="text-foreground grid gap-0.5 text-[13px]">
            <p className="font-bold">
                {t(`status_proposal.decision.${row.decision}`)}
            </p>
            <p className="break-words">
                {t('status_proposal.row.decided_by', {
                    name: row.decided_by_name ?? empty,
                })}
            </p>
            {decided !== null && (
                <p className="text-foreground/70 text-xs">
                    {formatDateTimeWib(decided)}
                </p>
            )}
            {row.decision_note !== null && (
                <p className="break-words whitespace-pre-wrap">
                    {t('status_proposal.row.decision_note', {
                        note: row.decision_note,
                    })}
                </p>
            )}
        </div>
    );
}

function PhotoStrip({
    kind,
    photos,
    assetNumber,
}: {
    kind: 'before' | 'after';
    photos: { id: string; url: string }[];
    assetNumber: string;
}) {
    const t = useTranslation();

    if (photos.length === 0) {
        return null;
    }

    return (
        <div className="grid gap-1">
            <p className="text-foreground/70 text-xs">
                {t(`status_proposal.row.photos_${kind}`)}
            </p>
            <div className="flex flex-wrap gap-2">
                {photos.map((photo, index) => (
                    <ZoomablePhoto
                        key={photo.id}
                        photos={photos}
                        index={index}
                        title={assetNumber}
                        loading="lazy"
                        label={t(`status_proposal.row.photo_${kind}`, {
                            n: index + 1,
                            asset: assetNumber,
                        })}
                        className="border-divider min-h-11 min-w-11 border"
                        imgClassName="size-20 object-cover"
                    />
                ))}
            </div>
        </div>
    );
}
