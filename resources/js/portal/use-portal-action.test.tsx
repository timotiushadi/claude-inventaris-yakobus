import { act, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { routerMock } from '@/tests/portal';
import { pageReloader } from './portal-http';
import type { PortalResult } from './portal-http';
import { usePortalAction } from './use-portal-action';

vi.mock('@inertiajs/react', async () =>
    (await import('@/tests/portal')).inertiaMock(),
);

type Send = (signal: AbortSignal) => Promise<PortalResult<unknown>>;

function Probe({ send, reload }: { send: Send; reload?: boolean }) {
    const action = usePortalAction();

    return (
        <>
            <button
                type="button"
                onClick={() => void action.run(send, { reload })}
            >
                go
            </button>
            <button type="button" onClick={action.retry}>
                retry
            </button>
            <output data-testid="state">
                {JSON.stringify({
                    pending: action.pending,
                    ended: action.ended,
                    canRetry: action.canRetry,
                    cooldown: action.cooldown,
                    reason:
                        action.failure?.kind === 'reason'
                            ? action.failure.reason
                            : (action.failure?.kind ?? null),
                })}
            </output>
        </>
    );
}

const reason = (name: string, retryAfter?: number): PortalResult<unknown> => ({
    ok: false,
    kind: 'reason',
    reason: name,
    status: 409,
    retryAfter,
});

let reloadSpy: ReturnType<typeof vi.spyOn>;

function state() {
    return JSON.parse(screen.getByTestId('state').textContent ?? '{}');
}

async function click(label: string) {
    await act(async () => {
        fireEvent.click(screen.getByRole('button', { name: label }));
    });
}

beforeEach(() => {
    routerMock.reload.mockClear();
    reloadSpy = vi
        .spyOn(pageReloader, 'reload')
        .mockImplementation(() => undefined);
});

afterEach(() => {
    vi.useRealTimers();
});

describe('usePortalAction', () => {
    it('C1c: sesi berakhir (ended) memuat ulang halaman sekali, tanpa reload Inertia', async () => {
        const send = vi
            .fn<Send>()
            .mockResolvedValue({ ok: false, kind: 'ended' });
        render(<Probe send={send} />);

        await click('go');

        expect(reloadSpy).toHaveBeenCalledTimes(1);
        expect(routerMock.reload).not.toHaveBeenCalled();
        expect(state().ended).toBe(true);
    });

    it('C3g: sukses memuat ulang tampilan sekali; reload=false tidak', async () => {
        const send = vi
            .fn<Send>()
            .mockResolvedValue({ ok: true, status: 200, data: {} });
        const { unmount } = render(<Probe send={send} />);

        await click('go');
        expect(routerMock.reload).toHaveBeenCalledTimes(1);
        unmount();

        routerMock.reload.mockClear();
        render(<Probe send={send} reload={false} />);
        await click('go');
        expect(routerMock.reload).not.toHaveBeenCalled();
    });

    it.each([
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
    ])(
        'konflik usang %s: teks tersimpan dan tampilan dimuat ulang',
        async (name) => {
            const send = vi.fn<Send>().mockResolvedValue(reason(name));
            render(<Probe send={send} />);

            await click('go');

            expect(state().reason).toBe(name);
            expect(state().canRetry).toBe(false);
            expect(routerMock.reload).toHaveBeenCalledTimes(1);
        },
    );

    it('concurrency_retry: tanpa muat ulang, Coba lagi mengulang permintaan yang sama', async () => {
        const send = vi
            .fn<Send>()
            .mockResolvedValueOnce(reason('concurrency_retry'))
            .mockResolvedValueOnce({ ok: true, status: 200, data: {} });
        render(<Probe send={send} />);

        await click('go');
        expect(state().canRetry).toBe(true);
        expect(routerMock.reload).not.toHaveBeenCalled();

        await click('retry');

        expect(send).toHaveBeenCalledTimes(2);
        expect(routerMock.reload).toHaveBeenCalledTimes(1);
        expect(state().reason).toBeNull();
    });

    it('429: Coba lagi tidak jalan sampai hitung mundur Retry-After habis', async () => {
        vi.useFakeTimers();
        const send = vi.fn<Send>().mockResolvedValue(reason('rate_limited', 3));
        render(<Probe send={send} />);

        await click('go');
        expect(state().cooldown).toBe(3);

        await click('retry');
        expect(send).toHaveBeenCalledTimes(1);

        // Satu detik per langkah: hitung mundur dijadwalkan ulang oleh efek sesudah tiap render.
        for (let second = 0; second < 3; second++) {
            await act(async () => {
                await vi.advanceTimersByTimeAsync(1000);
            });
        }
        expect(state().cooldown).toBe(0);

        await click('retry');
        expect(send).toHaveBeenCalledTimes(2);
    });

    it('C7: dua klik dalam satu act menghasilkan satu permintaan', async () => {
        let resolve: (value: PortalResult<unknown>) => void = () => undefined;
        const send = vi.fn<Send>(
            () =>
                new Promise((done) => {
                    resolve = done;
                }),
        );
        render(<Probe send={send} />);

        act(() => {
            const button = screen.getByRole('button', { name: 'go' });
            button.click();
            button.click();
        });

        expect(send).toHaveBeenCalledTimes(1);

        await act(async () => {
            resolve({ ok: true, status: 200, data: {} });
        });
    });

    it('send yang melempar menjadi unknown dan pending tidak tertinggal true', async () => {
        const send = vi.fn<Send>().mockRejectedValue(new Error('meledak'));
        render(<Probe send={send} />);

        await click('go');

        expect(state().pending).toBe(false);
        expect(state().reason).toBe('unknown');
    });

    it('permintaan dibatalkan saat komponen dilepas', async () => {
        let captured: AbortSignal | null = null;
        const send = vi.fn<Send>((signal) => {
            captured = signal;

            return new Promise(() => undefined);
        });
        const { unmount } = render(<Probe send={send} />);

        await click('go');
        expect(captured).not.toBeNull();
        expect((captured as unknown as AbortSignal).aborted).toBe(false);

        unmount();

        expect((captured as unknown as AbortSignal).aborted).toBe(true);
    });
});
