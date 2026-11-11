import { useCallback, useEffect, useRef, useState } from 'react';
import { postWorkSession } from '@/components/purchase-orders/work-sessions/work-session-http';
import type { WorkSessionFailure } from '@/components/purchase-orders/work-sessions/work-session-http';
import { useTranslation } from '@/lib/translations';

export type WorkSessionRun<T> =
    | { ok: true; data: T }
    /** `stale` = penolakan karena data layar usang (konflik 409): pemanggil memuat ulang daftar sesi. */
    | { ok: false; stale: boolean };

/**
 * Satu permintaan tulis sesi kerja pada satu dialog (checkpoint 6.7c, G-322): penjaga klik ganda (ref + state), pembatalan
 * saat dialog dilepas, dan pemetaan kegagalan ke teks `ui.work_session.*` (tanpa teks dari badan jawaban server). Hasil
 * sukses dikembalikan ke pemanggil; hook ini TIDAK menyimpannya (token tampil sekali hanya di state lokal dialog).
 */
export function useWorkSessionRequest<T>() {
    const t = useTranslation();
    const busy = useRef(false);
    const controller = useRef<AbortController | null>(null);
    const [processing, setProcessing] = useState(false);
    const [message, setMessage] = useState<string | null>(null);
    const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});

    useEffect(
        () => () => {
            controller.current?.abort();
        },
        [],
    );

    const describe = useCallback(
        (failure: WorkSessionFailure): string | null => {
            switch (failure.kind) {
                case 'refusal':
                    return failure.reason === 'concurrency_retry'
                        ? t('work_session.retry')
                        : t(`work_session.errors.${failure.reason}`);
                case 'network':
                    return t('work_session.client_errors.network');
                case 'session_expired':
                    return t('work_session.client_errors.session_expired');
                case 'forbidden':
                    return t('work_session.client_errors.forbidden');
                case 'unknown':
                    return t('work_session.client_errors.unknown');
                default:
                    return null;
            }
        },
        [t],
    );

    const run = useCallback(
        async (
            url: string,
            body: Record<string, unknown>,
        ): Promise<WorkSessionRun<T>> => {
            if (busy.current) {
                return { ok: false, stale: false };
            }

            busy.current = true;
            setProcessing(true);
            setMessage(null);
            setFieldErrors({});

            const current = new AbortController();
            controller.current = current;
            const result = await postWorkSession<T>(url, body, current.signal);

            if (current.signal.aborted) {
                return { ok: false, stale: false };
            }

            busy.current = false;
            setProcessing(false);

            if (result.ok) {
                return { ok: true, data: result.data };
            }

            if (result.kind === 'validation') {
                setFieldErrors(result.errors);

                return { ok: false, stale: false };
            }

            setMessage(describe(result));

            return {
                ok: false,
                stale:
                    result.kind === 'refusal' &&
                    result.reason !== 'concurrency_retry' &&
                    result.reason !== 'mitra_unavailable',
            };
        },
        [describe],
    );

    return { run, processing, message, fieldErrors };
}
