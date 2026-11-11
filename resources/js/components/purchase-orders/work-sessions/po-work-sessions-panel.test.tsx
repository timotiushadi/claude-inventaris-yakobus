import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
    waitFor,
    within,
} from '@testing-library/react';
import { readdirSync, readFileSync } from 'node:fs';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { WorkSessionRow } from '@/components/purchase-orders/types';
import { formatCalendarDate } from '@/lib/format';
import { PoWorkSessionsPanel } from './po-work-sessions-panel';

const inertia = vi.hoisted(() => ({
    reload: vi.fn(),
    post: vi.fn(),
    useForm: vi.fn(),
}));

vi.mock('@inertiajs/react', () => ({
    router: { reload: inertia.reload, post: inertia.post },
    useForm: inertia.useForm,
}));

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

const fetchMock = vi.fn();

const DIR = 'resources/js/components/purchase-orders/work-sessions';
const TOKEN = 'SY.AbCdEfGhIjKlMnOpQrStUvWxYz0123456789AbCdEfGhIjKl';
const LINK = `http://localhost/portal/masuk#${TOKEN}`;

const json = (status: number, body: unknown) =>
    new Response(JSON.stringify(body), {
        status,
        headers: { 'Content-Type': 'application/json' },
    });

const issued = (status = 201) =>
    json(status, { work_session: { id: 's-new' }, token: TOKEN, link: LINK });

/** Janji yang diselesaikan manual: menahan `fetch` agar keadaan "memproses" dapat diperiksa. */
const deferred = <T,>() => {
    let resolve!: (value: T) => void;
    const promise = new Promise<T>((done) => {
        resolve = done;
    });

    return { promise, resolve };
};

const row = (overrides: Partial<WorkSessionRow> = {}): WorkSessionRow => ({
    id: 's1',
    spk_number: 'SPK/A',
    session_date: null,
    state: 'open',
    deadline_date: '2026-12-20',
    days_remaining: 30,
    opened_at: '2026-10-21T03:00:00+00:00',
    first_work_at: null,
    closed_at: null,
    closed_reason: null,
    ...overrides,
});

const order = { id: 'po1', po_number: 'SY/PO/R/0001/2026' };

const panel = (
    props: { sessions?: WorkSessionRow[]; blocked?: string | null } = {},
) => (
    <PoWorkSessionsPanel
        order={order}
        sessions={props.sessions ?? []}
        openBlockedReason={props.blocked ?? null}
    />
);

const OPEN = 'work_session.panel.open';
const CLOSE = 'work_session.panel.close';
const REISSUE = 'work_session.panel.reissue';
const SUBMIT = 'work_session.dialog.open_submit';

const button = (name: string) => screen.getByRole('button', { name });
const spkInput = () =>
    screen.getByLabelText('work_session.dialog.spk_label') as HTMLInputElement;

const fillAndSubmit = (spk = 'SPK/BARU') => {
    fireEvent.change(spkInput(), { target: { value: spk } });
    fireEvent.click(button(SUBMIT));
};

/** Seluruh isi storage sebagai teks (kunci dan nilai), tanpa menyebar instans Storage. */
const dumpStorage = (storage: Storage) =>
    Array.from({ length: storage.length }, (_, index) => {
        const key = storage.key(index) as string;

        return `${key}=${storage.getItem(key)}`;
    }).join(';');

const settle = () =>
    act(async () => {
        await new Promise((done) => setTimeout(done, 20));
    });

beforeEach(() => {
    fetchMock.mockReset();
    inertia.reload.mockReset();
    inertia.post.mockReset();
    inertia.useForm.mockReset();
    vi.stubGlobal('fetch', fetchMock);
    document.cookie = 'XSRF-TOKEN=xsrf%3D%3Dvalue; path=/';
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
    sessionStorage.clear();
    localStorage.clear();
});

