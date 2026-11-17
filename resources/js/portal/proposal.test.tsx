import { act, fireEvent, render, screen, within } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { formatDateTimeWib } from '@/lib/format';
import {
    jsonResponse,
    routerMock,
    sentJson,
    stubDialog,
    stubFetch,
} from '@/tests/portal';
import PortalProposal from './pages/portal/proposal';
import { pageReloader } from './portal-http';

vi.mock('@inertiajs/react', async () =>
    (await import('@/tests/portal')).inertiaMock(),
);

const NUMBER = 'SY-ELK-000001-2026';

function props(overrides: Record<string, unknown> = {}) {
    return {
        asset_number: NUMBER,
        name: 'Kipas',
        brand: 'Maspion',
        model: 'X1',
        room: 'R-01 · Aula',
        statuses: [
            { id: 's1', name: 'Rusak Berat' },
            { id: 's2', name: '<b>X</b>' },
        ],
        pending: null,
        can: { propose: true },
        propose_blocked_reason: null,
        limits: { note_max: 37 },
        ...overrides,
    } as Parameters<typeof PortalProposal>[0];
}

let dialog: ReturnType<typeof stubDialog>;

beforeEach(() => {
    routerMock.reload.mockClear();
    dialog = stubDialog();
    document.cookie = 'portal_xsrf=tok123';
});

afterEach(() => {
    vi.unstubAllGlobals();
    vi.restoreAllMocks();
    document.cookie = 'portal_xsrf=; expires=Thu, 01 Jan 1970 00:00:00 GMT';
});

function fill(statusId: string, note = '') {
    fireEvent.change(screen.getByRole('combobox'), {
        target: { value: statusId },
    });

    if (note !== '') {
        fireEvent.change(screen.getByRole('textbox'), {
            target: { value: note },
        });
    }
}

async function click(name: string) {
    await act(async () => {
        fireEvent.click(screen.getByRole('button', { name }));
    });
}

/** Klik Kirim Usulan lalu "Ya" pada dialog konfirmasi. */
async function sendConfirmed() {
    await click('«proposal.submit»');
    await click('«proposal.confirm»');
}

describe('SCR-H05 formulir', () => {
    it('PH1: satu select bawaan (kosong + status urut payload), maxLength dari server, penegas, tanpa dialog terbuka', () => {
        const { container } = render(<PortalProposal {...props()} />);

        const select = screen.getByRole('combobox') as HTMLSelectElement;
        const options = within(select).getAllByRole('option');
        expect(options.map((o) => (o as HTMLOptionElement).value)).toEqual([
            '',
            's1',
            's2',
        ]);
        expect(options[0]).toHaveTextContent('«proposal.status_placeholder»');
        // Nama status dirender sebagai TEKS.
        expect(options[2].textContent).toBe('<b>X</b>');
        expect(container.querySelector('b')).toBeNull();
        expect(
            (screen.getByRole('textbox') as HTMLTextAreaElement).maxLength,
        ).toBe(37);
        expect(screen.getByText('«proposal.notice»')).toBeInTheDocument();
        expect(screen.getByText('HITUNG 0/37')).toBeInTheDocument();
        expect(dialog.showModal).not.toHaveBeenCalled();
        expect(container.querySelector('dialog[open]')).toBeNull();
    });

    it('PH2: konfirmasi lalu POST ke jalur di-encode dengan badan mentah, Accept JSON dan X-Portal-Xsrf', async () => {
        const fetchMock = stubFetch(jsonResponse(201, { result: 'proposed' }));
        render(<PortalProposal {...props({ asset_number: 'SY/1#1' })} />);

        fill('s2', '  catatan  ');
        await sendConfirmed();

        expect(fetchMock).toHaveBeenCalledTimes(1);
        expect(fetchMock.mock.calls[0][0]).toBe(
            '/portal/aset/SY%2F1%231/usulan',
        );
        const init = fetchMock.mock.calls[0][1] as RequestInit;
        expect(init.method).toBe('POST');
        const headers = init.headers as Record<string, string>;
        expect(headers.Accept).toBe('application/json');
        expect(headers['X-Portal-Xsrf']).toBe('tok123');
        expect(sentJson(fetchMock)).toEqual({
            status_id: 's2',
            note: '  catatan  ',
        });
        expect(init.body).toBe('{"status_id":"s2","note":"  catatan  "}');
    });

    it('PH3: belum memilih status: Kirim aria-disabled beralasan, tanpa dialog dan tanpa permintaan', async () => {
        const fetchMock = stubFetch(jsonResponse(201, { result: 'proposed' }));
        render(<PortalProposal {...props()} />);

        const button = screen.getByRole('button', {
            name: '«proposal.submit»',
        });
        expect(button).toHaveAttribute('aria-disabled', 'true');
        expect(button.getAttribute('aria-describedby')).toBe(
            screen.getByText('«proposal.select_first»').id,
        );

        await click('«proposal.submit»');

        expect(dialog.showModal).not.toHaveBeenCalled();
        expect(fetchMock).not.toHaveBeenCalled();
    });

    it('PH4: sukses (201): formulir hilang seketika, panel terkirim, muat ulang sekali', async () => {
        stubFetch(jsonResponse(201, { result: 'proposed' }));
        render(<PortalProposal {...props()} />);

        fill('s1');
        await sendConfirmed();

        expect(screen.queryByRole('combobox')).toBeNull();
        expect(screen.queryByRole('textbox')).toBeNull();
        expect(
            screen.queryByRole('button', { name: '«proposal.submit»' }),
        ).toBeNull();
        expect(screen.getByRole('status')).toHaveTextContent('«proposal.sent»');
        expect(routerMock.reload).toHaveBeenCalledTimes(1);
    });
});

