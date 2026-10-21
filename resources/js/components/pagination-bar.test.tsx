import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { ReactNode } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { PaginationBar } from '@/components/pagination-bar';
import { applyReplacements } from '@/lib/translations';

vi.mock('@inertiajs/react', () => ({
    // Meneruskan SEMUA props (preserveScroll, aria-label) supaya dapat diperiksa.
    Link: ({
        href,
        children,
        preserveScroll,
        ...props
    }: {
        href: string;
        children: ReactNode;
        preserveScroll?: boolean;
        className?: string;
        'aria-label'?: string;
    }) => (
        <a href={href} data-preserve-scroll={String(preserveScroll)} {...props}>
            {children}
        </a>
    ),
}));

vi.mock('@/lib/translations', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/lib/translations')>()),
    useTranslation: () => (key: string) =>
        ({ 'pagination.label': 'Halaman daftar (bawaan)' })[key] ?? key,
}));

const range = applyReplacements(':from–:to dari :total aset', {
    from: 1,
    to: 25,
    total: 68,
});

function bar(props: Partial<Parameters<typeof PaginationBar>[0]> = {}) {
    return render(
        <PaginationBar
            rangeText={range}
            pageText="Halaman 1 dari 3"
            prevHref={null}
            nextHref="/aset?page=2"
            prevLabel="Halaman sebelumnya"
            nextLabel="Berikutnya"
            navLabel="Halaman daftar"
            {...props}
        />,
    );
}

describe('PaginationBar', () => {
    it('P1 rentang memakai placeholder utuh, bukan "25tal"', () => {
        bar();

        expect(screen.getByText('1–25 dari 68 aset')).toBeInTheDocument();
        expect(screen.queryByText(/25tal/)).toBeNull();
    });

    it('P2 satu baris: tanpa pembungkusan, rentang boleh dipotong', () => {
        bar();

        const nav = screen.getByRole('navigation', { name: 'Halaman daftar' });
        expect(nav.classList).toContain('flex-nowrap');
        expect(nav.classList).not.toContain('flex-wrap');
        expect(nav.classList).toContain('min-w-0');
        expect(screen.getByText('1–25 dari 68 aset').classList).toContain(
            'truncate',
        );
    });

    it('P3 halaman pertama: sebelumnya nonaktif, berikutnya tautan dengan query halaman', () => {
        bar();

        const prev = screen.getByRole('button', {
            name: 'Halaman sebelumnya',
        });
        expect(prev).toHaveAttribute('aria-disabled', 'true');
        expect(screen.queryByRole('link', { name: 'Halaman sebelumnya' })).toBe(
            null,
        );
        expect(
            screen.getByRole('link', { name: 'Berikutnya' }),
        ).toHaveAttribute('href', '/aset?page=2');
    });

    it('P4 halaman terakhir: berikutnya nonaktif, sebelumnya tautan', () => {
        bar({ prevHref: '/aset?page=2', nextHref: null });

        expect(
            screen.getByRole('button', { name: 'Berikutnya' }),
        ).toHaveAttribute('aria-disabled', 'true');
        expect(
            screen.getByRole('link', { name: 'Halaman sebelumnya' }),
        ).toHaveAttribute('href', '/aset?page=2');
    });

    it('P5 tombol ikon 44px di ponsel; ikon tersembunyi dari pembaca layar; label teks hanya sr-only di ponsel', () => {
        bar({ prevHref: '/aset?page=1' });

        for (const name of ['Halaman sebelumnya', 'Berikutnya']) {
            const control = screen.getByRole('link', { name });
            expect(control.classList).toContain('size-11');
            expect(control.querySelector('svg')).toHaveAttribute(
                'aria-hidden',
                'true',
            );
            expect(control.querySelector('span')?.classList).toContain(
                'sr-only',
            );
        }
    });

    it('P6 teks halaman hanya di md ke atas', () => {
        bar();

        expect(screen.getByText('Halaman 1 dari 3').classList).toContain(
            'hidden',
        );
        expect(screen.getByText('Halaman 1 dari 3').classList).toContain(
            'md:inline',
        );
    });

    it('P7 catatan ada di balik ikon info, tidak memakan baris sendiri', async () => {
        const user = userEvent.setup();
        bar({ note: 'Nilai buku jalur pembukuan.' });

        const nav = screen.getByRole('navigation', { name: 'Halaman daftar' });
        const trigger = within(nav).getByRole('button', {
            name: 'Nilai buku jalur pembukuan.',
        });
        expect(trigger.classList).toContain('size-11');
        expect(screen.queryByText('Nilai buku jalur pembukuan.')).toBeNull();

        await user.click(trigger);

        expect(
            await screen.findByText('Nilai buku jalur pembukuan.'),
        ).toBeInTheDocument();
    });

    it('P8 Link meneruskan preserveScroll dan aria-label ke tautan', () => {
        bar({ prevHref: '/aset?page=1', preserveScroll: true });

        for (const name of ['Halaman sebelumnya', 'Berikutnya']) {
            const link = screen.getByRole('link', { name });
            expect(link).toHaveAttribute('data-preserve-scroll', 'true');
            expect(link).toHaveAttribute('aria-label', name);
        }
    });

    it('P9 preserveScroll bawaan mati', () => {
        bar();

        expect(
            screen.getByRole('link', { name: 'Berikutnya' }),
        ).toHaveAttribute('data-preserve-scroll', 'false');
    });

    it('P10 navLabel kosong memakai nama bawaan dari pagination.label, tidak pernah tanpa nama', () => {
        bar({ navLabel: undefined });

        expect(
            screen.getByRole('navigation', { name: 'Halaman daftar (bawaan)' }),
        ).toBeInTheDocument();
    });

    it('P11 popover catatan punya nama aksesibel, dan tombolnya memakai noteLabel pendek bila ada', async () => {
        const user = userEvent.setup();
        bar({
            note: 'Nilai buku jalur pembukuan; nilai buku pajak ada di Detail Aset.',
            noteLabel: 'Tentang nilai buku',
        });

        await user.click(
            screen.getByRole('button', { name: 'Tentang nilai buku' }),
        );

        expect(
            await screen.findByRole('dialog', {
                name: 'Nilai buku jalur pembukuan; nilai buku pajak ada di Detail Aset.',
            }),
        ).toBeInTheDocument();
    });
});
