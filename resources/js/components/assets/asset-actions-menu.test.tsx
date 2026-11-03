import {
    fireEvent,
    render,
    screen,
    waitFor,
    within,
} from '@testing-library/react';
import type {
    AnchorHTMLAttributes,
    FormHTMLAttributes,
    ReactNode,
} from 'react';
import { beforeAll, describe, expect, it, vi } from 'vitest';
import { AssetActionsMenu } from './asset-actions-menu';
import AssetStatusController from '@/actions/App/Http/Controllers/Assets/AssetStatusController';
import type { CurrentLoan } from '@/components/loans/types';

// Link tiruan meneruskan ...rest (role, aria-*, kelas, penangan) dari DropdownMenuItem asChild.
vi.mock('@inertiajs/react', () => ({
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
    // Form tiruan meneruskan action dan method (mock yang membuangnya = lulus palsu).
    Form: ({
        children,
        action,
        method,
        className,
    }: {
        children: (state: unknown) => ReactNode;
        action?: string;
        method?: string;
        className?: string;
    } & FormHTMLAttributes<HTMLFormElement>) => (
        <form
            data-testid="status-form"
            action={action}
            method={method}
            className={className}
        >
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

// Popover berportal sulit dioperasikan di jsdom; perilaku pencariannya diuji di komponennya sendiri.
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

const asset = {
    id: 'a1',
    asset_number: 'SY-0102-001',
    room: '0102 · Aula',
    main_location: null,
};

const running: CurrentLoan = {
    id: 'l1',
    borrower: { name: 'OMK', institution: 'Paroki SY', internal_tenant: null },
    loan_date: '2026-10-01',
    planned_return_date: '2026-10-05',
    note: null,
    state: 'running',
    days_overdue: null,
    days_remaining: 2,
};

const flags = (counted: boolean, audited: boolean, locked: boolean) => ({
    dihitung_aset_aktif: counted,
    wajib_diaudit: audited,
    mengunci_transaksi: locked,
});

const statusAsset = {
    id: 'a1',
    asset_number: 'SY-0102-001',
    status: { name: 'Baik', ...flags(true, true, false) },
};

// Urutan sengaja bukan urut abjad dan satu status mengunci transaksi:
// opsi tidak boleh disaring atau diurutkan ulang (S-01, ST-P4).
const statuses = [
    { id: 's-x', name: 'Status Kustom', ...flags(true, false, true) },
    { id: 's-rr', name: 'Rusak Ringan', ...flags(true, true, false) },
];

type StatusOverrides = {
    allowed?: boolean;
    blockedReason?: string | null;
    statuses?: typeof statuses;
};

type Overrides = {
    /** Bawaan: tanpa wewenang Ubah Status, supaya kasus lama tidak terpengaruh butir pertama. */
    status?: StatusOverrides;
    loan?: Partial<React.ComponentProps<typeof AssetActionsMenu>['loan']>;
    canGrant?: boolean;
    grantBlockedReason?: string | null;
    canEdit?: boolean;
    canPrintSticker?: boolean;
    asset?: typeof asset;
};

const element = (overrides: Overrides = {}) => (
    <AssetActionsMenu
        asset={overrides.asset ?? asset}
        statusChange={{
            allowed: overrides.status?.allowed ?? false,
            blockedReason: overrides.status?.blockedReason ?? null,
            asset: statusAsset,
            statuses: overrides.status?.statuses ?? statuses,
        }}
        loan={{
            allowed: true,
            blockedReason: null,
            currentLoan: null,
            canReturn: true,
            options: { borrowers: [] },
            ...overrides.loan,
        }}
        canGrant={overrides.canGrant ?? true}
        grantBlockedReason={overrides.grantBlockedReason ?? null}
        canEdit={overrides.canEdit ?? true}
        canPrintSticker={overrides.canPrintSticker ?? true}
    />
);

const trigger = () =>
    screen.getByRole('button', { name: 'asset_detail.actions.trigger' });

const openMenu = async () => {
    fireEvent.keyDown(trigger(), { key: 'Enter' });

    return screen.findByRole('menu');
};

const itemNames = (menu: HTMLElement) =>
    within(menu)
        .getAllByRole('menuitem')
        .map((item) =>
            item.getAttribute('aria-labelledby')
                ? document.getElementById(
                      item.getAttribute('aria-labelledby') as string,
                  )?.textContent
                : item.textContent,
        );

describe('Menu Aksi Detail Aset: butir (M1)', () => {
    const cases: {
        name: string;
        overrides: Overrides;
        expected: string[];
    }[] = [
        {
            name: 'semua wewenang, tanpa peminjaman dan tanpa hibah',
            overrides: { status: { allowed: true } },
            expected: [
                'asset_status_change.trigger',
                'asset_loan.trigger',
                'asset_detail.grant.trigger',
                'asset_detail.edit',
                'asset_detail.print_sticker',
            ],
        },
        {
            name: 'hanya Ubah Status',
            overrides: {
                status: { allowed: true },
                loan: { allowed: false },
                canGrant: false,
                canEdit: false,
                canPrintSticker: false,
            },
            expected: ['asset_status_change.trigger'],
        },
        {
            name: 'tanpa wewenang Ubah Status: tanpa butir Ubah Status',
            overrides: { status: { allowed: false } },
            expected: [
                'asset_loan.trigger',
                'asset_detail.grant.trigger',
                'asset_detail.edit',
                'asset_detail.print_sticker',
            ],
        },
        {
            name: 'hanya cetak stiker',
            overrides: {
                loan: { allowed: false },
                canGrant: false,
                canEdit: false,
            },
            expected: ['asset_detail.print_sticker'],
        },
        {
            name: 'peminjaman berjalan: tanpa butir pinjam (Kembalikan ada di panel)',
            overrides: { loan: { currentLoan: running } },
            expected: [
                'asset_detail.grant.trigger',
                'asset_detail.edit',
                'asset_detail.print_sticker',
            ],
        },
        {
            name: 'tanpa wewenang cetak stiker: tanpa butir Cetak Stiker',
            overrides: { canPrintSticker: false },
            expected: [
                'asset_loan.trigger',
                'asset_detail.grant.trigger',
                'asset_detail.edit',
            ],
        },
        {
            name: 'hibah berjalan: tanpa butir Hibahkan',
            overrides: { canGrant: false },
            expected: [
                'asset_loan.trigger',
                'asset_detail.edit',
                'asset_detail.print_sticker',
            ],
        },
    ];

    it.each(cases)('$name', async ({ overrides, expected }) => {
        render(element(overrides));

        const menu = await openMenu();

        // Perbandingan larik persis, bukan toContain: butir lebih pun harus gagal.
        expect(itemNames(menu)).toEqual(expected);
    });

    it('tanpa satu pun butir, tombol Aksi tidak ada di DOM', () => {
        render(
            element({
                loan: { allowed: false },
                canGrant: false,
                canEdit: false,
                canPrintSticker: false,
            }),
        );

        expect(
            screen.queryByRole('button', {
                name: 'asset_detail.actions.trigger',
            }),
        ).toBeNull();
    });

    it('peminjaman berjalan tanpa butir lain juga tanpa tombol Aksi', () => {
        render(
            element({
                loan: { currentLoan: running },
                canGrant: false,
                canEdit: false,
                canPrintSticker: false,
            }),
        );

        expect(
            screen.queryByRole('button', {
                name: 'asset_detail.actions.trigger',
            }),
        ).toBeNull();
    });
});

describe('Menu Aksi Detail Aset: butir Ubah Status (S1 sampai S8)', () => {
    const statusItem = () =>
        screen.getByRole('menuitem', { name: 'asset_status_change.trigger' });

    /** Buka menu, tunggu fokus awal di butir pertama (Ubah Status), pilih dengan Enter. */
    const chooseStatusItem = async () => {
        render(element({ status: { allowed: true } }));
        await openMenu();
        await waitFor(() => expect(statusItem()).toHaveFocus());
        fireEvent.keyDown(statusItem(), { key: 'Enter' });
    };

    it('S1: butir pertama, aktif, bukan tautan', async () => {
        render(element({ status: { allowed: true } }));
        const menu = await openMenu();

        const first = within(menu).getAllByRole('menuitem')[0];

        expect(first).toBe(statusItem());
        expect(first).not.toHaveAttribute('aria-disabled');
        expect(first.tagName).not.toBe('A');
    });

    it('S2: terhalang = aria-disabled, alasan terlihat dan menjadi deskripsi, Enter tidak membuka dialog dan tidak menutup menu', async () => {
        render(element({ status: { allowed: true, blockedReason: 'Y' } }));
        const menu = await openMenu();
        const item = statusItem();

        expect(item).toHaveAttribute('aria-disabled', 'true');
        expect(item).toHaveAccessibleName('asset_status_change.trigger');
        expect(item).toHaveAccessibleDescription('Y');

        const reason = within(item).getByText('Y');

        expect(reason.className).not.toMatch(/sr-only|opacity-/);
        // Tetap dapat difokus keyboard (bukan disabled Radix).
        await waitFor(() => expect(item).toHaveFocus());
        fireEvent.keyDown(item, { key: 'Enter' });

        expect(screen.queryByRole('dialog')).toBeNull();
        expect(menu).toBeInTheDocument();
    });

    it('S3: tanpa status lain dan tidak terhalang, butir nonaktif dengan keterangan', async () => {
        render(element({ status: { allowed: true, statuses: [] } }));
        const menu = await openMenu();
        const item = statusItem();

        expect(item).toHaveAttribute('aria-disabled', 'true');
        expect(item).toHaveAccessibleDescription(
            'asset_status_change.none_available',
        );
        expect(
            within(item).getByText('asset_status_change.none_available'),
        ).toBeVisible();

        fireEvent.keyDown(item, { key: 'Enter' });

        expect(screen.queryByRole('dialog')).toBeNull();
        expect(menu).toBeInTheDocument();
    });

    it('S4: memilih butir menutup menu lalu membuka dialog dengan select tanpa preset dan opsi = daftar server', async () => {
        await chooseStatusItem();

        const dialog = await screen.findByRole('dialog');

        expect(screen.queryByRole('menu')).toBeNull();
        expect(dialog).toHaveTextContent('asset_status_change.title');

        const select = within(dialog).getByRole('combobox');

        expect(select).toHaveValue('');
        expect(
            within(select)
                .getAllByRole('option')
                .map((option) => option.textContent)
                .slice(1),
        ).toEqual(['Status Kustom', 'Rusak Ringan']);
    });

    it('S5: form mengirim ke AssetStatusController.store dengan kunci persis status_id dan note', async () => {
        await chooseStatusItem();

        const dialog = await screen.findByRole('dialog');

        fireEvent.change(within(dialog).getByRole('combobox'), {
            target: { value: 's-x' },
        });
        fireEvent.change(within(dialog).getByRole('textbox'), {
            target: { value: 'Jatuh' },
        });

        const form = within(dialog).getByTestId(
            'status-form',
        ) as HTMLFormElement;
        const expected = AssetStatusController.store.form('a1');

        expect(form.getAttribute('action')).toBe(expected.action);
        expect(form.getAttribute('method')).toBe(expected.method);
        expect(Object.fromEntries(new FormData(form).entries())).toEqual({
            status_id: 's-x',
            note: 'Jatuh',
        });
    });

    it('S6: menutup dialog mengembalikan fokus ke tombol Aksi dan tidak mengunci halaman', async () => {
        await chooseStatusItem();

        const dialog = await screen.findByRole('dialog');

        fireEvent.click(
            within(dialog).getByRole('button', {
                name: 'asset_status_change.cancel',
            }),
        );

        await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull());
        await waitFor(() => expect(trigger()).toHaveFocus());
        expect(document.body.style.pointerEvents).not.toBe('none');
    });

    it('S7: catatan dan pilihan tidak bocor ke pembukaan berikutnya', async () => {
        await chooseStatusItem();

        let dialog = await screen.findByRole('dialog');

        fireEvent.change(within(dialog).getByRole('combobox'), {
            target: { value: 's-rr' },
        });
        fireEvent.change(within(dialog).getByRole('textbox'), {
            target: { value: 'sisa catatan' },
        });
        fireEvent.click(
            within(dialog).getByRole('button', {
                name: 'asset_status_change.cancel',
            }),
        );
        await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull());
        await waitFor(() => expect(trigger()).toHaveFocus());

        await openMenu();
        await waitFor(() => expect(statusItem()).toHaveFocus());
        fireEvent.keyDown(statusItem(), { key: 'Enter' });
        dialog = await screen.findByRole('dialog');

        expect(within(dialog).getByRole('textbox')).toHaveValue('');
        expect(within(dialog).getByRole('combobox')).toHaveValue('');
    });

    it('S8: daftar dimuat ulang tanpa status terpilih mengembalikan pilihan ke placeholder', async () => {
        const { rerender } = render(element({ status: { allowed: true } }));

        await openMenu();
        await waitFor(() => expect(statusItem()).toHaveFocus());
        fireEvent.keyDown(statusItem(), { key: 'Enter' });

        const dialog = await screen.findByRole('dialog');

        fireEvent.change(within(dialog).getByRole('combobox'), {
            target: { value: 's-x' },
        });
        expect(within(dialog).getByRole('combobox')).toHaveValue('s-x');

        rerender(
            element({ status: { allowed: true, statuses: [statuses[1]] } }),
        );

        expect(within(dialog).getByRole('combobox')).toHaveValue('');
    });
});

describe('Menu Aksi Detail Aset: tautan (M2)', () => {
    it('Hibahkan, Edit, dan Cetak Stiker adalah tautan sungguhan', async () => {
        render(element());
        await openMenu();

        const grant = screen.getByRole('menuitem', {
            name: 'asset_detail.grant.trigger',
        });
        const edit = screen.getByRole('menuitem', {
            name: 'asset_detail.edit',
        });
        const sticker = screen.getByRole('menuitem', {
            name: 'asset_detail.print_sticker',
        });

        expect(grant.tagName).toBe('A');
        expect(grant).toHaveAttribute('href', '/assets/a1/grants/create');
        expect(edit.tagName).toBe('A');
        expect(edit).toHaveAttribute('href', '/assets/a1/edit');
        expect(sticker.tagName).toBe('A');
        expect(sticker.getAttribute('href')).toMatch(
            /^\/assets\/stickers\?ids\[\]=a1$/,
        );
    });
});

describe('Menu Aksi Detail Aset: Pinjamkan terhalang (M3)', () => {
    const blocked = () =>
        element({ loan: { blockedReason: 'X', options: null } });

    it('nonaktif beralasan: nama dari label saja, alasan terlihat sebagai deskripsi', async () => {
        render(blocked());
        await openMenu();

        const item = screen.getByRole('menuitem', {
            name: 'asset_loan.trigger',
        });

        expect(item).toHaveAttribute('aria-disabled', 'true');
        expect(item).toHaveAccessibleName('asset_loan.trigger');
        expect(item).toHaveAccessibleDescription('X');

        const reason = within(item).getByText('X');

        // Terlihat: bukan sr-only, bukan diredupkan.
        expect(reason.className).not.toMatch(/sr-only|opacity-/);
        expect(reason.closest('[class*="sr-only"]')).toBeNull();
        // Hanya label yang diredupkan.
        expect(within(item).getByText('asset_loan.trigger').className).toMatch(
            /opacity-45/,
        );
    });

    it('Enter pada butir nonaktif tidak membuka dialog dan tidak menutup menu', async () => {
        render(blocked());
        const menu = await openMenu();

        fireEvent.keyDown(
            screen.getByRole('menuitem', { name: 'asset_loan.trigger' }),
            { key: 'Enter' },
        );

        expect(screen.queryByRole('dialog')).toBeNull();
        expect(menu).toBeInTheDocument();
    });

    it('M3b: butir nonaktif tetap dapat difokus keyboard (bukan disabled Radix)', async () => {
        render(blocked());
        await openMenu();

        const item = screen.getByRole('menuitem', {
            name: 'asset_loan.trigger',
        });

        // Dibuka dengan keyboard, fokus awal di butir pertama: Pinjamkan nonaktif.
        await waitFor(() => expect(item).toHaveFocus());

        fireEvent.keyDown(item, { key: 'ArrowDown' });
        await waitFor(() =>
            expect(
                screen.getByRole('menuitem', {
                    name: 'asset_detail.grant.trigger',
                }),
            ).toHaveFocus(),
        );

        fireEvent.keyDown(document.activeElement as Element, {
            key: 'ArrowUp',
        });
        await waitFor(() => expect(item).toHaveFocus());
    });
});

describe('Menu Aksi Detail Aset: dialog Pinjamkan (M5, M6, M7)', () => {
    it('M5: memilih Pinjamkan menutup menu lalu membuka dialog; Esc mengembalikan fokus ke tombol Aksi', async () => {
        render(element());
        await openMenu();

        const item = screen.getByRole('menuitem', {
            name: 'asset_loan.trigger',
        });

        await waitFor(() => expect(item).toHaveFocus());
        fireEvent.keyDown(item, { key: 'Enter' });

        const dialog = await screen.findByRole('dialog');

        expect(screen.queryByRole('menu')).toBeNull();
        expect(dialog).toHaveTextContent('asset_loan.record.title');

        fireEvent.keyDown(dialog, { key: 'Escape' });

        await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull());
        await waitFor(() => expect(trigger()).toHaveFocus());
        expect(document.body.style.pointerEvents).not.toBe('none');
    });

    it('M6: ringkasan lokasi dialog beku walau props berganti saat terbuka (G-141)', async () => {
        const { rerender } = render(element());
        await openMenu();

        const item = screen.getByRole('menuitem', {
            name: 'asset_loan.trigger',
        });

        await waitFor(() => expect(item).toHaveFocus());
        fireEvent.keyDown(item, { key: 'Enter' });
        await screen.findByRole('dialog');

        expect(screen.getByRole('dialog')).toHaveTextContent('0102 · Aula');

        rerender(
            element({
                asset: { ...asset, room: '0999 · Gudang', main_location: null },
            }),
        );

        expect(screen.getByRole('dialog')).toHaveTextContent('0102 · Aula');
        expect(screen.getByRole('dialog')).not.toHaveTextContent(
            '0999 · Gudang',
        );
    });

    it('M7: Esc menutup menu dan fokus kembali ke tombol Aksi', async () => {
        render(element());
        const menu = await openMenu();

        fireEvent.keyDown(menu, { key: 'Escape' });

        await waitFor(() => expect(screen.queryByRole('menu')).toBeNull());
        await waitFor(() => expect(trigger()).toHaveFocus());
        expect(screen.queryByRole('dialog')).toBeNull();
    });
});

describe('Menu Aksi Detail Aset: target sentuh dan fokus (M8)', () => {
    it('tombol Aksi dan tiap butir min-h-11, tanpa outline-hidden', async () => {
        render(element({ loan: { blockedReason: 'X', options: null } }));
        // Sebelum menu dibuka: saat terbuka, pemicu disembunyikan dari pohon aksesibilitas.
        expect(trigger().className).toMatch(/\bmin-h-11\b/);

        const menu = await openMenu();
        const items = within(menu).getAllByRole('menuitem');

        expect(items).toHaveLength(4);

        for (const item of items) {
            expect(item.className).toMatch(/\bmin-h-11\b/);
            expect(item.className).not.toMatch(/outline-hidden/);
            // Garis fokus global dipulihkan pada focus-visible, tidak dihapus.
            expect(item.className).toMatch(/focus-visible:outline-solid/);
        }
    });
});

describe('Menu Aksi Detail Aset: Hibahkan terhalang (6.5b, Q6)', () => {
    it('nonaktif beralasan: bukan tautan, alasan terlihat sebagai deskripsi, Enter tidak menutup menu', async () => {
        render(element({ grantBlockedReason: 'Aset dalam PO aktif.' }));
        const menu = await openMenu();

        const item = screen.getByRole('menuitem', {
            name: 'asset_detail.grant.trigger',
        });

        expect(item).toHaveAttribute('aria-disabled', 'true');
        expect(item).toHaveAccessibleDescription('Aset dalam PO aktif.');
        expect(item.closest('a')).toBeNull();
        expect(
            within(item).getByText('asset_detail.grant.trigger').className,
        ).toMatch(/opacity-45/);

        fireEvent.keyDown(item, { key: 'Enter' });
        expect(menu).toBeInTheDocument();
    });

    it('tanpa alasan Hibahkan tetap tautan sungguhan', async () => {
        render(element({}));
        await openMenu();

        expect(
            screen.getByRole('menuitem', {
                name: 'asset_detail.grant.trigger',
            }),
        ).toHaveAttribute('href', '/assets/a1/grants/create');
    });
});
