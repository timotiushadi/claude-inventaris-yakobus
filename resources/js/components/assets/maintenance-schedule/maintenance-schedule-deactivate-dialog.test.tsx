import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { MaintenanceScheduleDeactivateDialog } from './maintenance-schedule-deactivate-dialog';
import type { MaintenanceSchedule } from './types';

const inertia = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
    transformer: null as null | ((data: unknown) => unknown),
    calls: [] as {
        url: string;
        payload: Record<string, unknown>;
    }[],
}));

vi.mock('@inertiajs/react', () => ({
    useForm: () => ({
        data: {},
        errors: inertia.errors,
        processing: false,
        transform: (callback: (data: unknown) => unknown) => {
            inertia.transformer = callback;
        },
        put: (url: string, options: { onStart?: () => void }) => {
            options.onStart?.();
            inertia.calls.push({
                url,
                payload: (inertia.transformer?.({}) ?? {}) as Record<
                    string,
                    unknown
                >,
            });
        },
    }),
}));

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

const show = (existing: MaintenanceSchedule, onOpenChange = vi.fn()) =>
    render(
        <MaintenanceScheduleDeactivateDialog
            open
            onOpenChange={onOpenChange}
            asset={asset}
            schedule={existing}
        />,
    );

beforeEach(() => {
    inertia.errors = {};
    inertia.transformer = null;
    inertia.calls = [];
});

describe('MaintenanceScheduleDeactivateDialog', () => {
    it('mengirim definisi tersimpan apa adanya ditambah is_active=false', () => {
        show(schedule());
        fireEvent.click(
            screen.getByRole('button', {
                name: 'maintenance_schedule.deactivate.confirm',
            }),
        );

        expect(inertia.calls).toHaveLength(1);
        expect(inertia.calls[0].url).toBe('/assets/a1/maintenance-schedule');
        expect(inertia.calls[0].payload).toEqual({
            interval_type: 'month',
            interval_value: 6,
            interval_basis: 'paid',
            next_due_at: '2026-10-31',
            last_maintained_at: '2026-04-30',
            is_active: false,
        });
    });

    it('"sekali saja" tanpa nilai dan basis', () => {
        show(
            schedule({
                interval_type: 'once',
                interval_value: null,
                interval_basis: null,
                last_maintained_at: null,
            }),
        );
        fireEvent.click(
            screen.getByRole('button', {
                name: 'maintenance_schedule.deactivate.confirm',
            }),
        );

        expect(inertia.calls[0].payload).toEqual({
            interval_type: 'once',
            next_due_at: '2026-10-31',
            last_maintained_at: null,
            is_active: false,
        });
    });

    it('Batal menutup tanpa memanggil server', () => {
        const onOpenChange = vi.fn();

        show(schedule(), onOpenChange);
        fireEvent.click(
            screen.getByRole('button', {
                name: 'maintenance_schedule.deactivate.cancel',
            }),
        );

        expect(inertia.calls).toHaveLength(0);
        expect(onOpenChange).toHaveBeenCalledWith(false);
    });

    it('galat server tampil di kotak galat form', () => {
        inertia.errors = { asset: 'Gagal menonaktifkan.' };
        show(schedule());

        expect(screen.getByRole('alert')).toHaveTextContent(
            'Gagal menonaktifkan.',
        );
    });
});
