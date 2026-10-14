import { render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { clearAllMoveCarts } from '@/hooks/use-move-cart';
import { MoveHerePanel } from './move-here-panel';

vi.mock('@inertiajs/react', () => ({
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

const seedCart = (...ids: string[]) =>
    window.sessionStorage.setItem(
        'inventaris.move-cart.v1:sy:7',
        JSON.stringify({ v: 1, ids }),
    );

beforeEach(() => {
    clearAllMoveCarts();
    window.sessionStorage.clear();
});

describe('MoveHerePanel (SCR-D02, V04)', () => {
    it('keranjang kosong: tombol aria-disabled yang dijelaskan petunjuk, tanpa tautan', () => {
        render(<MoveHerePanel roomId={ROOM} canScan blockedReason={null} />);

        const button = screen.getByRole('button', {
            name: 'room_qr.move_here.button',
        });
        expect(button).toHaveAttribute('aria-disabled', 'true');

        const hint = screen.getByText('room_qr.move_here.empty_cart_hint');
        expect(button).toHaveAttribute('aria-describedby', hint.id);
        expect(
            screen.queryByRole('link', { name: 'room_qr.move_here.button' }),
        ).not.toBeInTheDocument();
    });

    it('keranjang kosong: tautan Scan hanya bila berwenang memindai', () => {
        const { unmount } = render(
            <MoveHerePanel roomId={ROOM} canScan blockedReason={null} />,
        );
        expect(
            screen.getByRole('link', { name: 'room_qr.move_here.scan' }),
        ).toHaveAttribute('href', '/scan');
        unmount();

        render(
            <MoveHerePanel
                roomId={ROOM}
                canScan={false}
                blockedReason={null}
            />,
        );
        expect(
            screen.queryByRole('link', { name: 'room_qr.move_here.scan' }),
        ).not.toBeInTheDocument();
    });

    it('keranjang berisi tiga aset: tautan ke Pemindahan Massal membawa to dan ketiga ids', () => {
        seedCart(uuid(1), uuid(2), uuid(3));
        render(<MoveHerePanel roomId={ROOM} canScan blockedReason={null} />);

        const link = screen.getByRole('link', {
            name: 'room_qr.move_here.button',
        });
        const url = new URL(link.getAttribute('href') ?? '', 'http://x.test');

        expect(url.pathname).toBe('/movements/bulk');
        expect(url.searchParams.get('to')).toBe(ROOM);
        expect(url.searchParams.getAll('ids[]')).toEqual([
            uuid(1),
            uuid(2),
            uuid(3),
        ]);
        expect(
            screen.getByText('room_qr.move_here.count {"count":3}'),
        ).toBeInTheDocument();
        expect(
            screen.queryByRole('link', { name: 'room_qr.move_here.scan' }),
        ).not.toBeInTheDocument();
    });

    it('ruangan tidak bisa jadi tujuan: tombol nonaktif beserta alasan dari server, walau keranjang berisi', () => {
        seedCart(uuid(1));
        render(
            <MoveHerePanel
                roomId={ROOM}
                canScan
                blockedReason="Ruangan ini nonaktif."
            />,
        );

        const button = screen.getByRole('button', {
            name: 'room_qr.move_here.button',
        });
        expect(button).toHaveAttribute('aria-disabled', 'true');
        expect(button).toHaveAttribute(
            'aria-describedby',
            screen.getByText('Ruangan ini nonaktif.').id,
        );
        expect(
            screen.queryByRole('link', { name: 'room_qr.move_here.button' }),
        ).not.toBeInTheDocument();
        expect(
            screen.queryByRole('link', { name: 'room_qr.move_here.scan' }),
        ).not.toBeInTheDocument();
    });
});
