import { fireEvent, render, screen, within } from '@testing-library/react';
import type { AnchorHTMLAttributes, ReactNode } from 'react';
import { afterEach, beforeAll, describe, expect, it, vi } from 'vitest';
import {
    desktopActionClass,
    headerControlClass,
} from '@/components/assets/asset-menu';
import type { GrantBlock, GrantConditions } from '@/components/grants/types';
import type { CurrentLoan } from '@/components/loans/types';
import AssetsShow from './show';

// Link tiruan meneruskan ...rest (role, aria-*, kelas) dari DropdownMenuItem asChild.
vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({
        href,
        children,
        ...rest
    }: {
        href: string | { url: string };
        children: ReactNode;
    } & Omit<AnchorHTMLAttributes<HTMLAnchorElement>, 'href'>) => (
        <a href={typeof href === 'string' ? href : href.url} {...rest}>
            {children}
        </a>
    ),
    Form: ({
        children,
        action,
        method,
    }: {
        children: (state: unknown) => ReactNode;
        action?: string;
        method?: string;
    }) => (
        <form action={action} method={method}>
            {children({ errors: {}, processing: false })}
        </form>
    ),
    useForm: (initial: Record<string, unknown>) => ({
        data: initial,
        setData: () => {},
        errors: {},
        processing: false,
        post: () => {},
    }),
}));

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

vi.mock('@/components/ui/searchable-select', () => ({
    SearchableSelect: () => null,
}));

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

// jsdom tidak punya matchMedia; tanpanya hook lebar layar menganggap desktop.
afterEach(() => {
    vi.stubGlobal('matchMedia', undefined);
});

/** Lebar layar: `matchMedia` menjawab query shell (`max-width`) sesuai cabang. */
const viewport = (mobile: boolean) =>
    vi.stubGlobal('matchMedia', (query: string) => ({
        matches: mobile && query.includes('max-width'),
        media: query,
        addEventListener: () => {},
        removeEventListener: () => {},
    }));

const flags = { dihitung_aset_aktif: true, wajib_diaudit: true };

const baseAsset = {
    id: 'a1',
    asset_number: 'SY-030-000012-2025',
    name: 'Kursi Lipat',
    name_note: null,
    location_id: 'loc-1',
    brand: null,
    model_type: null,
    serial_number: null,
    category: '01 · Furnitur',
    main_location: null,
    room: '0102 · Aula',
    division: 'Liturgi',
    unit_type: 'benda_sendiri',
    status: { name: 'Baik', ...flags, mengunci_transaksi: false },
    is_on_loan: false,
    imported_without_photo: false,
    photo_url: null,
    photos: [],
    acquired: null,
    acquisition_source: 'pembelian',
    invoice_number: null,
    has_invoice: false,
    purchase_date: null,
    purchase_price: null,
    other_costs: null,
    acquisition_value: null,
    book_value_accounting: null,
    book_value_tax: null,
    useful_life_years: null,
    tax_group: null,
    custom_fields: [],
    created_at: null,
};

const running: CurrentLoan = {
    id: 'l1',
    borrower: { name: 'OMK', institution: 'Paroki SY', internal_tenant: null },
    loan_date: '2026-10-01',
    planned_return_date: '2026-10-05',
    note: null,
    state: 'overdue',
    days_overdue: 6,
    days_remaining: null,
};

const grantBlock: GrantBlock = {
    status: 'diajukan',
    ba_status: 'draft',
    to_tenant_code: 'JP',
    transfer_id: 't1',
    href: '/grants/t1',
};

type Extra = {
    asset?: Partial<typeof baseAsset>;
    currentLoan?: CurrentLoan | null;
    lendBlockedReason?: string | null;
    moveBlockedReason?: string | null;
    changeBlockedReason?: string | null;
    loanOptions?: { borrowers: [] } | null;
    conditions?: GrantConditions;
    grant?: GrantBlock | null;
    can?: Partial<{
        change_status: boolean;
        print_sticker: boolean;
        edit: boolean;
        move: boolean;
        lend: boolean;
        return_loan: boolean;
        grant: boolean;
    }>;
};