describe('Daftar sesi (V1)', () => {
    it('menampilkan tiap keadaan dan alasan penutupan dari server, tanpa menghitung tanggal', () => {
        render(
            panel({
                sessions: [
                    row({ id: 'a', spk_number: 'SPK/OPEN', state: 'open' }),
                    row({
                        id: 'b',
                        spk_number: 'SPK/H7',
                        state: 'expiring',
                        deadline_date: '2026-11-17',
                        days_remaining: 7,
                    }),
                    row({
                        id: 'c',
                        spk_number: 'SPK/EXP',
                        state: 'expired',
                        days_remaining: 0,
                    }),
                    ...(
                        [
                            'petugas',
                            'otomatis',
                            'po_dibatalkan',
                            'dikirim',
                        ] as const
                    ).map((reason, index) =>
                        row({
                            id: `x${index}`,
                            spk_number: `SPK/C${index}`,
                            state: 'closed',
                            days_remaining: null,
                            closed_at: '2026-11-01T05:00:00+00:00',
                            closed_reason: reason,
                        }),
                    ),
                ],
            }),
        );

        const list = screen.getByRole('list', {
            name: 'work_session.panel.list_label',
        });
        const text = list.textContent ?? '';

        for (const key of [
            'work_session.panel.states.open',
            'work_session.panel.states.expiring',
            'work_session.panel.states.expired',
            'work_session.panel.closed_reasons.petugas',
            'work_session.panel.closed_reasons.otomatis',
            'work_session.panel.closed_reasons.po_dibatalkan',
            'work_session.panel.closed_reasons.dikirim',
        ]) {
            expect(text).toContain(key);
        }

        // Sisa hari dan batas datang dari server, diformat sebagai tanggal kalender.
        expect(text).toContain(
            `work_session.panel.deadline_value ${JSON.stringify({
                date: formatCalendarDate('2026-11-17'),
                days: 7,
            })}`,
        );
        expect(list.querySelectorAll('li')).toHaveLength(7);
    });

    it('panel amber H-7 hanya untuk sesi menjelang batas, memakai days_remaining server', () => {
        const { unmount } = render(
            panel({ sessions: [row({ state: 'open', days_remaining: 30 })] }),
        );
        expect(
            screen.queryByText('work_session.panel.warning_title'),
        ).not.toBeInTheDocument();
        unmount();

        render(
            panel({
                sessions: [
                    row({
                        spk_number: 'SPK/H7',
                        state: 'expiring',
                        deadline_date: '2026-11-17',
                        days_remaining: 3,
                    }),
                ],
            }),
        );

        expect(
            screen.getByText('work_session.panel.warning_title'),
        ).toBeInTheDocument();
        expect(
            screen.getByText(
                `work_session.panel.warning ${JSON.stringify({
                    spk: 'SPK/H7',
                    date: formatCalendarDate('2026-11-17'),
                    days: 3,
                })}`,
            ),
        ).toBeInTheDocument();
    });

    it('aksi: sesi berjalan aktif, sesi habis nonaktif beralasan, sesi tertutup tanpa aksi', () => {
        render(
            panel({
                sessions: [
                    row({ id: 'a', spk_number: 'SPK/OPEN' }),
                    row({ id: 'b', spk_number: 'SPK/EXP', state: 'expired' }),
                    row({
                        id: 'c',
                        spk_number: 'SPK/DONE',
                        state: 'closed',
                        closed_at: '2026-11-01T05:00:00+00:00',
                        closed_reason: 'petugas',
                    }),
                ],
            }),
        );

        const groups = screen.getAllByRole('group');
        expect(groups).toHaveLength(2);

        const live = within(groups[0]);
        expect(live.getByRole('button', { name: CLOSE })).not.toHaveAttribute(
            'aria-disabled',
        );
        expect(live.getByRole('button', { name: REISSUE })).not.toHaveAttribute(
            'aria-disabled',
        );

        const stale = within(groups[1]);
        const staleClose = stale.getByRole('button', { name: CLOSE });
        expect(staleClose).toHaveAttribute('aria-disabled', 'true');
        expect(
            document.getElementById(
                staleClose.getAttribute('aria-describedby') as string,
            ),
        ).toHaveTextContent('work_session.panel.expired_reason');

        // Klik pada aksi nonaktif tidak membuka dialog.
        fireEvent.click(staleClose);
        expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    });

    it('daftar kosong menampilkan keadaan kosong', () => {
        render(panel());

        expect(
            screen.getByText('work_session.panel.empty'),
        ).toBeInTheDocument();
        expect(screen.queryByRole('list')).not.toBeInTheDocument();
    });
});

