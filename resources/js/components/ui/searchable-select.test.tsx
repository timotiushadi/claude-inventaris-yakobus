import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useState } from 'react';
import { beforeAll, describe, expect, it, vi } from 'vitest';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { SearchableSelect } from '@/components/ui/searchable-select';

// DialogContent memakai useTranslation (tombol Tutup); cukup kunci apa adanya.
vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string) => key,
}));

const options = [
    { value: 'r1', label: '010-01 · Sakristi' },
    { value: 'r2', label: '010-02 · Ruang Rapat' },
    { value: 'r3', label: '020-01 · Gudang Utama' },
];

const texts = {
    searchPlaceholder: 'Cari ruangan...',
    allOption: 'Semua ruangan',
    empty: 'Ruangan tidak ditemukan.',
    emptyDetail: '0 ruangan',
    hint: (count: number) => `Gulir untuk ruangan lainnya (${count} ruangan)`,
    results: (count: number) => `${count} hasil`,
    selected: (room: string) => `Ruangan: ${room}`,
};

// Popper Radix membutuhkan ResizeObserver, yang tidak ada di jsdom.
beforeAll(() => {
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe() {}
            unobserve() {}
            disconnect() {}
        },
    );
});

function Harness({
    initial = '',
    onChange = () => {},
    items = options,
}: {
    initial?: string;
    onChange?: (value: string) => void;
    items?: typeof options;
}) {
    const [value, setValue] = useState(initial);

    return (
        <SearchableSelect
            label="Ruangan"
            value={value}
            options={items}
            texts={texts}
            onChange={(next) => {
                setValue(next);
                onChange(next);
            }}
        />
    );
}

const trigger = () => screen.getByRole('button', { name: /^Ruangan/, hidden: true });
const open = () => fireEvent.click(trigger());
const search = () => screen.getByRole('combobox');

