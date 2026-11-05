import {
    act,
    fireEvent,
    render,
    screen,
    waitFor,
} from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { HelpButton } from '@/components/help/help-button';
import type { TourPayload } from '@/hooks/use-tour';
import { loadDriver } from '@/lib/tour/load-driver';
import { installMatchMedia } from '@/tests/match-media';

/**
 * Logika hook `useTour` lewat `HelpButton` dengan pustaka driver.js dan router
 * Inertia diganti tiruan (ADR-0014): muat malas, pengambilan isi tur, config
 * driver.js (teks dari lang, reduced motion, escape), pemilihan sasaran per
 * kerangka, aturan penghentian (navigasi yang mengubah komponen/jalur, bukan
 * kunjungan sebagian), fokus kembali, gulir `<main>`. Perilaku driver.js dan
 * Inertia asli ada di `help-button.driver.test.tsx` / `.back.test.tsx`.
 */

type InertiaState = {
    handlers: Map<string, Set<(event: unknown) => void>>;
    component: string;
    url: string;
    translations: Record<string, unknown>;
    help: { intro: { id: string; title: string }[] } | undefined;
};

const inertia = vi.hoisted<
    InertiaState & {
        on: (event: string, cb: (event: unknown) => void) => () => void;
        emit: (event: string, detail: unknown) => void;
    }
>(() => {
    const handlers: InertiaState['handlers'] = new Map();

    return {
        handlers,
        component: 'assets/show',
        url: '/assets/1',
        translations: {},
        help: undefined,
        on(event, callback) {
            const set = handlers.get(event) ?? new Set();

            set.add(callback);
            handlers.set(event, set);

            return () => {
                set.delete(callback);
            };
        },
        emit(event, detail) {
            handlers.get(event)?.forEach((callback) => callback({ detail }));
        },
    };
});

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({
        component: inertia.component,
        url: inertia.url,
        props: { translations: inertia.translations, help: inertia.help },
    }),
    router: {
        on: (event: string, callback: (event: unknown) => void) =>
            inertia.on(event, callback),
    },
}));

vi.mock('@/lib/tour/load-driver', () => ({ loadDriver: vi.fn() }));

const lang = {
    help: {
        button: 'Bantuan',
        button_label: 'Bantuan: tur layar ini',
        menu_label: 'Bantuan: pilih tur',
        tour: {
            next: 'Lanjut',
            previous: 'Kembali',
            done: 'Selesai',
            close: 'Tutup tur',
            progress: 'Langkah :current dari :total',
            unavailable: 'Tur tidak tersedia di layar ini.',
        },
    },
};

const payload: TourPayload = {
    id: 'asset-transfer',
    title: 'Memindahkan aset',
    steps: [
        {
            id: 's1',
            target: {
                desktop: 'asset.detail.move',
                mobile: 'asset.detail.move',
            },
            title: 'Judul <img src=x onerror=alert(1)>',
            body: 'Isi "kutip" & lainnya',
        },
        {
            id: 's2',
            target: {
                desktop: 'asset.detail.actions',
                mobile: 'asset.detail.actions-menu',
            },
            title: 'Aksi',
            body: 'Isi aksi',
        },
    ],
};

type FakeConfig = {
    steps: {
        element: string;
        popover: { title: string; description: string };
    }[];
    onDestroyed: () => void;
    [key: string]: unknown;
};

function installFakeDriver() {
    const created: {
        config: FakeConfig;
        drive: ReturnType<typeof vi.fn>;
        destroy: ReturnType<typeof vi.fn>;
        refresh: ReturnType<typeof vi.fn>;
    }[] = [];
    const factory = vi.fn((config: FakeConfig) => {
        const instance = {
            config,
            drive: vi.fn(),
            refresh: vi.fn(),
            destroy: vi.fn(() => config.onDestroyed()),
        };

        created.push(instance);

        return instance;
    });

    vi.mocked(loadDriver).mockResolvedValue(
        factory as unknown as Awaited<ReturnType<typeof loadDriver>>,
    );

    return { factory, created };
}

function stubFetch(result: 'ok' | 404 | 'network-error' = 'ok') {
    const fetchMock = vi.fn(async () => {
        if (result === 'network-error') {
            throw new TypeError('network');
        }

        return {
            ok: result === 'ok',
            status: result === 'ok' ? 200 : result,
            json: async () => payload,
        };
    });

    vi.stubGlobal('fetch', fetchMock);

    return fetchMock;
}

