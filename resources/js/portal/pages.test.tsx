import { render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { describe, expect, it, vi } from 'vitest';
import PortalEntry from './pages/portal/entry';
import PortalError from './pages/portal/error';
import PortalSessionEnded from './pages/portal/session-ended';

vi.mock('@inertiajs/react', () => ({
    Link: ({
        href,
        children,
        ...rest
    }: {
        href: string;
        children?: ReactNode;
    }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
    usePage: () => ({
        props: {
            translations: {
                entry: {
                    heading: 'Sesi kerja',
                    mitra_label: 'Mitra',
                    po_label: 'Nomor PO',
                    enter: 'Masuk ke Sesi',
                },
                ended: {
                    invalid: { title: 'Tautan tidak berlaku', body: 'b1' },
                    closed_by_officer: {
                        title: 'Sesi ditutup petugas',
                        body: 'b2',
                    },
                },
                error: {
                    '413': { title: 'Berkas terlalu besar', body: 'b413' },
                    '500': { title: 'Terjadi kesalahan', body: 'b500' },
                },
            },
        },
    }),
}));

describe('V7: halaman portal', () => {
    it('nama Mitra berbahaya dirender sebagai teks; Masuk ke Sesi menaut ke daftar pekerjaan, 44 px', () => {
        const hostile = '<img src=x onerror=alert(1)>';

        const { container } = render(
            <PortalEntry
                mitra_name={hostile}
                po_number="SY/PO/R/0001/2026"
                can_enter
            />,
        );

        expect(container.querySelector('img')).toBeNull();
        expect(screen.getByText(hostile)).toBeInTheDocument();

        const link = screen.getByRole('link', { name: 'Masuk ke Sesi' });
        expect(link).toHaveAttribute('href', '/portal/pekerjaan');
        expect(link.className).toContain('min-h-11');
        expect(screen.queryByRole('button')).toBeNull();
    });

    it('C9: can_enter false: tombol tidak dirender dan tanpa teks alasan', () => {
        const { container } = render(
            <PortalEntry
                mitra_name="Mitra A"
                po_number="SY/PO/R/0001/2026"
                can_enter={false}
            />,
        );

        expect(screen.queryByRole('link')).toBeNull();
        expect(screen.queryByRole('button')).toBeNull();
        expect(container.textContent).not.toContain('Masuk ke Sesi');
        expect(container.querySelectorAll('p')).toHaveLength(0);
    });

    it('halaman berakhir: satu judul per varian, tanpa tautan dan tanpa tombol', () => {
        for (const [variant, title] of [
            ['invalid', 'Tautan tidak berlaku'],
            ['closed_by_officer', 'Sesi ditutup petugas'],
        ]) {
            const { container, unmount } = render(
                <PortalSessionEnded variant={variant} />,
            );

            expect(
                screen.getByRole('heading', { name: title }),
            ).toBeInTheDocument();
            expect(container.querySelectorAll('h1')).toHaveLength(1);
            expect(container.querySelector('a')).toBeNull();
            expect(container.querySelector('button')).toBeNull();
            unmount();
        }
    });

    it('halaman galat: teks per status, jatuh ke teks 500 hanya bila kunci tidak ada', () => {
        const { unmount } = render(<PortalError status={413} />);
        expect(
            screen.getByRole('heading', { name: 'Berkas terlalu besar' }),
        ).toBeInTheDocument();
        unmount();

        render(<PortalError status={418} />);
        expect(
            screen.getByRole('heading', { name: 'Terjadi kesalahan' }),
        ).toBeInTheDocument();
    });
});
