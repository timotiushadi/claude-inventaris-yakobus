import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { MobileBottomNav } from '@/components/shell/mobile-bottom-nav';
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
 * Checkpoint 2.13 -- responsive smoke test (ROADMAP §7 2.11), sisi mobile.
 * Slot keempat (Tugas Saya / Notifikasi) dipilih murni dari isi
 * `shell.menu` (H-11/U-25, checkpoint 2.12 AC-09) -- test ini membuktikan
 * peran yang tidak pegang `task.view` maupun `notification` mendapat slot
 * kosong yang stabil (bukan crash atau tautan buntu), sedangkan peran yang
 * pegang `task.view` mendapat slot Tugas Saya yang benar.
 */
describe('MobileBottomNav', () => {
    it('menampilkan slot keempat sebagai Tugas Saya ketika shell.menu memuat task', () => {
        setPage('/dashboard', {
            menu: [
                { key: 'dashboard', href: '/dashboard' },
                { key: 'task', href: '/tasks' },
            ],
        });

        render(<MobileBottomNav onOpenMenu={() => {}} />);

        const links = screen.getAllByRole('link');
        expect(links.map((link) => link.getAttribute('href'))).toContain(
            '/tasks',
        );
    });

    it('L2 bilah bawah ikut aliran flex (bukan fixed) dan menghormati safe-area', () => {
        setPage('/dashboard', {
            menu: [{ key: 'dashboard', href: '/dashboard' }],
        });

        const { container } = render(<MobileBottomNav onOpenMenu={() => {}} />);
        const nav = container.querySelector('nav') as HTMLElement;

        expect(nav.classList).not.toContain('fixed');
        expect(nav.classList).not.toContain('bottom-0');
        expect(nav.classList).toContain('shrink-0');
        expect(nav.classList).toContain(
            'h-[calc(62px+env(safe-area-inset-bottom))]',
        );
        expect(nav.classList).toContain('pb-[env(safe-area-inset-bottom)]');
    });

    it('slot keempat kosong (tanpa tautan) ketika shell.menu tidak memuat task maupun notification', () => {
        setPage('/dashboard', {
            menu: [{ key: 'dashboard', href: '/dashboard' }],
        });

        render(<MobileBottomNav onOpenMenu={() => {}} />);

        const links = screen.getAllByRole('link');
        expect(links.map((link) => link.getAttribute('href'))).not.toContain(
            '/tasks',
        );
        expect(links).toHaveLength(1);
    });

    it('menampilkan tombol Scan berlabel dan berwarna primer ketika shell.menu memuat scan', () => {
        setPage('/dashboard', {
            menu: [
                { key: 'dashboard', href: '/dashboard' },
                { key: 'scan', href: '/scan' },
            ],
        });

        render(<MobileBottomNav onOpenMenu={() => {}} />);

        const scan = screen.getByRole('link', {
            name: 'shell.bottom_nav.scan',
        });
        expect(scan.getAttribute('href')).toBe('/scan');
        expect(scan.className).toContain('bg-primary');
        expect(scan.className).not.toContain('bg-accent');
    });

    it('tidak merender tombol Scan ketika shell.menu tidak memuat scan', () => {
        setPage('/dashboard', {
            menu: [{ key: 'dashboard', href: '/dashboard' }],
        });

        render(<MobileBottomNav onOpenMenu={() => {}} />);

        expect(
            screen.queryByRole('link', { name: 'shell.bottom_nav.scan' }),
        ).toBeNull();
    });

    it('tombol "Lainnya" tetap ada dan bisa dipicu berapa pun isi shell.menu', () => {
        setPage('/dashboard', { menu: [] });

        const onOpenMenu = vi.fn();
        render(<MobileBottomNav onOpenMenu={onOpenMenu} />);

        screen.getByRole('button').click();
        expect(onOpenMenu).toHaveBeenCalledTimes(1);
    });
});
