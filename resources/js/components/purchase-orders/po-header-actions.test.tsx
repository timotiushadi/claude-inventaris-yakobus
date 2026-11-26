import {
    fireEvent,
    render,
    screen,
    waitFor,
    within,
} from '@testing-library/react';
import type { AnchorHTMLAttributes, ReactNode } from 'react';
import {
    afterEach,
    beforeAll,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vitest';
import { PoHeaderActions } from './po-header-actions';
import type { PoDetailCan, PoDetailOrder } from './types';

const env = vi.hoisted(() => ({
    mobile: false,
    errors: {} as Record<string, string>,
}));

vi.mock('@/hooks/use-mobile-shell', () => ({
    useIsMobileShell: () => env.mobile,
}));

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');

    return {
        Link: ({
            href,
            children,
            ...rest
        }: {
            href: string | { url: string };
            children: ReactNode;
        } & Omit<AnchorHTMLAttributes<HTMLAnchorElement>, 'href'>) => (
            <a
                data-inertia-link
                href={typeof href === 'string' ? href : href.url}
                {...rest}
            >
                {children}
            </a>
        ),
        useForm: (initial: Record<string, unknown>) => {
            const [data, setState] = React.useState(initial);

            return {
                data,
                setData: (key: string, value: unknown) =>
                    setState((current) => ({ ...current, [key]: value })),
                errors: env.errors,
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

const EDIT = 'purchase_order.detail.edit_draft';
const PRINT = 'purchase_order.detail.actions.print';
const ISSUE = 'purchase_order.issue.trigger';
const CANCEL = 'purchase_order.cancel.trigger';
const TRIGGER = 'purchase_order.detail.actions.trigger';

const order = (status = 'draft'): PoDetailOrder => ({
    id: 'po1',
    po_number: 'SY/PO/R/0001/2026',
    po_type: 'rutin',
    status,
    revision: 1,
    mitra: { name: 'CV Teknik Jaya' },
    subject: null,
    planned_start_date: null,
    planned_end_date: null,
    problem_description: null,
    note: null,
    has_offer: false,
    has_signed_scan: false,
    has_confirmation_scan: false,
    issued_at: null,
    total_value: '1500000.00',
    created_at: '2026-10-15T03:00:00+00:00',
});

const base: PoDetailCan = {
    update_draft: false,
    view_asset: true,
    issue: false,
    cancel: false,
    print: true,
    view_documents: true,
    manage_work_sessions: false,
    view_status_proposals: false,
    view_crosscheck: false,
    complete: false,
    issue_confirmation: false,
    upload_confirmation: false,
    print_confirmation: false,
};

type Overrides = {
    pendingProposalCount?: number | null;
    status?: string;
    can?: Partial<PoDetailCan>;
    editReason?: string | null;
    issueReason?: string | null;
    completeReason?: string | null;
};

const element = (overrides: Overrides = {}) => {
    const can = { ...base, ...overrides.can };

    return (
        <PoHeaderActions
            order={order(overrides.status)}
            assetCount={2}
            can={can}
            updateDraftBlockedReason={overrides.editReason ?? null}
            issueBlockedReason={overrides.issueReason ?? null}
            issueLimits={
                can.issue ? { max_kb: 10240, extensions: ['pdf', 'jpg'] } : null
            }
            openWorkSession={null}
            pendingProposalCount={overrides.pendingProposalCount ?? null}
            completeBlockedReason={overrides.completeReason ?? null}
            confirmationLimits={
                can.upload_confirmation
                    ? { max_kb: 10240, extensions: ['pdf', 'jpg'] }
                    : null
            }
        />
    );
};

const draftAdmin: Overrides = {
    status: 'draft',
    can: { update_draft: true, issue: true, cancel: true },
};

beforeEach(() => {
    env.mobile = false;
    env.errors = {};
});

afterEach(() => {
    env.mobile = false;
});

const trigger = () => screen.getByRole('button', { name: TRIGGER });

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

describe('Aksi header desktop: Unggah terhalang (V6)', () => {
    it('aria-disabled, tanpa atribut disabled, alasan terlihat dan menjadi deskripsi; klik tidak membuka dialog', () => {
        render(
            element({
                ...draftAdmin,
                issueReason: 'Aset penghalang pertama: SY-0102-001.',
            }),
        );

        const button = screen.getByRole('button', { name: ISSUE });

        expect(button).toHaveAttribute('aria-disabled', 'true');
        expect(button).not.toHaveAttribute('disabled');
        expect(button).toHaveAccessibleDescription(
            'Aset penghalang pertama: SY-0102-001.',
        );

        const reason = screen.getByText(
            'Aset penghalang pertama: SY-0102-001.',
        );
        expect(reason.className).not.toMatch(/sr-only|opacity-/);

        fireEvent.click(button);

        expect(screen.queryByRole('dialog')).toBeNull();
    });

    it('tanpa penghalang Unggah aktif dan membuka dialog; Batalkan membuka dialog sendiri', () => {
        render(element(draftAdmin));

        const issue = screen.getByRole('button', { name: ISSUE });
        expect(issue).not.toHaveAttribute('aria-disabled');

        fireEvent.click(issue);
        expect(screen.getByRole('dialog')).toHaveTextContent(
            'purchase_order.issue.title',
        );
    });

    it('Batalkan membuka dialog Batalkan, bukan dialog Unggah', () => {
        render(element(draftAdmin));

        fireEvent.click(screen.getByRole('button', { name: CANCEL }));

        expect(screen.getByRole('dialog')).toHaveTextContent(
            'purchase_order.cancel.title',
        );
        expect(screen.getByRole('dialog')).not.toHaveTextContent(
            'purchase_order.issue.title',
        );
    });
});

describe('Aksi header ponsel: satu cabang dan menu Aksi (V7)', () => {
    const cases: { name: string; overrides: Overrides; expected: string[] }[] =
        [
            {
                name: 'Draft, Admin: empat butir',
                overrides: draftAdmin,
                expected: [EDIT, PRINT, ISSUE, CANCEL],
            },
            {
                name: 'Draft, Unggah terhalang: butir tetap ada (nonaktif)',
                overrides: { ...draftAdmin, issueReason: 'X' },
                expected: [EDIT, PRINT, ISSUE, CANCEL],
            },
            {
                name: 'Terbit: Ubah Draft nonaktif, Cetak, Batalkan',
                overrides: {
                    status: 'terbit',
                    can: { cancel: true },
                    editReason: 'bukan Draft',
                },
                expected: [EDIT, PRINT, CANCEL],
            },
            {
                name: 'Selesai: Ubah Draft nonaktif dan Cetak',
                overrides: { status: 'selesai', editReason: 'bukan Draft' },
                expected: [EDIT, PRINT],
            },
            {
                name: 'pemegang lihat saja: hanya Cetak',
                overrides: { status: 'draft' },
                expected: [PRINT],
            },
        ];

    it.each(cases)('$name', async ({ overrides, expected }) => {
        env.mobile = true;
        render(element(overrides));

        // Satu cabang: tidak ada tombol/tautan desktop di DOM sebelum menu dibuka.
        for (const name of [EDIT, PRINT, ISSUE, CANCEL]) {
            expect(screen.queryByRole('button', { name })).toBeNull();
            expect(screen.queryByRole('link', { name })).toBeNull();
        }
        expect(screen.getAllByRole('button', { name: TRIGGER })).toHaveLength(
            1,
        );

        const menu = await openMenu();

        expect(itemNames(menu)).toEqual(expected);
    });

    it('tanpa satu pun aksi, tombol Aksi tidak ada di DOM', () => {
        env.mobile = true;
        render(
            element({
                status: 'draft',
                can: { print: false },
            }),
        );

        expect(screen.queryByRole('button', { name: TRIGGER })).toBeNull();
    });

    it('butir nonaktif: aria-disabled, alasan terlihat sebagai deskripsi, Enter tidak membuka dialog dan tidak menutup menu', async () => {
        env.mobile = true;
        render(element({ ...draftAdmin, issueReason: 'Alasan X' }));
        const menu = await openMenu();
        const item = screen.getByRole('menuitem', { name: ISSUE });

        expect(item).toHaveAttribute('aria-disabled', 'true');
        expect(item).toHaveAccessibleName(ISSUE);
        expect(item).toHaveAccessibleDescription('Alasan X');
        expect(within(item).getByText('Alasan X').className).not.toMatch(
            /sr-only|opacity-/,
        );

        await waitFor(() =>
            expect(screen.getByRole('menuitem', { name: EDIT })).toHaveFocus(),
        );
        fireEvent.keyDown(item, { key: 'Enter' });

        expect(screen.queryByRole('dialog')).toBeNull();
        expect(menu).toBeInTheDocument();
    });

    it('Cetak dan Ubah Draft di menu adalah tautan Inertia sungguhan', async () => {
        env.mobile = true;
        render(element(draftAdmin));
        await openMenu();

        const print = screen.getByRole('menuitem', { name: PRINT });
        const edit = screen.getByRole('menuitem', { name: EDIT });

        expect(print).toHaveAttribute('href', '/purchase-orders/po1/print');
        expect(edit).toHaveAttribute('href', '/purchase-orders/po1/edit');
    });
});

describe('Aksi header ponsel: dialog dari menu (V8)', () => {
    it('memilih Unggah menutup menu lalu membuka dialog; Esc mengembalikan fokus ke tombol Aksi dan tidak mengunci halaman', async () => {
        env.mobile = true;
        render(element(draftAdmin));
        await openMenu();

        const item = screen.getByRole('menuitem', { name: ISSUE });

        await waitFor(() =>
            expect(screen.getByRole('menuitem', { name: EDIT })).toHaveFocus(),
        );
        fireEvent.keyDown(item, { key: 'Enter' });

        const dialog = await screen.findByRole('dialog');

        expect(screen.queryByRole('menu')).toBeNull();
        expect(dialog).toHaveTextContent('purchase_order.issue.title');

        fireEvent.keyDown(dialog, { key: 'Escape' });

        await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull());
        await waitFor(() => expect(trigger()).toHaveFocus());
        expect(document.body.style.pointerEvents).not.toBe('none');
    });

    it('memilih Batalkan membuka dialog Batalkan dan Kembali mengembalikan fokus ke tombol Aksi', async () => {
        env.mobile = true;
        render(element(draftAdmin));
        await openMenu();

        const item = screen.getByRole('menuitem', { name: CANCEL });

        fireEvent.keyDown(item, { key: 'Enter' });

        const dialog = await screen.findByRole('dialog');

        expect(dialog).toHaveTextContent('purchase_order.cancel.title');

        fireEvent.click(
            within(dialog).getByRole('button', {
                name: 'purchase_order.cancel.back',
            }),
        );

        await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull());
        await waitFor(() => expect(trigger()).toHaveFocus());
        expect(document.body.style.pointerEvents).not.toBe('none');
    });

    it('desktop: menutup dialog Unggah mengembalikan fokus ke tombol Unggah', async () => {
        render(element(draftAdmin));

        const issue = screen.getByRole('button', { name: ISSUE });

        fireEvent.click(issue);

        const dialog = await screen.findByRole('dialog');

        fireEvent.click(
            within(dialog).getByRole('button', {
                name: 'purchase_order.issue.close',
            }),
        );

        await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull());
        await waitFor(() => expect(issue).toHaveFocus());
    });
});

describe('Dialog tetap terpasang selama terbuka (MAJOR-1)', () => {
    const pdf = () =>
        new File(['%PDF'], 'ttd.pdf', { type: 'application/pdf' });
    const terbit: Overrides = {
        status: 'terbit',
        can: { cancel: true },
        editReason: 'bukan Draft',
    };
    const done: Overrides = { status: 'dibatalkan', editReason: 'bukan Draft' };

    const openIssue = () => {
        fireEvent.click(screen.getByRole('button', { name: ISSUE }));
        fireEvent.change(
            screen.getByLabelText('purchase_order.issue.file_label'),
            { target: { files: [pdf()] } },
        );
    };

    it('petunjuk penghalang muncul saat dialog Unggah terbuka: dialog, berkas, dan galat issue tetap ada', () => {
        const { rerender } = render(element(draftAdmin));

        openIssue();
        env.errors = { issue: 'Aset penghalang pertama: SY-0102-001.' };
        rerender(element({ ...draftAdmin, issueReason: 'X' }));

        const dialog = screen.getByRole('dialog');

        expect(dialog).toBeInTheDocument();
        expect(within(dialog).getByText('ttd.pdf')).toBeInTheDocument();
        expect(within(dialog).getByRole('alert')).toHaveTextContent(
            'Aset penghalang pertama: SY-0102-001.',
        );
        // Pemicu (tersembunyi di balik dialog) menampilkan keadaan terhalang.
        expect(
            screen.getByRole('button', { name: ISSUE, hidden: true }),
        ).toHaveAttribute('aria-disabled', 'true');
        expect(screen.getByText('X')).toBeInTheDocument();
    });

    it('aksi Unggah hilang (status Terbit): dialog tertutup dan tidak "hantu" saat kembali aktif', () => {
        const { rerender } = render(element(draftAdmin));

        openIssue();
        rerender(element(terbit));

        expect(screen.queryByRole('dialog')).toBeNull();

        rerender(element(draftAdmin));

        expect(screen.queryByRole('dialog')).toBeNull();
    });

    it('dialog Unggah tertutup lalu terhalang: tidak terbuka sendiri', () => {
        const { rerender } = render(element(draftAdmin));

        openIssue();
        fireEvent.click(
            within(screen.getByRole('dialog')).getByRole('button', {
                name: 'purchase_order.issue.close',
            }),
        );
        rerender(element({ ...draftAdmin, issueReason: 'X' }));
        rerender(element(draftAdmin));

        expect(screen.queryByRole('dialog')).toBeNull();
    });

    it('dialog Batalkan tetap terbuka saat petunjuk Unggah berubah, tertutup bila aksi hilang, dan tidak hantu', () => {
        const { rerender } = render(element(draftAdmin));

        fireEvent.click(screen.getByRole('button', { name: CANCEL }));
        fireEvent.change(
            screen.getByLabelText('purchase_order.cancel.reason_label'),
            { target: { value: 'salah vendor' } },
        );
        rerender(element({ ...draftAdmin, issueReason: 'X' }));

        expect(screen.getByRole('dialog')).toBeInTheDocument();
        expect(
            screen.getByLabelText('purchase_order.cancel.reason_label'),
        ).toHaveValue('salah vendor');

        rerender(element(done));
        expect(screen.queryByRole('dialog')).toBeNull();

        rerender(element(draftAdmin));
        expect(screen.queryByRole('dialog')).toBeNull();
    });
});

describe('Teruskan jumlah usulan menunggu ke dialog Batalkan di kedua cabang (SC2)', () => {
    it('desktop: dialog Batalkan memuat pemberitahuan dari angka server', () => {
        env.mobile = false;
        render(element({ ...draftAdmin, pendingProposalCount: 3 }));

        fireEvent.click(screen.getByRole('button', { name: CANCEL }));

        expect(screen.getByRole('note')).toHaveTextContent(
            'purchase_order.cancel.proposals_note {"count":3}',
        );
    });

    it('ponsel: dialog Batalkan dari menu Aksi memuat pemberitahuan yang sama', async () => {
        env.mobile = true;
        render(element({ ...draftAdmin, pendingProposalCount: 3 }));
        await openMenu();

        fireEvent.keyDown(screen.getByRole('menuitem', { name: CANCEL }), {
            key: 'Enter',
        });

        const dialog = await screen.findByRole('dialog');

        expect(dialog).toHaveTextContent(
            'purchase_order.cancel.proposals_note {"count":3}',
        );
    });
});

const COMPLETE = 'purchase_order.complete.trigger';
const CONFIRM_ISSUE = 'purchase_order.confirmation.issue.trigger';
const CONFIRM_PRINT = 'purchase_order.confirmation.print_trigger';
const CONFIRM_UPLOAD = 'purchase_order.confirmation.upload.trigger';

const completing: Overrides = {
    status: 'dalam_pengerjaan',
    can: { complete: true },
};
const issuing: Overrides = {
    status: 'selesai',
    can: { issue_confirmation: true },
};
const issued: Overrides = {
    status: 'selesai',
    can: { upload_confirmation: true, print_confirmation: true },
};

describe('Aksi header 6.11b: Nyatakan Selesai dan Draft Konfirmasi (desktop)', () => {
    it('Nyatakan Selesai aktif membuka dialog-nya sendiri', () => {
        env.mobile = false;
        render(element(completing));

        fireEvent.click(screen.getByRole('button', { name: COMPLETE }));

        expect(screen.getByRole('dialog')).toHaveTextContent(
            'purchase_order.complete.title',
        );
    });

    it('Nyatakan Selesai terhalang: aria-disabled, alasan server terlihat, klik tidak membuka dialog', () => {
        env.mobile = false;
        render(
            element({ ...completing, completeReason: 'Alasan server uji.' }),
        );

        const button = screen.getByRole('button', { name: COMPLETE });

        expect(button).toHaveAttribute('aria-disabled', 'true');
        expect(button).not.toHaveAttribute('disabled');
        expect(button).toHaveAccessibleDescription('Alasan server uji.');

        fireEvent.click(button);
        expect(screen.queryByRole('dialog')).toBeNull();
    });

    it('PO Selesai belum terbit: hanya Terbitkan (membuka dialog M&E); belum ada Cetak/Unggah', () => {
        env.mobile = false;
        render(element(issuing));

        expect(screen.queryByRole('button', { name: COMPLETE })).toBeNull();
        expect(screen.queryByRole('link', { name: CONFIRM_PRINT })).toBeNull();
        expect(
            screen.queryByRole('button', { name: CONFIRM_UPLOAD }),
        ).toBeNull();

        fireEvent.click(screen.getByRole('button', { name: CONFIRM_ISSUE }));
        expect(screen.getByRole('dialog')).toHaveTextContent(
            'purchase_order.confirmation.issue.title',
        );
    });

    it('PO Selesai sudah terbit: tautan Cetak ke halaman cetak dan Unggah membuka dialog; Terbitkan hilang', () => {
        env.mobile = false;
        render(element(issued));

        expect(
            screen.queryByRole('button', { name: CONFIRM_ISSUE }),
        ).toBeNull();
        expect(
            screen.getByRole('link', { name: CONFIRM_PRINT }),
        ).toHaveAttribute('href', '/purchase-orders/po1/confirmation/print');

        fireEvent.click(screen.getByRole('button', { name: CONFIRM_UPLOAD }));
        expect(screen.getByRole('dialog')).toHaveTextContent(
            'purchase_order.confirmation.upload.title',
        );
    });

    it('tanpa kapabilitas baru tidak satu pun aksi 6.11b dirender', () => {
        env.mobile = false;
        render(element({ status: 'selesai' }));

        for (const name of [COMPLETE, CONFIRM_ISSUE, CONFIRM_UPLOAD]) {
            expect(screen.queryByRole('button', { name })).toBeNull();
        }
        expect(screen.queryByRole('link', { name: CONFIRM_PRINT })).toBeNull();
    });
});

describe('Aksi header 6.11b (ponsel): satu cabang, butir menu Aksi', () => {
    it('menu memuat butir sesuai keadaan dan Nyatakan Selesai terhalang menjadi butir aria-disabled beralasan', async () => {
        env.mobile = true;
        render(
            element({ ...completing, completeReason: 'Alasan server uji.' }),
        );

        const menu = await openMenu();
        const item = within(menu).getByRole('menuitem', { name: COMPLETE });

        expect(item).toHaveAttribute('aria-disabled', 'true');
        expect(
            within(menu).getByText('Alasan server uji.'),
        ).toBeInTheDocument();
    });

    it('PO Selesai sudah terbit: butir Cetak (tautan), Unggah membuka dialog; tanpa tombol desktop ganda', async () => {
        env.mobile = true;
        render(element(issued));

        const menu = await openMenu();

        expect(itemNames(menu)).toEqual(
            expect.arrayContaining([PRINT, CONFIRM_PRINT, CONFIRM_UPLOAD]),
        );
        expect(
            within(menu).getByRole('menuitem', { name: CONFIRM_PRINT }),
        ).toHaveAttribute('href', '/purchase-orders/po1/confirmation/print');

        fireEvent.keyDown(
            within(menu).getByRole('menuitem', { name: CONFIRM_UPLOAD }),
            { key: 'Enter' },
        );

        expect(await screen.findByRole('dialog')).toHaveTextContent(
            'purchase_order.confirmation.upload.title',
        );
    });

    it('tanpa aksi apa pun menu Aksi tidak dirender', () => {
        env.mobile = true;
        render(element({ status: 'ditutup', can: { print: false } }));

        expect(screen.queryByRole('button', { name: TRIGGER })).toBeNull();
    });
});
