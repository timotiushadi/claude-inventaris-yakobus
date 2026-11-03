import { fireEvent, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import { ConditionChip } from './condition-chip';

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string) =>
        ({
            'condition_chip.on_loan': 'Sedang Dipinjamkan',
            'condition_chip.imported_without_photo':
                'Hasil Impor — Foto Belum Lengkap',
            'condition_chip.on_loan_overdue_sr': 'terlambat dikembalikan',
            'condition_chip.grant_in_process':
                'Dalam Proses Hibah Antar Tenant',
            'condition_chip.in_active_purchase_order': 'Dalam PO Aktif',
            'condition_chip.grant_in_process_held_sr':
                'tertahan: penerimaan di tenant tujuan belum selesai',
        })[key] ?? key,
}));

describe('ConditionChip', () => {
    it('menampilkan Sedang Dipinjamkan bergaris tepi dengan ikon', () => {
        const { container } = render(<ConditionChip kind="on_loan" />);

        const chip = screen.getByText('Sedang Dipinjamkan');
        expect(chip).toHaveAttribute('data-condition', 'on_loan');
        expect(chip).toHaveClass('border-neutral-700', 'bg-transparent');
        expect(container.querySelector('svg')).not.toBeNull();
    });

    it('menampilkan Hasil Impor — Foto Belum Lengkap', () => {
        render(<ConditionChip kind="imported_without_photo" />);

        expect(
            screen.getByText('Hasil Impor — Foto Belum Lengkap'),
        ).toHaveAttribute('data-condition', 'imported_without_photo');
    });

    it('varian terlambat: garis aksen, ikon beda, label tetap, teks pembaca layar', () => {
        const normal = render(<ConditionChip kind="on_loan" />);
        const normalIcon = normal.container.querySelector('svg')?.outerHTML;
        normal.unmount();

        const { container } = render(
            <ConditionChip kind="on_loan" variant="overdue" />,
        );
        const chip = container.querySelector('[data-condition="on_loan"]');

        expect(chip).toHaveAttribute('data-variant', 'overdue');
        expect(chip).toHaveClass(
            'border-accent-700',
            'text-accent-700',
            'border-[1.5px]',
            'bg-transparent',
        );
        expect(chip).not.toHaveClass('border-neutral-700');
        expect(chip?.className).not.toMatch(
            /(^| )(border|text|bg)-(warning|destructive|amber)/,
        );
        expect(chip).toHaveTextContent('Sedang Dipinjamkan');
        expect(screen.getByText('terlambat dikembalikan')).toHaveClass(
            'sr-only',
        );
        expect(container.querySelector('svg')?.outerHTML).not.toBe(normalIcon);
        expect(container.querySelector('svg')).toHaveAttribute(
            'aria-hidden',
            'true',
        );
    });

    it('varian terlambat diabaikan untuk kondisi selain Sedang Dipinjamkan', () => {
        render(
            <ConditionChip kind="imported_without_photo" variant="overdue" />,
        );

        const chip = screen.getByText('Hasil Impor — Foto Belum Lengkap');
        expect(chip).not.toHaveAttribute('data-variant');
        expect(chip).toHaveClass('border-neutral-700');
    });

    it('tidak pernah diberi isian warna dan tidak berbentuk pil', () => {
        render(<ConditionChip kind="on_loan" />);

        const chip = screen.getByText('Sedang Dipinjamkan');
        const fills = chip.className
            .split(/\s+/)
            .filter((name) => name.startsWith('bg-'));
        expect(fills).toEqual(['bg-transparent']);
        expect(chip).not.toHaveClass('rounded-full');
    });

    it('Dalam Proses Hibah: bergaris tepi netral dengan ikon sendiri', () => {
        const { container } = render(<ConditionChip kind="grant_in_process" />);

        const chip = screen.getByText('Dalam Proses Hibah Antar Tenant');
        expect(chip).toHaveAttribute('data-condition', 'grant_in_process');
        expect(chip).not.toHaveAttribute('data-variant');
        expect(chip).toHaveClass('border-neutral-700', 'bg-transparent');
        expect(container.querySelector('svg')).toHaveAttribute(
            'aria-hidden',
            'true',
        );
        expect(
            screen.queryByText(
                'tertahan: penerimaan di tenant tujuan belum selesai',
            ),
        ).toBeNull();
    });

    it('varian Tertahan: garis aksen, ikon beda dari induk dan dari terlambat, teks pembaca layar', () => {
        const parent = render(<ConditionChip kind="grant_in_process" />);
        const parentIcon = parent.container.querySelector('svg')?.outerHTML;
        parent.unmount();
        const overdue = render(
            <ConditionChip kind="on_loan" variant="overdue" />,
        );
        const overdueIcon = overdue.container.querySelector('svg')?.outerHTML;
        overdue.unmount();

        const { container } = render(
            <ConditionChip kind="grant_in_process" variant="held" />,
        );
        const chip = container.querySelector(
            '[data-condition="grant_in_process"]',
        );

        expect(chip).toHaveAttribute('data-variant', 'held');
        expect(chip).toHaveClass(
            'border-accent-700',
            'text-accent-700',
            'border-[1.5px]',
            'bg-transparent',
        );
        expect(chip).not.toHaveClass('border-neutral-700');
        expect(chip?.className).not.toMatch(
            /(^| )(border|text|bg)-(warning|destructive|amber)/,
        );
        expect(chip).toHaveTextContent('Dalam Proses Hibah Antar Tenant');
        expect(
            screen.getByText(
                'tertahan: penerimaan di tenant tujuan belum selesai',
            ),
        ).toHaveClass('sr-only');
        const heldIcon = container.querySelector('svg')?.outerHTML;
        expect(heldIcon).not.toBe(parentIcon);
        expect(heldIcon).not.toBe(overdueIcon);
    });

    it('varian Tertahan diabaikan untuk kondisi selain Dalam Proses Hibah', () => {
        render(<ConditionChip kind="on_loan" variant="held" />);

        const chip = screen.getByText('Sedang Dipinjamkan');
        expect(chip).not.toHaveAttribute('data-variant');
        expect(chip).toHaveClass('border-neutral-700');
    });
});

