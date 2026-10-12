import { fireEvent, render, screen, within } from '@testing-library/react';
import type { ComponentProps, ReactNode } from 'react';
import { describe, expect, it, vi } from 'vitest';
import Borrowers from './borrowers';

type Props = ComponentProps<typeof Borrowers>;

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    router: { delete: vi.fn() },
    Form: ({
        children,
    }: {
        children: (state: {
            errors: Record<string, string>;
            processing: boolean;
        }) => ReactNode;
    }) => (
        <form>
            {children({
                errors: {
                    internal_tenant_id:
                        'Peminjam Internal ke tenant ini sendiri tidak diperbolehkan.',
                },
                processing: false,
            })}
        </form>
    ),
}));

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

const borrowers: Props['borrowers'] = [
    {
        id: 'b1',
        name: 'Komunitas Lansia',
        institution: 'Paroki Barat',
        phone: '0811',
        address: 'Jl. A',
        is_active: true,
        internal_tenant_id: null,
        internal_tenant: null,
        usage: 0,
    },
    {
        id: 'b2',
        name: 'Internal — Tenant AG',
        institution: 'Stasi AG',
        phone: '0812',
        address: 'Jl. B',
        is_active: true,
        internal_tenant_id: 't-ag',
        internal_tenant: { code: 'AG' },
        usage: 0,
    },
];

const tenantOptions: NonNullable<Props['tenant_options']> = [
    { id: 't-kjp', code: 'KJP', name: 'Kapel JP', inactive: false },
    { id: 't-ag', code: 'AG', name: 'Stasi AG', inactive: true },
];

// Saklar Radix pada form ubah membaca ukuran lewat ResizeObserver, yang tidak ada di jsdom.
vi.stubGlobal(
    'ResizeObserver',
    class {
        observe() {}
        unobserve() {}
        disconnect() {}
    },
);

const renderPage = (overrides: Partial<Props> = {}) =>
    render(
        <Borrowers
            borrowers={borrowers}
            canManage
            tenant_options={tenantOptions}
            {...overrides}
        />,
    );

describe('Master Peminjam (SCR-L11) Peminjam Internal', () => {
    it('tabel menandai Peminjam Internal dengan teks sekunder', () => {
        renderPage();

        const tag = screen.getByText('borrower_internal.tag {"code":"AG"}');

        expect(tag.className).not.toMatch(/border|bg-/);
        expect(
            document.querySelectorAll('[data-internal-borrower]'),
        ).toHaveLength(1);
    });

    it('Admin: dialog tambah memuat isian tenant sasaran dengan opsi Bukan Internal terpilih dan galat server pada kolomnya', () => {
        renderPage();

        fireEvent.click(
            screen.getByRole('button', { name: 'master_data.borrowers.add' }),
        );

        const select = screen.getByLabelText(
            'master_data.borrowers.internal_label',
        );

        expect(select).toHaveValue('');
        expect(
            new FormData(select.closest('form')!).get('internal_tenant_id'),
        ).toBe('');
        expect(
            within(select as HTMLElement)
                .getAllByRole('option')
                .map((option) => option.getAttribute('value')),
        ).toEqual(['', 't-kjp']);
        expect(select).toHaveAttribute('aria-invalid', 'true');
        expect(
            screen.getByText(
                'Peminjam Internal ke tenant ini sendiri tidak diperbolehkan.',
            ),
        ).toBeInTheDocument();
    });

    it('hanya-lihat (tenant_options null): tanpa kolom isian Internal dan tanpa tombol tambah', () => {
        renderPage({ canManage: false, tenant_options: null });

        expect(
            screen.queryByLabelText('master_data.borrowers.internal_label'),
        ).toBeNull();
        expect(
            screen.queryByRole('button', { name: 'master_data.borrowers.add' }),
        ).toBeNull();
        expect(
            screen.getByText('master_data.borrowers.view_only_note'),
        ).toBeInTheDocument();
        // Penanda di tabel tetap terlihat bagi yang hanya melihat.
        expect(
            screen.getByText('borrower_internal.tag {"code":"AG"}'),
        ).toBeInTheDocument();
    });

    it('nilai terpasang pada tenant nonaktif tetap ada di pilihan, berlabel nonaktif, dan terpilih', () => {
        renderPage();

        fireEvent.click(
            screen.getByRole('button', {
                name: 'master_data.table.edit_row {"label":"Internal — Tenant AG"}',
            }),
        );

        const select = screen.getByLabelText(
            'master_data.borrowers.internal_label',
        ) as HTMLSelectElement;
        const attached = within(select).getByRole('option', {
            name: /AG · Stasi AG/,
        });

        expect(select).toHaveValue('t-ag');
        expect(
            new FormData(select.closest('form')!).get('internal_tenant_id'),
        ).toBe('t-ag');
        // Opsi nonaktif lain tidak ditawarkan, dan opsi terpilih tidak disabled.
        expect(attached).not.toBeDisabled();
        expect(attached).toHaveTextContent(
            'master_data.borrowers.internal_inactive',
        );
        expect(select.value).not.toBe('');
    });

    it('nilai terpasang yang luput dari tenant_options tetap dijaga sebagai opsi cadangan', () => {
        renderPage({ tenant_options: [tenantOptions[0]] });

        fireEvent.click(
            screen.getByRole('button', {
                name: 'master_data.table.edit_row {"label":"Internal — Tenant AG"}',
            }),
        );

        const select = screen.getByLabelText(
            'master_data.borrowers.internal_label',
        ) as HTMLSelectElement;

        expect(select).toHaveValue('t-ag');
    });

    it('mengubah Peminjam lain tidak menawarkan tenant nonaktif milik baris lain', () => {
        renderPage();

        fireEvent.click(
            screen.getByRole('button', {
                name: 'master_data.table.edit_row {"label":"Komunitas Lansia"}',
            }),
        );

        expect(
            within(
                screen.getByLabelText('master_data.borrowers.internal_label'),
            )
                .getAllByRole('option')
                .map((option) => option.getAttribute('value')),
        ).toEqual(['', 't-kjp']);
    });

    it('Peminjam biasa dibuka dengan Bukan Internal terpilih', () => {
        renderPage();

        fireEvent.click(
            screen.getByRole('button', {
                name: 'master_data.table.edit_row {"label":"Komunitas Lansia"}',
            }),
        );

        expect(
            screen.getByLabelText('master_data.borrowers.internal_label'),
        ).toHaveValue('');
    });
});
