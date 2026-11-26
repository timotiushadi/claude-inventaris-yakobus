import { cleanup, render, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { MaintenanceHistoryTab } from './maintenance-history-tab';
import type { MaintenanceRecord, MaintenanceVendorRecord } from './types';

/**
 * Checkpoint 6.11d (Q-G5 = A, Q-H4 = A, Q-H4b = A): baris pekerjaan vendor di tab Riwayat Pemeliharaan. Dibaca apa adanya dari
 * server (urutan, biaya, tautan); tanpa tombol; PO dibatalkan tanpa biaya berlabel; tanpa tautan bila nomor PO tidak dikirim.
 */
vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children }: { href: string; children: string }) => (
        <a data-inertia-link href={href}>
            {children}
        </a>
    ),
}));

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

vi.mock('./maintenance-record-dialog', () => ({
    MaintenanceRecordDialog: () => null,
}));

afterEach(() => cleanup());

const asset = { id: 'a1', asset_number: 'SY-0102-001' };

const internal = (
    overrides: Partial<MaintenanceRecord> = {},
): MaintenanceRecord => ({
    source: 'internal',
    id: 'r1',
    maintenance_date: '2026-10-20',
    work_type_name: 'Servis AC',
    cost: '100.00',
    condition_note: null,
    photo_before_url: null,
    photo_after_url: null,
    created_by_name: 'Budi',
    created_at: '2026-10-20T03:00:00+00:00',
    ...overrides,
});

const vendor = (
    overrides: Partial<MaintenanceVendorRecord> = {},
): MaintenanceVendorRecord => ({
    source: 'vendor',
    finished_on: '2026-10-25',
    started_at: '2026-10-24T03:00:00+00:00',
    finished_at: '2026-10-25T03:00:00+00:00',
    cost: '2500000.50',
    po_cancelled: false,
    po_number: 'SY/PO/R/0001/2026',
    po_url: '/purchase-orders/po1',
    is_unrepairable: false,
    work_note: 'Kompresor diganti.',
    ...overrides,
});

const show = (records: (MaintenanceRecord | MaintenanceVendorRecord)[]) =>
    render(
        <MaintenanceHistoryTab
            asset={asset}
            records={records}
            canRecord={false}
            lockedReason={null}
            options={null}
            schedule={null}
        />,
    );

describe('MaintenanceHistoryTab: baris vendor (6.11d)', () => {
    it('VX1: baris vendor berlabel "Vendor · nomor PO" dengan tautan ke Detail PO, biaya tepat dari string server, catatan, dan waktu selesai', () => {
        const { container } = show([vendor()]);
        const row = container.querySelector(
            '[data-vendor-record]',
        ) as HTMLElement;

        expect(row).toHaveTextContent('25 Oktober 2026');
        expect(row).toHaveTextContent(
            'maintenance_record.vendor.label {"po":"SY/PO/R/0001/2026"}',
        );
        expect(
            within(row).getByRole('link', { name: /vendor\.label/ }),
        ).toHaveAttribute('href', '/purchase-orders/po1');
        expect(row).toHaveTextContent('Rp 2.500.000,50');
        expect(row).toHaveTextContent(
            'maintenance_record.vendor.work_note {"note":"Kompresor diganti."}',
        );
    });

    it('VX2: baris vendor tidak punya tombol; hanya tautan PO', () => {
        const { container } = show([
            vendor(),
            vendor({ po_url: null, po_number: null }),
        ]);

        for (const row of container.querySelectorAll('[data-vendor-record]')) {
            expect(
                within(row as HTMLElement).queryAllByRole('button'),
            ).toHaveLength(0);
        }
    });

    it('VX3: tanpa nomor PO (bukan pemegang maintenance.view) labelnya polos dan tanpa tautan; biaya tetap tampil', () => {
        const { container } = show([vendor({ po_number: null, po_url: null })]);
        const row = container.querySelector(
            '[data-vendor-record]',
        ) as HTMLElement;

        expect(row).toHaveTextContent('maintenance_record.vendor.label_plain');
        // Tidak ada elemen <a> sama sekali (anchor tanpa href bukan role link, jadi periksa elemennya langsung).
        expect(row.querySelector('a')).toBeNull();
        expect(row).toHaveTextContent('Rp 2.500.000,50');
    });

    it('VX4: PO dibatalkan tampil tanpa biaya dan berlabel "PO dibatalkan" (Q-H4b)', () => {
        const { container } = show([
            vendor({ cost: null, po_cancelled: true }),
        ]);
        const row = container.querySelector(
            '[data-vendor-record]',
        ) as HTMLElement;

        expect(row).toHaveTextContent('maintenance_record.vendor.cancelled');
        expect(row).not.toHaveTextContent('maintenance_record.row.cost');
        expect(row).not.toHaveTextContent('Rp');
    });

    it('VX5: penanda tidak dapat diperbaiki hanya bila is_unrepairable, tanpa catatan URGENT', () => {
        const { container, unmount } = show([
            vendor({ is_unrepairable: true }),
        ]);
        expect(container).toHaveTextContent(
            'maintenance_record.vendor.unrepairable',
        );
        unmount();

        const again = show([vendor()]);
        expect(again.container).not.toHaveTextContent('unrepairable');
    });

    it('VX6: urutan dari server dipertahankan apa adanya (vendor di antara catatan internal)', () => {
        const { container } = show([
            internal({ id: 'new', maintenance_date: '2026-11-01' }),
            vendor(),
            internal({ id: 'old', maintenance_date: '2026-09-01' }),
        ]);

        const order = Array.from(
            container.querySelectorAll<HTMLElement>(
                '[data-record-id], [data-vendor-record]',
            ),
        ).map((element) => element.dataset.recordId ?? 'vendor');

        expect(order).toEqual(['new', 'vendor', 'old']);
    });

    it('VX7: dua baris vendor dengan finished_at sama dan nomor PO null tidak memicu peringatan key ganda', () => {
        const spy = vi.spyOn(console, 'error').mockImplementation(() => {});
        const same = { po_number: null, po_url: null };
        const { container } = show([
            vendor({ ...same, work_note: 'Pertama' }),
            vendor({ ...same, work_note: 'Kedua' }),
        ]);

        expect(container.querySelectorAll('[data-vendor-record]')).toHaveLength(
            2,
        );
        expect(
            spy.mock.calls.filter((call) => String(call[0]).includes('key')),
        ).toEqual([]);
        spy.mockRestore();
    });
});