describe('Buka Sesi nonaktif beralasan (V2)', () => {
    it.each([
        [
            'status PO tidak mengizinkan',
            'Hanya untuk Terbit atau Dalam Pengerjaan.',
        ],
        ['sesi masih berjalan', 'PO ini sudah punya sesi terbuka.'],
    ])(
        '%s: aria-disabled + alasan terlihat, klik tidak membuka dialog',
        (_, reason) => {
            render(panel({ blocked: reason }));

            const trigger = button(OPEN);
            expect(trigger).toHaveAttribute('aria-disabled', 'true');
            expect(
                document.getElementById(
                    trigger.getAttribute('aria-describedby') as string,
                ),
            ).toHaveTextContent(reason);

            fireEvent.click(trigger);
            expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
            expect(fetchMock).not.toHaveBeenCalled();
        },
    );

    it('boleh dibuka: tanpa aria-disabled dan tanpa alasan', () => {
        render(panel());

        expect(button(OPEN)).not.toHaveAttribute('aria-disabled');
        expect(button(OPEN)).not.toHaveAttribute('aria-describedby');
    });
});

describe('Permintaan Buka (V3)', () => {
    it('POST fetch JSON dengan header dan isi yang benar, tanpa router.post / useForm', async () => {
        fetchMock.mockResolvedValue(issued());
        render(panel());

        fireEvent.click(button(OPEN));
        fillAndSubmit('  SPK/BARU  ');
        await screen.findByDisplayValue(LINK);

        expect(fetchMock).toHaveBeenCalledTimes(1);
        const [url, options] = fetchMock.mock.calls[0] as [string, RequestInit];
        expect(url).toBe('/purchase-orders/po1/work-sessions');
        expect(options.method).toBe('POST');
        expect(options.credentials).toBe('same-origin');
        expect(options.headers).toMatchObject({
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': 'xsrf==value',
        });
        // Isian dikirim apa adanya (server memangkas); tanggal kosong = null.
        expect(JSON.parse(options.body as string)).toEqual({
            spk_number: '  SPK/BARU  ',
            session_date: null,
        });
        expect(inertia.post).not.toHaveBeenCalled();
        expect(inertia.useForm).not.toHaveBeenCalled();
        expect(inertia.reload).toHaveBeenCalledWith({
            only: ['work_sessions', 'open_work_session', 'open_blocked_reason'],
        });
    });

    it('Buka tidak bisa dikirim dengan SPK kosong', () => {
        render(panel());
        fireEvent.click(button(OPEN));

        expect(button(SUBMIT)).toBeDisabled();
        fireEvent.change(spkInput(), { target: { value: '   ' } });
        expect(button(SUBMIT)).toBeDisabled();
        expect(fetchMock).not.toHaveBeenCalled();
    });
});

