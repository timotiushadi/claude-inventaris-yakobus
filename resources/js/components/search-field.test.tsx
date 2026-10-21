import { fireEvent, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useState } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { SearchField } from '@/components/search-field';

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string) =>
        ({ 'search_field.submit': 'Cari' })[key] ?? key,
}));

function Harness({ onSubmit }: { onSubmit?: (value: string) => void }) {
    const [value, setValue] = useState('');

    return (
        <SearchField
            value={value}
            onChange={setValue}
            onSubmit={onSubmit ? () => onSubmit(value) : undefined}
            label="Pencarian aset"
            placeholder="Cari nomor atau nama aset"
        />
    );
}

describe('SearchField', () => {
    it('S1 satu baris: kolom dan tombol ikon sama-sama di dalam satu pembungkus relatif', () => {
        const { container } = render(<Harness onSubmit={vi.fn()} />);
        const form = container.querySelector('form') as HTMLElement;
        const button = screen.getByRole('button', { name: 'Cari' });
        const input = screen.getByRole('searchbox');

        expect(form).toHaveAttribute('role', 'search');
        expect(form.classList).toContain('relative');
        expect(form.contains(input)).toBe(true);
        expect(form.contains(button)).toBe(true);
        // Tombol menimpa ujung kanan kolom, bukan mengambil baris sendiri.
        expect(button.classList).toContain('absolute');
        expect(button.classList).toContain('right-0');
        // Hanya ikon: tanpa teks terlihat.
        expect(button.textContent).toBe('');
        expect(button.querySelector('svg')).toHaveAttribute(
            'aria-hidden',
            'true',
        );
    });

    it('S2 target sentuh 44px di ponsel; nama aksesibel dari lang', () => {
        render(<Harness onSubmit={vi.fn()} />);

        const button = screen.getByRole('button', { name: 'Cari' });
        expect(button.classList).toContain('size-11');
        expect(screen.getByRole('searchbox').classList).toContain('h-11');
        expect(
            screen.getByRole('searchbox', { name: 'Pencarian aset' }),
        ).toBeInTheDocument();
    });

    it('S3 tombol ikon mengirim nilai terkini', async () => {
        const user = userEvent.setup();
        const onSubmit = vi.fn();
        render(<Harness onSubmit={onSubmit} />);

        await user.type(screen.getByRole('searchbox'), 'kursi');
        await user.click(screen.getByRole('button', { name: 'Cari' }));

        expect(onSubmit).toHaveBeenCalledTimes(1);
        expect(onSubmit).toHaveBeenCalledWith('kursi');
    });

    it('S4 Enter di kolom juga mengirim', async () => {
        const user = userEvent.setup();
        const onSubmit = vi.fn();
        render(<Harness onSubmit={onSubmit} />);

        await user.type(screen.getByRole('searchbox'), 'meja{Enter}');

        expect(onSubmit).toHaveBeenCalledTimes(1);
        expect(onSubmit).toHaveBeenCalledWith('meja');
    });

    it('S5 pencarian langsung (tanpa onSubmit): tanpa tombol, ikon hiasan, ketikan tetap naik', async () => {
        const user = userEvent.setup();
        const { container } = render(<Harness />);

        expect(screen.queryByRole('button')).toBeNull();
        expect(
            container.querySelector('[data-slot="search-field-icon"]'),
        ).toHaveAttribute('aria-hidden', 'true');

        await user.type(screen.getByRole('searchbox'), 'abc');
        expect(screen.getByRole('searchbox')).toHaveValue('abc');
        // Enter tidak memuat ulang halaman (form tidak dikirim).
        const form = container.querySelector('form') as HTMLElement;
        const proceeded = fireEvent.submit(form);
        expect(proceeded).toBe(false);
    });
});
