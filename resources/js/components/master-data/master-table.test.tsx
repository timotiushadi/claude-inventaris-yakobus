import { fireEvent, render, screen, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import type { MasterTableColumn } from '@/components/master-data/master-table';
import { MasterTable } from '@/components/master-data/master-table';

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ props: { translations: {} } }),
}));

type Unit = { id: string; name: string; usage: number };

const rows: Unit[] = [
    { id: 'a', name: 'Unit', usage: 212 },
    { id: 'b', name: 'Set', usage: 34 },
    { id: 'c', name: 'Buah', usage: 9 },
];

const columns: MasterTableColumn<Unit>[] = [
    {
        key: 'name',
        header: 'Nama Satuan',
        cell: (row) => row.name,
        sortValue: (row) => row.name,
    },
    {
        key: 'usage',
        header: 'Jml. Pemakaian',
        cell: (row) => row.usage,
        sortValue: (row) => row.usage,
    },
];

function renderTable(onDiscard?: (ids: string[]) => void, data: Unit[] = rows) {
    return render(
        <MasterTable
            rows={data}
            columns={columns}
            searchText={(row) => row.name}
            searchPlaceholder="Cari satuan..."
            rowLabel={(row) => row.name}
            onDiscard={onDiscard}
        />,
    );
}

const names = () =>
    screen
        .getAllByRole('row')
        .slice(1)
        .map((row) => within(row).getAllByRole('cell').at(-2)?.textContent);

/**
 * Checkpoint 3.1 -- tabel master baku (pola Figma Grup L). Teks tampil
 * sebagai kunci karena kantong terjemahan kosong di test.
 */
describe('MasterTable', () => {
    it('menyaring baris lewat pencarian tanpa membedakan huruf besar', () => {
        renderTable();

        fireEvent.change(screen.getByRole('searchbox'), {
            target: { value: 'se' },
        });

        expect(names()).toEqual(['Set']);
    });

    it('mengurutkan naik, turun, lalu kembali ke urutan asal', () => {
        renderTable();
        const [byName, byUsage] = screen.getAllByRole('button', {
            name: /master_data\.table\.sort_by/,
        });

        fireEvent.click(byUsage);
        expect(names()).toEqual(['Buah', 'Set', 'Unit']);

        fireEvent.click(byUsage);
        expect(names()).toEqual(['Unit', 'Set', 'Buah']);

        fireEvent.click(byUsage);
        expect(names()).toEqual(['Unit', 'Set', 'Buah']);

        fireEvent.click(byName);
        expect(names()).toEqual(['Buah', 'Set', 'Unit']);
    });

    it('pilih semua hanya menyentuh baris yang tampil, dan bar hapus menyerahkan id terpilih sesudah dikonfirmasi', () => {
        const onDiscard = vi.fn();
        renderTable(onDiscard);

        fireEvent.change(screen.getByRole('searchbox'), {
            target: { value: 'u' },
        });
        fireEvent.click(
            screen.getByRole('checkbox', {
                name: 'master_data.table.select_all',
            }),
        );

        expect(screen.getByRole('status')).toHaveTextContent(
            'master_data.table.selected',
        );

        fireEvent.click(
            screen.getByRole('button', { name: 'master_data.table.discard' }),
        );
        fireEvent.click(
            within(screen.getByRole('alertdialog')).getByRole('button', {
                name: 'master_data.table.discard',
            }),
        );

        expect(onDiscard).toHaveBeenCalledWith(['a', 'c']);
        expect(screen.queryByRole('status')).toBeNull();
    });

    it('tanpa izin membuang, kotak centang dan bar hapus tidak dirender', () => {
        renderTable();

        expect(screen.queryAllByRole('checkbox')).toHaveLength(0);
    });

    it('membedakan tabel kosong dari hasil pencarian kosong', () => {
        const { unmount } = renderTable(undefined, []);
        expect(screen.getByText('master_data.table.empty')).toBeInTheDocument();
        unmount();

        renderTable();
        fireEvent.change(screen.getByRole('searchbox'), {
            target: { value: 'zzz' },
        });
        expect(
            screen.getByText('master_data.table.no_results'),
        ).toBeInTheDocument();
    });
});
