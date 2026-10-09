import { fireEvent, render, screen, within } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { MovementCorrectionDialog } from './movement-correction-dialog';
import type { CorrectionOptions } from './movement-correction-dialog';
import type { MovementRow } from './movement-table';

const inertia = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
    processing: false,
    calls: [] as {
        url: string;
        payload: Record<string, unknown>;
    }[],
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

const row = (overrides: Partial<MovementRow> = {}): MovementRow => ({
    id: 't1',
    type: 'transfer',
    kind: 'permanen',
    occurred_at: '2026-10-09T08:00:00+00:00',
    asset: {
        id: 'a1',
        asset_number: 'SY-070-000015-2026',
        name: 'Kursi Lipat',
    },
    from_room: '0102 · Aula',
    to_room: '0103 · Sakristi',
    reason: 'Renovasi',
    actor: 'Petugas Satu',
    during_audit_period: false,
    is_cancellation: false,
    cancels: null,
    cancelled_at: null,
    correction: { blocked_reason: null },
    ...overrides,
});

const options: CorrectionOptions = {
    reasons: [
        { id: 'p1', name: 'Salah ruangan' },
        { id: 'p2', name: 'Salah aset' },
    ],
};

const dialog = (
    props: { row?: MovementRow; options?: CorrectionOptions } = {},
) => (
    <MovementCorrectionDialog
        open
        onOpenChange={vi.fn()}
        row={props.row ?? row()}
        options={props.options ?? options}
    />
);

const chooseReason = (id: string) =>
    fireEvent.change(screen.getByLabelText('movement_correction.reason'), {
        target: { value: id },
    });

const saveButton = () =>
    screen.getByRole('button', {
        name: /^movement_correction\.(save|saving)$/,
    });

beforeEach(() => {
    inertia.errors = {};
    inertia.processing = false;
    inertia.calls = [];
});

describe('MovementCorrectionDialog', () => {
    it('menampilkan ringkasan baris, tujuan kembali, dan panel penegas', () => {
        render(dialog());

        expect(
            screen.getByText(
                'movement_correction.title {"number":"SY-070-000015-2026"}',
            ),
        ).toBeInTheDocument();

        const summary = screen.getByRole('group', {
            name: 'movement_correction.summary',
        });

        expect(summary).toHaveTextContent('Kursi Lipat');
        expect(summary).toHaveTextContent(
            'movement_history.transition {"from":"0102 · Aula","to":"0103 · Sakristi"}',
        );
        expect(summary).toHaveTextContent('Renovasi');
        expect(
            screen.getByText(
                'movement_correction.returns_to {"room":"0102 · Aula"}',
            ),
        ).toBeInTheDocument();
        expect(
            screen.getByText('movement_correction.notice.append_only'),
        ).toBeInTheDocument();
    });

    it('Alasan wajib: tombol terkunci sampai alasan dipilih', () => {
        render(dialog());

        const reason = screen.getByLabelText('movement_correction.reason');

        expect(reason).toBeRequired();
        expect(saveButton()).toBeDisabled();

        chooseReason('p1');
        expect(saveButton()).toBeEnabled();
    });

    it('mengirim alasan ke rute pembatalan baris itu', () => {
        render(dialog());
        chooseReason('p2');
        fireEvent.click(saveButton());

        expect(inertia.calls).toHaveLength(1);
        expect(inertia.calls[0].url).toBe(
            '/assets/a1/transfers/t1/cancellation',
        );
        expect(inertia.calls[0].payload).toEqual({
            master_transfer_reason_id: 'p2',
        });
    });

    it('ringkasan dibekukan walau prop baris berganti', () => {
        const { rerender } = render(dialog());

        rerender(
            dialog({
                row: row({
                    id: 't2',
                    from_room: '0999 · Baru',
                    reason: 'Lain',
                }),
            }),
        );
        chooseReason('p1');
        fireEvent.click(saveButton());

        expect(
            screen.getByRole('group', { name: 'movement_correction.summary' }),
        ).toHaveTextContent('0102 · Aula');
        expect(inertia.calls[0].url).toBe(
            '/assets/a1/transfers/t1/cancellation',
        );
    });

    it('tidak mengirim dua kali pada kiriman beruntun', () => {
        render(dialog());
        chooseReason('p1');
        const form = saveButton().closest('form') as HTMLFormElement;

        fireEvent.submit(form);
        fireEvent.submit(form);

        expect(inertia.calls).toHaveLength(1);
    });

    it('galat Alasan tampil di bawah kolomnya dengan aria-invalid', () => {
        inertia.errors = {
            master_transfer_reason_id: 'Alasan tidak aktif.',
        };
        render(dialog());

        const reason = screen.getByLabelText('movement_correction.reason');

        expect(reason).toHaveAttribute('aria-invalid', 'true');
        expect(reason.getAttribute('aria-describedby')).toContain(
            screen.getByText('Alasan tidak aktif.').id,
        );
        expect(screen.queryByRole('alert')).toBeNull();
    });

    it('galat server pada kolom transfer tampil di kotak form beralert', () => {
        inertia.errors = {
            transfer: 'Ruangan asal sudah tidak aktif.',
            audit_period_confirmed: 'Periode berjalan.',
        };
        render(dialog());

        const box = screen.getByRole('alert');

        expect(
            within(box).getByText('Ruangan asal sudah tidak aktif.'),
        ).toBeInTheDocument();
        expect(within(box).getByText('Periode berjalan.')).toBeInTheDocument();
        expect(
            screen.getByLabelText('movement_correction.reason'),
        ).not.toHaveAttribute('aria-invalid');
    });

    it('tombol terkunci saat processing', () => {
        inertia.processing = true;
        render(dialog());
        chooseReason('p1');

        expect(saveButton()).toBeDisabled();
        expect(saveButton()).toHaveTextContent('movement_correction.saving');
        expect(
            screen.getByRole('button', { name: 'movement_correction.cancel' }),
        ).toBeDisabled();
    });

    it('tanpa alasan aktif: keterangan dan tombol Tutup saja', () => {
        render(dialog({ options: { reasons: [] } }));

        expect(
            screen.getByText('movement_correction.no_reason'),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('button', { name: 'movement_correction.close' }),
        ).toBeInTheDocument();
        expect(
            screen.queryByRole('button', { name: 'movement_correction.save' }),
        ).toBeNull();
    });
});
