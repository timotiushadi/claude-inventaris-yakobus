import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { DesktopSidebar } from '@/components/shell/desktop-sidebar';
import type { Shell } from '@/types/ui';

const usePageMock = vi.fn();

vi.mock('@inertiajs/react', () => ({
    Link: ({
        href,
        children,
        ...props
    }: {
        href: string;
        children: React.ReactNode;
    }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
    usePage: () => usePageMock(),
}));

function setPage(url: string, shell: Shell) {
    usePageMock.mockReturnValue({
        url,
        props: { shell, translations: {} },
    });
}

/**
 * Checkpoint 2.13 -- responsive smoke test (ROADMAP §7 2.11). `DesktopSidebar`
 * hanya merender apa yang `shell.menu` kirim (MenuBuilder sudah menyaring
 * kapabilitas + rute terdaftar di server) -- test ini membuktikan sisi
 * client tidak jatuh dan benar-benar mengikuti daftar itu apa adanya, untuk
 * menu penuh maupun menu yang disaring habis (peran tanpa satu pun modul
 * lanjutan).
 */
describe('DesktopSidebar', () => {
    it('merender satu tautan per simpul shell.menu, sesuai urutannya', () => {
        setPage('/dashboard', {
            menu: [
                { key: 'dashboard', href: '/dashboard' },
                { key: 'task', href: '/tasks' },
            ],
        });

        render(<DesktopSidebar />);

        const links = screen.getAllByRole('link');
        expect(links).toHaveLength(2);
        expect(links[0]).toHaveAttribute('href', '/dashboard');
        expect(links[1]).toHaveAttribute('href', '/tasks');
    });

    it('tidak merender tautan apa pun ketika shell.menu kosong (peran tanpa modul lanjutan)', () => {
        setPage('/dashboard', { menu: [] });

        render(<DesktopSidebar />);

        expect(screen.queryAllByRole('link')).toHaveLength(0);
    });

    it('menandai simpul yang cocok dengan url berjalan sebagai aktif', () => {
        setPage('/tasks', {
            menu: [
                { key: 'dashboard', href: '/dashboard' },
                { key: 'task', href: '/tasks' },
            ],
        });

        render(<DesktopSidebar />);

        const links = screen.getAllByRole('link');
        expect(links[0].className).not.toContain('bg-accent');
        expect(links[1].className).toContain('bg-accent');
    });
});