describe('Token tampil sekali (V4)', () => {
    it('hilang dari DOM, storage, history.state, dan panggilan reload sesudah ditutup', async () => {
        fetchMock.mockResolvedValue(issued());
        render(panel());

        fireEvent.click(button(OPEN));
        fillAndSubmit();
        expect(await screen.findByDisplayValue(LINK)).toBeInTheDocument();
        expect(screen.getByDisplayValue(TOKEN)).toBeInTheDocument();

        fireEvent.click(button('work_session.dialog.done'));
        await waitFor(() =>
            expect(screen.queryByRole('dialog')).not.toBeInTheDocument(),
        );

        const everywhere = [
            document.body.innerHTML,
            dumpStorage(sessionStorage),
            dumpStorage(localStorage),
            JSON.stringify(window.history.state),
            JSON.stringify(inertia.reload.mock.calls),
            document.cookie,
        ].join('\n');
        expect(everywhere).not.toContain(TOKEN);
        expect(everywhere).not.toContain('portal/masuk');

        // Dibuka lagi: isian bersih dan tanpa token.
        fireEvent.click(button(OPEN));
        expect(spkInput().value).toBe('');
        expect(screen.queryByDisplayValue(LINK)).not.toBeInTheDocument();
        expect(screen.queryByDisplayValue(TOKEN)).not.toBeInTheDocument();
    });
});

describe('Salin Tautan (V5)', () => {
    const openResult = async () => {
        fetchMock.mockResolvedValue(issued());
        render(panel());
        fireEvent.click(button(OPEN));
        fillAndSubmit();
        await screen.findByDisplayValue(LINK);
    };

    it('memakai Clipboard API dan mengumumkan hasilnya', async () => {
        const writeText = vi.fn().mockResolvedValue(undefined);
        Object.defineProperty(navigator, 'clipboard', {
            value: { writeText },
            configurable: true,
        });
        await openResult();

        fireEvent.click(button('work_session.dialog.copy'));

        await waitFor(() => expect(writeText).toHaveBeenCalledWith(LINK));
        expect(
            await screen.findByText('work_session.dialog.copied'),
        ).toBeInTheDocument();
    });

    it.each([
        ['tanpa Clipboard API', undefined],
        [
            'Clipboard menolak',
            { writeText: vi.fn().mockRejectedValue(new Error('ditolak')) },
        ],
    ])(
        '%s: teks tautan dipilih dan pesan cadangan tampil',
        async (_, clipboard) => {
            Object.defineProperty(navigator, 'clipboard', {
                value: clipboard,
                configurable: true,
            });
            await openResult();

            fireEvent.click(button('work_session.dialog.copy'));

            expect(
                await screen.findByText('work_session.dialog.copy_fallback'),
            ).toBeInTheDocument();
            expect(screen.getByDisplayValue(LINK)).toHaveFocus();
            expect(
                screen.queryByText('work_session.dialog.copied'),
            ).not.toBeInTheDocument();
        },
    );
});

