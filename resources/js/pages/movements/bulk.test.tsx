import { act, fireEvent, render, screen, within } from '@testing-library/react';
import type { ComponentProps, ReactNode } from 'react';
import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { clearAllMoveCarts } from '@/hooks/use-move-cart';
import BulkTransfer from './bulk';

type Visit = { url: string; data: unknown; options: Record<string, unknown> };

const inertia = vi.hoisted(() => ({
    gets: [] as Visit[],
    posts: [] as Visit[],
}));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({
        href,
        children,
    }: {
        href: string | { url: string };
        children: ReactNode;
    }) => <a href={typeof href === 'string' ? href : href.url}>{children}</a>,
    usePage: () => ({
        props: { auth: { user: { id: 7 }, active_tenant: { id: 'sy' } } },
    }),
    router: {
        get: (url: string, data: unknown, options: Record<string, unknown>) => {
            inertia.gets.push({ url, data, options });
        },
        post: (
            url: string,
            data: unknown,
            options: Record<string, unknown>,
        ) => {
            inertia.posts.push({ url, data, options });
        },
    },
}));

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

const uuid = (n: number) =>
    `00000000-0000-4000-8000-${String(n).padStart(12, '0')}`;

const ROOM_A = uuid(901);
const ROOM_B = uuid(902);
const REASON = uuid(951);

const row = (n: number, overrides: Record<string, unknown> = {}) => ({
    id: uuid(n),
    asset_number: `SY-070-00000${n}-2026`,
    name: `Kursi ${n}`,
    photo_url: null,
    location_id: ROOM_A,
    location_label: '0102 · Aula',
    blocked_reason: null,
    ...overrides,
});

const props = (overrides: Record<string, unknown> = {}) => ({
    rows: [row(1), row(2)],
    unavailable_ids: [] as string[],
    truncated: false,
    options: {
        rooms: [
            { id: ROOM_A, label: '0102 · Aula', main_location: 'Gereja' },
            { id: ROOM_B, label: '0103 · Sakristi', main_location: 'Gereja' },
        ],
        reasons: [{ id: REASON, name: 'Renovasi' }],
    },
    max_assets: 100,
    can: { scan: true, view_history: true },
    ...overrides,
});

const seedCart = (...ids: string[]) =>
    window.sessionStorage.setItem(
        'inventaris.move-cart.v1:sy:7',
        JSON.stringify({ v: 1, ids }),
    );

const cartIds = (): string[] =>
    JSON.parse(
        window.sessionStorage.getItem('inventaris.move-cart.v1:sy:7') ??
            '{"ids":[]}',
    ).ids;

const renderPage = (overrides: Record<string, unknown> = {}) =>
    render(
        <BulkTransfer
            {...(props(overrides) as unknown as ComponentProps<
                typeof BulkTransfer
            >)}
        />,
    );

// Popper Radix membutuhkan ResizeObserver, yang tidak ada di jsdom.
beforeAll(() => {
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe() {}
            unobserve() {}
            disconnect() {}
        },
    );
});

beforeEach(() => {
    inertia.gets.length = 0;
    inertia.posts.length = 0;
    clearAllMoveCarts();
    window.sessionStorage.clear();
});

/** Pilih Ruangan tujuan untuk semua lewat panel atas, lalu Alasan untuk semua. */
const fillEverything = () => {
    fireEvent.click(screen.getByLabelText('movement_bulk.destination_all'));
    fireEvent.click(screen.getByRole('option', { name: /0103 · Sakristi/ }));
    fireEvent.click(screen.getAllByText('movement_bulk.apply_all')[0]);

    fireEvent.change(screen.getByLabelText('movement_bulk.reason_all'), {
        target: { value: REASON },
    });
    fireEvent.click(screen.getAllByText('movement_bulk.apply_all')[1]);
};

const saveButton = () =>
    screen.getByRole('button', { name: 'movement_bulk.save' });

