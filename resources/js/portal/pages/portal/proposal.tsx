import { router } from '@inertiajs/react';
import { useEffect, useId, useState } from 'react';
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
import { ActionButton, Notice, TextLink } from '../../portal-ui';
import { portalUrls } from '../../portal-urls';
import { usePortalAction } from '../../use-portal-action';

type Props = {
    asset_number: string;
    name: string;
    brand: string | null;
    model: string | null;
    room: string;
    statuses: { id: string; name: string }[];
    pending: {
        status_name: string | null;
        note: string | null;
        created_at: string;
    } | null;
    can: { propose: boolean };
    propose_blocked_reason: string | null;
    limits: { note_max: number };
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
 * SCR-H05 (checkpoint 6.9c, ADR-0013 butir 14-19, G-332): usulan perubahan status satu aset. Boleh-tidaknya mengusulkan
 * dan alasannya dibaca dari server (`can.propose`, `propose_blocked_reason`); klien tidak menghitung batas, urutan
 * status, atau tanggal. Teks alasan HANYA dari tabel literal klien (teks server tidak pernah dipakai). Nama aset,
 * catatan, dan nama status dirender sebagai TEKS. Catatan dikirim MENTAH (server yang memangkas); isian nilai
 * diperiksa server (`status_id: invalid` berarti daftar basi: dimuat ulang).
 */
export default function PortalProposal(props: Props) {
    const t = useTranslation();
    const reasonText = useReasonText();
    const action = usePortalAction<unknown>();
    const [statusId, setStatusId] = useState('');
    const [note, setNote] = useState('');
    const [confirming, setConfirming] = useState(false);
    const [submitted, setSubmitted] = useState(false);
    const selectId = useId();
    const noteId = useId();
    const selectErrorId = useId();
    const noteErrorId = useId();
    const hintId = useId();
    const cooldownId = useId();
    const blockedId = useId();
    const { limits, statuses } = props;
    const statusError = firstFieldError(action.failure, 'status_id');
    const noteError = firstFieldError(action.failure, 'note');
    const chosen = statuses.find((status) => status.id === statusId) ?? null;
    const inactive = chosen === null || action.pending || action.cooldown > 0;

    // Pilihan yang tak lagi ada di daftar (daftar dimuat ulang) dikosongkan.
    useEffect(() => {
        if (statusId !== '' && !statuses.some((s) => s.id === statusId)) {
            setStatusId('');
        }
    }, [statuses, statusId]);

    // `status_id: invalid` = daftar status di layar basi: muat ulang sekali per kegagalan.
    useEffect(() => {
        if (statusError === 'invalid') {
            router.reload();
        }
    }, [action.failure, statusError]);

    const send = (): void => {
        setConfirming(false);
        void action.run(
            (signal) =>
                portalPost(
                    portalUrls.proposal(props.asset_number),
                    { status_id: statusId, note },
                    signal,
                ),
            { onSuccess: () => setSubmitted(true) },
        );
    };

    const header = (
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
            <h2 className="text-label pt-2 font-semibold">
                {t('proposal.heading')}
            </h2>
        </header>
    );

    const back = (
        <nav className="flex flex-col">
            <TextLink href={portalUrls.item(props.asset_number)}>
                {t('proposal.back_to_item')}
            </TextLink>
        </nav>
    );

    if (props.pending !== null) {
        return (
            <>
                {header}
                <Notice role="status">
                    <p className="font-semibold">
                        {t('proposal.pending_title')}
                    </p>
                    <p className="text-label font-semibold">
                        {t('proposal.pending_status_label')}
                    </p>
                    <p className="break-words">
                        {props.pending.status_name ?? '—'}
                    </p>
                    {props.pending.note !== null && (
                        <>
                            <p className="text-label font-semibold">
                                {t('proposal.pending_note_label')}
                            </p>
                            <p className="break-words whitespace-pre-wrap">
                                {props.pending.note}
                            </p>
                        </>
                    )}
                    <p className="text-label text-neutral-700">
                        {t('proposal.pending_sent_at', {
                            time: formatDateTimeWib(props.pending.created_at),
                        })}
                    </p>
                </Notice>
                {back}
            </>
        );
    }

    if (submitted) {
        return (
            <>
                {header}
                <Notice role="status">
                    <p>{t('proposal.sent')}</p>
                </Notice>
                {back}
            </>
        );
    }

    if (!props.can.propose) {
        return (
            <>
                {header}
                <p id={blockedId} className="text-body">
                    {props.propose_blocked_reason === null
                        ? t('client_error.unknown')
                        : reasonText(props.propose_blocked_reason)}
                </p>
                {back}
            </>
        );
    }

    if (statuses.length === 0) {
        return (
            <>
                {header}
                <p className="text-body">{t('proposal.no_statuses')}</p>
                {back}
            </>
        );
    }

    return (
        <>
            {header}

            <form
                className="flex min-w-0 flex-col gap-3"
                noValidate
                onSubmit={(event) => event.preventDefault()}
            >
                <div className="flex flex-col gap-1">
                    <label
                        htmlFor={selectId}
                        className="text-label font-semibold"
                    >
                        {t('proposal.status_label')}
                    </label>
                    <select
                        id={selectId}
                        value={statusId}
                        aria-invalid={statusError !== null ? true : undefined}
                        aria-describedby={
                            statusError !== null ? selectErrorId : undefined
                        }
                        onChange={(event) => setStatusId(event.target.value)}
                        className="border-divider bg-background text-body min-h-11 w-full min-w-0 border px-3"
                    >
                        <option value="">
                            {t('proposal.status_placeholder')}
                        </option>
                        {statuses.map((status) => (
                            <option key={status.id} value={status.id}>
                                {status.name}
                            </option>
                        ))}
                    </select>
                    <FieldError id={selectErrorId} code={statusError} />
                </div>

                <div className="flex flex-col gap-1">
                    <label
                        htmlFor={noteId}
                        className="text-label font-semibold"
                    >
                        {t('proposal.note_label')}
                    </label>
                    <textarea
                        id={noteId}
                        rows={4}
                        value={note}
                        maxLength={limits.note_max}
                        aria-invalid={noteError !== null ? true : undefined}
                        aria-describedby={
                            noteError !== null ? noteErrorId : undefined
                        }
                        onChange={(event) => setNote(event.target.value)}
                        onFocus={(event) =>
                            event.currentTarget.scrollIntoView?.({
                                block: 'center',
                            })
                        }
                        className="border-divider bg-background text-body w-full min-w-0 border px-3 py-2"
                    />
                    <p className="text-label text-neutral-700">
                        {t('proposal.note_counter', {
                            count: note.length,
                            max: limits.note_max,
                        })}
                    </p>
                    <FieldError id={noteErrorId} code={noteError} />
                </div>

                <Notice role="status">
                    <p>{t('proposal.notice')}</p>
                </Notice>

                <ActionButton
                    inactive={inactive}
                    reasonId={
                        chosen === null
                            ? hintId
                            : action.cooldown > 0
                              ? cooldownId
                              : undefined
                    }
                    onClick={() => setConfirming(true)}
                >
                    {t('proposal.submit')}
                </ActionButton>
                {chosen === null && (
                    <p id={hintId} className="text-label text-neutral-700">
                        {t('proposal.select_first')}
                    </p>
                )}
            </form>

            <ActionFeedback action={action} cooldownId={cooldownId} />

            <ConfirmDialog
                open={confirming}
                title={t('proposal.confirm_title')}
                confirmLabel={t('proposal.confirm')}
                cancelLabel={t('common.cancel')}
                onConfirm={send}
                onCancel={() => setConfirming(false)}
            >
                <p>
                    {t('proposal.confirm_body', {
                        status: chosen?.name ?? '',
                    })}
                </p>
            </ConfirmDialog>

            {back}
        </>
    );
}