describe('Kegagalan Buka (V6)', () => {
    const attempt = async () => {
        render(panel());
        fireEvent.click(button(OPEN));
        fillAndSubmit('SPK/DICOBA');
        await settle();
    };

    it.each([
        [
            409,
            { message: 'x', reason: 'session_already_open' },
            'work_session.errors.session_already_open',
            true,
        ],
        [
            409,
            { message: 'x', reason: 'po_status_not_allowed' },
            'work_session.errors.po_status_not_allowed',
            true,
        ],
        [
            409,
            { message: 'x', reason: 'concurrency_retry' },
            'work_session.retry',
            false,
        ],
        [
            422,
            { message: 'x', errors: { work_session: ['Mitra tidak layak.'] } },
            'work_session.errors.mitra_unavailable',
            false,
        ],
        [
            419,
            { message: 'CSRF token mismatch.' },
            'work_session.client_errors.session_expired',
            false,
        ],
        [
            403,
            { message: 'Forbidden' },
            'work_session.client_errors.forbidden',
            false,
        ],
        [
            500,
            { message: 'Server Error' },
            'work_session.client_errors.unknown',
            false,
        ],
    ])(
        '%i %j -> pesan dari kunci terjemahan; dialog dan isian utuh',
        async (status, body, text, reloads) => {
            fetchMock.mockResolvedValue(json(status, body));
            await attempt();

            expect(screen.getByRole('alert')).toHaveTextContent(text);
            // Teks tidak diambil dari badan jawaban server.
            expect(document.body.textContent).not.toContain(
                'Mitra tidak layak.',
            );
            expect(screen.getByRole('dialog')).toBeInTheDocument();
            expect(spkInput().value).toBe('SPK/DICOBA');
            expect(button(SUBMIT)).toBeEnabled();
            expect(inertia.reload).toHaveBeenCalledTimes(reloads ? 1 : 0);
        },
    );

    it('validasi 422 spk_number tampil di bawah isian dengan aria-invalid', async () => {
        fetchMock.mockResolvedValue(
            json(422, {
                message: 'x',
                errors: { spk_number: ['Nomor SPK wajib diisi.'] },
            }),
        );
        await attempt();

        expect(spkInput()).toHaveAttribute('aria-invalid', 'true');
        expect(screen.getByText('Nomor SPK wajib diisi.')).toBeInTheDocument();
        expect(spkInput().value).toBe('SPK/DICOBA');
    });

    it('jaringan putus: pesan jaringan, dialog tetap terbuka dengan isian utuh, tanpa reload', async () => {
        fetchMock.mockRejectedValue(new TypeError('Failed to fetch'));
        await attempt();

        expect(screen.getByRole('alert')).toHaveTextContent(
            'work_session.client_errors.network',
        );
        expect(spkInput().value).toBe('SPK/DICOBA');
        expect(inertia.reload).not.toHaveBeenCalled();
    });

    it('dapat dicoba ulang setelah gagal', async () => {
        fetchMock.mockResolvedValueOnce(
            json(409, { message: 'x', reason: 'concurrency_retry' }),
        );
        await attempt();

        fetchMock.mockResolvedValueOnce(issued());
        fireEvent.click(button(SUBMIT));

        expect(await screen.findByDisplayValue(LINK)).toBeInTheDocument();
        expect(fetchMock).toHaveBeenCalledTimes(2);
    });
});

describe('Klik ganda dan penguncian (V7)', () => {
    it('dua pengiriman beruntun hanya satu permintaan; dialog tidak bisa ditutup saat memproses', async () => {
        const pending = deferred<Response>();
        fetchMock.mockReturnValue(pending.promise);
        render(panel());

        fireEvent.click(button(OPEN));
        fireEvent.change(spkInput(), { target: { value: 'SPK/GANDA' } });
        const form = spkInput().closest('form') as HTMLFormElement;
        fireEvent.submit(form);
        fireEvent.submit(form);
        fireEvent.submit(form);

        expect(fetchMock).toHaveBeenCalledTimes(1);
        expect(button('work_session.dialog.open_submitting')).toBeDisabled();
        expect(button('work_session.dialog.back')).toBeDisabled();

        fireEvent.keyDown(screen.getByRole('dialog'), { key: 'Escape' });
        expect(screen.getByRole('dialog')).toBeInTheDocument();
        expect(
            screen.queryByRole('button', { name: /^close$/i }),
        ).not.toBeInTheDocument();

        await act(async () => {
            pending.resolve(issued());
        });
        expect(await screen.findByDisplayValue(LINK)).toBeInTheDocument();
        expect(fetchMock).toHaveBeenCalledTimes(1);
    });
});