const renderShow = (extra: Extra = {}) =>
    render(
        <AssetsShow
            asset={{ ...baseAsset, ...extra.asset }}
            status_history={[]}
            tabs={['summary']}
            changeable_statuses={[
                {
                    id: 's-rr',
                    name: 'Rusak Ringan',
                    ...flags,
                    mengunci_transaksi: false,
                },
            ]}
            change_status_blocked_reason={extra.changeBlockedReason ?? null}
            child_items_a={[]}
            child_item_settlements={[]}
            child_items_locked_reason={null}
            child_items_b={[]}
            child_item_status_history={[]}
            piece_count={{
                unit_type: 'benda_sendiri',
                counted_parent: true,
                pieces: 1,
            }}
            child_item_b_options={null}
            move_blocked_reason={extra.moveBlockedReason ?? null}
            transfer_options={{ rooms: [], reasons: [] }}
            transfers={[]}
            current_loan={extra.currentLoan ?? null}
            lend_blocked_reason={extra.lendBlockedReason ?? null}
            loan_options={
                extra.loanOptions === undefined
                    ? { borrowers: [] }
                    : extra.loanOptions
            }
            loans={[]}
            conditions={extra.conditions}
            grant={extra.grant ?? null}
            can={{
                change_status: true,
                manage_child_items: false,
                print_sticker: true,
                edit: true,
                move: true,
                lend: true,
                return_loan: true,
                grant: true,
                ...extra.can,
            }}
        />,
    );

const before = (first: Node, second: Node) =>
    Boolean(
        first.compareDocumentPosition(second) &
        Node.DOCUMENT_POSITION_FOLLOWING,
    );

describe('Detail Aset: susunan header (L1 sampai L3)', () => {
    it('L1: tautan Kembali, lalu chip berlabel penuh, lalu foto, nomor, nama', () => {
        viewport(true);
        renderShow({
            asset: { imported_without_photo: true },
            currentLoan: running,
            conditions: { grant_in_process: true, held: true },
        });

        const back = screen.getByRole('link', { name: 'asset_detail.back' });
        // Baris chip = saudara tepat setelah tautan Kembali (chip di panel peminjaman tidak dihitung).
        const chips = Array.from(
            (back.nextElementSibling as HTMLElement).querySelectorAll(
                '[data-condition]',
            ),
        );
        const photo = screen.getByText('asset_detail.no_photo');
        const number = screen.getByText('SY-030-000012-2025');
        const heading = screen.getByRole('heading', { level: 1 });

        expect(
            chips.map((chip) => chip.getAttribute('data-condition')),
        ).toEqual(['on_loan', 'grant_in_process', 'imported_without_photo']);

        for (const chip of chips) {
            expect(chip).not.toHaveAttribute('data-compact');
            expect(before(back, chip)).toBe(true);
            expect(before(chip, photo)).toBe(true);
        }

        expect(before(photo, number)).toBe(true);
        expect(before(number, heading)).toBe(true);
    });

    it('L2: tanpa kondisi tidak ada wadah chip kosong', () => {
        viewport(true);
        renderShow();

        const back = screen.getByRole('link', { name: 'asset_detail.back' });

        expect(document.querySelector('[data-condition]')).toBeNull();
        // Saudara berikutnya tautan Kembali langsung baris foto + identitas.
        expect(back.nextElementSibling).toContainElement(
            screen.getByRole('heading', { level: 1 }),
        );
    });

    it('L3: chip tidak satu induk dengan badge status', () => {
        viewport(true);
        renderShow({ currentLoan: running });

        const chip = document.querySelector('[data-condition]') as HTMLElement;
        const badge = document.querySelector('[data-group]') as HTMLElement;

        expect(chip.parentElement).not.toBe(badge.parentElement);
    });
});