describe('SearchableSelect', () => {
    it('menampilkan label saja bila kosong dan "label: pilihan" bila terpilih', () => {
        const { unmount } = render(<Harness />);

        expect(trigger()).toHaveTextContent(/^Ruangan$/);

        unmount();
        render(<Harness initial="r1" />);

        expect(trigger()).toHaveTextContent('Ruangan: 010-01 · Sakristi');
    });

    it('memfokuskan kotak cari saat panel dibuka dan mengisi atribut ARIA', () => {
        render(<Harness initial="r2" />);
        open();

        expect(search()).toHaveFocus();
        expect(search()).toHaveAttribute('aria-expanded', 'true');

        const listbox = screen.getByRole('listbox');

        expect(search()).toHaveAttribute('aria-controls', listbox.id);

        const selected = screen.getByRole('option', {
            name: '010-02 · Ruang Rapat',
        });

        expect(selected).toHaveAttribute('aria-selected', 'true');
        expect(
            screen.getByRole('option', { name: '010-01 · Sakristi' }),
        ).toHaveAttribute('aria-selected', 'false');
        // Sorotan awal ada pada opsi terpilih.
        expect(search()).toHaveAttribute('aria-activedescendant', selected.id);
        expect(
            screen.getByText('Gulir untuk ruangan lainnya (3 ruangan)'),
        ).toBeInTheDocument();
    });

    it('menyaring menurut kode dan nama tanpa peka huruf besar/kecil', () => {
        render(<Harness />);
        open();

        fireEvent.change(search(), { target: { value: '020' } });

        expect(screen.getAllByRole('option')).toHaveLength(1);
        expect(screen.getByText('1 hasil')).toBeInTheDocument();
        expect(
            screen.queryByRole('option', { name: 'Semua ruangan' }),
        ).not.toBeInTheDocument();

        fireEvent.change(search(), { target: { value: 'sAKRIS' } });

        expect(screen.getAllByRole('option')).toHaveLength(1);
        expect(
            screen.getByRole('option', { name: '010-01 · Sakristi' }),
        ).toBeInTheDocument();
    });

    it('menampilkan keadaan kosong beserta rinciannya', () => {
        render(<Harness />);
        open();

        fireEvent.change(search(), { target: { value: 'zzz' } });

        expect(screen.queryAllByRole('option')).toHaveLength(0);
        expect(screen.getByText('Ruangan tidak ditemukan.')).toBeInTheDocument();
        expect(screen.getByText('0 ruangan')).toBeInTheDocument();
    });

    it('menutup panel dan memanggil onChange saat opsi dipilih', () => {
        const onChange = vi.fn();
        render(<Harness onChange={onChange} />);
        open();

        fireEvent.click(
            screen.getByRole('option', { name: '010-02 · Ruang Rapat' }),
        );

        expect(onChange).toHaveBeenCalledWith('r2');
        expect(screen.queryByRole('listbox')).not.toBeInTheDocument();
        expect(trigger()).toHaveTextContent('Ruangan: 010-02 · Ruang Rapat');
    });

    it('"Semua ruangan" mengosongkan pilihan', () => {
        const onChange = vi.fn();
        render(<Harness initial="r1" onChange={onChange} />);
        open();

        fireEvent.click(screen.getByRole('option', { name: 'Semua ruangan' }));

        expect(onChange).toHaveBeenCalledWith('');
        expect(trigger()).toHaveTextContent(/^Ruangan$/);
    });

    it('bisa dioperasikan dengan panah dan Enter', () => {
        const onChange = vi.fn();
        render(<Harness onChange={onChange} />);

        fireEvent.keyDown(trigger(), { key: 'ArrowDown' });

        expect(search()).toHaveAttribute('aria-expanded', 'true');

        // Sorotan mulai di "Semua ruangan"; dua kali turun = opsi kedua.
        fireEvent.keyDown(search(), { key: 'ArrowDown' });
        fireEvent.keyDown(search(), { key: 'ArrowDown' });
        fireEvent.keyDown(search(), { key: 'ArrowUp' });
        fireEvent.keyDown(search(), { key: 'ArrowDown' });
        fireEvent.keyDown(search(), { key: 'Enter' });

        expect(onChange).toHaveBeenCalledWith('r2');
        expect(screen.queryByRole('listbox')).not.toBeInTheDocument();
    });

    it('Esc menutup panel dan mengembalikan fokus ke tombol', async () => {
        const onChange = vi.fn();
        render(<Harness onChange={onChange} />);
        open();

        fireEvent.keyDown(search(), { key: 'Escape' });

        expect(screen.queryByRole('listbox')).not.toBeInTheDocument();
        expect(onChange).not.toHaveBeenCalled();
        await waitFor(() => expect(trigger()).toHaveFocus());
    });
    it('aria-activedescendant ikut berpindah saat panah ditekan', () => {
        render(<Harness />);
        open();

        const optionIds = screen.getAllByRole('option').map((o) => o.id);

        // Sorotan awal di "Semua ruangan".
        expect(search()).toHaveAttribute('aria-activedescendant', optionIds[0]);

        fireEvent.keyDown(search(), { key: 'ArrowDown' });
        expect(search()).toHaveAttribute('aria-activedescendant', optionIds[1]);

        fireEvent.keyDown(search(), { key: 'ArrowDown' });
        expect(search()).toHaveAttribute('aria-activedescendant', optionIds[2]);

        fireEvent.keyDown(search(), { key: 'ArrowUp' });
        expect(search()).toHaveAttribute('aria-activedescendant', optionIds[1]);
    });

    it('Home dan End memindahkan sorotan ke ujung daftar', () => {
        render(<Harness />);
        open();

        const optionIds = screen.getAllByRole('option').map((o) => o.id);

        fireEvent.keyDown(search(), { key: 'End' });
        expect(search()).toHaveAttribute(
            'aria-activedescendant',
            optionIds[optionIds.length - 1],
        );

        fireEvent.keyDown(search(), { key: 'Home' });
        expect(search()).toHaveAttribute('aria-activedescendant', optionIds[0]);
    });

    it('Tab dan Shift+Tab menutup panel dan mengembalikan fokus ke tombol', async () => {
        const onChange = vi.fn();
        render(<Harness onChange={onChange} />);
        open();

        fireEvent.keyDown(search(), { key: 'Tab' });

        expect(screen.queryByRole('listbox')).not.toBeInTheDocument();
        // Mode modal: Radix mengembalikan fokus sesudah panel dilepas (async).
        await waitFor(() => expect(trigger()).toHaveFocus());
        expect(onChange).not.toHaveBeenCalled();

        open();
        expect(search()).toHaveFocus();

        fireEvent.keyDown(search(), { key: 'Tab', shiftKey: true });

        expect(screen.queryByRole('listbox')).not.toBeInTheDocument();
        await waitFor(() => expect(trigger()).toHaveFocus());
    });

    it('klik di luar panel menutupnya tanpa mengubah pilihan', async () => {
        const onChange = vi.fn();
        render(<Harness onChange={onChange} />);
        open();

        // Mode modal memberi body `pointer-events: none` selama panel terbuka.
        await userEvent
            .setup({ pointerEventsCheck: 0 })
            .click(document.body);

        await waitFor(() =>
            expect(screen.queryByRole('listbox')).not.toBeInTheDocument(),
        );
        expect(onChange).not.toHaveBeenCalled();
    });

    it('mencari per kata dan tak peka aksen', () => {
        render(
            <Harness
                items={[
                    ...options,
                    { value: 'r4', label: '030-01 · Café Paroki' },
                ]}
            />,
        );
        open();

        fireEvent.change(search(), { target: { value: '010-01 sakristi' } });

        expect(screen.getAllByRole('option')).toHaveLength(1);
        expect(
            screen.getByRole('option', { name: '010-01 · Sakristi' }),
        ).toBeInTheDocument();

        // Urutan kata bebas; semua kata harus cocok.
        fireEvent.change(search(), { target: { value: 'sakristi 010-02' } });
        expect(screen.queryAllByRole('option')).toHaveLength(0);

        fireEvent.change(search(), { target: { value: 'cafe' } });
        expect(
            screen.getByRole('option', { name: '030-01 · Café Paroki' }),
        ).toBeInTheDocument();

        fireEvent.change(search(), { target: { value: 'CAFÉ paroki' } });
        expect(screen.getAllByRole('option')).toHaveLength(1);
    });

    it('daftar panjang tetap bisa disaring dan dipilih', () => {
        const many = Array.from({ length: 300 }, (_, index) => ({
            value: `room-${index + 1}`,
            label: `${String(index + 1).padStart(3, '0')}-01 · Ruang ${index + 1}`,
        }));
        const onChange = vi.fn();
        render(<Harness items={many} onChange={onChange} />);
        open();

        // 300 opsi ditambah baris "Semua ruangan".
        expect(screen.getAllByRole('option')).toHaveLength(301);

        fireEvent.change(search(), { target: { value: 'ruang 250' } });

        expect(screen.getAllByRole('option')).toHaveLength(1);

        fireEvent.click(screen.getByRole('option'));

        expect(onChange).toHaveBeenCalledWith('room-250');
    });

    it('rincian bawah berupa area status dan panel punya nama aksesibel', () => {
        render(<Harness />);
        open();

        expect(screen.getByRole('status')).toHaveTextContent(
            'Gulir untuk ruangan lainnya (3 ruangan)',
        );
        expect(screen.getByRole('dialog', { name: 'Ruangan' })).toBeInTheDocument();
        expect(trigger()).not.toHaveAttribute('aria-haspopup', 'listbox');
    });

    it('daftar di dalam dialog modal tetap bisa digulir roda mouse (issue #194)', () => {
        const outside = document.createElement('div');
        document.body.appendChild(outside);

        try {
            render(
                <Dialog open>
                    <DialogContent>
                        <DialogTitle>Pindahkan</DialogTitle>
                        <DialogDescription>Uji gulir</DialogDescription>
                        <Harness />
                    </DialogContent>
                </Dialog>,
            );
            open();

            const wheel = () =>
                new WheelEvent('wheel', {
                    bubbles: true,
                    cancelable: true,
                    deltaY: 40,
                });

            // Kontrol positif: penguncian gulir dialog aktif, wheel di luar
            // dialog dan panel dibatalkan.
            const outsideEvent = wheel();
            outside.dispatchEvent(outsideEvent);
            expect(outsideEvent.defaultPrevented).toBe(true);

            // Daftar di panel (portal) tidak boleh dibatalkan: gulir diizinkan.
            // jsdom tanpa layout: jadikan daftar benar-benar dapat digulir
            // (seperti max-h-64 overflow-y-auto di peramban), kalau tidak
            // penguncian gulir membatalkan wheel karena "tidak ada yang bisa
            // digulir" dan hasilnya tidak mewakili peramban.
            const listbox = screen.getByRole('listbox');
            listbox.style.overflowY = 'auto';
            Object.defineProperty(listbox, 'scrollHeight', { value: 500 });
            Object.defineProperty(listbox, 'clientHeight', { value: 256 });

            const listEvent = wheel();
            listbox.dispatchEvent(listEvent);
            expect(listEvent.defaultPrevented).toBe(false);
        } finally {
            outside.remove();
        }
    });
});