function Targets({
    move = true,
    actions = true,
    menu = true,
}: {
    move?: boolean;
    actions?: boolean;
    menu?: boolean;
}) {
    return (
        <main>
            <HelpButton />
            {move && <button data-tour="asset.detail.move">Pindahkan</button>}
            {actions && <div data-tour="asset.detail.actions">Kluster</div>}
            {menu && (
                <button data-tour="asset.detail.actions-menu">Aksi</button>
            )}
        </main>
    );
}

const helpName = { name: 'Bantuan: tur layar ini' };

async function startFromButton(factory: ReturnType<typeof vi.fn>) {
    fireEvent.click(screen.getByRole('button', helpName));
    await waitFor(() => expect(factory).toHaveBeenCalled());
}

describe('useTour lewat HelpButton', () => {
    let media: ReturnType<typeof installMatchMedia>;

    beforeEach(() => {
        inertia.handlers.clear();
        inertia.component = 'assets/show';
        inertia.url = '/assets/1';
        inertia.translations = lang;
        inertia.help = {
            intro: [{ id: 'asset-transfer', title: 'Memindahkan aset' }],
        };
        // Riwayat panggilan `vi.fn()` tidak dibersihkan `restoreMocks`; tanpa ini `not.toHaveBeenCalled` membaca test lain.
        vi.mocked(loadDriver).mockReset();
        media = installMatchMedia();
        stubFetch();
    });

    afterEach(() => {
        media.uninstall();
        vi.unstubAllGlobals();
    });

    it('memuat pustaka dan isi tur hanya setelah klik, bukan saat dirender', async () => {
        const { factory } = installFakeDriver();
        const fetchMock = stubFetch();

        render(<Targets />);

        expect(fetchMock).not.toHaveBeenCalled();
        expect(loadDriver).not.toHaveBeenCalled();

        await startFromButton(factory);

        expect(fetchMock).toHaveBeenCalledTimes(1);
        expect(loadDriver).toHaveBeenCalledTimes(1);
    });

    it('meminta isi tur ke rute help.tours.show dengan Accept JSON dan sinyal pembatal', async () => {
        const { factory } = installFakeDriver();
        const fetchMock = stubFetch();

        render(<Targets />);
        await startFromButton(factory);

        const [url, init] = fetchMock.mock.calls[0] as unknown as [
            string,
            RequestInit & { headers: Record<string, string> },
        ];

        expect(url).toBe('/help/tours/asset-transfer');
        expect(init.headers).toMatchObject({
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        });
        expect(init.signal).toBeInstanceOf(AbortSignal);
    });

    it('meneruskan semua teks tombol dari lang dan opsi keselamatan, hanya sasaran yang ada di DOM', async () => {
        const { factory, created } = installFakeDriver();

        render(<Targets actions={false} />);
        await startFromButton(factory);

        const { config, drive } = created[0];

        expect(config).toMatchObject({
            nextBtnText: 'Lanjut',
            prevBtnText: 'Kembali',
            doneBtnText: 'Selesai',
            closeBtnLabel: 'Tutup tur',
            progressText: 'Langkah {{current}} dari {{total}}',
            disableActiveInteraction: true,
            overlayClickBehavior: 'close',
            overlayColor: 'var(--tour-overlay)',
            waitForElement: 2000,
            popoverClass: 'yakobus-tour',
            animate: true,
            smoothScroll: true,
        });
        // Langkah kedua (desktop = kluster aksi) tidak punya elemen: dibuang sebelum drive().
        expect(config.steps.map((step) => step.element)).toEqual([
            '[data-tour="asset.detail.move"]',
        ]);
        expect(drive).toHaveBeenCalledTimes(1);
    });

    it('meng-escape judul dan isi dari server sebelum diserahkan ke innerHTML driver.js', async () => {
        const { factory, created } = installFakeDriver();

        render(<Targets />);
        await startFromButton(factory);

        const { popover } = created[0].config.steps[0];

        expect(popover.title).toBe('Judul &lt;img src=x onerror=alert(1)&gt;');
        expect(popover.description).toBe('Isi &quot;kutip&quot; &amp; lainnya');
    });

    it('mematikan animasi dan gulir halus bila pengguna meminta reduced motion', async () => {
        media.uninstall();
        media = installMatchMedia({ reducedMotion: true });

        const { factory, created } = installFakeDriver();

        render(<Targets />);
        await startFromButton(factory);

        expect(created[0].config).toMatchObject({
            animate: false,
            smoothScroll: false,
        });
    });

    it('memilih sasaran ponsel lewat useIsMobileShell', async () => {
        media.uninstall();
        media = installMatchMedia({ mobile: true });

        const { factory, created } = installFakeDriver();

        render(<Targets />);
        await startFromButton(factory);

        // Ponsel: Pindahkan dan pemicu menu Aksi; kluster desktop bukan sasaran.
        expect(created[0].config.steps.map((step) => step.element)).toEqual([
            '[data-tour="asset.detail.move"]',
            '[data-tour="asset.detail.actions-menu"]',
        ]);
    });

    it('memilih sasaran desktop bila bukan kerangka ponsel', async () => {
        const { factory, created } = installFakeDriver();

        render(<Targets />);
        await startFromButton(factory);

        expect(created[0].config.steps.map((step) => step.element)).toEqual([
            '[data-tour="asset.detail.move"]',
            '[data-tour="asset.detail.actions"]',
        ]);
    });

    it('tanpa sasaran di DOM: driver tidak dimuat dan keadaan diumumkan lewat aria-live', async () => {
        installFakeDriver();

        render(<Targets move={false} actions={false} menu={false} />);
        fireEvent.click(screen.getByRole('button', helpName));

        const live = await screen.findByRole('status');

        await waitFor(() =>
            expect(live).toHaveTextContent('Tur tidak tersedia di layar ini.'),
        );
        expect(live).toHaveAttribute('aria-live', 'polite');
        expect(loadDriver).not.toHaveBeenCalled();
    });

    it.each([404 as const, 'network-error' as const])(
        'isi tur gagal diambil (%s): driver tidak dimuat dan keadaan diumumkan',
        async (failure) => {
            installFakeDriver();
            stubFetch(failure);

            render(<Targets />);
            fireEvent.click(screen.getByRole('button', helpName));

            await waitFor(() =>
                expect(screen.getByRole('status')).toHaveTextContent(
                    'Tur tidak tersedia di layar ini.',
                ),
            );
            expect(loadDriver).not.toHaveBeenCalled();
        },
    );

    it('chunk driver.js gagal dimuat: tidak ada galat tak tertangani, keadaan diumumkan, tombol dapat dipakai lagi', async () => {
        const unhandled: unknown[] = [];
        const onUnhandled = (reason: unknown) => unhandled.push(reason);

        process.on('unhandledRejection', onUnhandled);

        const { factory, created } = installFakeDriver();

        vi.mocked(loadDriver).mockRejectedValueOnce(new Error('chunk gagal'));
        render(<Targets />);
        fireEvent.click(screen.getByRole('button', helpName));

        await waitFor(() =>
            expect(screen.getByRole('status')).toHaveTextContent(
                'Tur tidak tersedia di layar ini.',
            ),
        );
        await new Promise((resolve) => setTimeout(resolve, 20));
        process.off('unhandledRejection', onUnhandled);

        expect(unhandled).toEqual([]);
        expect(factory).not.toHaveBeenCalled();

        // Asal tur dibersihkan: navigasi ke jalur lain sesudahnya tidak menghentikan apa pun, dan tombol bekerja lagi.
        fireEvent.click(screen.getByRole('button', helpName));
        await waitFor(() => expect(factory).toHaveBeenCalledTimes(1));
        expect(created).toHaveLength(1);
    });

    it('semua teks dari lang: tanpa terjemahan, tombol dan config memakai kunci apa adanya', async () => {
        inertia.translations = {};

        const { factory, created } = installFakeDriver();

        render(<Targets />);
        fireEvent.click(
            screen.getByRole('button', { name: 'help.button_label' }),
        );
        await waitFor(() => expect(factory).toHaveBeenCalled());

        expect(created[0].config).toMatchObject({
            nextBtnText: 'help.tour.next',
            prevBtnText: 'help.tour.previous',
            doneBtnText: 'help.tour.done',
            closeBtnLabel: 'help.tour.close',
            progressText: 'help.tour.progress',
        });
    });

    describe('penghentian tur', () => {
        async function runningTour() {
            const { factory, created } = installFakeDriver();
            const view = render(<Targets />);

            await startFromButton(factory);

            return { factory, created, view };
        }

        it('berhenti saat kunjungan ke JALUR lain dimulai (start)', async () => {
            const { created } = await runningTour();

            act(() =>
                inertia.emit('start', {
                    visit: { url: new URL('http://localhost/assets') },
                }),
            );

            expect(created[0].destroy).toHaveBeenCalledTimes(1);
        });

        it('berhenti saat navigasi selesai ke jalur lain tanpa start (tombol Kembali peramban)', async () => {
            const { created } = await runningTour();

            act(() =>
                inertia.emit('navigate', {
                    page: { component: 'assets/show', url: '/assets/9' },
                }),
            );

            expect(created[0].destroy).toHaveBeenCalledTimes(1);
        });

        it('berhenti saat navigasi mengubah komponen walau jalurnya sama', async () => {
            const { created } = await runningTour();

            act(() =>
                inertia.emit('navigate', {
                    page: { component: 'assets/index', url: '/assets/1' },
                }),
            );

            expect(created[0].destroy).toHaveBeenCalledTimes(1);
        });

        it('TIDAK berhenti pada kunjungan sebagian ke halaman yang sama (reload, polling, prop tertunda, perubahan query)', async () => {
            const { created } = await runningTour();

            act(() => {
                inertia.emit('start', {
                    visit: { url: new URL('http://localhost/assets/1') },
                });
                inertia.emit('start', {
                    visit: {
                        url: new URL(
                            'http://localhost/assets/1?tab=status_history',
                        ),
                    },
                });
                inertia.emit('navigate', {
                    page: { component: 'assets/show', url: '/assets/1' },
                });
                inertia.emit('navigate', {
                    page: {
                        component: 'assets/show',
                        url: '/assets/1?tab=status_history',
                    },
                });
            });

            expect(created[0].destroy).not.toHaveBeenCalled();
        });

        it('berhenti saat kerangka berganti melewati 1024px', async () => {
            const { created } = await runningTour();

            media.setMobile(true);

            expect(created[0].destroy).toHaveBeenCalledTimes(1);
        });

        it('berhenti saat komponen dilepas', async () => {
            const { created, view } = await runningTour();

            view.unmount();

            expect(created[0].destroy).toHaveBeenCalledTimes(1);
        });

        it('tidak membuat tur bila navigasi ke jalur lain terjadi selagi pustaka masih dimuat', async () => {
            const { factory } = installFakeDriver();
            let release!: () => void;
            const gate = new Promise<void>((resolve) => {
                release = resolve;
            });

            vi.mocked(loadDriver).mockImplementation(async () => {
                await gate;

                return factory as unknown as Awaited<
                    ReturnType<typeof loadDriver>
                >;
            });

            render(<Targets />);
            fireEvent.click(screen.getByRole('button', helpName));
            await waitFor(() => expect(loadDriver).toHaveBeenCalled());

            act(() =>
                inertia.emit('start', {
                    visit: { url: new URL('http://localhost/assets') },
                }),
            );
            release();
            await act(async () => {
                await gate;
            });

            expect(factory).not.toHaveBeenCalled();
        });

        it('permintaan isi yang masih berjalan dibatalkan saat komponen dilepas', async () => {
            installFakeDriver();

            let signal: AbortSignal | undefined;

            vi.stubGlobal(
                'fetch',
                vi.fn((_url: string, init: RequestInit) => {
                    signal = init.signal as AbortSignal;

                    return new Promise(() => {});
                }),
            );

            const view = render(<Targets />);

            fireEvent.click(screen.getByRole('button', helpName));
            await waitFor(() => expect(signal).toBeDefined());
            expect(signal?.aborted).toBe(false);

            view.unmount();

            expect(signal?.aborted).toBe(true);
            expect(loadDriver).not.toHaveBeenCalled();
        });
    });

    it('mengembalikan fokus ke tombol Bantuan setelah tur berakhir (lewat microtask)', async () => {
        const { factory, created } = installFakeDriver();

        render(<Targets />);

        const button = screen.getByRole('button', helpName);

        fireEvent.click(button);
        await waitFor(() => expect(factory).toHaveBeenCalled());
        screen.getByText('Pindahkan').focus();

        await act(async () => {
            created[0].config.onDestroyed();
            await Promise.resolve();
        });

        expect(button).toHaveFocus();
    });

    it('menyegarkan sorotan saat <main> digulir, dan berhenti setelah tur berakhir', async () => {
        const { factory, created } = installFakeDriver();

        vi.spyOn(window, 'requestAnimationFrame').mockImplementation(
            (callback: FrameRequestCallback) => {
                callback(0);

                return 1;
            },
        );

        const { container } = render(<Targets />);
        const main = container.querySelector('main') as HTMLElement;

        await startFromButton(factory);
        fireEvent.scroll(main);

        expect(created[0].refresh).toHaveBeenCalledTimes(1);

        await act(async () => {
            created[0].config.onDestroyed();
            await Promise.resolve();
        });
        fireEvent.scroll(main);

        expect(created[0].refresh).toHaveBeenCalledTimes(1);
    });
});