describe('SCR-H05 usulan menunggu dan terhalang', () => {
    it('PH5: ada usulan menunggu: tanpa formulir; catatan dan nama status sebagai teks; null = tanda pisah', () => {
        const hostile = '<img src=x onerror=alert(1)>';
        const createdAt = '2026-11-17T02:00:00+00:00';
        const { container, rerender } = render(
            <PortalProposal
                {...props({
                    pending: {
                        status_name: 'Rusak Berat',
                        note: hostile,
                        created_at: createdAt,
                    },
                    can: { propose: false },
                    propose_blocked_reason: 'proposal_pending',
                })}
            />,
        );

        expect(screen.queryByRole('combobox')).toBeNull();
        expect(screen.queryByRole('textbox')).toBeNull();
        expect(
            screen.queryByRole('button', { name: '«proposal.submit»' }),
        ).toBeNull();
        expect(container.querySelector('img')).toBeNull();
        expect(screen.getByText(hostile)).toBeInTheDocument();
        expect(screen.getByText('Rusak Berat')).toBeInTheDocument();
        expect(
            screen.getByText(`DIKIRIM ${formatDateTimeWib(createdAt)}`),
        ).toBeInTheDocument();
        expect(screen.getByRole('link')).toHaveAttribute(
            'href',
            `/portal/aset/${NUMBER}`,
        );

        rerender(
            <PortalProposal
                {...props({
                    pending: {
                        status_name: null,
                        note: null,
                        created_at: createdAt,
                    },
                    can: { propose: false },
                })}
            />,
        );

        expect(screen.getByText('—')).toBeInTheDocument();
    });

    it('PH6: terhalang tanpa usulan menunggu: teks dari tabel klien, kode asing = galat umum, formulir tidak dirender', () => {
        for (const code of [
            'not_started',
            'not_worked_in_session',
            'proposal_pending',
            'proposal_limit',
        ]) {
            const view = render(
                <PortalProposal
                    {...props({
                        can: { propose: false },
                        propose_blocked_reason: code,
                    })}
                />,
            );

            expect(screen.getByText(`«reason.${code}»`)).toBeInTheDocument();
            expect(screen.queryByRole('combobox')).toBeNull();
            expect(screen.getByRole('link')).toHaveAttribute(
                'href',
                `/portal/aset/${NUMBER}`,
            );
            view.unmount();
        }

        const fiktif = render(
            <PortalProposal
                {...props({
                    can: { propose: false },
                    propose_blocked_reason: 'kode_fiktif',
                })}
            />,
        );

        expect(screen.getByText('«client_error.unknown»')).toBeInTheDocument();
        expect(fiktif.container.textContent).not.toContain('kode_fiktif');
    });
});

