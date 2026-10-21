import { fireEvent, render, screen, within } from '@testing-library/react';
import type { ComponentProps, ReactNode } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { AssetRow } from '@/components/assets/asset-table';
import { clearAllMoveCarts } from '@/hooks/use-move-cart';
import QrRoom from './room';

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
}));

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

const uuid = (n: number) =>
    `00000000-0000-4000-8000-${String(n).padStart(12, '0')}`;

const ROOM = uuid(900);

const assetRow = (n: number, overrides: Partial<AssetRow> = {}): AssetRow => ({
    id: uuid(n),
    asset_number: `SY-070-00000${n}-2026`,
    name: `Kursi ${n}`,
    name_note: null,
    category: 'Perabot',
    room: '0102 · Aula',
    division: 'Umum',
    status: {
        name: 'Baik',
        dihitung_aset_aktif: true,
        wajib_diaudit: true,
        mengunci_transaksi: false,
    },
    is_on_loan: false,
    imported_without_photo: false,
    unit_type: 'benda_sendiri',
    book_value_accounting: null,
    photo_url: null,
    ...overrides,
});

const page = (rows: AssetRow[], overrides: Record<string, unknown> = {}) => ({
    data: rows,
    total: rows.length,
    current_page: 1,
    last_page: 1,
    from: rows.length > 0 ? 1 : null,
    to: rows.length > 0 ? rows.length : null,
    prev_url: null,
    next_url: null,
    ...overrides,
});

const props = (overrides: Record<string, unknown> = {}) => ({
    room: {
        id: ROOM,
        room_number: '0102',
        name: 'Sakristi',
        main_location_name: 'Gereja',
        photo_url: null,
        is_active: true,
        is_unknown_placeholder: false,
    },
    characteristics: [],
    assets: page([assetRow(1), assetRow(2), assetRow(3)]),
    archived: null,
    can: { view_assets: true, move_here: true, scan: true, add_asset: true },
    move_here_blocked_reason: null,
    ...overrides,
});

const renderPage = (overrides: Record<string, unknown> = {}) =>
    render(
        <QrRoom
            {...(props(overrides) as unknown as ComponentProps<typeof QrRoom>)}
        />,
    );

const room = (overrides: Record<string, unknown>) => ({
    ...props().room,
    ...overrides,
});

beforeEach(() => {
    clearAllMoveCarts();
    window.sessionStorage.clear();
});

