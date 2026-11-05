import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { HelpButton } from './help-button';

/**
 * Tombol Bantuan (ADR-0014): tidak dirender tanpa `help.intro` (V1), satu tur =
 * tombol langsung, lebih dari satu = menu yang memulai tur SETELAH menu
 * tertutup lewat `useDeferredMenuAction` (V14). Hook `useTour` diganti tiruan;
 * jalannya tur ada di `use-tour.test.tsx`.
 */

const state = vi.hoisted(() => ({
    help: undefined as { intro: { id: string; title: string }[] } | undefined,
}));
const start = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ props: { help: state.help } }),
}));

vi.mock('@/hooks/use-tour', () => ({
    useTour: () => ({ start, stop: vi.fn(), announcement: '' }),
}));

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string) => key,
}));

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

const one = [{ id: 'asset-transfer', title: 'Memindahkan aset' }];
const two = [...one, { id: 'asset-loan', title: 'Meminjamkan aset' }];

describe('HelpButton', () => {
    beforeEach(() => {
        start.mockReset();
        state.help = undefined;
    });

    it('tidak dirender sama sekali bila server tidak mengirim help', () => {
        const { container } = render(<HelpButton />);

        expect(container).toBeEmptyDOMElement();
        expect(screen.queryByRole('button')).toBeNull();
    });

    it('tidak dirender bila help.intro kosong', () => {
        state.help = { intro: [] };

        const { container } = render(<HelpButton />);

        expect(container).toBeEmptyDOMElement();
    });

    it('satu tur: satu tombol langsung yang memulai tur itu, tanpa menu', () => {
        state.help = { intro: one };

        render(<HelpButton showLabel />);

        const button = screen.getByRole('button', {
            name: 'help.button_label',
        });

        expect(screen.getAllByRole('button')).toHaveLength(1);
        expect(button).toHaveTextContent('help.button');
        expect(button).not.toHaveAttribute('aria-haspopup');

        fireEvent.click(button);

        expect(start).toHaveBeenCalledTimes(1);
        expect(start).toHaveBeenCalledWith('asset-transfer');
    });

    it('tombol ponsel hanya ikon dan memenuhi target sentuh 44px', () => {
        state.help = { intro: one };

        render(<HelpButton />);

        const button = screen.getByRole('button', {
            name: 'help.button_label',
        });

        expect(button).not.toHaveTextContent('help.button');
        expect(button.className).toContain('min-h-11');
        expect(button.className).toContain('min-w-11');
    });

    it('lebih dari satu tur: menu pilihan; tur dimulai SETELAH menu tertutup', async () => {
        state.help = { intro: two };

        let menuOpenWhenStarted: boolean | null = null;

        start.mockImplementation(async () => {
            menuOpenWhenStarted =
                document.querySelector('[role="menu"]') !== null;
        });

        render(<HelpButton />);

        const trigger = screen.getByRole('button', {
            name: 'help.menu_label',
        });

        expect(trigger).toHaveAttribute('aria-haspopup', 'menu');

        fireEvent.keyDown(trigger, { key: 'Enter' });

        const menu = await screen.findByRole('menu');
        const items = screen.getAllByRole('menuitem');

        expect(items.map((item) => item.textContent)).toEqual([
            'Memindahkan aset',
            'Meminjamkan aset',
        ]);
        expect(menu).toBeInTheDocument();

        fireEvent.keyDown(items[1], { key: 'Enter' });

        await waitFor(() => expect(start).toHaveBeenCalledTimes(1));
        expect(start).toHaveBeenCalledWith('asset-loan');
        expect(menuOpenWhenStarted).toBe(false);
    });
});
