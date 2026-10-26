import { act, fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { MaintenanceScheduleDialog } from './maintenance-schedule-dialog';
import type { MaintenanceSchedule } from './types';

// Keadaan useForm dikendalikan tes: galat datang dari server, dan data yang
// dikirim ditangkap lewat `transform` lalu `put` (beserta url dan opsinya).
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
                put: send('put'),
            };
        },
    };
});

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

const asset = { id: 'a1', asset_number: 'SY-0102-001' };

const schedule = (
    overrides: Partial<MaintenanceSchedule> = {},
): MaintenanceSchedule => ({
    is_active: true,
    interval_type: 'month',
    interval_value: 6,
    interval_basis: 'paid',
    last_maintained_at: '2026-04-30',
    next_due_at: '2026-10-31',
    ...overrides,
});

const show = (existing: MaintenanceSchedule | null = null) =>
    render(
        <MaintenanceScheduleDialog
            open
            onOpenChange={vi.fn()}
            asset={asset}
            schedule={existing}
        />,
    );

const save = () =>
    fireEvent.click(
        screen.getByRole('button', { name: 'maintenance_schedule.form.save' }),
    );

const type = (label: string, value: string) =>
    fireEvent.change(screen.getByLabelText(label), { target: { value } });

beforeEach(() => {
    inertia.errors = {};
    inertia.processing = false;
    inertia.transformer = null;
    inertia.calls = [];
});

describe('MaintenanceScheduleDialog: Buat', () => {
    it('mengirim payload persis lewat PUT, tanpa is_active', () => {
        show();
        type('maintenance_schedule.form.interval_value', '3');
        type('maintenance_schedule.form.next_due_at', '01/12/2026');
        save();

        expect(inertia.calls).toHaveLength(1);
        expect(inertia.calls[0].method).toBe('put');
        expect(inertia.calls[0].url).toBe('/assets/a1/maintenance-schedule');
        expect(inertia.calls[0].payload).toEqual({
            interval_type: 'month',
            interval_value: 3,
            interval_basis: 'due',
            next_due_at: '2026-12-01',
            last_maintained_at: null,
        });
    });

    it('"Sekali saja" tidak mengirim nilai dan basis', () => {
        show();
        type('maintenance_schedule.form.interval_type', 'once');
        type('maintenance_schedule.form.next_due_at', '01/12/2026');
        save();

        expect(inertia.calls[0].payload).toEqual({
            interval_type: 'once',
            next_due_at: '2026-12-01',
            last_maintained_at: null,
        });
        expect(
            screen.queryByLabelText('maintenance_schedule.form.interval_value'),
        ).toBeNull();
    });

    it('urutan tanggal yang salah tetap dikirim: klien tidak memvalidasi', () => {
        show();
        type('maintenance_schedule.form.next_due_at', '01/01/2026');
        type('maintenance_schedule.form.last_maintained_at', '01/06/2026');
        save();

        expect(inertia.calls).toHaveLength(1);
        expect(inertia.calls[0].payload).toMatchObject({
            next_due_at: '2026-01-01',
            last_maintained_at: '2026-06-01',
        });
    });

    it('kirim ganda dalam satu giliran hanya menghasilkan satu permintaan', () => {
        show();
        type('maintenance_schedule.form.next_due_at', '01/12/2026');
        const form = screen
            .getByRole('button', { name: 'maintenance_schedule.form.save' })
            .closest('form')!;

        // Satu `act`: React belum sempat merender ulang di antara keduanya, jadi
        // `busy` di penutup masih false dan hanya penjaga `useRef` yang menahan.
        act(() => {
            fireEvent.submit(form);
            fireEvent.submit(form);
        });

        expect(inertia.calls).toHaveLength(1);
    });
});

describe('MaintenanceScheduleDialog: Ubah', () => {
    it('mengosongkan tanggal terakhir dan mematikan Aktif: null dan is_active=false terkirim', () => {
        show(schedule());
        type('maintenance_schedule.form.last_maintained_at', '');
        fireEvent.click(
            screen.getByLabelText('maintenance_schedule.form.is_active'),
        );
        save();

        expect(inertia.calls[0].payload).toEqual({
            interval_type: 'month',
            interval_value: 6,
            interval_basis: 'paid',
            next_due_at: '2026-10-31',
            last_maintained_at: null,
            is_active: false,
        });
    });

    it('saklar Aktif hanya ada di mode Ubah, tidak di mode Buat', () => {
        const { unmount } = show();

        expect(
            screen.queryByLabelText('maintenance_schedule.form.is_active'),
        ).toBeNull();
        unmount();

        show(schedule());
        expect(
            screen.getByLabelText('maintenance_schedule.form.is_active'),
        ).toBeChecked();
    });
});

describe('MaintenanceScheduleDialog: galat server', () => {
    it('galat bidang di bawah isian bertanda aria-invalid; galat asset di kotak galat form', () => {
        inertia.errors = {
            next_due_at: 'Tenggat harus setelah tanggal terakhir.',
            asset: 'Aset sedang dipegang proses.',
        };
        show();

        const field = screen.getByLabelText(
            'maintenance_schedule.form.next_due_at',
        );

        expect(field).toHaveAttribute('aria-invalid', 'true');
        expect(
            screen.getByText('Tenggat harus setelah tanggal terakhir.'),
        ).toBeInTheDocument();
        expect(screen.getByRole('alert')).toHaveTextContent(
            'Aset sedang dipegang proses.',
        );
        expect(screen.getByRole('alert')).not.toHaveTextContent(
            'Tenggat harus setelah',
        );
    });
});
