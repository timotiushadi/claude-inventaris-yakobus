import { act, fireEvent, render, screen, within } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
    jsonResponse,
    routerMock,
    stubDialog,
    stubFetch,
} from '@/tests/portal';
import PortalSubmit from './pages/portal/submit';

vi.mock('@inertiajs/react', async () =>
    (await import('@/tests/portal')).inertiaMock(),
);

const crosscheck = {
    items_total: 8,
    finished_total: 6,
    finished_in_session: 5,
    in_progress: 0,
    not_started: 2,
    unrepairable_count: 1,
    incomplete: ['SY-ELK-000007-2026'],
    matches_po: false,
};

function props(overrides: Record<string, unknown> = {}) {
    return {
        po_number: 'SY/PO/R/0001/2026',
        counts: {
            total: 8,
            not_started: 2,
            in_progress: 0,
            finished: 6,
            finished_in_session: 5,
        },
        in_progress: [],
        can_submit: true,
        blocked_reason: null,
        ...overrides,
    } as Parameters<typeof PortalSubmit>[0];
}

let dialog: ReturnType<typeof stubDialog>;

beforeEach(() => {
    routerMock.reload.mockClear();
    routerMock.visit.mockClear();
    dialog = stubDialog();
});

afterEach(() => {
    vi.unstubAllGlobals();
    vi.restoreAllMocks();
});

async function clickByName(name: string) {
    await act(async () => {
        fireEvent.click(screen.getByRole('button', { name }));
    });
}

describe('SCR-H06 kirim hasil', () => {
    it('C5a: masih ada yang berjalan: Kirim aria-disabled beralasan, dua tautan ke H04, tautan ke daftar untuk yang belum dimulai', async () => {
        const fetchMock = stubFetch(jsonResponse(200, {}));
        render(
            <PortalSubmit
                {...props({
                    counts: {
                        total: 8,
                        not_started: 2,
                        in_progress: 2,
                        finished: 4,
                        finished_in_session: 3,
                    },
                    in_progress: ['A#1', 'B-2'],
                    can_submit: false,
                    blocked_reason: 'work_in_progress',
                })}
            />,
        );

        const button = screen.getByRole('button', { name: '«submit.submit»' });
        expect(button).toHaveAttribute('aria-disabled', 'true');
        expect(button).not.toBeDisabled();
        expect(button).toHaveAccessibleDescription('«reason.work_in_progress»');

        const hrefs = screen
            .getAllByRole('link')
            .map((link) => link.getAttribute('href'));
        expect(hrefs).toContain('/portal/aset/A%231');
        expect(hrefs).toContain('/portal/aset/B-2');
        expect(hrefs).toContain('/portal/pekerjaan');
        expect(screen.getByText('BELUMMULAI 2')).toBeInTheDocument();

        await clickByName('«submit.submit»');

        expect(dialog.showModal).not.toHaveBeenCalled();
        expect(fetchMock).not.toHaveBeenCalled();
    });

    it('C5b: dialog menyebut sesi ditutup, fokus awal Batal; Esc menutup tanpa mengirim', async () => {
        const fetchMock = stubFetch(jsonResponse(200, {}));
        render(<PortalSubmit {...props()} />);

        await clickByName('«submit.submit»');

        const open = screen.getByRole('dialog');
        expect(
            within(open).getByText('«submit.confirm_body»'),
        ).toBeInTheDocument();
        expect(
            within(open).getByRole('button', { name: '«common.cancel»' }),
        ).toHaveFocus();

        await act(async () => {
            fireEvent(open, new Event('cancel', { cancelable: true }));
        });

        expect(screen.queryByRole('dialog')).toBeNull();
        expect(fetchMock).not.toHaveBeenCalled();
    });

    it('C5c: sukses: hasil crosscheck hanya di state lokal (tanpa router, storage, atau riwayat), tanpa tautan', async () => {
        const setItem = vi.spyOn(Storage.prototype, 'setItem');
        const pushState = vi.spyOn(history, 'pushState');
        const replaceState = vi.spyOn(history, 'replaceState');
        stubFetch(jsonResponse(200, { result: 'submitted', crosscheck }));
        const { container } = render(<PortalSubmit {...props()} />);

        await clickByName('«submit.submit»');
        await clickByName('«submit.confirm»');

        expect(screen.getByText('«submit.done_heading»')).toBeInTheDocument();
        expect(screen.getByText('SY-ELK-000007-2026')).toBeInTheDocument();
        expect(
            screen.getByText('«submit.result.not_matches»'),
        ).toBeInTheDocument();
        expect(container.querySelectorAll('a')).toHaveLength(0);
        expect(container.querySelectorAll('button')).toHaveLength(0);

        expect(routerMock.reload).not.toHaveBeenCalled();
        expect(routerMock.visit).not.toHaveBeenCalled();
        expect(setItem).not.toHaveBeenCalled();
        expect(pushState).not.toHaveBeenCalled();
        expect(replaceState).not.toHaveBeenCalled();
        expect(JSON.stringify(history.state ?? null)).not.toContain(
            'SY-ELK-000007-2026',
        );
    });

    it('sukses dengan jumlah sesuai PO menampilkan teks sesuai', async () => {
        stubFetch(
            jsonResponse(200, {
                result: 'submitted',
                crosscheck: { ...crosscheck, incomplete: [], matches_po: true },
            }),
        );
        render(<PortalSubmit {...props()} />);

        await clickByName('«submit.submit»');
        await clickByName('«submit.confirm»');

        expect(screen.getByText('«submit.result.matches»')).toBeInTheDocument();
        expect(screen.queryByText('«submit.result.incomplete»')).toBeNull();
    });

    it('C5d: 409 nothing_to_submit: teks portal dan muat ulang', async () => {
        stubFetch(
            jsonResponse(409, {
                reason: 'nothing_to_submit',
                message: 'TEKS SERVER',
            }),
        );
        const { container } = render(<PortalSubmit {...props()} />);

        await clickByName('«submit.submit»');
        await clickByName('«submit.confirm»');

        expect(
            screen.getByText('«reason.nothing_to_submit»'),
        ).toBeInTheDocument();
        expect(container.textContent).not.toContain('TEKS SERVER');
        expect(routerMock.reload).toHaveBeenCalledTimes(1);
    });

    it('C7: dua klik Ya-kirim dalam satu act menghasilkan satu permintaan', async () => {
        const fetchMock = stubFetch(
            jsonResponse(200, { result: 'submitted', crosscheck }),
        );
        render(<PortalSubmit {...props()} />);

        await clickByName('«submit.submit»');
        await act(async () => {
            const confirm = screen.getByRole('button', {
                name: '«submit.confirm»',
            });
            confirm.click();
            confirm.click();
        });

        expect(fetchMock).toHaveBeenCalledTimes(1);
        expect(fetchMock.mock.calls[0][0]).toBe('/portal/kirim');
    });
});