describe('Tutup dan Terbitkan Ulang (V8)', () => {
    const sessions = [row({ id: 's1', spk_number: 'SPK/A' })];

    it('Tutup membekukan id sesi walau daftar berubah saat dialog terbuka', async () => {
        fetchMock.mockResolvedValue(json(200, { work_session: { id: 's1' } }));
        const { rerender } = render(panel({ sessions }));

        fireEvent.click(button(CLOSE));
        expect(screen.getByRole('dialog')).toHaveTextContent(
            'work_session.dialog.close_title {"spk":"SPK/A"}',
        );

        // Daftar dimuat ulang dengan sesi lain selagi dialog terbuka.
        rerender(
            panel({
                sessions: [row({ id: 's2', spk_number: 'SPK/LAIN' })],
            }),
        );
        fireEvent.click(button('work_session.dialog.close_confirm'));

        await waitFor(() => expect(fetchMock).toHaveBeenCalledTimes(1));
        const [url, options] = fetchMock.mock.calls[0] as [string, RequestInit];
        expect(url).toBe('/purchase-orders/po1/work-sessions/s1/closure');
        expect(options.method).toBe('POST');
        await waitFor(() =>
            expect(screen.queryByRole('dialog')).not.toBeInTheDocument(),
        );
        expect(inertia.reload).toHaveBeenCalledTimes(1);
    });

    it('Tutup yang ditolak karena sudah tertutup: pesan, dialog terbuka, daftar dimuat ulang', async () => {
        fetchMock.mockResolvedValue(
            json(409, { message: 'x', reason: 'session_closed' }),
        );
        render(panel({ sessions }));

        fireEvent.click(button(CLOSE));
        fireEvent.click(button('work_session.dialog.close_confirm'));
        await settle();

        expect(screen.getByRole('alert')).toHaveTextContent(
            'work_session.errors.session_closed',
        );
        expect(screen.getByRole('dialog')).toBeInTheDocument();
        expect(inertia.reload).toHaveBeenCalledTimes(1);
    });

    it('Terbitkan Ulang menjelaskan tautan lama mati, menampilkan token baru sekali, lalu hilang', async () => {
        fetchMock.mockResolvedValue(issued(200));
        const { rerender } = render(panel({ sessions }));

        fireEvent.click(button(REISSUE));
        expect(screen.getByRole('dialog')).toHaveTextContent(
            'work_session.dialog.reissue_body',
        );
        // Daftar dimuat ulang dengan sesi lain selagi dialog terbuka: id yang dikirim tetap yang dibekukan.
        rerender(
            panel({ sessions: [row({ id: 's2', spk_number: 'SPK/LAIN' })] }),
        );
        fireEvent.click(button('work_session.dialog.reissue_confirm'));

        expect(await screen.findByDisplayValue(LINK)).toBeInTheDocument();
        const [url] = fetchMock.mock.calls[0] as [string];
        expect(url).toBe('/purchase-orders/po1/work-sessions/s1/link');

        fireEvent.click(button('work_session.dialog.done'));
        await waitFor(() =>
            expect(screen.queryByRole('dialog')).not.toBeInTheDocument(),
        );
        expect(document.body.innerHTML).not.toContain(TOKEN);

        // Dibuka lagi: kembali ke penjelasan, tanpa token lama.
        fireEvent.click(button(REISSUE));
        expect(screen.queryByDisplayValue(LINK)).not.toBeInTheDocument();
        expect(
            button('work_session.dialog.reissue_confirm'),
        ).toBeInTheDocument();
    });
});

describe('Fokus dan penutupan (V9)', () => {
    it('Batal mengembalikan fokus ke pemicu', async () => {
        render(panel());

        const trigger = button(OPEN);
        fireEvent.click(trigger);
        fireEvent.click(button('work_session.dialog.back'));

        await waitFor(() =>
            expect(screen.queryByRole('dialog')).not.toBeInTheDocument(),
        );
        await waitFor(() => expect(trigger).toHaveFocus());
    });

    it('fase hasil: Esc dan klik luar ditolak, hanya Selesai menutup dan fokus kembali ke pemicu', async () => {
        fetchMock.mockResolvedValue(issued());
        render(panel());

        const trigger = button(OPEN);
        fireEvent.click(trigger);
        fillAndSubmit();
        await screen.findByDisplayValue(LINK);
        await settle();

        fireEvent.keyDown(screen.getByRole('dialog'), { key: 'Escape' });
        fireEvent.pointerDown(document.body);
        fireEvent.mouseDown(document.body);
        fireEvent.click(document.body);
        await settle();

        expect(screen.getByRole('dialog')).toBeInTheDocument();
        expect(screen.getByDisplayValue(LINK)).toBeInTheDocument();
        // Tombol silang bawaan disembunyikan lewat kelas (jsdom tidak menghitung CSS).
        expect(screen.getByRole('dialog').className).toContain(
            '[&>button]:hidden',
        );

        fireEvent.click(button('work_session.dialog.done'));
        await waitFor(() =>
            expect(screen.queryByRole('dialog')).not.toBeInTheDocument(),
        );
        await waitFor(() => expect(trigger).toHaveFocus());
    });
});

