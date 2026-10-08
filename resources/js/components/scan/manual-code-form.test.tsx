import { fireEvent, render, screen } from '@testing-library/react';
import type { FormEvent, ReactNode } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { ManualCodeForm } from './manual-code-form';

const submitted = vi.hoisted(() => ({ code: null as string | null }));

vi.mock('@inertiajs/react', () => ({
    Form: ({
        children,
        action,
        className,
    }: {
        children: (state: unknown) => ReactNode;
        action: string;
        className?: string;
    }) => (
        <form
            data-action={action}
            className={className}
            onSubmit={(event: FormEvent<HTMLFormElement>) => {
                event.preventDefault();
                submitted.code = new FormData(event.currentTarget).get(
                    'code',
                ) as string;
            }}
        >
            {children({ processing: false })}
        </form>
    ),
}));

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string) => key,
}));

describe('ManualCodeForm', () => {
    it('mengirim kode apa adanya ke rute scan.resolve', () => {
        const { container } = render(<ManualCodeForm />);

        fireEvent.change(screen.getByLabelText('asset_scan.manual_label'), {
            target: { value: 'sy-070-000015-2026' },
        });
        fireEvent.submit(container.querySelector('form')!);

        expect(container.querySelector('form')).toHaveAttribute(
            'data-action',
            '/scan',
        );
        expect(submitted.code).toBe('sy-070-000015-2026');
    });

    it('menampilkan galat code dengan warna destructive', () => {
        render(<ManualCodeForm error="Nomor aset tidak ditemukan." />);

        const error = screen.getByText('Nomor aset tidak ditemukan.');
        expect(error).toHaveClass('text-destructive');
        expect(
            screen.getByLabelText('asset_scan.manual_label'),
        ).toHaveAttribute('aria-invalid', 'true');
    });

    it('tidak menampilkan galat bila tidak ada', () => {
        render(<ManualCodeForm />);

        expect(screen.queryByRole('alert')).toBeNull();
        expect(screen.getByText('asset_scan.manual_hint')).toBeTruthy();
    });
});
