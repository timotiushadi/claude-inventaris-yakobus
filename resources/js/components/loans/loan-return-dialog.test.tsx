import { fireEvent, render, screen, within } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { LoanReturnDialog } from './loan-return-dialog';
import type { LoanReturnTarget } from './types';

const inertia = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
    processing: false,
    calls: [] as { url: string; payload: Record<string, unknown> }[],
}));

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');

    return {
        useForm: (initial: Record<string, unknown>) => {
            const [data, setState] = React.useState(initial);

            return {
                data,
                setData: (key: string, value: unknown) =>
                    setState((current) => ({ ...current, [key]: value })),
                errors: inertia.errors,
                processing: inertia.processing,
                post: (url: string, options: object) => {
                    (options as { onStart?: () => void }).onStart?.();
                    inertia.calls.push({ url, payload: data });
                },
            };
        },
    };
});

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

const loan: LoanReturnTarget = {
    id: 'l1',
    borrower: {
        name: 'Komunitas Lansia',
        institution: 'Paroki Barat',
        internal_tenant: null,
    },
    loan_date: '2026-10-01',
    planned_return_date: '2026-10-05',
    note: 'Untuk misa',
};

const dialog = (target: LoanReturnTarget = loan) => (
    <LoanReturnDialog
        open
        onOpenChange={vi.fn()}
        assetId="a1"
        assetNumber="SY-0102-001"
        loan={target}
    />
);

const saveButton = () =>
    screen.getByRole('button', {
        name: /^asset_loan\.return\.(save|saving)$/,
    });

const setName = (value: string) =>
    fireEvent.change(
        screen.getByLabelText('asset_loan.return.returned_by_name'),
        {
            target: { value },
        },
    );

beforeEach(() => {
    inertia.errors = {};
    inertia.processing = false;
    inertia.calls = [];
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date('2026-10-11T05:00:00Z'));
});

afterEach(() => {
    vi.useRealTimers();
});

describe('LoanReturnDialog', () => {
    it('menampilkan ringkasan peminjaman dan tanggal kembali bawaan hari ini WIB', () => {
        render(dialog());

        expect(
            screen.getByText(
                'asset_loan.return.title {"number":"SY-0102-001"}',
            ),
        ).toBeInTheDocument();

        const summary = screen.getByRole('group', {
            name: 'asset_loan.return.summary.title',
        });

        expect(
            within(summary).getByText('Komunitas Lansia'),
        ).toBeInTheDocument();
        expect(within(summary).getByText('Paroki Barat')).toBeInTheDocument();
        expect(within(summary).getByText('1 Oktober 2026')).toBeInTheDocument();
        expect(within(summary).getByText('5 Oktober 2026')).toBeInTheDocument();
        expect(within(summary).getByText('Untuk misa')).toBeInTheDocument();
        expect(
            screen.getByLabelText('asset_loan.return.actual_return_date'),
        ).toHaveValue('2026-10-11');
        expect(
            screen.getByText('asset_loan.return.notice.closes'),
        ).toBeInTheDocument();
    });

    it('nama pengembali tidak diisi otomatis, dibatasi 100 karakter, dan wajib untuk menyimpan', () => {
        render(dialog());

        const name = screen.getByLabelText(
            'asset_loan.return.returned_by_name',
        );

        expect(name).toHaveValue('');
        expect(name).toHaveAttribute('maxlength', '100');
        expect(saveButton()).toBeDisabled();

        setName('   ');
        expect(saveButton()).toBeDisabled();

        setName('Pak Budi');
        expect(saveButton()).toBeEnabled();
    });

    it('mengirim ke rute pengembalian peminjaman yang dibekukan', () => {
        const { rerender } = render(dialog());
        setName('Pak Budi');
        fireEvent.change(
            screen.getByLabelText('asset_loan.return.return_condition_note'),
            { target: { value: 'Lecet kecil' } },
        );

        // Daftar di belakang dialog dimuat ulang dan peminjaman lain berada di posisi itu.
        rerender(
            dialog({
                ...loan,
                id: 'l2',
                borrower: {
                    name: 'OMK',
                    institution: 'Paroki SY',
                    internal_tenant: null,
                },
            }),
        );
        fireEvent.click(saveButton());

        expect(inertia.calls).toHaveLength(1);
        expect(inertia.calls[0].url).toBe('/assets/a1/loans/l1/return');
        expect(inertia.calls[0].payload).toEqual({
            actual_return_date: '2026-10-11',
            returned_by_name: 'Pak Budi',
            return_condition_note: 'Lecet kecil',
        });
        expect(screen.getByText('Komunitas Lansia')).toBeInTheDocument();
        expect(screen.queryByText('OMK')).toBeNull();
    });

    it('tidak mengirim dua kali pada klik beruntun', () => {
        render(dialog());
        setName('Pak Budi');
        const form = saveButton().closest('form') as HTMLFormElement;
        fireEvent.submit(form);
        fireEvent.submit(form);

        expect(inertia.calls).toHaveLength(1);
    });

    it('galat kolom tampil di bawah kolomnya dengan aria-invalid', () => {
        inertia.errors = {
            actual_return_date:
                'Tanggal kembali tidak boleh melewati hari ini.',
            returned_by_name: 'Nama pengembali wajib diisi.',
        };
        render(dialog());

        const date = screen.getByLabelText(
            'asset_loan.return.actual_return_date',
        );
        const name = screen.getByLabelText(
            'asset_loan.return.returned_by_name',
        );

        expect(date).toHaveAttribute('aria-invalid', 'true');
        expect(date.getAttribute('aria-describedby')).toContain(
            screen.getByText('Tanggal kembali tidak boleh melewati hari ini.')
                .id,
        );
        expect(name).toHaveAttribute('aria-invalid', 'true');
        expect(name.getAttribute('aria-describedby')).toContain(
            screen.getByText('Nama pengembali wajib diisi.').id,
        );
        expect(screen.queryByRole('alert')).toBeNull();
    });

    it('galat tanpa kolom tampil di kotak form beralert', () => {
        inertia.errors = { asset: 'Peminjaman ini sudah dikembalikan.' };
        render(dialog());

        expect(
            within(screen.getByRole('alert')).getByText(
                'Peminjaman ini sudah dikembalikan.',
            ),
        ).toBeInTheDocument();
    });

    it('terkunci saat processing', () => {
        inertia.processing = true;
        render(dialog());
        setName('Pak Budi');

        expect(saveButton()).toBeDisabled();
        expect(saveButton()).toHaveTextContent('asset_loan.return.saving');
        expect(
            screen.getByRole('button', { name: 'asset_loan.return.cancel' }),
        ).toBeDisabled();
    });
});