describe('ConditionChip compact (ikon + popover, issue #192 R1)', () => {
    const chipOf = (container: HTMLElement) =>
        container.querySelector('[data-compact="true"]') as HTMLElement;

    it('K1 hanya ikon bergaris tepi: tanpa teks terlihat, label penuh sr-only, tetap Kanal 2 (tanpa isian)', () => {
        const { container } = render(
            <ConditionChip compact kind="imported_without_photo" />,
        );
        const chip = chipOf(container);

        expect(chip).toHaveAttribute(
            'data-condition',
            'imported_without_photo',
        );
        expect(chip).toHaveClass(
            'border',
            'border-neutral-700',
            'bg-transparent',
        );
        expect(chip.className).not.toMatch(/(^| )bg-(?!transparent)/);
        expect(chip.querySelector('svg')).toHaveAttribute(
            'aria-hidden',
            'true',
        );
        expect(
            screen.getByText('Hasil Impor — Foto Belum Lengkap'),
        ).toHaveClass('sr-only');
        expect(
            screen.getByRole('button', {
                name: 'Hasil Impor — Foto Belum Lengkap',
            }),
        ).toBe(chip);
        // Popover tertutup: label hanya ada satu kali (sr-only).
        expect(
            screen.getAllByText('Hasil Impor — Foto Belum Lengkap'),
        ).toHaveLength(1);
    });

    it('K2 area ketuk 44px lewat after: yang menjorok, dan berdiri di atas tautan baris (z-10)', () => {
        const { container } = render(<ConditionChip compact kind="on_loan" />);
        const chip = chipOf(container);

        expect(chip).toHaveClass(
            'size-7',
            'after:-inset-2',
            'z-10',
            'relative',
        );
    });

    it('K3 ketuk (sentuh) membuka popover berisi label penuh; ketukan kedua menutup', () => {
        const { container } = render(<ConditionChip compact kind="on_loan" />);
        const chip = chipOf(container);

        fireEvent.pointerDown(chip, { pointerType: 'touch' });
        fireEvent.click(chip);
        expect(screen.getAllByText('Sedang Dipinjamkan')).toHaveLength(2);
        expect(chip).toHaveAttribute('aria-expanded', 'true');

        fireEvent.pointerDown(chip, { pointerType: 'touch' });
        fireEvent.click(chip);
        expect(screen.getAllByText('Sedang Dipinjamkan')).toHaveLength(1);
    });

    it('K4 sorot mouse membuka, kursor pergi menutup', async () => {
        const user = userEvent.setup();
        const { container } = render(<ConditionChip compact kind="on_loan" />);
        const chip = chipOf(container);

        await user.hover(chip);
        expect(screen.getAllByText('Sedang Dipinjamkan')).toHaveLength(2);

        await user.unhover(chip);
        expect(screen.getAllByText('Sedang Dipinjamkan')).toHaveLength(1);
    });

    it('K5 fokus keyboard membuka, Esc menutup, fokus pindah menutup', async () => {
        const user = userEvent.setup();
        const { container } = render(
            <div>
                <ConditionChip compact kind="on_loan" />
                <button type="button">lain</button>
            </div>,
        );

        await user.tab();
        expect(chipOf(container)).toHaveFocus();
        expect(screen.getAllByText('Sedang Dipinjamkan')).toHaveLength(2);

        await user.keyboard('{Escape}');
        expect(screen.getAllByText('Sedang Dipinjamkan')).toHaveLength(1);

        await user.keyboard('{Enter}');
        expect(screen.getAllByText('Sedang Dipinjamkan')).toHaveLength(2);

        await user.tab();
        expect(screen.getAllByText('Sedang Dipinjamkan')).toHaveLength(1);
    });

    it('K6 varian terlambat: garis aksen, ikon beda dari induk, teks varian di popover dan sr-only', async () => {
        const normal = render(<ConditionChip compact kind="on_loan" />);
        const normalIcon = chipOf(normal.container).querySelector(
            'svg',
        )?.outerHTML;
        normal.unmount();

        const user = userEvent.setup();
        const { container } = render(
            <ConditionChip compact kind="on_loan" variant="overdue" />,
        );
        const chip = chipOf(container);

        expect(chip).toHaveAttribute('data-variant', 'overdue');
        expect(chip).toHaveClass(
            'border-accent-700',
            'text-accent-700',
            'border-[1.5px]',
        );
        expect(chip).not.toHaveClass('border-neutral-700');
        expect(chip.querySelector('svg')?.outerHTML).not.toBe(normalIcon);
        expect(chip).toHaveTextContent(
            'Sedang Dipinjamkan (terlambat dikembalikan)',
        );

        await user.hover(chip);
        expect(
            screen.getAllByText('terlambat dikembalikan').length,
        ).toBeGreaterThan(0);
        expect(screen.getAllByText('Sedang Dipinjamkan')).toHaveLength(1);
    });

    it('K7 varian Tertahan: garis aksen, teks varian untuk pembaca layar', () => {
        const { container } = render(
            <ConditionChip compact kind="grant_in_process" variant="held" />,
        );
        const chip = chipOf(container);

        expect(chip).toHaveAttribute('data-variant', 'held');
        expect(chip).toHaveClass('border-accent-700');
        expect(chip).toHaveTextContent(
            'tertahan: penerimaan di tenant tujuan belum selesai',
        );
    });

    it('K8 tanpa compact bentuk penuh tidak berubah (label terlihat, bukan tombol)', () => {
        const { container } = render(<ConditionChip kind="on_loan" />);

        expect(container.querySelector('[data-compact]')).toBeNull();
        expect(screen.queryByRole('button')).toBeNull();
    });

    it('K9 popover chip punya nama aksesibel = label kondisi', () => {
        const { container } = render(
            <ConditionChip compact kind="on_loan" variant="overdue" />,
        );
        const chip = chipOf(container);

        fireEvent.pointerDown(chip, { pointerType: 'touch' });
        fireEvent.click(chip);

        expect(
            screen.getByRole('dialog', { name: 'Sedang Dipinjamkan' }),
        ).toBeInTheDocument();
    });
});

describe('ConditionChip Dalam PO Aktif (6.5b, V1)', () => {
    it('menampilkan label, data-condition, dan ikon aria-hidden tanpa varian', () => {
        const { container } = render(
            <ConditionChip kind="in_active_purchase_order" />,
        );

        const chip = screen.getByText('Dalam PO Aktif');
        expect(chip).toHaveAttribute(
            'data-condition',
            'in_active_purchase_order',
        );
        expect(chip).not.toHaveAttribute('data-variant');
        expect(chip).toHaveClass('border-neutral-700', 'bg-transparent');
        expect(container.querySelector('svg')).toHaveAttribute(
            'aria-hidden',
            'true',
        );
    });

    it('kompak: tombol ikon dengan label sr-only', () => {
        const { container } = render(
            <ConditionChip compact kind="in_active_purchase_order" />,
        );

        const button = container.querySelector(
            '[data-condition="in_active_purchase_order"]',
        );
        expect(button).toHaveAttribute('data-compact', 'true');
        expect(button?.querySelector('.sr-only')).toHaveTextContent(
            'Dalam PO Aktif',
        );
    });
});
