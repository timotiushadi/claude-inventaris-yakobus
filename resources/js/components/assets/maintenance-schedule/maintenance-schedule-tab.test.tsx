import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { MaintenanceScheduleTab } from './maintenance-schedule-tab';
import type { MaintenanceSchedule } from './types';

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

// Dialog diuji sendiri; di sini cukup diketahui kapan ia dirender dan terbuka.
vi.mock('./maintenance-schedule-dialog', () => ({
    MaintenanceScheduleDialog: ({
        open,
        schedule,
    }: {
        open: boolean;
        schedule: MaintenanceSchedule | null;
    }) => (
        <div
            data-testid="schedule-dialog"
            data-open={String(open)}
            data-mode={schedule ? 'edit' : 'create'}
        />
    ),
}));
vi.mock('./maintenance-schedule-deactivate-dialog', () => ({
    MaintenanceScheduleDeactivateDialog: () => (
        <div data-testid="deactivate-dialog" />
    ),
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

const show = (
    props: Partial<Parameters<typeof MaintenanceScheduleTab>[0]> = {},
) =>
    render(
        <MaintenanceScheduleTab
            asset={asset}
            schedule={null}
            hint={{ category_needs_schedule: false }}
            canManage
            lockedReason={null}
            {...props}
        />,
    );

describe('MaintenanceScheduleTab: keadaan kosong', () => {
    it('berwenang: teks kosong dan tombol Buat aktif, tanpa placeholder lama', () => {
        show();

        const create = screen.getByRole('button', {
            name: 'maintenance_schedule.actions.create',
        });

        expect(
            screen.getByText('maintenance_schedule.empty'),
        ).toBeInTheDocument();
        expect(create).not.toHaveAttribute('aria-disabled', 'true');
        expect(
            screen.queryByText('asset_detail.placeholder.schedule'),
        ).toBeNull();
    });

    it('tanpa wewenang: tanpa tombol apa pun, teks hanya-baca', () => {
        show({ canManage: false });

        expect(screen.queryAllByRole('button')).toHaveLength(0);
        expect(
            screen.getByText('maintenance_schedule.empty_readonly'),
        ).toBeInTheDocument();
    });

    it('petunjuk null walau canManage true: tombol tidak dirender', () => {
        show({ hint: null, canManage: true });

        expect(screen.queryAllByRole('button')).toHaveLength(0);
    });
});

describe('MaintenanceScheduleTab: jadwal tampil', () => {
    it('menampilkan tanggal terformat, interval, basis, status, dan tombol Ubah', () => {
        show({ schedule: schedule() });

        expect(screen.getByText('30 April 2026')).toBeInTheDocument();
        expect(screen.getByText('31 Oktober 2026')).toBeInTheDocument();
        expect(
            screen.getByText('maintenance_schedule.interval.month {"count":6}'),
        ).toBeInTheDocument();
        expect(
            screen.getByText('maintenance_schedule.basis.paid'),
        ).toBeInTheDocument();
        expect(
            screen.getByText('maintenance_schedule.state.active'),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('button', {
                name: 'maintenance_schedule.actions.edit',
            }),
        ).toBeInTheDocument();
    });

    it('tanggal pemeliharaan terakhir kosong tampil strip', () => {
        show({ schedule: schedule({ last_maintained_at: null }) });

        expect(screen.getByText('—', { selector: 'dd' })).toBeInTheDocument();
    });

    it('"sekali saja": basis strip dan tanpa angka interval', () => {
        show({
            schedule: schedule({
                interval_type: 'once',
                interval_value: null,
                interval_basis: null,
            }),
        });

        expect(
            screen.getByText('maintenance_schedule.interval.once {"count":""}'),
        ).toBeInTheDocument();
        expect(screen.getByText('—', { selector: 'dd' })).toBeInTheDocument();
    });

    it('V4: penanda tenggat dibaca dari due_state server di samping tenggat berikutnya', () => {
        const { container } = show({
            schedule: schedule({
                due_state: 'overdue',
                days_overdue: 4,
                days_remaining: null,
            }),
        });

        expect(
            container.querySelector('[data-marker="overdue"]'),
        ).not.toBeNull();
        expect(
            screen.getByText('child_item.marker.overdue {"days":4}'),
        ).toBeInTheDocument();
    });

    it('V4: jadwal nonaktif sekali-saja (tenggat null) -> tenggat strip dan penanda Nonaktif', () => {
        const { container } = show({
            schedule: schedule({
                is_active: false,
                interval_type: 'once',
                interval_value: null,
                interval_basis: null,
                next_due_at: null,
                last_maintained_at: '2026-10-20',
                due_state: 'none',
                days_remaining: null,
                days_overdue: null,
            }),
        });

        expect(
            container.querySelector('[data-marker="inactive"]'),
        ).not.toBeNull();
        expect(
            screen.getByText('child_item.marker.inactive'),
        ).toBeInTheDocument();
        expect(
            screen.getByText('—', { selector: 'dd span span' }),
        ).toBeInTheDocument();
    });

    it('V4: tanpa due_state dari server tidak ada penanda (klien tidak menebak)', () => {
        const { container } = show({
            schedule: schedule({ next_due_at: '2020-01-01' }),
        });

        expect(container.querySelector('[data-marker]')).toBeNull();
    });

    it('V20: jadwal sekali-saja yang selesai (nonaktif, tenggat null) -> tenggat strip, Ubah ada, Nonaktifkan tidak ada', () => {
        show({
            schedule: schedule({
                is_active: false,
                interval_type: 'once',
                interval_value: null,
                interval_basis: null,
                next_due_at: null,
                last_maintained_at: '2026-10-20',
            }),
        });

        // Tenggat dan basis sama-sama strip; tanggal terakhir terformat.
        expect(
            screen.getAllByText('—', { selector: 'dd, dd span span' }),
        ).toHaveLength(2);
        expect(screen.getByText('20 Oktober 2026')).toBeInTheDocument();
        expect(
            screen.getByText('maintenance_schedule.state.inactive'),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('button', {
                name: 'maintenance_schedule.actions.edit',
            }),
        ).toBeInTheDocument();
        expect(
            screen.queryByRole('button', {
                name: 'maintenance_schedule.actions.deactivate',
            }),
        ).toBeNull();
    });

    it('tenggat yang sudah lewat tanpa due_state dari server tidak diberi penanda (klien tidak menghitung)', () => {
        const { container } = show({
            schedule: schedule({ next_due_at: '2020-01-01' }),
        });

        expect(screen.getByText('1 Januari 2020')).toBeInTheDocument();
        expect(screen.queryByText(/marker|overdue|lewat/i)).toBeNull();
        expect(container.querySelector('[data-state],[data-due]')).toBeNull();
    });
});

describe('MaintenanceScheduleTab: penanda kategori butuh jadwal', () => {
    const need = { category_needs_schedule: true };

    it('butuh jadwal dan jadwal belum ada: warning lunak', () => {
        show({ hint: need, schedule: null });

        expect(document.querySelector('[data-hint]')!).toHaveAttribute(
            'data-hint',
            'missing',
        );
    });

    it('butuh jadwal dan jadwal aktif: panel netral, bukan warning', () => {
        show({ hint: need, schedule: schedule() });

        const note = document.querySelector('[data-hint]')!;

        expect(note).toHaveAttribute('data-hint', 'present');
        expect(note).toHaveTextContent(
            'maintenance_schedule.category_hint.present',
        );
        expect(document.querySelector('[data-hint="missing"]')).toBeNull();
    });

    it('butuh jadwal dan jadwal nonaktif: warning lunak', () => {
        show({ hint: need, schedule: schedule({ is_active: false }) });

        expect(document.querySelector('[data-hint]')!).toHaveAttribute(
            'data-hint',
            'missing',
        );
    });

    it('kategori tidak butuh jadwal: tanpa penanda', () => {
        show({ hint: { category_needs_schedule: false }, schedule: null });

        expect(document.querySelector('[data-hint]')).toBeNull();
    });
});

describe('MaintenanceScheduleTab: aset terkunci proses', () => {
    it('jadwal aktif: catatan beralasan dari server, Ubah nonaktif beralasan, Nonaktifkan tetap aktif', () => {
        show({ schedule: schedule(), lockedReason: 'alasan-server' });

        const note = screen.getByRole('note');
        const edit = screen.getByRole('button', {
            name: 'maintenance_schedule.actions.edit',
        });

        expect(note).toHaveTextContent('alasan-server');
        expect(edit).toHaveAttribute('aria-disabled', 'true');
        expect(edit).toHaveAttribute('aria-describedby', note.id);

        fireEvent.click(edit);
        expect(screen.queryByTestId('schedule-dialog')).toBeNull();

        const deactivate = screen.getByRole('button', {
            name: 'maintenance_schedule.actions.deactivate',
        });

        expect(deactivate).not.toHaveAttribute('aria-disabled', 'true');
        expect(deactivate).not.toBeDisabled();

        fireEvent.click(deactivate);
        expect(screen.getByTestId('deactivate-dialog')).toBeInTheDocument();
    });

    it('klik pada Ubah yang terkunci tidak meninggalkan dialog terbuka setelah kunci lepas', () => {
        const props = {
            asset,
            schedule: schedule(),
            hint: { category_needs_schedule: false },
            canManage: true,
        };
        const { rerender } = render(
            <MaintenanceScheduleTab {...props} lockedReason="alasan-server" />,
        );

        fireEvent.click(
            screen.getByRole('button', {
                name: 'maintenance_schedule.actions.edit',
            }),
        );
        rerender(<MaintenanceScheduleTab {...props} lockedReason={null} />);

        // Dialog kini terpasang, tetapi klik saat terkunci tidak boleh membukanya.
        expect(screen.getByTestId('schedule-dialog')).toHaveAttribute(
            'data-open',
            'false',
        );
    });

    it('jadwal nonaktif: tidak ada tombol Nonaktifkan', () => {
        show({
            schedule: schedule({ is_active: false }),
            lockedReason: 'alasan-server',
        });

        expect(
            screen.queryByRole('button', {
                name: 'maintenance_schedule.actions.deactivate',
            }),
        ).toBeNull();
        expect(
            screen.getByRole('button', {
                name: 'maintenance_schedule.actions.edit',
            }),
        ).toHaveAttribute('aria-disabled', 'true');
    });

    it('belum ada jadwal: Buat nonaktif beralasan dan tidak ada Nonaktifkan', () => {
        show({ schedule: null, lockedReason: 'alasan-server' });

        const create = screen.getByRole('button', {
            name: 'maintenance_schedule.actions.create',
        });

        expect(create).toHaveAttribute('aria-disabled', 'true');
        expect(
            screen.queryByRole('button', {
                name: 'maintenance_schedule.actions.deactivate',
            }),
        ).toBeNull();
    });
});

describe('MaintenanceScheduleTab: membuka dialog', () => {
    it('Ubah membuka dialog dalam mode ubah, Buat dalam mode buat', () => {
        const { unmount } = show({ schedule: schedule() });

        fireEvent.click(
            screen.getByRole('button', {
                name: 'maintenance_schedule.actions.edit',
            }),
        );
        expect(screen.getByTestId('schedule-dialog')).toHaveAttribute(
            'data-open',
            'true',
        );
        expect(screen.getByTestId('schedule-dialog')).toHaveAttribute(
            'data-mode',
            'edit',
        );
        unmount();

        show({ schedule: null });
        fireEvent.click(
            screen.getByRole('button', {
                name: 'maintenance_schedule.actions.create',
            }),
        );
        expect(screen.getByTestId('schedule-dialog')).toHaveAttribute(
            'data-open',
            'true',
        );
        expect(screen.getByTestId('schedule-dialog')).toHaveAttribute(
            'data-mode',
            'create',
        );
    });
});
