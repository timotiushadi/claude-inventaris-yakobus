import { act, fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { ChildItemDialog } from './child-item-dialog';
import type { ChildItemA } from './types';

// Keadaan useForm dikendalikan tes: galat datang dari server, dan data yang
// dikirim ditangkap lewat `transform` lalu `post`/`patch` (beserta url dan opsinya).
const inertia = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
    processing: false,
    transformer: null as null | ((data: unknown) => unknown),
    calls: [] as {
        method: string;
        url: string;
        payload: Record<string, unknown>;
        options: Record<string, unknown>;
    }[],
}));

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');

    return {
        useForm: (initial: Record<string, unknown>) => {
            const [data, setState] = React.useState(initial);
            const send = (method: string) => (url: string, options: object) => {
                // Seperti Inertia: onStart dipanggil begitu permintaan berangkat.
                (options as { onStart?: () => void }).onStart?.();
                inertia.calls.push({
                    method,
                    url,
                    options: options as Record<string, unknown>,
                    payload: (inertia.transformer?.(data) ?? data) as Record<
                        string,
                        unknown
                    >,
                });
            };

            return {
                data,
                setData: (key: string, value: unknown) =>
                    setState((current) => ({ ...current, [key]: value })),
                errors: inertia.errors,
                processing: inertia.processing,
                transform: (callback: (data: unknown) => unknown) => {
                    inertia.transformer = callback;
                },
                post: send('post'),
                patch: send('patch'),
            };
        },
    };
});

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

const asset = { id: 'a1', asset_number: 'SY-0102-001' };

const item = (overrides: Partial<ChildItemA> = {}): ChildItemA => ({
    id: 'c1',
    name: 'STNK',
    is_active: true,
    interval_type: 'year',
    interval_value: 1,
    interval_basis: 'due',
    due_date: '2026-03-17',
    paid_date: null,
    next_due_date: null,
    active_due_date: '2026-03-17',
    due_state: 'normal',
    due_days: 100,
    can_edit_due_date: true,
    is_finished: false,
    last_cost: null,
    ...overrides,
});

const show = (child?: ChildItemA) =>
    render(
        <ChildItemDialog
            open
            onOpenChange={vi.fn()}
            asset={asset}
            item={child}
        />,
    );

const save = () =>
    fireEvent.click(
        screen.getByRole('button', { name: 'child_item.form.save' }),
    );

beforeEach(() => {
    inertia.errors = {};
    inertia.processing = false;
    inertia.transformer = null;
    inertia.calls = [];
});

describe('ChildItemDialog: Tambah', () => {
    it('mengirim payload lengkap tanpa type ke rute store', () => {
        show();
        fireEvent.change(screen.getByLabelText('child_item.form.name'), {
            target: { value: 'KIR' },
        });
        fireEvent.change(screen.getByLabelText('child_item.form.due_date'), {
            target: { value: '17/03/2026' },
        });
        save();

        expect(inertia.calls).toHaveLength(1);
        expect(inertia.calls[0].method).toBe('post');
        expect(inertia.calls[0].url).toBe('/assets/a1/child-items');
        expect(inertia.calls[0].payload).toEqual({
            name: 'KIR',
            interval_type: 'year',
            interval_value: 1,
            interval_basis: 'due',
            due_date: '2026-03-17',
        });
        expect(inertia.calls[0].payload).not.toHaveProperty('type');
        expect(inertia.calls[0].payload).not.toHaveProperty('is_active');
    });

    it('basis dipilih lewat radio asli dalam fieldset berlegenda', () => {
        show();
        fireEvent.click(screen.getByLabelText('child_item.basis.paid'));
        save();

        expect(
            screen.getByRole('group', { name: 'child_item.form.basis' }),
        ).toBeInTheDocument();
        expect(inertia.calls[0].payload.interval_basis).toBe('paid');
    });

    it('"Sekali saja" menyembunyikan nilai dan basis dan tidak mengirimnya', () => {
        show();
        fireEvent.change(
            screen.getByLabelText('child_item.form.interval_type'),
            { target: { value: 'once' } },
        );

        expect(
            screen.queryByLabelText('child_item.form.interval_value'),
        ).toBeNull();
        expect(screen.queryByLabelText('child_item.basis.due')).toBeNull();
        expect(
            screen.getByText('child_item.form.once_hint'),
        ).toBeInTheDocument();

        fireEvent.change(screen.getByLabelText('child_item.form.name'), {
            target: { value: 'Izin' },
        });
        save();

        expect(inertia.calls[0].payload).toEqual({
            name: 'Izin',
            interval_type: 'once',
            due_date: '',
        });
    });

    it('tidak punya kotak Aktif', () => {
        show();

        expect(screen.queryByLabelText('child_item.form.is_active')).toBeNull();
    });
});