describe('Detail Aset: nomor aset tidak terpotong (L4)', () => {
    const noClipping = (number: HTMLElement) => {
        expect(number.className).toMatch(/\bbreak-all\b/);
        expect(number.className).toMatch(/\bfont-mono\b/);

        for (
            let node: HTMLElement | null = number;
            node && node !== document.body;
            node = node.parentElement
        ) {
            expect(node.className).not.toMatch(
                /\btruncate\b|whitespace-nowrap|overflow-hidden|text-ellipsis/,
            );
        }
    };

    it('L4a desktop: nomor break-all, kolom identitas min-w-0 flex-1, dan tanpa tombol di wadah foto + identitas', () => {
        viewport(false);
        renderShow();

        const number = screen.getByText('SY-030-000012-2025');

        noClipping(number);

        const identity = number.parentElement as HTMLElement;

        expect(identity.className).toMatch(/\bmin-w-0\b/);
        expect(identity.className).toMatch(/\bflex-1\b/);
        // Catatan: pemeriksaan "tanpa button" bergantung pada data uji TANPA foto
        // (ZoomablePhoto adalah tombol).
        expect(
            (identity.parentElement as HTMLElement).querySelector('button'),
        ).toBeNull();
    });

    it('L4b ponsel (amandemen G-191): kolom identitas grid min-w-0, kolom nomor minmax(0,1fr) dan kolom tombol auto; nomor terpotong elipsis tetapi teks penuh ada di DOM dan title', () => {
        viewport(true);
        renderShow();

        const number = screen.getByText('SY-030-000012-2025');

        // Nomor sendiri sengaja truncate; tidak ada leluhur yang memotong.
        expect(number.className).toMatch(/\btruncate\b/);
        expect(number.className).toMatch(/\bfont-mono\b/);
        expect(number.className).not.toMatch(/\bbreak-all\b/);

        for (
            let node = number.parentElement;
            node && node !== document.body;
            node = node.parentElement
        ) {
            expect(node.className).not.toMatch(
                /\btruncate\b|whitespace-nowrap|overflow-hidden|text-ellipsis/,
            );
        }

        const identity = number.parentElement as HTMLElement;

        expect(identity.className).toMatch(/\bgrid\b/);
        expect(identity.className).toMatch(/\bmin-w-0\b/);
        expect(identity.className).toMatch(/\bflex-1\b/);
        expect(identity.className).toContain('grid-cols-[minmax(0,1fr)_auto]');
    });
});