describe('SCR-H05 galat', () => {
    it('PH7a: 422 invalid: galat isian di dekat select dan textarea, teks server tidak tampil, daftar dimuat ulang sekali', async () => {
        stubFetch(
            jsonResponse(422, {
                reason: 'invalid',
                errors: { status_id: ['invalid'], note: ['too_long'] },
                message: 'TEKS SERVER',
            }),
        );
        const { container } = render(<PortalProposal {...props()} />);

        fill('s1', 'x');
        await sendConfirmed();

        const select = screen.getByRole('combobox');
        const textarea = screen.getByRole('textbox');
        expect(select).toHaveAttribute('aria-invalid', 'true');
        expect(textarea).toHaveAttribute('aria-invalid', 'true');
        expect(
            document.getElementById(
                select.getAttribute('aria-describedby') as string,
            ),
        ).toHaveTextContent('«field_error.invalid»');
        expect(
            document.getElementById(
                textarea.getAttribute('aria-describedby') as string,
            ),
        ).toHaveTextContent('«field_error.too_long»');
        expect(container.textContent).not.toContain('TEKS SERVER');
        expect(routerMock.reload).toHaveBeenCalledTimes(1);
    });

    it('PH7b: usang = teks + muat ulang; sibuk = Coba lagi dengan badan identik tanpa muat ulang; 403 = muat ulang halaman; 429 = hitung mundur; jaringan = Coba lagi', async () => {
        // 409 proposal_pending: teks tabel klien dan muat ulang tampilan.
        stubFetch(
            jsonResponse(409, {
                reason: 'proposal_pending',
                message: 'TEKS SERVER',
            }),
        );
        const first = render(<PortalProposal {...props()} />);
        fill('s1', 'abc');
        await sendConfirmed();

        expect(
            screen.getByText('«reason.proposal_pending»'),
        ).toBeInTheDocument();
        expect(first.container.textContent).not.toContain('TEKS SERVER');
        expect(routerMock.reload).toHaveBeenCalledTimes(1);
        first.unmount();

        // 409 concurrency_retry lalu sukses: badan identik, tanpa muat ulang sebelum sukses.
        routerMock.reload.mockClear();
        const retryFetch = stubFetch(
            jsonResponse(409, { reason: 'concurrency_retry' }),
            jsonResponse(201, { result: 'proposed' }),
        );
        const second = render(<PortalProposal {...props()} />);
        fill('s2', 'abc');
        await sendConfirmed();

        expect(
            screen.getByText('«reason.concurrency_retry»'),
        ).toBeInTheDocument();
        expect(routerMock.reload).not.toHaveBeenCalled();

        await click('«common.retry»');

        expect(retryFetch).toHaveBeenCalledTimes(2);
        expect(sentJson(retryFetch, 1)).toEqual(sentJson(retryFetch, 0));
        expect(sentJson(retryFetch, 1)).toEqual({
            status_id: 's2',
            note: 'abc',
        });
        second.unmount();

        // 403: halaman dimuat ulang lewat pageReloader.
        const reloadSpy = vi
            .spyOn(pageReloader, 'reload')
            .mockImplementation(() => undefined);
        stubFetch(jsonResponse(403, { reason: 'session_ended' }));
        const third = render(<PortalProposal {...props()} />);
        fill('s1');
        await sendConfirmed();

        expect(reloadSpy).toHaveBeenCalledTimes(1);
        third.unmount();

        // 429 Retry-After: 5: hitung mundur dari server (bukan bawaan).
        stubFetch(
            jsonResponse(
                429,
                { reason: 'rate_limited' },
                { 'Retry-After': '5' },
            ),
        );
        const fourth = render(<PortalProposal {...props()} />);
        fill('s1');
        await sendConfirmed();

        expect(screen.getByText('TUNGGU 5')).toBeInTheDocument();
        fourth.unmount();

        // Jaringan putus: teks jaringan + Coba lagi.
        vi.stubGlobal(
            'fetch',
            vi.fn(async () => {
                throw new TypeError('putus');
            }),
        );
        render(<PortalProposal {...props()} />);
        fill('s1');
        await sendConfirmed();

        expect(screen.getByText('«client_error.network»')).toBeInTheDocument();
        expect(
            screen.getByRole('button', { name: '«common.retry»' }),
        ).toBeInTheDocument();
    });
});

