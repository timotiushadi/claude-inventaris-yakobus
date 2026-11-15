import { router } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { pageReloader } from './portal-http';
import type { PortalFailure, PortalResult } from './portal-http';

/**
 * Alasan konflik usang (data di layar tertinggal dari server): teks ditampilkan dan halaman dimuat ulang
 * (`router.reload`) supaya tampilan menyusul. Daftar ini bagian dari kontrak 6.8b (`CONFLICT_REASONS`).
 */
const STALE_REASONS: ReadonlySet<string> = new Set([
    'already_started',
    'already_finished',
    'not_started',
    'photo_limit',
    'po_changed',
    'photos_incomplete',
    'work_in_progress',
    'nothing_to_submit',
    'not_worked_in_session',
    'proposal_pending',
    'proposal_limit',
    'status_changed',
]);

export type ActionFailure = Exclude<
    PortalFailure,
    { kind: 'ended' } | { kind: 'aborted' }
>;

export type RunOptions<T> = {
    onSuccess?: (data: T) => void;
    /** false bila halaman berganti sendiri atau tidak boleh menyentuh riwayat (Pindai, Kirim). */
    reload?: boolean;
};

/**
 * Satu aksi tulis portal (checkpoint 6.8c, DA-6.8c-4/-6). Penahan klik ganda sinkron (ref), permintaan
 * dibatalkan saat komponen dilepas, 403/419 memuat ulang halaman, konflik usang memuat ulang tampilan,
 * dan permintaan terakhir dapat diulang apa adanya (`retry`).
 */
export function usePortalAction<T = unknown>() {
    const [pending, setPending] = useState(false);
    const [failure, setFailure] = useState<ActionFailure | null>(null);
    const [ended, setEnded] = useState(false);
    const [cooldown, setCooldown] = useState(0);
    const busy = useRef(false);
    const alive = useRef(true);
    const controller = useRef<AbortController | null>(null);
    const last = useRef<{
        send: (signal: AbortSignal) => Promise<PortalResult<T>>;
        options: RunOptions<T>;
    } | null>(null);

    useEffect(() => {
        alive.current = true;

        return () => {
            alive.current = false;
            controller.current?.abort();
        };
    }, []);

    useEffect(() => {
        if (cooldown <= 0) {
            return;
        }

        const timer = setTimeout(() => setCooldown((value) => value - 1), 1000);

        return () => clearTimeout(timer);
    }, [cooldown]);

    const run = useCallback(
        async (
            send: (signal: AbortSignal) => Promise<PortalResult<T>>,
            options: RunOptions<T> = {},
        ): Promise<void> => {
            if (busy.current) {
                return;
            }

            busy.current = true;
            last.current = { send, options };
            setPending(true);
            setFailure(null);

            const abort = new AbortController();
            controller.current = abort;
            let result: PortalResult<T>;

            try {
                result = await send(abort.signal);
            } catch {
                result = { ok: false, kind: 'unknown', status: 0 };
            } finally {
                busy.current = false;
            }

            if (!alive.current) {
                return;
            }

            setPending(false);

            if (result.ok) {
                options.onSuccess?.(result.data);

                if (options.reload !== false) {
                    router.reload();
                }

                return;
            }

            if (result.kind === 'aborted') {
                return;
            }

            if (result.kind === 'ended') {
                setEnded(true);
                pageReloader.reload();

                return;
            }

            setFailure(result);

            if (result.kind === 'reason') {
                setCooldown(
                    result.reason === 'rate_limited'
                        ? (result.retryAfter ?? 0)
                        : 0,
                );

                if (STALE_REASONS.has(result.reason)) {
                    router.reload();
                }
            }
        },
        [],
    );

    const canRetry =
        failure !== null &&
        (failure.kind === 'network' ||
            (failure.kind === 'reason' &&
                (failure.reason === 'concurrency_retry' ||
                    failure.reason === 'rate_limited')));

    const retry = useCallback((): void => {
        if (last.current !== null && cooldown <= 0) {
            void run(last.current.send, last.current.options);
        }
    }, [run, cooldown]);

    const clear = useCallback((): void => setFailure(null), []);

    return { pending, failure, ended, cooldown, canRetry, run, retry, clear };
}

export type PortalAction<T = unknown> = ReturnType<typeof usePortalAction<T>>;
