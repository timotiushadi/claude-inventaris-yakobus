import { TriangleAlert } from 'lucide-react';
import { useId, useState } from 'react';
import type { ReactNode } from 'react';
import { formatDateTimeWib } from '@/lib/format';
import { useTranslation } from '@/lib/translations';
import { ActionFeedback } from '../../action-feedback';
import { ConfirmDialog } from '../../confirm-dialog';
import { portalPost } from '../../portal-http';
import {
    firstFieldError,
    useFieldErrorText,
    useReasonText,
} from '../../portal-messages';
import { PortalPhotoField } from '../../portal-photo-field';
import type { PortalPhoto } from '../../portal-photo-field';
import { useStateLabel } from '../../portal-state';
import { ActionButton, LinkButton, TextLink } from '../../portal-ui';
import { portalUrls } from '../../portal-urls';
import { usePortalAction } from '../../use-portal-action';

type Props = {
    asset_number: string;
    name: string;
    brand: string | null;
    model: string | null;
    room: string;
    state: string;
    started_at: string | null;
    finished_at: string | null;
    work_note: string | null;
    is_unrepairable: boolean;
    urgent_note: string | null;
    can: {
        start: boolean;
        upload_before: boolean;
        upload_after: boolean;
        finish: boolean;
        propose: boolean;
    };
    finish_blocked_reason: string | null;
    propose_blocked_reason: string | null;
    photos: { before: PortalPhoto[]; after: PortalPhoto[] };
    limits: {
        max_per_kind: number;
        min_per_kind_to_finish: number;
        max_kb: number;
    };
};

function FieldError({ code, id }: { code: string | null; id: string }) {
    const fieldErrorText = useFieldErrorText();

    if (code === null) {
        return null;
    }

    return (
        <p id={id} role="alert" className="text-destructive text-label">
            {fieldErrorText(code)}
        </p>
    );
}

/**
 * Tautan ke SCR-H05 (checkpoint 6.9c, Q-D1 = A): tampil di ketiga keadaan, juga Selesai (tautan hanya pindah layar,
 * bukan aksi tulis). Boleh-tidaknya dibaca dari `can.propose`; bila terhalang, tombol nonaktif beralasan (teks dari
 * tabel literal klien, kode dari server).
 */
function ProposeLink({
    assetNumber,
    allowed,
    blockedReason,
}: {
    assetNumber: string;
    allowed: boolean;
    blockedReason: string | null;
}) {
    const t = useTranslation();
    const reasonText = useReasonText();
    const reasonId = useId();

    if (allowed) {
        return (
            <LinkButton
                href={portalUrls.proposal(assetNumber)}
                variant="secondary"
            >
                {t('work_item.propose')}
            </LinkButton>
        );
    }

    // Usulan menunggu: server menjawab `can.propose` false dengan alasan `proposal_pending`; vendor tetap perlu
    // membuka usulannya (status dan catatan yang dikirim), jadi tautan "Lihat usulan" ke H05 ditampilkan
    // di samping alasan (pilihan B pemilik, 6.9c; hanya pindah layar, H05 menampilkan usulan menunggu).
    if (blockedReason === 'proposal_pending') {
        return (
            <>
                <LinkButton
                    href={portalUrls.proposal(assetNumber)}
                    variant="secondary"
                >
                    {t('work_item.view_proposal')}
                </LinkButton>
                <p className="text-label text-neutral-700">
                    {reasonText(blockedReason)}
                </p>
            </>
        );
    }

    return (
        <>
            <ActionButton
                variant="secondary"
                inactive
                reasonId={blockedReason !== null ? reasonId : undefined}
            >
                {t('work_item.propose')}
            </ActionButton>
            {blockedReason !== null && (
                <p id={reasonId} className="text-label text-neutral-700">
                    {reasonText(blockedReason)}
                </p>
            )}
        </>
    );
}

/**
 * SCR-H04 (checkpoint 6.8c, ADR-0013 butir 14-19): satu aset yang dikerjakan vendor. Semua keputusan tombol
 * (`can.*`, `finish_blocked_reason`) dibaca dari server; klien tidak menghitung batas foto, tenggat, atau 60
 * hari. Catatan vendor dirender sebagai TEKS (tidak pernah HTML). Baris selesai beku: tanpa tombol TULIS
 * (tautan Usulkan hanya pindah layar, 6.9c).
 */
