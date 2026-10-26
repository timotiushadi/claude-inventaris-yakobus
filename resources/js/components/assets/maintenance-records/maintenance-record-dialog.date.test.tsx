import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { MaintenanceRecordDialog } from './maintenance-record-dialog';

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');

    return {
        useForm: (initial: Record<string, unknown>) => {
            const [data, setState] = React.useState(initial);

            return {
                data,
                setData: (key: string, value: unknown) =>
                    setState((current) => ({ ...current, [key]: value })),
                errors: {},
                processing: false,
                transform: vi.fn(),
                post: vi.fn(),
            };
        },
    };
});

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string) => key,
}));

vi.mock('@/lib/format', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/lib/format')>()),
    todayInWib: () => '2026-10-26',
}));

// DateField digantikan stub yang membuka props `min`/`max`/`value` ke DOM.
vi.mock('@/components/ui/date-field', () => ({
    DateField: (props: {
        id: string;
        min?: string;
        max?: string;
        value: string;
    }) => (
        <input
            id={props.id}
            data-testid="date-field"
            data-min={props.min}
            data-max={props.max}
            defaultValue={props.value}
        />
    ),
}));

describe('MaintenanceRecordDialog: tanggal', () => {
    it('V19: memakai DateField (bukan input type=date) dengan batas atas = hari ini WIB dan nilai awal hari ini', () => {
        render(
            <MaintenanceRecordDialog
                open
                onOpenChange={vi.fn()}
                asset={{ id: 'a1', asset_number: 'SY-0102-001' }}
                options={[{ id: 'w1', name: 'Servis AC' }]}
                schedule={null}
            />,
        );

        const field = screen.getByTestId('date-field');

        expect(field).toHaveAttribute('data-max', '2026-10-26');
        expect(field).toHaveAttribute('data-min', '2000-01-01');
        expect(field).toHaveValue('2026-10-26');
        expect(document.querySelector('input[type="date"]')).toBeNull();
    });
});
