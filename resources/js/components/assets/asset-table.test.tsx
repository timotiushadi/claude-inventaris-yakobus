import { fireEvent, render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { ReactNode } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { AssetTable } from '@/components/assets/asset-table';
import type { AssetRow } from '@/components/assets/asset-table';

vi.mock('@inertiajs/react', () => ({
    Link: ({
        href,
        children,
        ...props
    }: {
        href: string | { url: string };
        children: ReactNode;
    }) => (
        <a href={typeof href === 'string' ? href : href.url} {...props}>
            {children}
        </a>
    ),
}));

vi.mock('@/lib/translations', () => ({
    useTranslation:
        () =>
        (key: string, r: Record<string, string> = {}) =>
            key === 'photo_zoom.open_asset'
                ? `Perbesar foto ${r.name}`
                : key === 'photo_zoom.title'
                  ? `Foto Aset — ${r.code}`
                  : key,
}));

const row = (overrides: Partial<AssetRow> = {}): AssetRow => ({
    id: 'a1',
    asset_number: 'SY-001',
    name: 'Kursi',
    name_note: null,
    category: 'Perabot',
    room: 'Aula',
    division: 'Umum',
    status: {
        name: 'Aktif',
        dihitung_aset_aktif: true,
        wajib_diaudit: true,
        mengunci_transaksi: false,
    },
    is_on_loan: false,
    imported_without_photo: false,
    unit_type: 'single',
    book_value_accounting: null,
    photo_url: '/storage/a1.jpg',
    ...overrides,
});

const renderTable = (rows: AssetRow[], onToggle = vi.fn()) =>
    render(
        <AssetTable
            rows={rows}
            selectable
            selectedIds={[]}
            onToggle={onToggle}
            onTogglePage={() => {}}
            sort="number"
            dir="asc"
            onSort={() => {}}
        />,
    );

describe('AssetTable thumbnail', () => {
    it('klik thumbnail membuka zoom satu foto dan tombolnya bukan anak tautan', async () => {
        const user = userEvent.setup();
        const onToggle = vi.fn();
        renderTable([row()], onToggle);

        const [button] = screen.getAllByRole('button', {
            name: 'Perbesar foto Kursi',
        });
        expect(button.closest('a')).toBeNull();

        await user.click(button);

        const dialog = screen.getByRole('dialog');
        expect(
            within(dialog).getByText('Foto Aset — SY-001'),
        ).toBeInTheDocument();
        expect(within(dialog).queryByText(/dari/)).not.toBeInTheDocument();
        expect(onToggle).not.toHaveBeenCalled();
    });

    it('baris tanpa foto tidak punya tombol zoom', () => {
        renderTable([row({ photo_url: null })]);

        expect(
            screen.queryByRole('button', { name: /Perbesar foto/ }),
        ).not.toBeInTheDocument();
    });
});

describe('AssetTable chip peminjaman', () => {
    it('loan_overdue memberi chip varian terlambat di desktop dan ponsel', () => {
        const { container } = renderTable([
            row({ is_on_loan: true, loan_overdue: true }),
        ]);

        const chips = container.querySelectorAll(
            '[data-condition="on_loan"][data-variant="overdue"]',
        );
        // Tabel desktop dan kartu ponsel sama-sama merender penanda.
        expect(chips.length).toBe(2);
    });

    it('dipinjam yang belum terlambat memakai chip biasa', () => {
        const { container } = renderTable([row({ is_on_loan: true })]);

        expect(
            container.querySelectorAll('[data-condition="on_loan"]').length,
        ).toBe(2);
        expect(container.querySelector('[data-variant]')).toBeNull();
    });
});

describe('AssetTable kondisi Hibah (5.6a)', () => {
    it('menampilkan chip Dalam Proses Hibah dari conditions server, varian Tertahan bila held', () => {
        renderTable([
            row({
                id: 'g1',
                asset_number: 'SY-G1',
                conditions: { grant_in_process: true, held: false },
            }),
            row({
                id: 'g2',
                asset_number: 'SY-G2',
                conditions: { grant_in_process: true, held: true },
            }),
            row({
                id: 'g3',
                asset_number: 'SY-G3',
                conditions: { grant_in_process: false, held: false },
            }),
        ]);

        const desktop = document.querySelector('table') as HTMLElement;
        const chips = desktop.querySelectorAll(
            '[data-condition="grant_in_process"]',
        );
        expect(chips).toHaveLength(2);
        expect(chips[0]).not.toHaveAttribute('data-variant');
        expect(chips[1]).toHaveAttribute('data-variant', 'held');
    });

    it('tanpa conditions (atau hibah selesai) tidak ada chip hibah', () => {
        renderTable([row()]);

        expect(
            document.querySelector('[data-condition="grant_in_process"]'),
        ).toBeNull();
    });
});

describe('AssetTable sortable dan showRoom (daftar aset satu Ruangan, 5.7)', () => {
    it('tanpa prop baru perilaku C01 tetap: tombol urut dan kolom Ruangan ada', () => {
        renderTable([row()]);

        const desktop = document.querySelector('table') as HTMLElement;
        expect(
            within(desktop).getAllByRole('button', {
                name: /asset_list.sort_by/,
            }),
        ).toHaveLength(4);
        expect(
            within(desktop).getByText('asset_list.columns.room'),
        ).toBeInTheDocument();
        expect(within(desktop).getByText('Aula')).toBeInTheDocument();
    });

    it('sortable=false: judul kolom tetap ada tetapi tanpa tombol urut', () => {
        render(
            <AssetTable rows={[row()]} selectable={false} sortable={false} />,
        );

        const desktop = document.querySelector('table') as HTMLElement;
        expect(
            within(desktop).queryByRole('button', {
                name: /asset_list.sort_by/,
            }),
        ).not.toBeInTheDocument();
        expect(
            within(desktop).getByText('asset_list.columns.number'),
        ).toBeInTheDocument();
        expect(
            within(desktop).getByText('asset_list.columns.status'),
        ).toBeInTheDocument();
    });

    it('showRoom=false: kolom dan teks Ruangan hilang di tabel maupun kartu ponsel', () => {
        const { container } = render(
            <AssetTable rows={[row()]} selectable={false} showRoom={false} />,
        );

        expect(
            screen.queryByText('asset_list.columns.room'),
        ).not.toBeInTheDocument();
        expect(screen.queryByText('Aula')).not.toBeInTheDocument();
        expect(container.querySelectorAll('thead th')).toHaveLength(7);
    });
});

const cards = (container: HTMLElement) =>
    container.querySelector('ul') as HTMLElement;
const tableOf = (container: HTMLElement) =>
    container.querySelector('table') as HTMLElement;
const follows = (a: Node, b: Node) =>
    Boolean(a.compareDocumentPosition(b) & Node.DOCUMENT_POSITION_FOLLOWING);

describe('AssetTable kartu ponsel dua baris (polesan 192)', () => {
    it('A1 badge di baris 1; kedua chip IKON di baris 2; urutan nomor, nama, badge, chip, ruangan', () => {
        const { container } = renderTable([
            row({ imported_without_photo: true, is_on_loan: true }),
        ]);
        const ul = cards(container);
        const head = ul.querySelector(
            '[data-slot="asset-card-head"]',
        ) as HTMLElement;
        const meta = ul.querySelector(
            '[data-slot="asset-card-meta"]',
        ) as HTMLElement;

        const number = ul.querySelector('.font-mono') as HTMLElement;
        const name = within(ul).getByRole('link', { name: 'Kursi SY-001' });
        const badge = within(head).getByText('Aktif');
        const chips = meta.querySelectorAll('[data-condition]');
        const room = within(meta).getByText(/Aula/);

        expect(head.contains(badge)).toBe(true);
        expect(chips).toHaveLength(2);
        expect(head.querySelector('[data-condition]')).toBeNull();
        expect(follows(number, name)).toBe(true);
        expect(follows(name, badge)).toBe(true);
        expect(follows(badge, chips[0])).toBe(true);
        expect(follows(chips[1], room)).toBe(true);
    });

    it('A2 baris 2 memuat ruangan dan nilai (strip bila kosong); showRoom=false membuang ruangan', () => {
        const { container, rerender } = renderTable([
            row({ book_value_accounting: null }),
            row({ id: 'a2', book_value_accounting: '1500000' }),
        ]);
        const metas = cards(container).querySelectorAll(
            '[data-slot="asset-card-meta"]',
        );

        expect(metas[0]).toHaveTextContent('Aula · —');
        expect(metas[1]).toHaveTextContent(/Aula · Rp/);
        expect(metas[1]).toHaveTextContent('1.500.000');

        rerender(
            <AssetTable
                rows={[row({ book_value_accounting: '1500000' })]}
                selectable
                showRoom={false}
            />,
        );
        const meta = cards(container).querySelector(
            '[data-slot="asset-card-meta"]',
        ) as HTMLElement;
        expect(meta).not.toHaveTextContent('Aula');
        expect(meta).toHaveTextContent('1.500.000');
    });

    it('A3 tautan Detail Aset tunggal di NAMA, meluas ke seluruh baris; kontrol lain di atasnya', () => {
        const { container } = renderTable([row()]);
        const li = cards(container).querySelector('li') as HTMLElement;
        const tr = tableOf(container).querySelector('tbody tr') as HTMLElement;

        for (const holder of [li, tr]) {
            expect(holder.classList).toContain('relative');
            const links = holder.querySelectorAll('a[href="/assets/a1"]');
            expect(links).toHaveLength(1);
            expect(links[0]).toHaveTextContent('Kursi');
            expect(links[0].className).toContain('after:absolute');
            expect(links[0].className).toContain('after:inset-0');
            expect(holder.querySelectorAll('a')).toHaveLength(1);
        }

        expect(
            within(li).getByRole('checkbox').closest('label')?.classList,
        ).toContain('z-10');
        // Desktop: seluruh SEL centang dan SEL foto yang z-10 (S2), bukan hanya kontrolnya.
        expect(
            within(tr).getByRole('checkbox').closest('td')?.classList,
        ).toContain('z-10');
        expect(
            within(tr)
                .getByRole('button', { name: 'Perbesar foto Kursi' })
                .closest('td')?.classList,
        ).toContain('z-10');
        expect(within(tr).getByRole('checkbox').classList).not.toContain(
            'z-10',
        );
        expect(
            within(li).getByRole('checkbox').closest('label')?.classList,
        ).toContain('relative');
        expect(
            within(li).getByRole('button', { name: 'Perbesar foto Kursi' })
                .classList,
        ).toContain('z-10');
    });

    it('A4 kotak centang dan foto di kartu ponsel berdiri sendiri, di luar tautan', async () => {
        const user = userEvent.setup();
        const onToggle = vi.fn();
        const { container } = renderTable([row()], onToggle);
        const ul = cards(container);

        const checkbox = within(ul).getByRole('checkbox');
        expect(checkbox.closest('a')).toBeNull();
        fireEvent.click(checkbox);
        expect(onToggle).toHaveBeenCalledTimes(1);
        expect(onToggle).toHaveBeenCalledWith('a1');

        const photo = within(ul).getByRole('button', {
            name: 'Perbesar foto Kursi',
        });
        expect(photo.closest('a')).toBeNull();
        await user.click(photo);
        expect(screen.getByRole('dialog')).toBeInTheDocument();
        expect(onToggle).toHaveBeenCalledTimes(1);
    });

    it('A5 nama aksesibel tautan = nama aset + nomor aset (nama tidak unik, S3); nomor saja bukan tautan', () => {
        const { container } = renderTable([row()]);

        expect(
            within(tableOf(container)).getByRole('link', {
                name: 'Kursi SY-001',
            }),
        ).toHaveAttribute('href', '/assets/a1');
        expect(
            within(cards(container)).getByRole('link', {
                name: 'Kursi SY-001',
            }),
        ).toHaveAttribute('href', '/assets/a1');
        expect(screen.queryByRole('link', { name: 'SY-001' })).toBeNull();
        // Nomor sr-only di dalam tautan, bukan teks terlihat kedua.
        const sr = within(cards(container))
            .getByRole('link', { name: 'Kursi SY-001' })
            .querySelector('.sr-only');
        expect(sr).toHaveTextContent('SY-001');
    });

    it('A6 chip Kanal 2 berupa tombol IKON (compact), tanpa label terlihat, di desktop dan ponsel', () => {
        const { container } = renderTable([
            row({ imported_without_photo: true, is_on_loan: true }),
        ]);

        for (const holder of [tableOf(container), cards(container)]) {
            const chips = holder.querySelectorAll('[data-condition]');
            expect(chips).toHaveLength(2);
            for (const chip of Array.from(chips)) {
                expect(chip.tagName).toBe('BUTTON');
                expect(chip).toHaveAttribute('data-compact', 'true');
                expect(chip.querySelector('svg')).not.toBeNull();
                expect(chip.querySelector('.sr-only')?.textContent).not.toBe(
                    '',
                );
            }
        }
    });

    it('A7 desktop: badge dan chip ikon dalam SATU baris pembungkus (flex), bukan bertumpuk', () => {
        const { container } = renderTable([
            row({ imported_without_photo: true }),
        ]);
        const badge = tableOf(container).querySelector(
            '[data-group]',
        ) as HTMLElement;

        expect(badge.parentElement?.classList).toContain('flex');
        expect(badge.parentElement?.classList).not.toContain('grid');
        expect(
            badge.parentElement?.querySelector('[data-condition]'),
        ).not.toBeNull();
    });
});

describe('AssetTable tanpa luapan menyamping di ponsel (R2, 360-390px)', () => {
    it('R2a daftar dan kartu memakai kolom minmax(0,1fr) dan min-w-0 (akar luapan: kolom auto min-content)', () => {
        const { container } = renderTable([row()]);
        const ul = cards(container);
        const li = ul.querySelector('li') as HTMLElement;
        const head = ul.querySelector(
            '[data-slot="asset-card-head"]',
        ) as HTMLElement;
        const meta = ul.querySelector(
            '[data-slot="asset-card-meta"]',
        ) as HTMLElement;

        for (const element of [ul, li]) {
            expect(element.classList).toContain('grid-cols-1');
            expect(element.classList).toContain('min-w-0');
        }
        expect(head.classList).toContain('min-w-0');
        expect(meta.classList).toContain('min-w-0');
    });

    it('R2b nama panjang membungkus; blok teks boleh menyusut', () => {
        const { container } = renderTable([
            row({ name: 'Sibori kuningan berlapis emas Sakristi Kanan Altar' }),
        ]);
        const link = cards(container).querySelector('a') as HTMLElement;

        expect(link.classList).toContain('break-words');
        expect(link.parentElement?.classList).toContain('min-w-0');
        expect(link.parentElement?.classList).toContain('flex-1');
    });

    it('R2c badge panjang ("Dalam Proses Penghapusan") boleh membungkus dan menyusut, tidak nowrap/shrink-0', () => {
        const { container } = renderTable([
            row({
                status: {
                    name: 'Dalam Proses Penghapusan',
                    dihitung_aset_aktif: true,
                    wajib_diaudit: false,
                    mengunci_transaksi: true,
                },
            }),
        ]);
        const badge = cards(container).querySelector(
            '[data-group]',
        ) as HTMLElement;
        const holder = badge.parentElement as HTMLElement;

        expect(badge.classList).toContain('whitespace-normal');
        expect(badge.classList).toContain('max-w-full');
        expect(holder.classList).toContain('min-w-0');
        expect(holder.classList).toContain('shrink');
        expect(holder.classList).not.toContain('shrink-0');
        expect(holder.className).toContain('max-w-[45%]');
    });

    it('R2d tabel desktop tetap hanya dalam pembungkus hidden md:block (tidak tampil di ponsel)', () => {
        const { container } = renderTable([row()]);
        const wrapper = tableOf(container).closest('.hidden');

        expect(wrapper?.classList).toContain('md:block');
    });
});

describe('AssetTable kondisi Dalam PO Aktif (6.5b, V2)', () => {
    it('chip kompak hanya pada baris yang bertanda dari server', () => {
        renderTable([
            row({
                id: 'p1',
                asset_number: 'SY-P1',
                in_active_purchase_order: true,
            }),
            row({
                id: 'p2',
                asset_number: 'SY-P2',
                in_active_purchase_order: false,
            }),
            row({ id: 'p3', asset_number: 'SY-P3' }),
        ]);

        const desktop = document.querySelector('table') as HTMLElement;
        const chips = desktop.querySelectorAll(
            '[data-condition="in_active_purchase_order"]',
        );
        expect(chips).toHaveLength(1);
        expect(chips[0]).toHaveAttribute('data-compact', 'true');
        expect(chips[0].closest('tr')).toHaveTextContent('SY-P1');
    });
});
