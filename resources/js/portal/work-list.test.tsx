import { render, screen, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import PortalWorkList from './pages/portal/work-list';

vi.mock('@inertiajs/react', async () =>
    (await import('@/tests/portal')).inertiaMock(),
);

const rows = [
    {
        asset_number: 'SY-ELK-000001-2026',
        name: 'Kipas',
        brand: 'Maspion',
        model: 'X1',
        room: 'R-01 · Aula',
        state: 'in_progress',
        is_unrepairable: false,
    },
    {
        asset_number: 'SY-ELK-000002-2026',
        name: 'Lampu',
        brand: null,
        model: null,
        room: 'R-02 · Gudang',
        state: 'in_progress',
        is_unrepairable: false,
    },
    {
        asset_number: 'SY#ELK/3',
        name: 'Proyektor',
        brand: null,
        model: null,
        room: 'R-01 · Aula',
        state: 'not_started',
        is_unrepairable: false,
    },
    {
        asset_number: 'SY-ELK-000004-2026',
        name: 'Speaker',
        brand: null,
        model: null,
        room: 'R-03 · Sakristi',
        state: 'finished',
        is_unrepairable: true,
    },
];

function renderList(overrides: Record<string, unknown> = {}) {
    return render(
        <PortalWorkList
            po_number="SY/PO/R/0001/2026"
            subject="Perbaikan kelistrikan"
            counts={{ total: 4, not_started: 1, in_progress: 2, finished: 1 }}
            items={rows}
            // Prop di luar kontrak (tidak boleh sampai ke DOM).
            {...({
                tenant_name: 'Paroki Rahasia',
                price: '999000.00',
            } as object)}
            {...overrides}
        />,
    );
}

describe('SCR-H02 daftar pekerjaan', () => {
    it('C10: tautan ke H04 hanya untuk baris berjalan atau selesai, dengan nomor di-encode', () => {
        renderList();

        const hrefs = screen
            .getAllByRole('link')
            .map((link) => link.getAttribute('href'))
            .filter((href) => href?.startsWith('/portal/aset/'));

        expect(hrefs).toEqual([
            '/portal/aset/SY-ELK-000001-2026',
            '/portal/aset/SY-ELK-000002-2026',
            '/portal/aset/SY-ELK-000004-2026',
        ]);
        expect(screen.getByText('SY#ELK/3')).toBeInTheDocument();
    });

    it('C10: label keadaan teks per baris, penanda URGENT hanya pada baris tak dapat diperbaiki', () => {
        renderList();

        const urgent = screen.getAllByText('«work_list.urgent»');
        expect(urgent).toHaveLength(1);
        expect(
            within(urgent[0].closest('li') as HTMLElement).getByText(
                'SY-ELK-000004-2026',
            ),
        ).toBeInTheDocument();
        expect(screen.getAllByText('«state.in_progress»')).toHaveLength(2);
        expect(screen.getAllByText('«state.not_started»')).toHaveLength(1);
        expect(screen.getAllByText('«state.finished»')).toHaveLength(1);
        expect(screen.getByText('Maspion · X1')).toBeInTheDocument();
    });

    it('C10: tidak memuat nama tenant, harga, atau id; kepala memuat nomor PO dan Perihal', () => {
        const { container } = renderList();

        expect(container.textContent).not.toContain('Paroki Rahasia');
        expect(container.textContent).not.toContain('999000');
        expect(container.textContent).toContain('SY/PO/R/0001/2026');
        expect(container.textContent).toContain('Perbaikan kelistrikan');
        expect(container.querySelectorAll('[data-tour]')).toHaveLength(0);
    });

    it('progres dari counts dan tautan Mulai Pengerjaan ke pindai, Kirim hasil ke H06', () => {
        renderList();

        expect(screen.getByText('PROGRES 1/4')).toBeInTheDocument();
        expect(
            screen.getByRole('link', { name: '«work_list.start_scan»' }),
        ).toHaveAttribute('href', '/portal/pindai');
        expect(
            screen.getByRole('link', { name: '«work_list.submit»' }),
        ).toHaveAttribute('href', '/portal/kirim');
    });

    it('petunjuk kosong hanya saat belum ada yang berjalan atau selesai', () => {
        const { unmount } = renderList();
        expect(screen.queryByText('«work_list.empty»')).toBeNull();
        unmount();

        renderList({
            counts: { total: 1, not_started: 1, in_progress: 0, finished: 0 },
            items: [rows[2]],
            subject: null,
        });

        expect(screen.getByText('«work_list.empty»')).toBeInTheDocument();
    });
});