describe('Nomor SPK sebagai teks (V10)', () => {
    it('markup di dalam SPK tidak dirender sebagai elemen', () => {
        const spk = '<img src=x onerror=alert(1)>';
        const { container } = render(
            panel({ sessions: [row({ spk_number: spk })] }),
        );

        expect(container.querySelector('img')).toBeNull();
        expect(screen.getByText(spk)).toBeInTheDocument();
    });
});

describe('Penjaga statis berkas sesi kerja', () => {
    const files = readdirSync(DIR)
        .filter((name) => /\.(ts|tsx)$/.test(name) && !/\.test\./.test(name))
        .map((name) => ({
            name,
            // Komentar dibuang: penjaga ini hanya menilai kode.
            code: readFileSync(`${DIR}/${name}`, 'utf8')
                .replace(/\/\*[\s\S]*?\*\//g, '')
                .replace(/^\s*\/\/.*$/gm, ''),
        }));

    it('memindai semua berkas komponen (kontrol positif)', () => {
        expect(files.map((file) => file.name).sort()).toEqual([
            'po-work-sessions-panel.tsx',
            'token-reveal.tsx',
            'use-work-session-request.ts',
            'work-session-close-dialog.tsx',
            'work-session-dialog.tsx',
            'work-session-http.ts',
            'work-session-open-dialog.tsx',
            'work-session-reissue-dialog.tsx',
        ]);
    });

    it.each([
        ['menghitung tanggal', /new Date|Date\.now|\bDate\(/],
        ['angka batas sesi', /\b60\b/],
        ['HTML mentah', /dangerouslySetInnerHTML/],
        [
            'penyimpanan peramban',
            /localStorage|sessionStorage|history\.state|pushState|replaceState/,
        ],
        [
            'tulis lewat Inertia',
            /router\.(post|put|patch|delete)|useForm|useHttp/,
        ],
    ])('tidak ada %s', (_, pattern) => {
        for (const file of files) {
            expect(file.code, file.name).not.toMatch(pattern);
        }
    });

    it('semua kunci terjemahan statis ada di lang/id/ui.php', () => {
        const lang = readFileSync('lang/id/ui.php', 'utf8');
        const used = new Set<string>();

        for (const file of files) {
            for (const match of file.code.matchAll(
                /t\(\s*['"`](work_session\.[a-z_.]+)['"`]/g,
            )) {
                used.add(match[1]);
            }
        }

        // Kunci dinamis (`errors.${reason}`, `states.${state}`, `closed_reasons.${reason}`) didaftar eksplisit.
        for (const reason of [
            'po_status_not_allowed',
            'session_already_open',
            'session_closed',
            'mitra_unavailable',
        ]) {
            used.add(`work_session.errors.${reason}`);
        }

        for (const state of ['open', 'expiring', 'expired', 'closed']) {
            used.add(`work_session.panel.states.${state}`);
        }

        for (const reason of [
            'petugas',
            'otomatis',
            'po_dibatalkan',
            'dikirim',
        ]) {
            used.add(`work_session.panel.closed_reasons.${reason}`);
        }

        expect(used.size).toBeGreaterThan(40);

        for (const key of used) {
            let from = 0;

            for (const segment of key.split('.')) {
                const at = lang.indexOf(`'${segment}' =>`, from);
                expect(at, key).toBeGreaterThanOrEqual(from);
                from = at;
            }
        }
    });
});
