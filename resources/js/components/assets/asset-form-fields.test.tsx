import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { AcquisitionDateFields } from './acquisition-date-fields';
import { FieldError, SelectField, TextField } from './asset-form-fields';

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string) => key,
}));

// Komponen bersama ini dipakai wizard Catat Aset (create.tsx) dan halaman
// Edit Aset; tes ini melindungi keduanya dari perubahan aksesibilitas galat.
describe('TextField', () => {
    it('dengan galat: aria-invalid, aria-describedby ke pesan, kotak tebal, tanpa role alert', () => {
        render(
            <TextField
                id="asset-brand"
                label="Merek"
                value=""
                onChange={() => {}}
                error="Merek terlalu panjang."
            />,
        );

        const input = screen.getByLabelText('Merek');
        expect(input).toHaveAttribute('aria-invalid', 'true');
        expect(input).toHaveAttribute('aria-describedby', 'asset-brand-error');
        expect(input).toHaveClass('aria-invalid:border-2');

        const message = screen.getByText('Merek terlalu panjang.');
        expect(message).toHaveAttribute('id', 'asset-brand-error');
        expect(message).not.toHaveAttribute('role');
        expect(screen.queryByRole('alert')).toBeNull();
    });

    it('type="date" memakai DateField: tampil dd/mm/yyyy, onChange ISO, galat tetap terhubung', () => {
        const onChange = vi.fn();
        render(
            <TextField
                id="asset-purchase-date"
                label="Tanggal Pembelian"
                type="date"
                value="2020-04-03"
                onChange={onChange}
                error="Tanggal tidak sah."
            />,
        );

        const input = screen.getByLabelText('Tanggal Pembelian');
        expect(input).toHaveValue('03/04/2020');
        expect(input).toHaveAttribute('type', 'text');
        expect(input).toHaveAttribute('aria-invalid', 'true');
        expect(input).toHaveAttribute(
            'aria-describedby',
            'asset-purchase-date-error',
        );

        fireEvent.change(input, { target: { value: '17/03/2026' } });

        expect(onChange).toHaveBeenLastCalledWith('2026-03-17');
    });

    it('tanpa galat: tidak ada penanda galat maupun pesan', () => {
        const { container } = render(
            <TextField
                id="asset-brand"
                label="Merek"
                value=""
                onChange={() => {}}
            />,
        );

        const input = screen.getByLabelText('Merek');
        expect(input).not.toHaveAttribute('aria-invalid');
        expect(input).not.toHaveAttribute('aria-describedby');
        expect(container.querySelector('#asset-brand-error')).toBeNull();
    });
});

describe('SelectField', () => {
    it('dengan galat: pemicu ditandai, menunjuk pesan, tanpa role alert', () => {
        render(
            <SelectField
                id="asset-item"
                label="Jenis Barang"
                value=""
                options={[{ id: 'i1', label: 'Kursi' }]}
                onChange={() => {}}
                error="Jenis Barang wajib dipilih."
            />,
        );

        const trigger = screen.getByRole('combobox');
        expect(trigger).toHaveAttribute('id', 'asset-item');
        expect(trigger).toHaveAttribute('aria-invalid', 'true');
        expect(trigger).toHaveAttribute('aria-describedby', 'asset-item-error');
        expect(trigger).toHaveClass('aria-invalid:border-2');
        expect(screen.getByText('Jenis Barang wajib dipilih.')).toHaveAttribute(
            'id',
            'asset-item-error',
        );
        expect(screen.queryByRole('alert')).toBeNull();
    });

    it('tanpa galat: tidak ada penanda galat', () => {
        render(
            <SelectField
                id="asset-item"
                label="Jenis Barang"
                value=""
                options={[]}
                onChange={() => {}}
            />,
        );

        const trigger = screen.getByRole('combobox');
        expect(trigger).not.toHaveAttribute('aria-invalid');
        expect(trigger).not.toHaveAttribute('aria-describedby');
    });
});

describe('FieldError', () => {
    it('tanpa pesan tidak merender apa pun', () => {
        const { container } = render(<FieldError id="x" />);

        expect(container).toBeEmptyDOMElement();
    });
});

describe('AcquisitionDateFields', () => {
    const props = {
        day: '',
        month: '',
        year: '',
        onDayChange: () => {},
        onMonthChange: () => {},
        onYearChange: () => {},
    };

    it('dengan galat: ketiga kotak ditandai dan menunjuk satu pesan, tanpa role alert', () => {
        render(
            <AcquisitionDateFields
                {...props}
                id="asset-acquired"
                error="Tanggal perolehan tidak valid."
            />,
        );

        ['day', 'month', 'year'].forEach((part) => {
            const box = screen.getByLabelText(
                `asset_create.placeholders.${part}`,
            );
            expect(box).toHaveAttribute('id', `asset-acquired-${part}`);
            expect(box).toHaveAttribute('aria-invalid', 'true');
            expect(box).toHaveAttribute(
                'aria-describedby',
                'asset-acquired-error',
            );
            expect(box).toHaveClass('aria-invalid:border-2');
        });
        expect(
            screen.getByText('Tanggal perolehan tidak valid.'),
        ).toHaveAttribute('id', 'asset-acquired-error');
        expect(screen.queryByRole('alert')).toBeNull();
    });

    it('id bawaan tetap acquisition-date bila tidak diberikan', () => {
        render(<AcquisitionDateFields {...props} error="Salah." />);

        expect(
            screen.getByLabelText('asset_create.placeholders.day'),
        ).toHaveAttribute('aria-describedby', 'acquisition-date-error');
    });

    it('tanpa galat: tidak ada penanda galat', () => {
        render(<AcquisitionDateFields {...props} />);

        ['day', 'month', 'year'].forEach((part) => {
            const box = screen.getByLabelText(
                `asset_create.placeholders.${part}`,
            );
            expect(box).not.toHaveAttribute('aria-invalid');
            expect(box).not.toHaveAttribute('aria-describedby');
        });
    });
});