describe('Pemindahan Massal (SCR-F03)', () => {
    it('shows the empty cart with scan and list actions', () => {
        renderPage({ rows: [] });

        expect(screen.getByText('movement_bulk.empty')).toBeInTheDocument();
        expect(screen.getByText('movement_bulk.scan')).toBeInTheDocument();
        expect(
            screen.getByText('movement_bulk.asset_list'),
        ).toBeInTheDocument();
        expect(inertia.gets).toHaveLength(0);
    });

    it('hides the scan button without the scan capability', () => {
        renderPage({ rows: [], can: { scan: false, view_history: true } });

        expect(
            screen.queryByText('movement_bulk.scan'),
        ).not.toBeInTheDocument();
        expect(
            screen.getByText('movement_bulk.asset_list'),
        ).toBeInTheDocument();
    });

    it('loads the cart from the server when the page holds other ids, with a skeleton meanwhile', () => {
        seedCart(uuid(1), uuid(2), uuid(3));
        renderPage({ rows: [row(1)] });

        expect(
            screen.getByRole('status', { name: 'movement_bulk.loading' }),
        ).toBeInTheDocument();
        expect(inertia.gets).toHaveLength(1);
        expect(inertia.gets[0].url).toBe('/movements/bulk');
        expect(inertia.gets[0].data).toEqual({
            ids: [uuid(1), uuid(2), uuid(3)],
        });
        expect(inertia.gets[0].options).toMatchObject({
            replace: true,
            preserveState: true,
        });
    });

    it('does not reload when the page already holds the whole cart', () => {
        seedCart(uuid(1), uuid(2));
        renderPage();

        expect(inertia.gets).toHaveLength(0);
        expect(screen.getAllByText('Kursi 1').length).toBeGreaterThan(0);
    });

    it('shows a neutral note only when the server truncated the requested ids', () => {
        seedCart(uuid(1), uuid(2));
        const { unmount } = renderPage({ truncated: true });

        expect(
            screen.getByText('movement_bulk.truncated {"max":100}'),
        ).toBeInTheDocument();

        unmount();
        renderPage();

        expect(
            screen.queryByText(/movement_bulk\.truncated/),
        ).not.toBeInTheDocument();
    });

    it('describes the locked Save button with the incomplete hint and gives the two apply-all buttons distinct names', () => {
        seedCart(uuid(1), uuid(2));
        renderPage();

        const hint = screen.getByText('movement_bulk.incomplete_hint');

        expect(saveButton()).toHaveAttribute('aria-describedby', hint.id);
        expect(
            screen.getByRole('button', {
                name: 'movement_bulk.apply_all_destination_label',
            }),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('button', {
                name: 'movement_bulk.apply_all_reason_label',
            }),
        ).toBeInTheDocument();
    });

    it('drops unavailable ids from the cart and says so', () => {
        seedCart(uuid(1), uuid(2), uuid(3));
        renderPage({ unavailable_ids: [uuid(3)] });

        expect(cartIds()).toEqual([uuid(1), uuid(2)]);
        expect(
            screen.getByText('movement_bulk.dropped {"count":1}'),
        ).toBeInTheDocument();
    });

    it('keeps Save locked until every movable row has a destination and a reason', () => {
        seedCart(uuid(1), uuid(2));
        renderPage();

        expect(saveButton()).toBeDisabled();
        expect(
            screen.getByText('movement_bulk.incomplete_hint'),
        ).toBeInTheDocument();

        fillEverything();

        expect(saveButton()).toBeEnabled();
    });

    it('does not send blocked rows and counts them as skipped', () => {
        seedCart(uuid(1), uuid(2));
        renderPage({
            rows: [row(1), row(2, { blocked_reason: 'Aset sedang dipinjam.' })],
        });

        expect(
            screen.getByText('movement_bulk.summary {"move":1,"skip":1}'),
        ).toBeInTheDocument();
        expect(
            screen.getAllByText('Aset sedang dipinjam.').length,
        ).toBeGreaterThan(0);
        expect(
            screen.getAllByText('movement_bulk.skipped_badge').length,
        ).toBeGreaterThan(0);

        fillEverything();
        fireEvent.click(saveButton());

        expect(inertia.posts).toHaveLength(1);
        expect(inertia.posts[0].url).toBe('/movements/bulk');
        expect(inertia.posts[0].data).toEqual({
            items: [
                {
                    asset_id: uuid(1),
                    to_location_id: ROOM_B,
                    master_transfer_reason_id: REASON,
                    expected_location_id: ROOM_A,
                },
            ],
        });
    });

    it('never offers the current location as a destination for that row', () => {
        seedCart(uuid(1));
        renderPage({ rows: [row(1)] });

        const group = screen.getAllByRole('group', {
            name: /movement_bulk.destination_for/,
        })[0];

        fireEvent.click(within(group).getByRole('button'));

        expect(
            screen.queryByRole('option', { name: /0102 · Aula/ }),
        ).not.toBeInTheDocument();
        expect(
            screen.getByRole('option', { name: /0103 · Sakristi/ }),
        ).toBeInTheDocument();
    });

    it('locks the screen while processing and says how many assets are being handled', () => {
        seedCart(uuid(1), uuid(2));
        renderPage();
        fillEverything();
        fireEvent.click(saveButton());

        act(() => {
            (inertia.posts[0].options.onStart as () => void)();
        });

        expect(
            screen.getByText('movement_bulk.processing {"count":2}'),
        ).toBeInTheDocument();
        expect(saveButton()).toBeDisabled();

        act(() => {
            (inertia.posts[0].options.onFinish as () => void)();
        });

        expect(saveButton()).toBeEnabled();
    });

    it('shows the result panel, removes moved assets from the cart and keeps rejected ones', () => {
        seedCart(uuid(1), uuid(2));
        renderPage();
        fillEverything();
        fireEvent.click(saveButton());

        act(() => {
            (inertia.posts[0].options.onSuccess as (page: unknown) => void)({
                flash: {
                    bulk_transfer_result: {
                        batch_id: 'b1',
                        moved: [
                            {
                                asset_id: uuid(1),
                                asset_number: 'SY-070-000001-2026',
                                name: 'Kursi 1',
                                to_room: '0103 · Sakristi',
                            },
                        ],
                        rejected: [
                            {
                                asset_id: uuid(2),
                                asset_number: 'SY-070-000002-2026',
                                name: 'Kursi 2',
                                reason: 'stale_location',
                                message: 'Aset sudah dipindahkan orang lain.',
                            },
                        ],
                    },
                },
            });
        });

        expect(
            screen.getByText('movement_bulk.result.moved {"count":1}'),
        ).toBeInTheDocument();
        expect(
            screen.getByText('movement_bulk.result.skipped {"count":0}'),
        ).toBeInTheDocument();
        expect(
            screen.getByText('movement_bulk.result.rejected {"count":1}'),
        ).toBeInTheDocument();
        expect(
            screen.getByText('Aset sudah dipindahkan orang lain.'),
        ).toBeInTheDocument();
        expect(
            screen.getByText('movement_bulk.result.history_link').closest('a'),
        ).toHaveAttribute('href', '/movements?kind=massal');
        expect(cartIds()).toEqual([uuid(2)]);
    });

    it('hides the history link without the view capability', () => {
        seedCart(uuid(1));
        renderPage({
            rows: [row(1)],
            can: { scan: true, view_history: false },
        });
        fillEverything();
        fireEvent.click(saveButton());

        act(() => {
            (inertia.posts[0].options.onSuccess as (page: unknown) => void)({
                flash: {
                    bulk_transfer_result: {
                        batch_id: 'b1',
                        moved: [],
                        rejected: [],
                    },
                },
            });
        });

        expect(
            screen.queryByText('movement_bulk.result.history_link'),
        ).not.toBeInTheDocument();
    });

    it('shows validation errors in the error box', () => {
        seedCart(uuid(1));
        renderPage({ rows: [row(1)] });
        fillEverything();
        fireEvent.click(saveButton());

        act(() => {
            (inertia.posts[0].options.onError as (bag: object) => void)({
                items: 'Pemindahan massal paling banyak 100 aset sekaligus.',
            });
        });

        expect(screen.getByRole('alert')).toHaveTextContent(
            'Pemindahan massal paling banyak 100 aset sekaligus.',
        );
    });

    it('removes a row from the cart without reloading from the server', () => {
        seedCart(uuid(1), uuid(2));
        renderPage();

        fireEvent.click(
            screen.getAllByRole('button', {
                name: /movement_bulk.remove_label.*SY-070-000001-2026/,
            })[0],
        );

        expect(cartIds()).toEqual([uuid(2)]);
        expect(inertia.gets).toHaveLength(0);
        expect(screen.queryAllByText('Kursi 1')).toHaveLength(0);
    });

    it('warns when the browser cannot keep the cart', () => {
        seedCart(uuid(1));
        vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => {
            throw new DOMException('ditolak', 'SecurityError');
        });
        renderPage({ rows: [], unavailable_ids: [] });

        expect(
            screen.getByText('movement_bulk.no_storage'),
        ).toBeInTheDocument();
    });
});

