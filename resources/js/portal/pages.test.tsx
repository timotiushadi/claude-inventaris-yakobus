import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import PortalEntry from './pages/portal/entry';
import PortalError from './pages/portal/error';
import PortalSessionEnded from './pages/portal/session-ended';

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({
        props: {
            translations: {
                entry: {
                    heading: 'Sesi kerja',
                    mitra_label: 'Mitra',
                    po_label: 'Nomor PO',
                    enter: 'Masuk ke Sesi',
                    enter_unavailable: 'Belum tersedia',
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
    it('nama Mitra berbahaya dirender sebagai teks; tombol aria-disabled dengan alasan terlihat', () => {
        const hostile = '<img src=x onerror=alert(1)>';

        const { container } = render(
            <PortalEntry mitra_name={hostile} po_number="SY/PO/R/0001/2026" />,
        );

        expect(container.querySelector('img')).toBeNull();
        expect(screen.getByText(hostile)).toBeInTheDocument();

        const button = screen.getByRole('button', { name: 'Masuk ke Sesi' });
        expect(button).toHaveAttribute('aria-disabled', 'true');
        expect(button).toHaveAccessibleDescription('Belum tersedia');
        expect(screen.getByText('Belum tersedia')).toBeVisible();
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