describe('Detail Aset: ponsel (L5 sampai L7, M4)', () => {
    it('L5: Pindahkan dan Aksi berada di kolom identitas; Pindahkan satu baris dengan nomor, badge satu baris dengan Aksi, nama di antaranya', () => {
        viewport(true);
        renderShow();

        const identity = screen.getByText('SY-030-000012-2025')
            .parentElement as HTMLElement;
        const number = screen.getByText('SY-030-000012-2025');
        const move = screen.getByRole('button', {
            name: 'asset_transfer.trigger',
        });
        const heading = screen.getByRole('heading', { level: 1 });
        const badge = document.querySelector('[data-group]') as HTMLElement;
        const actions = screen.getByRole('button', {
            name: 'asset_detail.actions.trigger',
        });

        for (const node of [move, heading, badge, actions]) {
            expect(identity).toContainElement(node);
        }

        // Urutan DOM = urutan fokus: nomor, Pindahkan, nama, badge, Aksi.
        expect(before(number, move)).toBe(true);
        expect(before(move, heading)).toBe(true);
        expect(before(heading, badge)).toBe(true);
        expect(before(badge, actions)).toBe(true);

        // Satu baris grid: dua sel pertama (nomor + Pindahkan) dan dua sel terakhir (badge + Aksi).
        const cells = Array.from(identity.children);
        const cellOf = (node: HTMLElement) =>
            cells.findIndex((cell) => cell.contains(node));

        expect(cellOf(move)).toBe(cellOf(number) + 1);
        expect(cellOf(actions)).toBe(cellOf(badge) + 1);
        expect(cellOf(heading)).toBe(cellOf(move) + 1);
        expect(heading.className).toMatch(/\bcol-span-full\b/);
        expect(actions).toHaveAttribute('aria-haspopup', 'menu');
        expect(actions).not.toHaveAttribute('data-group');
    });

    it('L5b: tanpa tombol Ubah Status terpisah di ponsel; Ubah Status hanya butir pertama menu Aksi', async () => {
        viewport(true);
        renderShow();

        expect(
            screen.queryByRole('button', {
                name: 'asset_status_change.trigger',
            }),
        ).toBeNull();

        fireEvent.keyDown(
            screen.getByRole('button', {
                name: 'asset_detail.actions.trigger',
            }),
            { key: 'Enter' },
        );

        const menu = await screen.findByRole('menu');

        expect(within(menu).getAllByRole('menuitem')[0]).toHaveTextContent(
            'asset_status_change.trigger',
        );
    });

    it('L5c: tanpa wewenang ubah status, butir tidak ada di menu', async () => {
        viewport(true);
        renderShow({ can: { change_status: false } });

        fireEvent.keyDown(
            screen.getByRole('button', {
                name: 'asset_detail.actions.trigger',
            }),
            { key: 'Enter' },
        );

        const menu = await screen.findByRole('menu');

        expect(
            within(menu).queryByRole('menuitem', {
                name: 'asset_status_change.trigger',
            }),
        ).toBeNull();
    });

    it('L6: Pindahkan terlihat tanpa membuka menu dan berada di luar menu', () => {
        viewport(true);
        renderShow();

        expect(screen.queryByRole('menu')).toBeNull();
        expect(
            screen.getByRole('button', { name: 'asset_transfer.trigger' }),
        ).toBeVisible();
    });

    it('L7: panel peminjaman (dengan Kembalikan) dan panel hibah terlihat tanpa membuka menu', () => {
        viewport(true);
        renderShow({
            currentLoan: running,
            grant: grantBlock,
            conditions: { grant_in_process: true, held: false },
        });

        expect(screen.queryByRole('menu')).toBeNull();
        expect(
            screen.getByRole('region', { name: 'asset_loan.current.title' }),
        ).toBeVisible();
        expect(
            screen.getByRole('button', { name: 'asset_loan.return_trigger' }),
        ).toBeVisible();
        expect(
            screen.getByRole('region', {
                name: 'asset_detail.grant.panel.title',
            }),
        ).toBeVisible();
    });

    it('menu Aksi tanpa butir pinjam bila ada peminjaman berjalan, dan tanpa Hibahkan bila ada hibah', async () => {
        viewport(true);
        renderShow({
            currentLoan: running,
            grant: grantBlock,
            conditions: { grant_in_process: true, held: false },
        });

        fireEvent.keyDown(
            screen.getByRole('button', {
                name: 'asset_detail.actions.trigger',
            }),
            { key: 'Enter' },
        );

        const menu = await screen.findByRole('menu');

        expect(
            within(menu)
                .getAllByRole('menuitem')
                .map((item) => item.textContent),
        ).toEqual([
            'asset_status_change.trigger',
            'asset_detail.edit',
            'asset_detail.print_sticker',
        ]);
    });

    it('M4: keadaan macet (dipinjam tanpa baris terbuka): Pinjamkan nonaktif beralasan, tanpa Kembalikan, chip tampil', async () => {
        viewport(true);
        const reason = 'Aset ini sudah tercatat sedang dipinjam.';

        renderShow({
            asset: { is_on_loan: true },
            lendBlockedReason: reason,
            loanOptions: null,
        });

        expect(
            screen.queryByRole('button', { name: 'asset_loan.return_trigger' }),
        ).toBeNull();
        expect(
            document.querySelector('[data-condition="on_loan"]'),
        ).not.toBeNull();

        fireEvent.keyDown(
            screen.getByRole('button', {
                name: 'asset_detail.actions.trigger',
            }),
            { key: 'Enter' },
        );

        const item = await screen.findByRole('menuitem', {
            name: 'asset_loan.trigger',
        });

        expect(item).toHaveAttribute('aria-disabled', 'true');
        expect(item).toHaveAccessibleDescription(reason);
        expect(
            screen.queryByRole('button', { name: 'asset_loan.return_trigger' }),
        ).toBeNull();
        expect(screen.queryByRole('menuitem', { name: /return/ })).toBeNull();
    });
});

