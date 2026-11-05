import { render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { DesktopTopBar } from './desktop-top-bar';
import { MobileHeader } from './mobile-header';

/**
 * Penempatan tombol Bantuan di bilah atas desktop (kluster kanan, SEBELUM menu
 * profil) dan header ponsel (kanan), tepat satu tombol per kerangka, dan tidak
 * ada tombol di layar tanpa tur (ADR-0014, UI Blueprint §4.1/§4.2). Komponen
 * tetangga dimock ringan; yang diuji urutan dan jumlahnya.
 */

const state = vi.hoisted(() => ({
    help: undefined as { intro: { id: string; title: string }[] } | undefined,
}));

vi.mock('@inertiajs/react', () => ({
    Link: ({ children }: { children: ReactNode }) => <a href="/">{children}</a>,
    usePage: () => ({ props: { help: state.help } }),
}));
vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string) => key,
}));
vi.mock('@/hooks/use-tour', () => ({
    useTour: () => ({ start: vi.fn(), stop: vi.fn(), announcement: '' }),
}));
vi.mock('@/components/app-logo', () => ({ default: () => <span>logo</span> }));
vi.mock('@/components/profile-menu', () => ({
    ProfileMenu: () => <button type="button">profil</button>,
}));
vi.mock('@/components/tenant-switcher/trigger', () => ({
    TenantSwitcherTrigger: () => <div>tenant</div>,
}));

const tours = { intro: [{ id: 'asset-transfer', title: 'Memindahkan aset' }] };
const helpButtons = () =>
    screen.queryAllByRole('button', { name: 'help.button_label' });

describe('Tombol Bantuan di bilah atas dan header', () => {
    it('desktop: tepat satu tombol Bantuan, di kluster kanan sebelum menu profil', () => {
        state.help = tours;

        render(<DesktopTopBar />);

        expect(helpButtons()).toHaveLength(1);
        expect(
            helpButtons()[0].compareDocumentPosition(
                screen.getByRole('button', { name: 'profil' }),
            ) & Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });

    it('ponsel: tepat satu tombol Bantuan, setelah indikator tenant', () => {
        state.help = tours;

        render(<MobileHeader onOpenMenu={() => {}} />);

        expect(helpButtons()).toHaveLength(1);
        expect(
            screen
                .getByText('tenant')
                .compareDocumentPosition(helpButtons()[0]) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });

    it('layar tanpa tur: tidak ada tombol Bantuan di desktop maupun ponsel', () => {
        state.help = undefined;

        const desktop = render(<DesktopTopBar />);

        expect(helpButtons()).toHaveLength(0);
        desktop.unmount();

        render(<MobileHeader onOpenMenu={() => {}} />);

        expect(helpButtons()).toHaveLength(0);
    });
});
