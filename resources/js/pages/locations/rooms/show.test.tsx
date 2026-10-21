import { fireEvent, render, screen } from '@testing-library/react';
import type { ComponentProps, ReactNode } from 'react';
import { describe, expect, it, vi } from 'vitest';
import type { AssetRow } from '@/components/assets/asset-table';
import RoomShow from './show';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Form: () => null,
    Link: ({
        href,
        children,
    }: {
        href: string | { url: string };
        children: ReactNode;
    }) => <a href={typeof href === 'string' ? href : href.url}>{children}</a>,
}));

vi.mock('qrcode', () => ({
    default: { toDataURL: () => Promise.resolve('data:image/png;base64,AAAA') },
}));

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

const ROOM = '00000000-0000-4000-8000-000000000900';

const assetRow = (n: number): AssetRow => ({
    id: `00000000-0000-4000-8000-00000000000${n}`,
    asset_number: `SY-070-00000${n}-2026`,
    name: `Kursi ${n}`,
    name_note: null,
    category: 'Perabot',
    room: '0102 · Sakristi',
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
});

const assetsPage = (rows: AssetRow[], total = rows.length) => ({
    data: rows,
    total,
    current_page: 1,
    last_page: 1,
    from: 1,
    to: rows.length,
    prev_url: null,
    next_url: null,
});

const props = (overrides: Record<string, unknown> = {}) => ({
    room: {
        id: ROOM,
        code: '10',
        room_number: '0102',
        name: 'Sakristi',
        main_location_id: 'ml1',
        main_location_name: 'Gereja',
        is_active: true,
        photo_url: null,
        usage: 2,
    },
    characteristics: [],
    history: [],
    qrUrl: 'http://x.test/qr/ruangan/x',
    assets: assetsPage([assetRow(1), assetRow(2)]),
    archived: null,
    can: { view_assets: true },
    canManageRoom: false,
    canManageCharacteristics: false,
    ...overrides,
});

const renderPage = (overrides: Record<string, unknown> = {}) =>
    render(
        <RoomShow
            {...(props(overrides) as unknown as ComponentProps<
                typeof RoomShow
            >)}
        />,
    );

const openAssetsTab = () =>
    fireEvent.click(screen.getByRole('tab', { name: 'rooms.tab_assets' }));

describe('Detail Ruangan tab Daftar Aset (SCR-E03, 5.7)', () => {
    it('V10 tab memuat RoomAssetList, bukan teks placeholder lama', () => {
        renderPage();
        openAssetsTab();

        expect(
            screen.getByRole('heading', { name: /room_assets.title/ }),
        ).toHaveTextContent('room_assets.count {"count":2}');
        expect(
            // Tautan Detail Aset ada di NAMA aset (tabel desktop + kartu ponsel).
            screen.getAllByRole('link', { name: /^Kursi 1 / }),
        ).toHaveLength(2);
        expect(
            screen.queryByText('rooms.assets_placeholder'),
        ).not.toBeInTheDocument();
    });

    it('V10 tautan "Lihat semua" ke Daftar Aset hanya bila total melebihi baris yang dimuat', () => {
        const { unmount } = renderPage({
            assets: assetsPage([assetRow(1), assetRow(2)], 60),
        });
        openAssetsTab();

        expect(
            screen.getByRole('link', { name: 'room_assets.view_all' }),
        ).toHaveAttribute('href', `/assets?room=${ROOM}`);
        expect(
            screen.getByText(
                'room_assets.showing_first {"shown":2,"total":60}',
            ),
        ).toBeInTheDocument();
        unmount();

        renderPage();
        openAssetsTab();
        expect(
            screen.queryByRole('link', { name: 'room_assets.view_all' }),
        ).not.toBeInTheDocument();
    });

    it('V10 tab disembunyikan bila assets null (tanpa asset.view)', () => {
        renderPage({
            assets: null,
            archived: null,
            can: { view_assets: false },
        });

        expect(
            screen.queryByRole('tab', { name: 'rooms.tab_assets' }),
        ).not.toBeInTheDocument();
        // Tab lain tetap ada.
        expect(
            screen.getByRole('tab', { name: 'rooms.tab_characteristics' }),
        ).toBeInTheDocument();
    });

    it('V10 arsip di tab tertutup secara bawaan', () => {
        renderPage({
            archived: { count: 3, truncated: false, data: [assetRow(5)] },
        });
        openAssetsTab();

        expect(
            screen.getByRole('button', { name: /room_assets.archived_title/ }),
        ).toHaveAttribute('aria-expanded', 'false');
    });

    it('V10 tombol Mulai Audit tetap nonaktif', () => {
        renderPage();

        expect(
            screen.getByRole('button', { name: 'rooms.start_audit' }),
        ).toBeDisabled();
    });
});

describe('Detail Ruangan remah roti (issue #192 R4)', () => {
    it('butir terakhir menunjuk Detail Ruangan yang sedang dibuka, bukan Lokasi & Ruangan', () => {
        const layout = (
            RoomShow as unknown as {
                layout: (props: { room: { id: string } }) => {
                    breadcrumbs: { href: { url: string } }[];
                };
            }
        ).layout({ room: { id: 'r-5' } });

        expect(layout.breadcrumbs).toHaveLength(3);
        expect(layout.breadcrumbs[2].href.url.endsWith('/rooms/r-5')).toBe(
            true,
        );
    });
});