describe('Detail Aset: kontrol header ponsel dan tablet (H1 sampai H4, G-191)', () => {
    const blocked = 'Aset sedang dipinjamkan.';

    it('H1: satu Pindahkan, satu Aksi, satu badge; urutan DOM nomor, Pindahkan, alasan, nama, badge, Aksi', () => {
        viewport(true);
        renderShow({ moveBlockedReason: blocked });

        expect(
            screen.getAllByRole('button', { name: 'asset_transfer.trigger' }),
        ).toHaveLength(1);
        expect(
            screen.getAllByRole('button', {
                name: 'asset_detail.actions.trigger',
            }),
        ).toHaveLength(1);
        expect(document.querySelectorAll('[data-group]')).toHaveLength(1);

        const number = screen.getByText('SY-030-000012-2025');
        const move = screen.getByRole('button', {
            name: 'asset_transfer.trigger',
        });
        const reason = screen.getByText(blocked);
        const heading = screen.getByRole('heading', { level: 1 });
        const badge = document.querySelector('[data-group]') as HTMLElement;
        const actions = screen.getByRole('button', {
            name: 'asset_detail.actions.trigger',
        });

        expect(before(number, move)).toBe(true);
        expect(before(move, reason)).toBe(true);
        expect(before(reason, heading)).toBe(true);
        expect(before(heading, badge)).toBe(true);
        expect(before(badge, actions)).toBe(true);
    });

    it('H2: alasan terhalang diacu aria-describedby Pindahkan, selebar grid, dan bukan keturunan pembungkus ber-max-w lama', () => {
        viewport(true);
        renderShow({ moveBlockedReason: blocked });

        const move = screen.getByRole('button', {
            name: 'asset_transfer.trigger',
        });
        const reason = screen.getByText(blocked);

        expect(move).toHaveAttribute('aria-describedby', reason.id);
        expect(reason.className).toMatch(/\bcol-span-full\b/);

        for (
            let node = reason.parentElement;
            node && node !== document.body;
            node = node.parentElement
        ) {
            expect(node.className).not.toMatch(/\bmax-w-64\b/);
        }
    });

    it('H3: elemen nomor ber-title nomor lengkap dan teks lengkap tetap di DOM', () => {
        viewport(true);
        renderShow();

        const number = screen.getByText('SY-030-000012-2025');

        expect(number).toHaveAttribute('title', 'SY-030-000012-2025');
        expect(number.textContent).toBe('SY-030-000012-2025');
    });

    it('H4: Pindahkan, Aksi, dan badge memakai headerControlClass yang sama', () => {
        viewport(true);
        renderShow();

        const tokens = headerControlClass.split(/\s+/);
        const move = screen.getByRole('button', {
            name: 'asset_transfer.trigger',
        });
        const actions = screen.getByRole('button', {
            name: 'asset_detail.actions.trigger',
        });
        const badge = document.querySelector('[data-group]') as HTMLElement;

        expect(tokens.length).toBeGreaterThan(0);

        for (const token of tokens) {
            expect(move.classList).toContain(token);
            expect(actions.classList).toContain(token);
            expect(badge.classList).toContain(token);
        }

        // Badge boleh membungkus teks panjang tetapi tidak jadi tombol.
        expect(badge.classList).toContain('whitespace-normal');
        // Badge bukan kontrol: bukan tombol atau tautan, tanpa kursor tunjuk.
        expect(['A', 'BUTTON']).not.toContain(badge.tagName);
        expect(badge.className).not.toMatch(/cursor-pointer/);
    });

    it('tablet: kolom ketiga auto dan Aksi di baris 1 kolom 3 (md); urutan DOM tetap', () => {
        viewport(true);
        renderShow();

        const number = screen.getByText('SY-030-000012-2025');
        const identity = number.parentElement as HTMLElement;
        const actions = screen.getByRole('button', {
            name: 'asset_detail.actions.trigger',
        });

        expect(identity.className).toContain(
            'md:grid-cols-[minmax(0,1fr)_auto_auto]',
        );
        expect((actions.parentElement as HTMLElement).className).toMatch(
            /\bmd:col-start-3\b[\s\S]*\bmd:row-start-1\b|\bmd:row-start-1\b[\s\S]*\bmd:col-start-3\b/,
        );
    });
});

