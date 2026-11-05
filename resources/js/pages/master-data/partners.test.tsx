import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ComponentProps, ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import Partners from './partners';

type Props = ComponentProps<typeof Partners>;

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    router: { delete: vi.fn() },
    Form: ({
        children,
        action,
    }: {
        action: string;
        children: (state: {
            errors: Record<string, string>;
            processing: boolean;
        }) => ReactNode;
    }) => (
        <form data-testid="master-form" data-action={action}>
            {children({ errors: {}, processing: false })}
        </form>
    ),
}));

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

vi.stubGlobal(
    'ResizeObserver',
    class {
        observe() {}
        unobserve() {}
        disconnect() {}
    },
);

const partners: Props['partners'] = [
    {
        id: 'p1',
        name: 'CV Berkah Teknik',
        role: 'vendor',
        work_category: 'AC',
        bank_account: 'BCA 123',
        contact_pic: 'Budi',
        phone: '0317412800',
        address: 'Jl. A',
        is_active: true,
    },
    {
        id: 'p2',
        name: 'Toko Sumber',
        role: 'supplier',
        work_category: 'Alat',
        bank_account: 'BCA 456',
        contact_pic: 'Ratna',
        phone: null,
        address: 'Jl. B',
        is_active: true,
    },
];

afterEach(() => {
    cleanup();
});

describe('Master Mitra: Telepon (6.6c, V30)', () => {
    it('kolom Telepon tampil: nilai dari server, tanda kosong untuk null', () => {
        render(<Partners partners={partners} canManage={true} />);

        expect(
            screen.getByRole('columnheader', {
                name: 'master_data.partners.phone_column',
            }),
        ).toBeInTheDocument();
        expect(screen.getByText('0317412800')).toBeInTheDocument();
        expect(screen.getAllByText('—')).toHaveLength(1);
    });

    it('isian Telepon opsional (tanpa required, maks 30) dengan nilai terpasang pada Ubah', () => {
        render(<Partners partners={partners} canManage={true} />);

        fireEvent.click(
            screen.getByRole('button', {
                name: 'master_data.table.edit_row {"label":"CV Berkah Teknik"}',
            }),
        );

        const phone = screen.getByLabelText('master_data.partners.phone');
        expect(phone).toHaveAttribute('name', 'phone');
        expect(phone).toHaveAttribute('maxlength', '30');
        expect(phone).not.toBeRequired();
        expect(phone).toHaveValue('0317412800');
    });

    it('Tambah: isian Telepon kosong', () => {
        render(<Partners partners={partners} canManage={true} />);

        fireEvent.click(
            screen.getByRole('button', { name: 'master_data.partners.add' }),
        );

        expect(screen.getByLabelText('master_data.partners.phone')).toHaveValue(
            '',
        );
    });
});
