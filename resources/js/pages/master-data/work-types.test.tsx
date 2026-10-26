import { fireEvent, render, screen } from '@testing-library/react';
import type { ComponentProps, ReactNode } from 'react';
import { describe, expect, it, vi } from 'vitest';
import WorkTypes from './work-types';

type Props = ComponentProps<typeof WorkTypes>;

// Form tiruan mencetak alamat dan metode yang diterimanya, supaya URL
// simpan/ubah dapat dibuktikan tanpa mengirim apa pun.
vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    router: { delete: vi.fn() },
    Form: ({
        children,
        action,
        method,
    }: {
        action: string;
        method: string;
        children: (state: {
            errors: Record<string, string>;
            processing: boolean;
        }) => ReactNode;
    }) => (
        <form
            data-testid="master-form"
            data-action={action}
            data-method={method}
        >
            {children({ errors: {}, processing: false })}
        </form>
    ),
}));

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

// Saklar Radix pada form ubah membaca ukuran lewat ResizeObserver, yang tidak ada di jsdom.
vi.stubGlobal(
    'ResizeObserver',
    class {
        observe() {}
        unobserve() {}
        disconnect() {}
    },
);

const workTypes: Props['work_types'] = [
    { id: 'w1', name: 'Kalibrasi', is_active: true, usage: 0 },
    { id: 'w2', name: 'Perbaikan', is_active: false, usage: 0 },
];

describe('Master Jenis Pekerjaan (SCR-L16)', () => {
    it('menampilkan panel jangkauan tenant dan baris dari prop', () => {
        render(<WorkTypes work_types={workTypes} />);

        expect(
            screen.getByText('master_data.scope.tenant'),
        ).toBeInTheDocument();
        expect(screen.getByText('Kalibrasi')).toBeInTheDocument();
        expect(screen.getByText('Perbaikan')).toBeInTheDocument();
        expect(
            screen.getByText('master_data.work_types.note'),
        ).toBeInTheDocument();
    });

    it('tombol tambah membuka dialog yang menyimpan ke /master-data/work-types', () => {
        render(<WorkTypes work_types={workTypes} />);

        fireEvent.click(
            screen.getByRole('button', { name: 'master_data.work_types.add' }),
        );

        const form = screen.getByTestId('master-form');

        expect(form).toHaveAttribute('data-action', '/master-data/work-types');
        expect(form).toHaveAttribute('data-method', 'post');
        expect(
            screen.getByText('master_data.work_types.add_title'),
        ).toBeInTheDocument();
    });

    it('mengubah baris membuka dialog yang memperbarui /master-data/work-types/{id}', () => {
        render(<WorkTypes work_types={workTypes} />);

        fireEvent.click(
            screen.getByRole('button', {
                name: 'master_data.table.edit_row {"label":"Perbaikan"}',
            }),
        );

        const form = screen.getByTestId('master-form');

        expect(form.getAttribute('data-action')).toContain(
            '/master-data/work-types/w2',
        );
        expect(form.getAttribute('data-method')).toBe('post');
        expect(
            screen.getByText('master_data.work_types.edit_title'),
        ).toBeInTheDocument();
    });
});