export default function PortalWorkItem(props: Props) {
    const t = useTranslation();
    const stateLabel = useStateLabel();
    const reasonText = useReasonText();
    const startAction = usePortalAction<unknown>();
    const finishAction = usePortalAction<unknown>();
    const [workNote, setWorkNote] = useState(props.work_note ?? '');
    const [unrepairable, setUnrepairable] = useState(false);
    const [urgentNote, setUrgentNote] = useState('');
    const [confirming, setConfirming] = useState(false);
    const blockedId = useId();
    const urgentId = useId();
    const workNoteId = useId();
    const workNoteErrorId = useId();
    const urgentErrorId = useId();
    const startCooldownId = useId();
    const finishCooldownId = useId();
    const { can, limits, photos } = props;
    const workNoteError = firstFieldError(finishAction.failure, 'work_note');
    const urgentError = firstFieldError(finishAction.failure, 'urgent_note');
    const finishBlocked =
        !can.finish || finishAction.pending || finishAction.cooldown > 0;
    const blockedText =
        !can.finish && props.finish_blocked_reason !== null
            ? reasonText(props.finish_blocked_reason, {
                  count: limits.min_per_kind_to_finish,
              })
            : null;

    const start = (): void => {
        void startAction.run((signal) =>
            portalPost(portalUrls.start(props.asset_number), {}, signal),
        );
    };

    const finish = (): void => {
        setConfirming(false);
        void finishAction.run((signal) =>
            portalPost(
                portalUrls.finish(props.asset_number),
                {
                    work_note: workNote,
                    is_unrepairable: unrepairable,
                    urgent_note: unrepairable ? urgentNote : null,
                },
                signal,
            ),
        );
    };

    const header: ReactNode = (
        <header className="flex min-w-0 flex-col gap-1">
            <h1 className="text-h4 font-mono break-all">
                {props.asset_number}
            </h1>
            <p className="text-body break-words">{props.name}</p>
            {(props.brand !== null || props.model !== null) && (
                <p className="text-label break-words text-neutral-700">
                    {[props.brand, props.model]
                        .filter((part) => part !== null)
                        .join(' · ')}
                </p>
            )}
            <p className="text-label break-words text-neutral-700">
                {props.room}
            </p>
            <p className="text-label font-semibold">
                {stateLabel(props.state)}
            </p>
            {props.started_at !== null && (
                <p className="text-label text-neutral-700">
                    {t('work_item.started_at', {
                        time: formatDateTimeWib(props.started_at),
                    })}
                </p>
            )}
            {props.finished_at !== null && (
                <p className="text-label text-neutral-700">
                    {t('work_item.finished_at', {
                        time: formatDateTimeWib(props.finished_at),
                    })}
                </p>
            )}
        </header>
    );

    const footer: ReactNode = (
        <nav className="flex flex-col">
            <TextLink href={portalUrls.workList}>
                {t('common.back_to_list')}
            </TextLink>
            <TextLink href={portalUrls.scan}>
                {t('common.scan_another')}
            </TextLink>
        </nav>
    );

    if (props.state === 'not_started') {
        return (
            <>
                {header}
                {can.start && (
                    <ActionButton
                        inactive={
                            startAction.pending || startAction.cooldown > 0
                        }
                        reasonId={
                            startAction.cooldown > 0
                                ? startCooldownId
                                : undefined
                        }
                        onClick={start}
                    >
                        {t('work_item.start')}
                    </ActionButton>
                )}
                <ActionFeedback
                    action={startAction}
                    cooldownId={startCooldownId}
                />
                <ProposeLink
                    assetNumber={props.asset_number}
                    allowed={can.propose}
                    blockedReason={props.propose_blocked_reason}
                />
                {footer}
            </>
        );
    }

    if (props.state === 'finished') {
        return (
            <>
                {header}
                {props.is_unrepairable && (
                    <p className="text-body inline-flex items-center gap-2 font-semibold">
                        <TriangleAlert aria-hidden="true" className="size-5" />
                        {t('work_item.unrepairable_label')}
                    </p>
                )}
                {props.work_note !== null && (
                    <section className="flex flex-col gap-1">
                        <h2 className="text-label font-semibold">
                            {t('work_item.work_note_label')}
                        </h2>
                        <p className="text-body break-words whitespace-pre-wrap">
                            {props.work_note}
                        </p>
                    </section>
                )}
                {props.urgent_note !== null && (
                    <section className="flex flex-col gap-1">
                        <h2 className="text-label font-semibold">
                            {t('work_item.urgent_note_label')}
                        </h2>
                        <p className="text-body break-words whitespace-pre-wrap">
                            {props.urgent_note}
                        </p>
                    </section>
                )}
                <PortalPhotoField
                    kind="before"
                    assetNumber={props.asset_number}
                    photos={photos.before}
                    max={limits.max_per_kind}
                    canUpload={false}
                    readOnly
                />
                <PortalPhotoField
                    kind="after"
                    assetNumber={props.asset_number}
                    photos={photos.after}
                    max={limits.max_per_kind}
                    canUpload={false}
                    readOnly
                />
                <p className="text-label text-neutral-700">
                    {t('work_item.finished_frozen')}
                </p>
                <ProposeLink
                    assetNumber={props.asset_number}
                    allowed={can.propose}
                    blockedReason={props.propose_blocked_reason}
                />
                {footer}
            </>
        );
    }

    return (
        <>
            {header}

            <PortalPhotoField
                kind="before"
                assetNumber={props.asset_number}
                photos={photos.before}
                max={limits.max_per_kind}
                canUpload={can.upload_before}
            />
            <PortalPhotoField
                kind="after"
                assetNumber={props.asset_number}
                photos={photos.after}
                max={limits.max_per_kind}
                canUpload={can.upload_after}
            />

            <form
                className="flex min-w-0 flex-col gap-3"
                noValidate
                onSubmit={(event) => event.preventDefault()}
            >
                <div className="flex flex-col gap-1">
                    <label
                        htmlFor={workNoteId}
                        className="text-label font-semibold"
                    >
                        {t('work_item.work_note_label')}
                    </label>
                    <textarea
                        id={workNoteId}
                        rows={4}
                        value={workNote}
                        aria-invalid={workNoteError !== null ? true : undefined}
                        aria-describedby={
                            workNoteError !== null ? workNoteErrorId : undefined
                        }
                        onChange={(event) => setWorkNote(event.target.value)}
                        onFocus={(event) =>
                            event.currentTarget.scrollIntoView?.({
                                block: 'center',
                            })
                        }
                        className="border-divider bg-background text-body w-full min-w-0 border px-3 py-2"
                    />
                    <FieldError id={workNoteErrorId} code={workNoteError} />
                </div>

                <label className="flex min-h-11 items-center gap-3">
                    <input
                        type="checkbox"
                        checked={unrepairable}
                        onChange={(event) =>
                            setUnrepairable(event.target.checked)
                        }
                        className="size-6 shrink-0"
                    />
                    <span className="text-body">
                        {t('work_item.unrepairable_label')}
                    </span>
                </label>

                {unrepairable && (
                    <div className="flex flex-col gap-1">
                        <label
                            htmlFor={urgentId}
                            className="text-label font-semibold"
                        >
                            {t('work_item.urgent_note_label')}
                        </label>
                        <textarea
                            id={urgentId}
                            rows={3}
                            value={urgentNote}
                            required
                            aria-required="true"
                            aria-invalid={
                                urgentError !== null ? true : undefined
                            }
                            aria-describedby={
                                urgentError !== null ? urgentErrorId : undefined
                            }
                            onChange={(event) =>
                                setUrgentNote(event.target.value)
                            }
                            onFocus={(event) =>
                                event.currentTarget.scrollIntoView?.({
                                    block: 'center',
                                })
                            }
                            className="border-divider bg-background text-body w-full min-w-0 border px-3 py-2"
                        />
                        <FieldError id={urgentErrorId} code={urgentError} />
                    </div>
                )}

                <ActionButton
                    inactive={finishBlocked}
                    reasonId={
                        blockedText !== null
                            ? blockedId
                            : finishAction.cooldown > 0
                              ? finishCooldownId
                              : undefined
                    }
                    onClick={() => setConfirming(true)}
                >
                    {t('work_item.finish')}
                </ActionButton>
                {blockedText !== null && (
                    <p id={blockedId} className="text-label text-neutral-700">
                        {blockedText}
                    </p>
                )}
            </form>

            <ActionFeedback
                action={finishAction}
                cooldownId={finishCooldownId}
                params={{ count: limits.min_per_kind_to_finish }}
            />

            <ConfirmDialog
                open={confirming}
                title={t('work_item.finish_confirm_title')}
                confirmLabel={t('work_item.finish_confirm')}
                cancelLabel={t('common.cancel')}
                onConfirm={finish}
                onCancel={() => setConfirming(false)}
            >
                <p>{t('work_item.finish_confirm_body')}</p>
            </ConfirmDialog>

            <ProposeLink
                assetNumber={props.asset_number}
                allowed={can.propose}
                blockedReason={props.propose_blocked_reason}
            />

            {footer}
        </>
    );
}
