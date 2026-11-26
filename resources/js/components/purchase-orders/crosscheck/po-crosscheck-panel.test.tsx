import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { CrosscheckAssetRow, CrosscheckData } from '../types';
import { PoCrosscheckPanel } from './po-crosscheck-panel';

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
                progress: null,
                transform: () => {},
                post: () => {},
            };
        },
    };
});

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

afterEach(() => cleanup());

const row = (
    number: string,
    extra: Partial<CrosscheckAssetRow> = {},
): CrosscheckAssetRow => ({
    asset_number: number,
    name: `Aset ${number}`,
    state: 'finished',
    started_at: '2026-11-10T01:00:00+00:00',
    finished_at: '2026-11-10T03:00:00+00:00',
    photos_before: 2,
    photos_after: 3,
    work_note: null,
    is_unrepairable: false,
    urgent_note: null,
    ...extra,
});

const data = (extra: Partial<CrosscheckData> = {}): CrosscheckData => ({
    summary: {
        items_total: 2,
        finished_total: 2,
        in_progress: 0,
        not_started: 0,
        unrepairable_count: 0,
        incomplete: [],
        passes: true,
    },
    has_open_session: false,
    assets: [row('SY-001'), row('SY-002')],
    ...extra,
});

const order = {
    id: 'po1',
    po_number: 'SY/PO/R/0001/2026',
    revision: 7,
    status: 'dalam_pengerjaan',
    mitra: 'CV Teknik Jaya',
};

const panel = (
    crosscheck: CrosscheckData,
    canComplete = true,
    reason: string | null = null,
) => (
    <PoCrosscheckPanel
        order={order}
        assetCount={2}
        crosscheck={crosscheck}
        canComplete={canComplete}
        completeBlockedReason={reason}
    />
);

describe('PoCrosscheckPanel (SCR-G14)', () => {
    it('menampilkan angka dan putusan apa adanya dari server', () => {
        render(panel(data()));

        expect(
            screen.getByText('purchase_order.crosscheck.passes'),
        ).toBeInTheDocument();
        expect(
            screen.getByText(
                'purchase_order.crosscheck.finished {"done":2,"total":2}',
            ),
        ).toBeInTheDocument();
        expect(
            screen.queryByText(
                /crosscheck\.in_progress|crosscheck\.not_started/,
            ),
        ).toBeNull();
    });

    it('putusan TIDAK dihitung klien: summary.passes false tampil gagal walau semua baris selesai', () => {
        const crosscheck = data();
        crosscheck.summary.passes = false;
        render(panel(crosscheck));

        expect(
            screen.getByText('purchase_order.crosscheck.not_passes'),
        ).toBeInTheDocument();
        expect(
            screen.queryByText('purchase_order.crosscheck.passes'),
        ).toBeNull();
    });

    it('sesi terbuka, aset belum lengkap foto, dan aset URGENT tampil dengan catatan sebagai teks', () => {
        const crosscheck = data({
            has_open_session: true,
            assets: [
                row('SY-001', {
                    is_unrepairable: true,
                    urgent_note: '<b>rusak berat</b>',
                    work_note: '<i>catatan</i>',
                }),
                row('SY-002', { state: 'in_progress', finished_at: null }),
            ],
        });
        crosscheck.summary = {
            ...crosscheck.summary,
            in_progress: 1,
            unrepairable_count: 1,
            incomplete: ['SY-002'],
            passes: false,
        };
        render(panel(crosscheck));

        expect(
            screen.getByText('purchase_order.crosscheck.open_session'),
        ).toBeInTheDocument();
        expect(
            screen.getByText(
                'purchase_order.crosscheck.incomplete {"assets":"SY-002"}',
            ),
        ).toBeInTheDocument();
        expect(
            screen.getByText(
                'purchase_order.crosscheck.urgent_note {"note":"<b>rusak berat</b>"}',
            ),
        ).toBeInTheDocument();
        // Catatan vendor tetap TEKS: tidak ada elemen <b>/<i> hasil penguraian HTML.
        expect(document.querySelector('b, i')).toBeNull();
        expect(screen.getAllByText('<i>catatan</i>').length).toBeGreaterThan(0);
    });

    it('baris per aset: tabel dan kartu memuat jumlah foto sebelum/sesudah dan keadaan', () => {
        render(panel(data()));

        expect(
            screen.getAllByText(
                'purchase_order.crosscheck.photos {"before":2,"after":3}',
            ),
        ).toHaveLength(4);
        expect(
            screen.getAllByText('purchase_order.crosscheck.state.finished')
                .length,
        ).toBeGreaterThan(0);
    });

    it('Nyatakan Selesai aktif membuka dialog dengan revisi PO; tidak dirender bagi yang tak berhak', () => {
        const view = render(panel(data(), true, null));

        fireEvent.click(
            screen.getByRole('button', {
                name: 'purchase_order.complete.trigger',
            }),
        );
        expect(screen.getByRole('dialog')).toHaveTextContent(
            'purchase_order.complete.title',
        );
        view.unmount();

        render(panel(data(), false, null));
        expect(
            screen.queryByRole('button', {
                name: 'purchase_order.complete.trigger',
            }),
        ).toBeNull();
    });

    it('Nyatakan Selesai terhalang: aria-disabled, alasan terlihat sebagai deskripsi, klik tidak membuka dialog', () => {
        render(panel(data(), true, 'Alasan server uji.'));

        const button = screen.getByRole('button', {
            name: 'purchase_order.complete.trigger',
        });

        expect(button).toHaveAttribute('aria-disabled', 'true');
        expect(button).not.toHaveAttribute('disabled');
        expect(button).toHaveAccessibleDescription('Alasan server uji.');

        fireEvent.click(button);
        expect(screen.queryByRole('dialog')).toBeNull();
    });

    it('PO yang tidak lagi Dalam Pengerjaan menampilkan keterangan sudah Selesai', () => {
        render(
            <PoCrosscheckPanel
                order={{ ...order, status: 'selesai' }}
                assetCount={2}
                crosscheck={data()}
                canComplete={false}
                completeBlockedReason={null}
            />,
        );

        expect(
            screen.getByText('purchase_order.crosscheck.complete_done'),
        ).toBeInTheDocument();
    });
});
