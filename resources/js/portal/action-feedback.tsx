import { useId } from 'react';
import { useTranslation } from '@/lib/translations';
import { useFailureText } from './portal-messages';
import type { MessageParams } from './portal-messages';
import { portalUrls } from './portal-urls';
import { ActionButton, Notice, TextLink } from './portal-ui';
import type { PortalAction } from './use-portal-action';

/**
 * Umpan balik satu aksi tulis (checkpoint 6.8c, DA-6.8c-4/-6): panel "sesi berakhir, memuat ulang", teks galat
 * (HANYA dari `lang/id/portal.php`, bukan dari server), Coba lagi dengan permintaan yang sama, hitung mundur 429,
 * dan tautan ke daftar pekerjaan bila aset tidak ada dalam PO. Galat `invalid` per isian ditampilkan pemanggil
 * di dekat isiannya; panel hanya memuat teks umum.
 */
export function ActionFeedback({
    action,
    params,
    cooldownId,
}: {
    action: Pick<
        PortalAction,
        'ended' | 'failure' | 'cooldown' | 'canRetry' | 'pending' | 'retry'
    >;
    params?: MessageParams;
    /** Id paragraf hitung mundur 429, supaya tombol aksi utama dapat menunjuknya (`aria-describedby`). */
    cooldownId?: string;
}) {
    const t = useTranslation();
    const failureText = useFailureText();
    const retryReasonId = useId();

    if (action.ended) {
        return (
            <Notice role="status">
                <p>{t('common.session_ended')}</p>
            </Notice>
        );
    }

    const { failure } = action;

    if (failure === null) {
        return null;
    }

    const waiting = action.cooldown > 0;

    return (
        <Notice role="alert">
            <p>{failureText(failure, params)}</p>
            {failure.kind === 'reason' && failure.reason === 'not_in_po' && (
                <TextLink href={portalUrls.workList}>
                    {t('common.back_to_list')}
                </TextLink>
            )}
            {waiting && (
                <p id={cooldownId ?? retryReasonId}>
                    {t('common.retry_in', { seconds: action.cooldown })}
                </p>
            )}
            {action.canRetry && (
                <ActionButton
                    variant="secondary"
                    inactive={waiting || action.pending}
                    reasonId={
                        waiting ? (cooldownId ?? retryReasonId) : undefined
                    }
                    onClick={action.retry}
                >
                    {t('common.retry')}
                </ActionButton>
            )}
        </Notice>
    );
}