describe('Halaman QR Ruangan (SCR-D02)', () => {
    it('V01 header: nomor bermono, nama, Lokasi Utama; foto bisa diperbesar bila ada', () => {
        renderPage({
            room: room({ photo_url: '/storage/rooms/r.jpg' }),
        });

        const number = screen.getByText('0102');
        expect(number).toHaveClass('font-mono');
        expect(
            screen.getByRole('heading', { level: 1, name: 'Sakristi' }),
        ).toBeInTheDocument();
        expect(screen.getByText(/room_qr.main_location/)).toHaveTextContent(
            'room_qr.main_location: Gereja',
        );
        expect(
            screen.getByRole('button', { name: 'photo_zoom.open' }),
        ).toBeInTheDocument();
    });

    it('V01 tanpa foto ruangan tidak ada tombol perbesar maupun gambar', () => {
        const { container } = renderPage();

        expect(
            screen.queryByRole('button', { name: 'photo_zoom.open' }),
        ).not.toBeInTheDocument();
        expect(container.querySelector('img')).toBeNull();
    });

    it('V02 karakteristik tampil sebagai kartu ponsel dan baris tabel desktop', () => {
        renderPage({
            characteristics: [
                {
                    id: 'c1',
                    name: 'Kursi lipat',
                    quantity: '40.00',
                    unit: 'buah',
                    notes: 'Warna abu',
                },
                {
                    id: 'c2',
                    name: 'Lemari',
                    quantity: '2.00',
                    unit: 'unit',
                    notes: null,
                },
            ],
        });

        // Masing-masing dirender di daftar kartu (ponsel) dan di tabel (desktop).
        expect(screen.getAllByText('Kursi lipat')).toHaveLength(2);
        expect(screen.getAllByText('Lemari')).toHaveLength(2);
        expect(
            screen.getByText(
                'room_qr.characteristics.quantity_unit {"quantity":"40.00","unit":"buah"}',
            ),
        ).toBeInTheDocument();
        expect(
            screen.queryByText('room_qr.characteristics.empty'),
        ).not.toBeInTheDocument();
    });

    it('V02 karakteristik kosong menyebut keadaan kosong, tanpa tabel', () => {
        renderPage();

        expect(
            screen.getByText('room_qr.characteristics.empty'),
        ).toBeInTheDocument();
        expect(
            screen.queryByText('room_characteristics.name'),
        ).not.toBeInTheDocument();
    });

    it('V03 daftar aset: judul, jumlah, dan satu nomor aset per baris', () => {
        renderPage();

        expect(
            screen.getByRole('heading', { name: /room_assets.title/ }),
        ).toHaveTextContent('room_assets.count {"count":3}');
        for (const [number, name] of [
            ['SY-070-000001-2026', 'Kursi 1'],
            ['SY-070-000002-2026', 'Kursi 2'],
            ['SY-070-000003-2026', 'Kursi 3'],
        ]) {
            // Tabel desktop dan kartu ponsel sama-sama memuat nomor dan
            // tautan (tautan ada di NAMA aset, bukan di nomor).
            // (Nomor juga ada sebagai teks sr-only di dalam tautan, S3: tidak dihitung.)
            expect(
                screen
                    .getAllByText(number)
                    .filter((element) => !element.closest('.sr-only')),
            ).toHaveLength(2);
            expect(
                screen.getAllByRole('link', { name: `${name} ${number}` }),
            ).toHaveLength(2);
        }
        expect(
            screen.queryByRole('button', { name: /asset_list.sort_by/ }),
        ).not.toBeInTheDocument();
        expect(
            screen.queryByText('asset_list.columns.room'),
        ).not.toBeInTheDocument();
    });

    it('V03 tanpa asset.view blok aset tidak dirender sama sekali', () => {
        renderPage({
            assets: null,
            archived: null,
            can: {
                view_assets: false,
                move_here: false,
                scan: false,
                add_asset: false,
            },
        });

        expect(screen.queryByText(/room_assets.title/)).not.toBeInTheDocument();
        expect(
            screen.queryByRole('button', {
                name: /room_assets.archived_title/,
            }),
        ).not.toBeInTheDocument();
        // Header tetap ada, dan jalan ke Detail Ruangan tetap tersedia.
        expect(
            screen.getByRole('heading', { level: 1, name: 'Sakristi' }),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('link', { name: 'room_qr.detail_link' }),
        ).toHaveAttribute('href', `/locations/rooms/${ROOM}`);
    });

    it('V03 tautan Detail Ruangan ke SCR-E03 ada di daftar aset', () => {
        renderPage();

        expect(
            screen.getByRole('link', { name: 'room_qr.detail_link' }),
        ).toHaveAttribute('href', `/locations/rooms/${ROOM}`);
    });

    it('V04 panel Pindahkan tidak dirender tanpa asset.move', () => {
        renderPage({
            can: {
                view_assets: true,
                move_here: false,
                scan: true,
                add_asset: true,
            },
        });

        expect(
            screen.queryByText('room_qr.move_here.title'),
        ).not.toBeInTheDocument();
        expect(
            screen.queryByRole('button', { name: 'room_qr.move_here.button' }),
        ).not.toBeInTheDocument();
    });

    it('V04 panel Pindahkan dirender dengan petunjuk keranjang kosong bagi pemegang asset.move', () => {
        renderPage();

        expect(
            screen.getByRole('button', { name: 'room_qr.move_here.button' }),
        ).toHaveAttribute('aria-disabled', 'true');
        expect(
            screen.getByText('room_qr.move_here.empty_cart_hint'),
        ).toBeInTheDocument();
    });

    it('V05 Mulai Audit nonaktif dengan catatan BR-58 yang menjelaskannya', () => {
        renderPage();

        const button = screen.getByRole('button', {
            name: 'room_qr.start_audit.label',
        });
        expect(button).toHaveAttribute('aria-disabled', 'true');

        const note = screen.getByText('room_qr.start_audit.note_br58');
        expect(button).toHaveAttribute('aria-describedby', note.id);
    });

    it('V06 total nol: keadaan kosong yang menyebut langkah berikutnya, tanpa tabel', () => {
        const { container } = renderPage({ assets: page([]) });

        expect(screen.getByText('room_assets.empty')).toBeInTheDocument();
        // Berwenang menambah aset: petunjuk menyebut tombol Tambah Aset.
        expect(
            screen.getByText('room_assets.empty_add_hint'),
        ).toBeInTheDocument();
        expect(container.querySelector('table')).toBeNull();
    });

    it('V06 total nol tanpa asset.manage: petunjuk tidak menyebut tombol yang tak ada', () => {
        renderPage({
            assets: page([]),
            can: {
                view_assets: true,
                move_here: true,
                scan: true,
                add_asset: false,
            },
        });

        expect(screen.getByText('room_assets.empty_hint')).toBeInTheDocument();
        expect(
            screen.queryByText('room_assets.empty_add_hint'),
        ).not.toBeInTheDocument();
    });

    it('V07 ruangan nonaktif diberi penanda teks Nonaktif; ruangan aktif tidak', () => {
        const { unmount } = renderPage({ room: room({ is_active: false }) });
        expect(screen.getByText('room_qr.inactive_label')).toBeInTheDocument();
        unmount();

        renderPage();
        expect(
            screen.queryByText('room_qr.inactive_label'),
        ).not.toBeInTheDocument();
    });

    it('V07 ruangan placeholder menampilkan catatannya di panel penegas', () => {
        const { unmount } = renderPage({
            room: room({ is_unknown_placeholder: true }),
        });
        const note = screen.getByText('room_qr.placeholder_note');
        expect(note).toHaveClass('bg-surface');
        unmount();

        renderPage();
        expect(
            screen.queryByText('room_qr.placeholder_note'),
        ).not.toBeInTheDocument();
    });

    it('V11 arsip tertutup secara bawaan, menampilkan jumlah, dan terbuka saat diklik', () => {
        renderPage({
            archived: {
                count: 2,
                truncated: false,
                data: [
                    assetRow(7, {
                        asset_number: 'SY-ARSIP-7',
                        status: {
                            name: 'Dihibahkan',
                            dihitung_aset_aktif: false,
                            wajib_diaudit: false,
                            mengunci_transaksi: false,
                        },
                    }),
                    assetRow(8, { asset_number: 'SY-ARSIP-8' }),
                ],
            },
        });

        const toggle = screen.getByRole('button', {
            name: /room_assets.archived_title/,
        });
        expect(toggle).toHaveAttribute('aria-expanded', 'false');
        expect(toggle).toHaveTextContent('2');
        expect(screen.queryByText('SY-ARSIP-7')).not.toBeInTheDocument();
        expect(
            screen.queryByText(/room_assets.archived_truncated/),
        ).not.toBeInTheDocument();

        fireEvent.click(toggle);

        expect(toggle).toHaveAttribute('aria-expanded', 'true');
        expect(
            screen
                .getAllByText('SY-ARSIP-7')
                .filter((element) => !element.closest('.sr-only')),
        ).toHaveLength(2);
        expect(
            screen.getAllByRole('link', { name: 'Kursi 7 SY-ARSIP-7' }),
        ).toHaveLength(2);
        expect(
            screen.getByText('room_assets.archived_count {"count":2}'),
        ).toBeInTheDocument();
    });

    it('V11 arsip terpotong menyebut hanya sebagian yang ditampilkan', () => {
        renderPage({
            archived: {
                count: 80,
                truncated: true,
                data: [assetRow(7), assetRow(8)],
            },
        });

        fireEvent.click(
            screen.getByRole('button', { name: /room_assets.archived_title/ }),
        );

        expect(
            screen.getByText(
                'room_assets.archived_truncated {"shown":2,"count":80}',
            ),
        ).toBeInTheDocument();
    });

    it('V11 tanpa aset keluar bagian arsip tidak dirender', () => {
        renderPage({ archived: { count: 0, truncated: false, data: [] } });

        expect(
            screen.queryByRole('button', {
                name: /room_assets.archived_title/,
            }),
        ).not.toBeInTheDocument();
    });

    it('paginasi: tautan sebelumnya/berikutnya dari server, tombol nonaktif di ujung', () => {
        renderPage({
            assets: page([assetRow(1)], {
                total: 60,
                current_page: 2,
                last_page: 3,
                from: 26,
                to: 50,
                prev_url: '/qr/ruangan/x?page=1',
                next_url: '/qr/ruangan/x?page=3',
            }),
        });

        const nav = screen.getByRole('navigation', {
            name: 'room_assets.pagination_label',
        });
        expect(
            within(nav).getByRole('link', { name: 'room_assets.previous' }),
        ).toHaveAttribute('href', '/qr/ruangan/x?page=1');
        expect(
            within(nav).getByRole('link', { name: 'room_assets.next' }),
        ).toHaveAttribute('href', '/qr/ruangan/x?page=3');
    });

    it('paginasi: halaman terakhir membuat Berikutnya aria-disabled; satu halaman tanpa navigasi', () => {
        const { unmount } = renderPage({
            assets: page([assetRow(1)], {
                total: 30,
                current_page: 2,
                last_page: 2,
                prev_url: '/qr/ruangan/x?page=1',
            }),
        });
        expect(
            screen.getByRole('button', { name: 'room_assets.next' }),
        ).toHaveAttribute('aria-disabled', 'true');
        unmount();

        renderPage();
        expect(screen.queryByRole('navigation', { name: /pagination/ })).toBe(
            null,
        );
        expect(screen.queryByText('room_assets.next')).not.toBeInTheDocument();
    });

    it('V12 Tambah Aset menaut ke wizard dengan location_id ruangan ini', () => {
        renderPage();

        const link = screen.getByRole('link', { name: 'room_qr.add_asset' });
        const url = new URL(link.getAttribute('href') ?? '', 'http://x.test');

        expect(url.pathname).toBe('/assets/create');
        expect(url.searchParams.get('location_id')).toBe(ROOM);
    });

    it('V12 Tambah Aset tidak dirender tanpa asset.manage', () => {
        renderPage({
            can: {
                view_assets: true,
                move_here: true,
                scan: true,
                add_asset: false,
            },
        });

        expect(screen.queryByText('room_qr.add_asset')).not.toBeInTheDocument();
    });

    it('V12 ruangan nonaktif: Tambah Aset nonaktif beralasan, tanpa tautan', () => {
        renderPage({ room: room({ is_active: false }) });

        expect(
            screen.queryByRole('link', { name: 'room_qr.add_asset' }),
        ).not.toBeInTheDocument();
        const button = screen.getByRole('button', {
            name: 'room_qr.add_asset',
        });
        expect(button).toHaveAttribute('aria-disabled', 'true');
        expect(button).toHaveAttribute(
            'aria-describedby',
            screen.getByText('room_qr.add_asset_blocked').id,
        );
    });

    it('V12 ruangan placeholder: Tambah Aset tetap tautan (sama dengan pilihan wizard; pertanyaan terbuka G-184)', () => {
        renderPage({ room: room({ is_unknown_placeholder: true }) });

        expect(
            screen.getByRole('link', { name: 'room_qr.add_asset' }),
        ).toBeInTheDocument();
    });
});