describe('Pemindahan Massal dengan tujuan terisi (SCR-D02 -> SCR-F03, 5.7)', () => {
    const preset = { id: ROOM_B, label: '0103 · Sakristi' };

    it('mengisi tujuan semua dan pilihan awal baris yang bisa dipindah dengan lokasi berbeda', () => {
        seedCart(uuid(1), uuid(2));
        renderPage({
            preset_destination: preset,
            rows: [
                row(1),
                row(2, { blocked_reason: 'Dikunci' }),
                row(3, {
                    location_id: ROOM_B,
                    location_label: '0103 · Sakristi',
                }),
            ],
        });

        // Tujuan semua terisi dari preset.
        expect(
            screen.getByLabelText('movement_bulk.destination_all'),
        ).toHaveTextContent('0103 · Sakristi');
        // Tanpa alasan bawaan (BR-141): Simpan masih terkunci.
        expect(saveButton()).toHaveAttribute('disabled');
        expect(
            screen.getByText('movement_bulk.incomplete_hint'),
        ).toBeInTheDocument();
    });

    it('menyimpan tujuan preset bersama alasan yang dipilih, dan melewati baris terhalang', () => {
        seedCart(uuid(1), uuid(2));
        renderPage({
            preset_destination: preset,
            rows: [row(1), row(2, { blocked_reason: 'Dikunci' })],
        });

        fireEvent.change(screen.getByLabelText('movement_bulk.reason_all'), {
            target: { value: REASON },
        });
        fireEvent.click(screen.getAllByText('movement_bulk.apply_all')[1]);
        fireEvent.click(saveButton());

        expect(inertia.posts).toHaveLength(1);
        expect(inertia.posts[0].data).toEqual({
            items: [
                {
                    asset_id: uuid(1),
                    to_location_id: ROOM_B,
                    master_transfer_reason_id: REASON,
                    expected_location_id: ROOM_A,
                },
            ],
        });
    });

    it('baris yang sudah berada di ruangan tujuan tetap kosong dan menahan Simpan', () => {
        seedCart(uuid(3));
        renderPage({
            preset_destination: preset,
            rows: [
                row(3, {
                    location_id: ROOM_B,
                    location_label: '0103 · Sakristi',
                }),
            ],
        });

        fireEvent.change(screen.getByLabelText('movement_bulk.reason_all'), {
            target: { value: REASON },
        });
        fireEvent.click(screen.getAllByText('movement_bulk.apply_all')[1]);

        expect(saveButton()).toHaveAttribute('disabled');
        expect(
            screen.getByText('movement_bulk.incomplete_hint'),
        ).toBeInTheDocument();
    });

    it('memuat ulang dengan ids dan to, dan menautkan kembali ke halaman ruangan', () => {
        seedCart(uuid(1), uuid(9));
        renderPage({ preset_destination: preset, rows: [row(1)] });

        expect(inertia.gets).toHaveLength(1);
        expect(inertia.gets[0].data).toEqual({
            ids: [uuid(1), uuid(9)],
            to: ROOM_B,
        });
        expect(
            screen.getByRole('link', { name: 'movement_bulk.preset_back' }),
        ).toHaveAttribute('href', `/qr/ruangan/${ROOM_B}`);
        expect(
            screen.getByText(/movement_bulk.preset_notice/),
        ).toBeInTheDocument();
    });

    it('pengguna yang mengosongkan tujuan satu baris: pilihannya menang atas preset', () => {
        seedCart(uuid(1), uuid(2));
        renderPage({ preset_destination: preset, rows: [row(1), row(2)] });

        fireEvent.change(screen.getByLabelText('movement_bulk.reason_all'), {
            target: { value: REASON },
        });
        fireEvent.click(screen.getAllByText('movement_bulk.apply_all')[1]);
        expect(saveButton()).not.toHaveAttribute('disabled');

        // Kosongkan tujuan baris pertama lewat opsi "semua" pada pemilihnya.
        const group = screen.getAllByRole('group', {
            name: /movement_bulk.destination_for.*000001/,
        })[0];
        fireEvent.click(within(group).getByRole('button'));
        fireEvent.click(
            screen.getByRole('option', {
                name: 'asset_transfer.destination_placeholder',
            }),
        );

        // Baris pertama kini kosong dan menahan Simpan; preset tidak mengisinya kembali.
        expect(saveButton()).toHaveAttribute('disabled');
    });

    it('tanpa preset tidak ada pemberitahuan dan reload hanya membawa ids', () => {
        seedCart(uuid(1), uuid(9));
        renderPage({ rows: [row(1)] });

        expect(inertia.gets[0].data).toEqual({ ids: [uuid(1), uuid(9)] });
        expect(
            screen.queryByText('movement_bulk.preset_back'),
        ).not.toBeInTheDocument();
    });
});
