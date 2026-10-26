import { fireEvent, render, screen, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { MaintenanceHistoryTab } from './maintenance-history-tab';
import type { MaintenanceRecord } from './types';

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

// Dialog diuji sendiri; di sini cukup diketahui kapan ia dirender dan terbuka.
vi.mock('./maintenance-record-dialog', () => ({
    MaintenanceRecordDialog: ({ open }: { open: boolean }) => (
        <div data-testid="record-dialog" data-open={String(open)} />
    ),
}));

const asset = { id: 'a1', asset_number: 'SY-0102-001' };
const options = [{ id: 'w1', name: 'Servis AC' }];

const record = (
    overrides: Partial<MaintenanceRecord> = {},
): MaintenanceRecord => ({
    id: 'r1',
    maintenance_date: '2026-10-20',
    work_type_name: 'Servis AC',
    cost: '1250000.50',
    condition_note: 'Filter diganti.\nOli ditambah.',
    photo_before_url: '/assets/a1/maintenances/r1/photo/before',
    photo_after_url: '/assets/a1/maintenances/r1/photo/after',
    created_by_name: 'Budi Santoso',
    created_at: '2026-10-20T03:00:00+00:00',
    ...overrides,
});

const show = (
    props: Partial<Parameters<typeof MaintenanceHistoryTab>[0]> = {},
) =>
    render(
        <MaintenanceHistoryTab
            asset={asset}
            records={[]}
            canRecord
            lockedReason={null}
            options={options}
            schedule={null}
            {...props}
        />,
    );

const rows = (container: HTMLElement) =>
    Array.from(container.querySelectorAll<HTMLElement>('[data-record-id]'));

describe('MaintenanceHistoryTab: isi baris', () => {
    it('V1: menampilkan tanggal, Jenis Pekerjaan, biaya tepat, catatan utuh, tautan foto persis, dan pencatat', () => {
        const { container } = show({ records: [record()] });
        const [row] = rows(container);

        expect(row).toHaveTextContent('20 Oktober 2026');
        expect(row).toHaveTextContent('Servis AC');
        expect(row).toHaveTextContent('Rp 1.250.000,50');
        expect(row).toHaveTextContent('Filter diganti.');
        expect(row).toHaveTextContent('Oli ditambah.');
        expect(within(row).getByText(/Filter diganti/)).toHaveClass(
            'whitespace-pre-line',
            'break-words',
        );
        expect(
            Array.from(row.querySelectorAll('img')).map((img) =>
                img.getAttribute('src'),
            ),
        ).toEqual([
            '/assets/a1/maintenances/r1/photo/before',
            '/assets/a1/maintenances/r1/photo/after',
        ]);
        expect(row).toHaveTextContent('maintenance_record.row.recorded_by');
        expect(row).toHaveTextContent('"name":"Budi Santoso"');
        expect(row).toHaveTextContent('"time":"20 Oktober 2026 pukul 10.00"');
    });

    it('V2: urutan baris di DOM = urutan dari server (klien tidak mengurutkan)', () => {
        const { container } = show({
            records: [
                record({ id: 'r-mid', maintenance_date: '2026-03-01' }),
                record({ id: 'r-new', maintenance_date: '2026-09-01' }),
                record({ id: 'r-old', maintenance_date: '2026-01-01' }),
            ],
        });

        expect(rows(container).map((row) => row.dataset.recordId)).toEqual([
            'r-mid',
            'r-new',
            'r-old',
        ]);
    });

    it('V3: tanpa tombol ubah/hapus; satu-satunya tombol di baris adalah pemicu zoom foto', () => {
        const { container } = show({
            records: [
                record({ id: 'r1' }),
                record({
                    id: 'r2',
                    photo_before_url: null,
                    photo_after_url: null,
                }),
            ],
        });
        const [withPhotos, withoutPhotos] = rows(container);

        expect(within(withPhotos).getAllByRole('button')).toHaveLength(2);
        expect(within(withoutPhotos).queryAllByRole('button')).toHaveLength(0);
        expect(
            screen.queryByRole('button', { name: /edit|ubah|hapus|delete/i }),
        ).toBeNull();
    });

    it('V4: biaya dan pencatat null -> label biaya tidak dirender (bukan "—"), tanpa "oleh", Jenis Pekerjaan tetap tampil', () => {
        const { container } = show({
            records: [record({ cost: null, created_by_name: null })],
        });
        const [row] = rows(container);

        expect(screen.queryByText('maintenance_record.row.cost')).toBeNull();
        expect(row).not.toHaveTextContent('—');
        expect(row).not.toHaveTextContent('recorded_by');
        expect(row).toHaveTextContent('maintenance_record.row.recorded_at');
        expect(row).toHaveTextContent('Servis AC');
    });

    it('V5: foto parsial (hanya sesudah) -> satu pemicu "sesudah", tanpa gambar atau pemicu "sebelum"', () => {
        const { container } = show({
            records: [record({ photo_before_url: null })],
        });
        const [row] = rows(container);

        expect(row.querySelectorAll('img')).toHaveLength(1);
        expect(
            within(row).getAllByRole('button', {
                name: /open_photo_after/,
            }),
        ).toHaveLength(1);
        expect(
            within(row).queryByRole('button', { name: /open_photo_before/ }),
        ).toBeNull();
        expect(row).not.toHaveTextContent(
            'maintenance_record.row.photo_before',
        );
    });
});

describe('MaintenanceHistoryTab: keadaan kosong dan batas', () => {
    it('V6: kosong -> berwenang tidak terkunci memakai `empty`; baca-saja dan terkunci memakai `empty_readonly`', () => {
        const { unmount } = show();
        expect(
            screen.getByText('maintenance_record.empty'),
        ).toBeInTheDocument();
        unmount();

        const second = show({ canRecord: false, options: null });
        expect(
            screen.getByText('maintenance_record.empty_readonly'),
        ).toBeInTheDocument();
        expect(screen.queryByText('maintenance_record.empty')).toBeNull();
        second.unmount();

        show({ lockedReason: 'Aset sedang dipegang proses.' });
        expect(
            screen.getByText('maintenance_record.empty_readonly'),
        ).toBeInTheDocument();
        expect(screen.queryByText('maintenance_record.empty')).toBeNull();
    });

    it('B3: berwenang dan tidak terkunci tetapi tanpa Jenis Pekerjaan -> teks kosong tidak menyuruh memakai tombol nonaktif', () => {
        show({ options: [] });

        expect(
            screen.getByText('maintenance_record.empty_no_work_types'),
        ).toBeInTheDocument();
        expect(screen.queryByText('maintenance_record.empty')).toBeNull();
        expect(
            screen.queryByText('maintenance_record.empty_readonly'),
        ).toBeNull();
    });

    it('V10: tepat 50 baris menampilkan catatan batas; 49 tidak', () => {
        const fifty = Array.from({ length: 50 }, (_, index) =>
            record({ id: `r${index}` }),
        );
        const { unmount } = show({ records: fifty });
        expect(
            screen.getByText(/maintenance_record.limit_note/),
        ).toHaveTextContent('"count":50');
        unmount();

        show({ records: fifty.slice(0, 49) });
        expect(screen.queryByText(/maintenance_record.limit_note/)).toBeNull();
    });
});

describe('MaintenanceHistoryTab: tombol Catat Pemeliharaan', () => {
    const recordButton = () =>
        screen.getByRole('button', {
            name: 'maintenance_record.actions.record',
        });

    it('mengaktifkan dialog saat tombol diklik (berwenang, tidak terkunci)', () => {
        show();

        expect(screen.getByTestId('record-dialog')).toHaveAttribute(
            'data-open',
            'false',
        );
        fireEvent.click(recordButton());

        expect(screen.getByTestId('record-dialog')).toHaveAttribute(
            'data-open',
            'true',
        );
    });

    it('V7: terkunci -> panel alasan role=note, tombol aria-disabled + aria-describedby ke panel, klik tidak membuka dialog, riwayat tetap tampil', () => {
        const { container } = show({
            records: [record()],
            lockedReason: 'Aset sedang dipegang proses.',
        });
        const note = screen.getByRole('note');

        expect(note).toHaveTextContent('Aset sedang dipegang proses.');
        expect(recordButton()).toHaveAttribute('aria-disabled', 'true');
        expect(recordButton()).toHaveAttribute('aria-describedby', note.id);
        fireEvent.click(recordButton());

        expect(screen.queryByTestId('record-dialog')).toBeNull();
        expect(rows(container)).toHaveLength(1);
    });

    it('V8: tanpa can.record_maintenance tombol tidak dirender sama sekali', () => {
        show({ canRecord: false, options: null, records: [record()] });

        expect(
            screen.queryByRole('button', {
                name: 'maintenance_record.actions.record',
            }),
        ).toBeNull();
        expect(screen.queryByTestId('record-dialog')).toBeNull();
    });

    it('V9: tanpa Jenis Pekerjaan aktif -> tombol nonaktif beralasan `no_work_types`, dialog tidak dirender', () => {
        show({ options: [] });
        const reason = screen.getByText('maintenance_record.no_work_types');

        expect(recordButton()).toHaveAttribute('aria-disabled', 'true');
        expect(recordButton()).toHaveAttribute('aria-describedby', reason.id);
        fireEvent.click(recordButton());

        expect(screen.queryByTestId('record-dialog')).toBeNull();
    });
});