describe('Detail Aset: cabang desktop dan ponsel (L8)', () => {
    it('desktop: tombol lebar tetap ada, tanpa menu Aksi, dan dialog hanya satu instance', () => {
        viewport(false);
        renderShow({ grant: null });

        expect(
            screen.getByRole('button', { name: 'asset_status_change.trigger' }),
        ).toBeVisible();
        expect(
            screen.getByRole('button', { name: 'asset_loan.trigger' }),
        ).toBeVisible();
        expect(
            screen.getByRole('link', { name: 'asset_detail.grant.trigger' }),
        ).toBeVisible();
        expect(
            screen.getByRole('link', { name: 'asset_detail.edit' }),
        ).toBeVisible();
        expect(
            screen.getByRole('link', { name: 'asset_detail.print_sticker' }),
        ).toBeVisible();
        expect(
            screen.queryByRole('button', {
                name: 'asset_detail.actions.trigger',
            }),
        ).toBeNull();

        fireEvent.click(
            screen.getByRole('button', { name: 'asset_status_change.trigger' }),
        );

        expect(screen.getAllByRole('dialog')).toHaveLength(1);
        expect(screen.getAllByText(/^asset_status_change\.title/)).toHaveLength(
            1,
        );
    });

    it('ponsel: tanpa tombol dan tautan lama di luar menu', () => {
        viewport(true);
        renderShow();

        expect(
            screen.queryByRole('button', {
                name: 'asset_status_change.trigger',
            }),
        ).toBeNull();
        expect(
            screen.queryByRole('button', { name: 'asset_loan.trigger' }),
        ).toBeNull();
        expect(
            screen.queryByRole('link', { name: 'asset_detail.grant.trigger' }),
        ).toBeNull();
        expect(
            screen.queryByRole('link', { name: 'asset_detail.edit' }),
        ).toBeNull();
        expect(
            screen.queryByRole('link', { name: 'asset_detail.print_sticker' }),
        ).toBeNull();
        expect(
            screen.getByRole('button', {
                name: 'asset_detail.actions.trigger',
            }),
        ).toBeVisible();
    });
});