describe('SCR-H05 perilaku', () => {
    it('PH8: dua klik dalam satu act pada Ya menghasilkan satu permintaan', async () => {
        const fetchMock = stubFetch(jsonResponse(201, { result: 'proposed' }));
        render(<PortalProposal {...props()} />);

        fill('s1');
        await click('«proposal.submit»');
        await act(async () => {
            const confirm = screen.getByRole('button', {
                name: '«proposal.confirm»',
            });
            confirm.click();
            confirm.click();
        });

        expect(fetchMock).toHaveBeenCalledTimes(1);
    });

    it('PH9: tanpa status yang dapat diusulkan: teks, tanpa tombol Kirim', () => {
        render(<PortalProposal {...props({ statuses: [] })} />);

        expect(screen.getByText('«proposal.no_statuses»')).toBeInTheDocument();
        expect(
            screen.queryByRole('button', { name: '«proposal.submit»' }),
        ).toBeNull();
        expect(screen.queryByRole('combobox')).toBeNull();
    });

    it('PH10: pilihan yang tak lagi ada di daftar dikosongkan; Kirim kembali nonaktif', () => {
        const { rerender } = render(<PortalProposal {...props()} />);

        fill('s2');
        expect((screen.getByRole('combobox') as HTMLSelectElement).value).toBe(
            's2',
        );
        expect(
            screen.getByRole('button', { name: '«proposal.submit»' }),
        ).not.toHaveAttribute('aria-disabled');

        rerender(
            <PortalProposal
                {...props({ statuses: [{ id: 's1', name: 'Rusak Berat' }] })}
            />,
        );

        expect((screen.getByRole('combobox') as HTMLSelectElement).value).toBe(
            '',
        );
        expect(
            screen.getByRole('button', { name: '«proposal.submit»' }),
        ).toHaveAttribute('aria-disabled', 'true');

        // Status yang sama muncul lagi di daftar: pilihan lama TIDAK boleh hidup kembali (state sudah dikosongkan).
        rerender(<PortalProposal {...props()} />);

        expect((screen.getByRole('combobox') as HTMLSelectElement).value).toBe(
            '',
        );
        expect(
            screen.getByRole('button', { name: '«proposal.submit»' }),
        ).toHaveAttribute('aria-disabled', 'true');
    });

    it('PH11: Kirim membuka dialog konfirmasi; Batal tanpa permintaan; Ya mengirim satu kali', async () => {
        const fetchMock = stubFetch(jsonResponse(201, { result: 'proposed' }));
        render(<PortalProposal {...props()} />);

        fill('s1');
        await click('«proposal.submit»');

        expect(dialog.showModal).toHaveBeenCalledTimes(1);
        expect(screen.getByText('USULKAN Rusak Berat')).toBeInTheDocument();

        await click('«common.cancel»');

        expect(fetchMock).not.toHaveBeenCalled();

        await click('«proposal.submit»');
        await click('«proposal.confirm»');

        expect(fetchMock).toHaveBeenCalledTimes(1);
    });

    it('PH12: nama aset, merek, model dan ruangan sebagai teks, bukan HTML', () => {
        const hostile = '<img src=x onerror=alert(1)>';
        const { container } = render(
            <PortalProposal
                {...props({
                    name: hostile,
                    brand: hostile,
                    model: null,
                    room: hostile,
                })}
            />,
        );

        expect(container.querySelector('img')).toBeNull();
        expect(screen.getAllByText(hostile).length).toBeGreaterThanOrEqual(2);
    });
});
