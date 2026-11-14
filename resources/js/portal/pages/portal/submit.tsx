import { useId, useState } from 'react';
import { useTranslation } from '@/lib/translations';
import { ActionFeedback } from '../../action-feedback';
import { ConfirmDialog } from '../../confirm-dialog';
import { portalPost } from '../../portal-http';
import { useReasonText } from '../../portal-messages';
import { ActionButton, TextLink } from '../../portal-ui';
import { portalUrls } from '../../portal-urls';
import { usePortalAction } from '../../use-portal-action';

type Props = {
    po_number: string;
    counts: {
        total: number;
        not_started: number;
        in_progress: number;
        finished: number;
        finished_in_session: number;
    };
    in_progress: string[];
    can_submit: boolean;
    blocked_reason: string | null;
};

type Crosscheck = {
    items_total: number;
    finished_total: number;
    finished_in_session: number;
    in_progress: number;
    not_started: number;
    unrepairable_count: number;
    incomplete: string[];
    matches_po: boolean;
};

type SubmitAnswer = { result?: string; crosscheck?: Crosscheck };

function Row({ label, value }: { label: string; value: number }) {
    return (
        <div className="flex items-baseline justify-between gap-3">
            <dt className="text-body">{label}</dt>
            <dd className="text-body font-semibold tabular-nums">{value}</dd>
        </div>
    );
}

/**
 * SCR-H06 (checkpoint 6.8c, ADR-0013 butir 19): ringkasan dan Kirim hasil. Sesudah berhasil, hasil crosscheck
 * dari jawaban server HANYA disimpan di state lokal (bukan sessionStorage, riwayat peramban, atau prop Inertia)
 * dan ditampilkan tanpa tautan: sesi sudah ditutup, tautan apa pun berujung SCR-H07. Klien tidak menghitung
 * apakah boleh kirim; `can_submit` dan `blocked_reason` dari server.
 */
export default function PortalSubmit({
    po_number,
    counts,
    in_progress,
    can_submit,
    blocked_reason,
}: Props) {
    const t = useTranslation();
    const reasonText = useReasonText();
    const action = usePortalAction<SubmitAnswer>();
    const [confirming, setConfirming] = useState(false);
    const [crosscheck, setCrosscheck] = useState<Crosscheck | null>(null);
    const blockedId = useId();
    const cooldownId = useId();

    if (crosscheck !== null) {
        return (
            <>
                <h1 className="text-h4">{t('submit.done_heading')}</h1>
                <p className="text-body">{t('submit.done_body')}</p>
                <dl className="flex flex-col gap-2">
                    <Row
                        label={t('submit.result.total')}
                        value={crosscheck.items_total}
                    />
                    <Row
                        label={t('submit.result.finished')}
                        value={crosscheck.finished_total}
                    />
                    <Row
                        label={t('submit.result.finished_in_session')}
                        value={crosscheck.finished_in_session}
                    />
                    <Row
                        label={t('submit.result.not_started')}
                        value={crosscheck.not_started}
                    />
                    <Row
                        label={t('submit.result.in_progress')}
                        value={crosscheck.in_progress}
                    />
                    <Row
                        label={t('submit.result.unrepairable')}
                        value={crosscheck.unrepairable_count}
                    />
                </dl>
                {crosscheck.incomplete.length > 0 && (
                    <section className="flex flex-col gap-1">
                        <h2 className="text-label font-semibold">
                            {t('submit.result.incomplete')}
                        </h2>
                        <ul className="text-body font-mono break-all">
                            {crosscheck.incomplete.map((assetNumber) => (
                                <li key={assetNumber}>{assetNumber}</li>
                            ))}
                        </ul>
                    </section>
                )}
                <p className="bg-surface px-3 py-2.5 text-[13px]">
                    {crosscheck.matches_po
                        ? t('submit.result.matches')
                        : t('submit.result.not_matches')}
                </p>
            </>
        );
    }

    const blockedText =
        !can_submit && blocked_reason !== null
            ? reasonText(blocked_reason)
            : null;

    const submit = (): void => {
        setConfirming(false);
        void action.run(
            (signal) => portalPost<SubmitAnswer>(portalUrls.submit, {}, signal),
            {
                reload: false,
                onSuccess: (data) => {
                    if (data.crosscheck !== undefined) {
                        setCrosscheck(data.crosscheck);
                    }
                },
            },
        );
    };

    return (
        <>
            <header className="flex flex-col gap-1">
                <h1 className="text-h4">{t('submit.heading')}</h1>
                <p className="text-label font-mono break-all text-neutral-700">
                    {po_number}
                </p>
            </header>

            <dl className="flex flex-col gap-2">
                <Row label={t('submit.summary.total')} value={counts.total} />
                <Row
                    label={t('submit.summary.finished')}
                    value={counts.finished}
                />
                <Row
                    label={t('submit.summary.finished_in_session')}
                    value={counts.finished_in_session}
                />
                <Row
                    label={t('submit.summary.in_progress')}
                    value={counts.in_progress}
                />
                <Row
                    label={t('submit.summary.not_started')}
                    value={counts.not_started}
                />
            </dl>

            {in_progress.length > 0 && (
                <section className="flex flex-col">
                    <h2 className="text-label font-semibold">
                        {t('submit.in_progress_heading')}
                    </h2>
                    <ul className="flex flex-col">
                        {in_progress.map((assetNumber) => (
                            <li key={assetNumber}>
                                <TextLink
                                    href={portalUrls.item(assetNumber)}
                                    className="font-mono break-all"
                                >
                                    {assetNumber}
                                </TextLink>
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            {counts.not_started > 0 && (
                <div className="flex flex-col">
                    <p className="text-body">
                        {t('submit.not_started_note', {
                            count: counts.not_started,
                        })}
                    </p>
                    <TextLink href={portalUrls.workList}>
                        {t('common.back_to_list')}
                    </TextLink>
                </div>
            )}

            <ActionButton
                inactive={!can_submit || action.pending || action.cooldown > 0}
                reasonId={
                    blockedText !== null
                        ? blockedId
                        : action.cooldown > 0
                          ? cooldownId
                          : undefined
                }
                onClick={() => setConfirming(true)}
            >
                {t('submit.submit')}
            </ActionButton>
            {blockedText !== null && (
                <p id={blockedId} className="text-label text-neutral-700">
                    {blockedText}
                </p>
            )}

            <ActionFeedback action={action} cooldownId={cooldownId} />

            <ConfirmDialog
                open={confirming}
                title={t('submit.confirm_title')}
                confirmLabel={t('submit.confirm')}
                cancelLabel={t('common.cancel')}
                onConfirm={submit}
                onCancel={() => setConfirming(false)}
            >
                <p>{t('submit.confirm_body')}</p>
            </ConfirmDialog>

            <TextLink href={portalUrls.workList}>
                {t('common.back_to_list')}
            </TextLink>
        </>
    );
}