describe('Detail Aset: kluster aksi header desktop (D1 sampai D6, #196)', () => {
    const moveBlocked = 'Aset sedang dipinjamkan.';
    const lendBlocked = 'Aset terkunci transaksi.';
    const changeBlocked = 'Status dikunci proses.';

    const actionButtons = () => [
        screen.getByRole('button', { name: 'asset_status_change.trigger' }),
        screen.getByRole('button', { name: 'asset_transfer.trigger' }),
        screen.getByRole('button', { name: 'asset_loan.trigger' }),
        screen.getByRole('link', { name: 'asset_detail.grant.trigger' }),
        screen.getByRole('link', { name: 'asset_detail.edit' }),
        screen.getByRole('link', { name: 'asset_detail.print_sticker' }),
    ];

    it('D1: semua aksi dalam SATU kluster rata kanan yang bukan anak blok identitas, urutan DOM identitas lalu aksi', () => {
        viewport(false);
        renderShow({ grant: null });

        const buttons = actionButtons();
        const cluster = buttons[0].closest(
            '[data-testid="asset-action-cluster"]',
        ) as HTMLElement;

        expect(cluster).not.toBeNull();

        for (const button of buttons) {
            expect(button.closest('[data-testid="asset-action-cluster"]')).toBe(
                cluster,
            );
        }

        expect(cluster.className).toMatch(/\bjustify-end\b/);
        expect(cluster.className).toMatch(/\bflex-wrap\b/);

        const number = screen.getByText('SY-030-000012-2025');
        const identity = number.parentElement as HTMLElement;

        expect(identity.contains(cluster)).toBe(false);
        expect(cluster.contains(identity)).toBe(false);
        expect(before(number, cluster)).toBe(true);
        expect(screen.getByRole('heading', { level: 1 }).parentElement).toBe(
            identity,
        );
        // Urutan: Ubah Status, Pindahkan, Pinjamkan, Hibahkan, Edit, Cetak Stiker.
        for (let i = 1; i < buttons.length; i++) {
            expect(before(buttons[i - 1], buttons[i])).toBe(true);
        }
    });

    it('D2: setiap aksi membawa kelas tinggi bersama desktopActionClass', () => {
        viewport(false);
        renderShow({ grant: null });

        const tokens = desktopActionClass.split(/\s+/);

        expect(tokens.length).toBeGreaterThan(0);

        for (const button of actionButtons()) {
            for (const token of tokens) {
                expect(button.classList).toContain(token);
            }
        }
    });

    it('D3: alasan terhalang di luar kluster, di wadah alasan, dan diacu aria-describedby', () => {
        viewport(false);
        renderShow({
            grant: null,
            moveBlockedReason: moveBlocked,
            lendBlockedReason: lendBlocked,
            changeBlockedReason: changeBlocked,
        });

        const cluster = screen.getByTestId('asset-action-cluster');
        const slot = screen.getByTestId('asset-action-reasons');
        const pairs: [string, string][] = [
            ['asset_status_change.trigger', changeBlocked],
            ['asset_transfer.trigger', moveBlocked],
            ['asset_loan.trigger', lendBlocked],
        ];
        const reasons: HTMLElement[] = [];

        for (const [name, text] of pairs) {
            const button = screen.getByRole('button', { name });
            const reason = screen.getByText(text);

            expect(cluster.contains(reason)).toBe(false);
            expect(slot.contains(reason)).toBe(true);
            expect(button).toHaveAttribute('aria-describedby', reason.id);
            reasons.push(reason);
        }

        expect(slot.className).toMatch(/\bw-full\b/);
        expect(slot.className).toMatch(/\btext-right\b|\bitems-end\b/);
        expect(before(cluster, slot)).toBe(true);
        // Beberapa alasan sekaligus: urut seperti tombolnya, tanpa saling menimpa.
        expect(before(reasons[0], reasons[1])).toBe(true);
        expect(before(reasons[1], reasons[2])).toBe(true);
        expect(new Set(reasons.map((reason) => reason.id)).size).toBe(3);
    });

    it('D3b: tanpa alasan terhalang wadah alasan kosong', () => {
        viewport(false);
        renderShow();

        expect(
            screen.getByTestId('asset-action-reasons'),
        ).toBeEmptyDOMElement();
    });

    it('D4: tepat satu tombol Pindahkan, Pinjamkan, Edit, Cetak Stiker, dan satu h1', () => {
        viewport(false);
        renderShow({ grant: null });

        expect(
            screen.getAllByRole('button', { name: 'asset_transfer.trigger' }),
        ).toHaveLength(1);
        expect(
            screen.getAllByRole('button', { name: 'asset_loan.trigger' }),
        ).toHaveLength(1);
        expect(
            screen.getAllByRole('link', { name: 'asset_detail.edit' }),
        ).toHaveLength(1);
        expect(
            screen.getAllByRole('link', { name: 'asset_detail.print_sticker' }),
        ).toHaveLength(1);
        expect(screen.getAllByRole('heading', { level: 1 })).toHaveLength(1);
    });

    it('D5: badge status di blok identitas, bukan di kluster, tepat satu', () => {
        viewport(false);
        renderShow();

        const badges = document.querySelectorAll('[data-group]');
        const cluster = screen.getByTestId('asset-action-cluster');
        const identity = screen.getByText('SY-030-000012-2025')
            .parentElement as HTMLElement;

        expect(badges).toHaveLength(1);
        expect(cluster.contains(badges[0])).toBe(false);
        expect(identity.contains(badges[0])).toBe(true);
        expect(
            before(screen.getByRole('heading', { level: 1 }), badges[0]),
        ).toBe(true);
    });

    it('D6: dipinjam: panel peminjaman (Kembalikan) di kluster, Pinjamkan tidak ada', () => {
        viewport(false);
        renderShow({ currentLoan: running });

        const cluster = screen.getByTestId('asset-action-cluster');

        expect(
            within(cluster).getByRole('button', {
                name: 'asset_loan.return_trigger',
            }),
        ).toBeInTheDocument();
        expect(
            screen.queryByRole('button', { name: 'asset_loan.trigger' }),
        ).toBeNull();
    });

    it('ponsel: tanpa kluster dan wadah alasan desktop', () => {
        viewport(true);
        renderShow();

        expect(screen.queryByTestId('asset-action-cluster')).toBeNull();
        expect(screen.queryByTestId('asset-action-reasons')).toBeNull();
    });
});