describe('ChildItemDialog: Ubah', () => {
    it('memuat nilai tersimpan, punya kotak Aktif, dan mengirim PATCH', () => {
        show(item({ is_active: false }));

        expect(screen.getByLabelText('child_item.form.name')).toHaveValue(
            'STNK',
        );
        expect(
            screen.getByLabelText('child_item.form.is_active'),
        ).not.toBeChecked();

        fireEvent.click(screen.getByLabelText('child_item.form.is_active'));
        save();

        expect(inertia.calls[0].method).toBe('patch');
        expect(inertia.calls[0].url).toBe('/assets/a1/child-items/c1');
        expect(inertia.calls[0].payload).toMatchObject({
            is_active: true,
            due_date: '2026-03-17',
        });
        expect(
            screen.getByText('child_item.form.change_recalc_notice'),
        ).toBeInTheDocument();
    });

    it('tenggat terkunci setelah penuntasan: nonaktif, berpetunjuk, dan tidak dikirim', () => {
        show(item({ can_edit_due_date: false, paid_date: '2026-03-20' }));

        const due = screen.getByLabelText('child_item.form.due_date');

        expect(due).toBeDisabled();
        expect(due).toHaveAttribute(
            'aria-describedby',
            expect.stringContaining('due_date-hint'),
        );
        expect(
            screen.getByText('child_item.form.due_date_locked_hint'),
        ).toBeInTheDocument();

        save();

        expect(inertia.calls[0].payload).not.toHaveProperty('due_date');
    });
});

describe('ChildItemDialog: siklus kirim', () => {
    it('berhasil: onSuccess menutup dialog dan onFinish membuka kunci', () => {
        const onOpenChange = vi.fn();
        render(
            <ChildItemDialog open onOpenChange={onOpenChange} asset={asset} />,
        );
        fireEvent.change(screen.getByLabelText('child_item.form.name'), {
            target: { value: 'KIR' },
        });
        save();

        expect(
            screen.getByRole('button', { name: 'child_item.form.saving' }),
        ).toBeDisabled();

        act(() => {
            (inertia.calls[0].options.onSuccess as () => void)();
            (inertia.calls[0].options.onFinish as () => void)();
        });

        expect(onOpenChange).toHaveBeenCalledWith(false);
        expect(
            screen.getByRole('button', { name: 'child_item.form.save' }),
        ).toBeEnabled();
    });
});

describe('ChildItemDialog: galat', () => {
    it('galat per bidang terhubung lewat aria-describedby dan aria-invalid', () => {
        inertia.errors = { name: 'Nama wajib diisi.' };
        show();

        const input = screen.getByLabelText('child_item.form.name');
        const message = screen.getByText('Nama wajib diisi.');

        expect(input).toHaveAttribute('aria-invalid', 'true');
        expect(input.getAttribute('aria-describedby')).toContain(message.id);
        // Galat bidang tidak diumumkan di kotak form.
        expect(screen.queryByRole('alert')).toBeNull();
    });

    it('galat basis menempel pada fieldset, galat Aktif pada kotaknya', () => {
        inertia.errors = {
            interval_basis: 'Pilih basis.',
            is_active: 'Status tidak sah.',
        };
        show(item());

        const group = screen.getByRole('group', {
            name: 'child_item.form.basis',
        });

        expect(group.getAttribute('aria-describedby')).toContain(
            screen.getByText('Pilih basis.').id,
        );
        expect(
            screen
                .getByLabelText('child_item.form.is_active')
                .getAttribute('aria-describedby'),
        ).toContain(screen.getByText('Status tidak sah.').id);
    });

    it('galat tanpa bidang tampil di kotak Error tingkat form', () => {
        inertia.errors = { asset: 'Aset sedang dipegang proses resminya.' };
        show();

        expect(screen.getByRole('alert')).toHaveTextContent(
            'Aset sedang dipegang proses resminya.',
        );
    });
});
