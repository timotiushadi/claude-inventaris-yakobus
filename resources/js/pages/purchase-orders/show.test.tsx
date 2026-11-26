import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { AnchorHTMLAttributes, ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type {
    PoDetailCan,
    PoDetailProps,
} from '@/components/purchase-orders/types';
import { formatDateTimeWib } from '@/lib/format';
import { paymentsFixture } from '@/tests/payments';
import { proposalRow } from '@/tests/status-proposals';
import PurchaseOrdersShow from './show';

// Alamat halaman untuk `?tab=` (6.10b): `usePage().url`; test FT mengubahnya.
const page = vi.hoisted(() => ({
    url: '/purchase-orders/po1',
    navigations: [] as string[],
}));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    usePage: () => ({ url: page.url, props: {} }),
    router: {
        reload: () => {},
        get: (url: string) => page.navigations.push(url),
        visit: (url: string) => page.navigations.push(url),
    },
    // Tautan Inertia dibedakan dari <a> unduh lewat `data-inertia-link`.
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
    useForm: (initial: Record<string, unknown>) => ({
        data: initial,
        setData: () => {},
        errors: {},
        processing: false,
        progress: null,
        transform: () => {},
        post: () => {},
    }),
}));

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

// Desktop: satu cabang header (kluster tombol); ponsel diuji di po-header-actions.test.tsx.
vi.mock('@/hooks/use-mobile-shell', () => ({
    useIsMobileShell: () => false,
}));

const none: PoDetailCan = {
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

const order = (
    status = 'draft',
    extra: Partial<PoDetailProps['purchase_order']> = {},
) => ({
    id: 'po1',
    po_number: 'SY/PO/R/0001/2026',
    po_type: 'rutin',
    status,
    revision: 1,
    mitra: { name: 'CV Teknik Jaya' },
    subject: 'Perawatan AC' as string | null,
    planned_start_date: '2025-12-08' as string | null,
    planned_end_date: '2025-12-19' as string | null,
    problem_description: null,
    note: null,
    has_offer: false,
    has_signed_scan: false,
    has_confirmation_scan: false,
    issued_at: null,
    total_value: '4500001.51',
    created_at: '2026-10-15T03:00:00+00:00',
    ...extra,
});

const items = [
    {
        asset: {
            id: 'a1',
            asset_number: 'SY-0102-001',
            name: 'Genset',
            room: '010-01 · Sakristi',
        },
        unit_price: '1500000.50',
        quantity: 3,
        total_price: '4500001.50',
        note: null,
    },
];

const ALL_TABS = [
    'assets',
    'work_sessions',
    'status_proposals',
    'documents',
    'payments',
];

type Extra = {
    status?: string;
    order?: Partial<PoDetailProps['purchase_order']>;
    tabs?: string[];
    can?: Partial<PoDetailCan>;
    reason?: string | null;
    issueReason?: string | null;
    /** Paksa `issue_limits` terisi walau `can.issue` false (komponen harus bersandar pada `can.issue`). */
    forceLimits?: boolean;
    cancellation?: PoDetailProps['cancellation'];
    workSessions?: PoDetailProps['work_sessions'];
    openBlockedReason?: string | null;
    proposals?: PoDetailProps['status_proposals'];
    pendingCount?: number | null;
    crosscheck?: PoDetailProps['crosscheck'];
    completeReason?: string | null;
    confirmation?: PoDetailProps['confirmation'];
    payments?: PoDetailProps['payments'];
};

const showElement = (extra: Extra = {}) => {
    const can = { ...none, ...extra.can };

    return (
        <PurchaseOrdersShow
            purchase_order={order(extra.status, extra.order)}
            items={items}
            tabs={extra.tabs ?? ALL_TABS.slice(0, 4)}
            can={can}
            update_draft_blocked_reason={extra.reason ?? null}
            issue_blocked_reason={extra.issueReason ?? null}
            issue_limits={
                can.issue || extra.forceLimits
                    ? { max_kb: 10240, extensions: ['pdf', 'jpg'] }
                    : null
            }
            cancellation={extra.cancellation ?? null}
            work_sessions={extra.workSessions ?? null}
            open_work_session={null}
            open_blocked_reason={extra.openBlockedReason ?? null}
            status_proposals={extra.proposals ?? null}
            pending_proposal_count={extra.pendingCount ?? null}
            crosscheck={extra.crosscheck ?? null}
            complete_blocked_reason={extra.completeReason ?? null}
            confirmation={extra.confirmation ?? null}
            payments={extra.payments ?? null}
            confirmation_limits={null}
        />
    );
};

const renderShow = (extra: Extra = {}) => render(showElement(extra));

const EDIT = 'purchase_order.detail.edit_draft';
const PRINT = 'purchase_order.detail.actions.print';
const ISSUE = 'purchase_order.issue.trigger';
const CANCEL = 'purchase_order.cancel.trigger';

/** Nama aksi header (tautan + tombol) yang tampil, urut DOM; tab dan tautan lain tidak dihitung. */
const headerActions = () =>
    [...screen.queryAllByRole('link'), ...screen.queryAllByRole('button')]
        .map((element) => element.textContent)
        .filter((name) => [EDIT, PRINT, ISSUE, CANCEL].includes(name ?? ''))
        .sort();

afterEach(() => {
    cleanup();
});

describe('Detail PO (SCR-G06, 6.5b, V11)', () => {
    it('lima tab bagi pemegang po.payment.view, empat tab bila tidak', () => {
        const { unmount } = renderShow({ tabs: ALL_TABS });
        expect(screen.getAllByRole('tab')).toHaveLength(5);
        unmount();

        renderShow({});
        expect(screen.getAllByRole('tab')).toHaveLength(4);
        expect(
            screen.queryByRole('tab', {
                name: 'purchase_order.detail.tabs.payments',
            }),
        ).not.toBeInTheDocument();
    });

    it('Daftar Aset berisi dengan nilai string server; tautan aset hanya bila can.view_asset', () => {
        const { unmount } = renderShow({});
        expect(screen.getAllByText('Rp 4.500.001,50').length).toBeGreaterThan(
            0,
        );
        expect(screen.getAllByText('Rp 4.500.001,51').length).toBeGreaterThan(
            0,
        );
        expect(
            screen.getAllByRole('link', { name: 'SY-0102-001' })[0],
        ).toHaveAttribute('href', '/assets/a1');
        unmount();

        renderShow({ can: { view_asset: false } });
        expect(
            screen.queryByRole('link', { name: 'SY-0102-001' }),
        ).not.toBeInTheDocument();
        expect(screen.getAllByText('SY-0102-001').length).toBeGreaterThan(0);
    });

    it('PO bukan Draft: Ubah Draft nonaktif beralasan (aria-disabled, alasan terhubung)', () => {
        renderShow({ status: 'terbit', reason: 'PO ini bukan lagi Draft.' });

        const button = screen.getByRole('button', { name: EDIT });
        expect(button).toHaveAttribute('aria-disabled', 'true');
        const reasonId = button.getAttribute('aria-describedby');
        expect(reasonId).toBeTruthy();
        expect(document.getElementById(reasonId as string)).toHaveTextContent(
            'PO ini bukan lagi Draft.',
        );
    });

    it('Draft berwenang: Ubah Draft menjadi tautan aktif ke formulir ubah, tanpa tombol nonaktif', () => {
        renderShow({ can: { update_draft: true } });

        expect(screen.getByRole('link', { name: EDIT })).toHaveAttribute(
            'href',
            '/purchase-orders/po1/edit',
        );
        expect(
            screen.queryByRole('button', { name: EDIT }),
        ).not.toBeInTheDocument();
    });

    it('SH1: tab Usulan Status dan tab Pembayaran memuat panel sungguhan (tanpa placeholder)', () => {
        renderShow({
            tabs: ALL_TABS,
            proposals: [proposalRow({ id: 'p1' })],
            pendingCount: 1,
            payments: paymentsFixture(),
        });

        fireEvent.click(screen.getByRole('tab', { name: /tab_with_count/ }));
        expect(
            screen.getByRole('heading', {
                name: 'status_proposal.panel.title',
            }),
        ).toBeInTheDocument();
        expect(
            screen.queryByText(
                'purchase_order.detail.placeholder.status_proposals',
            ),
        ).not.toBeInTheDocument();

        fireEvent.click(
            screen.getByRole('tab', {
                name: 'purchase_order.detail.tabs.payments',
            }),
        );
        // Tab Pembayaran (6.11d) memuat panel sungguhan, bukan lagi placeholder.
        expect(
            screen.getByRole('heading', {
                name: 'purchase_order_payment.panel.title',
            }),
        ).toBeInTheDocument();
    });

    it('SH2: label tab Usulan Status memuat angka server bila > 0; 0 dan null memakai label polos', () => {
        const { unmount } = renderShow({
            tabs: ALL_TABS,
            proposals: [],
            pendingCount: 4,
        });
        expect(
            screen.getByRole('tab', {
                name: 'purchase_order.detail.tab_with_count {"label":"purchase_order.detail.tabs.status_proposals","count":4}',
            }),
        ).toBeInTheDocument();
        unmount();

        for (const pendingCount of [0, null]) {
            const view = renderShow({
                tabs: ALL_TABS,
                proposals: [],
                pendingCount,
            });
            expect(
                screen.getByRole('tab', {
                    name: 'purchase_order.detail.tabs.status_proposals',
                }),
            ).toBeInTheDocument();
            view.unmount();
        }
    });

    it('SH3: tab Usulan Status tetap aktif saat props dirender ulang dengan data baru (tidak ada efek yang mereset tab)', () => {
        const view = renderShow({
            tabs: ALL_TABS,
            proposals: [proposalRow({ id: 'p1' })],
            pendingCount: 1,
        });

        fireEvent.click(screen.getByRole('tab', { name: /tab_with_count/ }));
        expect(
            screen.getByRole('heading', {
                name: 'status_proposal.panel.title',
            }),
        ).toBeInTheDocument();

        view.rerender(
            <PurchaseOrdersShow
                purchase_order={order('terbit')}
                items={items}
                tabs={ALL_TABS}
                can={none}
                update_draft_blocked_reason={null}
                issue_blocked_reason={null}
                issue_limits={null}
                cancellation={null}
                work_sessions={null}
                open_work_session={null}
                open_blocked_reason={null}
                status_proposals={[
                    proposalRow({ id: 'p1', decision: 'disetujui' }),
                ]}
                pending_proposal_count={0}
                crosscheck={null}
                complete_blocked_reason={null}
                confirmation={null}
                payments={null}
                confirmation_limits={null}
            />,
        );

        expect(
            screen.getByRole('tab', {
                name: 'purchase_order.detail.tabs.status_proposals',
                selected: true,
            }),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('heading', {
                name: 'status_proposal.panel.title',
            }),
        ).toBeInTheDocument();
    });

    it('tab Sesi Kerja memuat panel sungguhan (bukan placeholder) bagi pemegang kapabilitas (V12)', () => {
        renderShow({
            status: 'terbit',
            tabs: ALL_TABS,
            can: { manage_work_sessions: true },
            workSessions: [],
        });

        fireEvent.click(
            screen.getByRole('tab', {
                name: 'purchase_order.detail.tabs.work_sessions',
            }),
        );
        expect(
            screen.getByRole('heading', { name: 'work_session.panel.title' }),
        ).toBeInTheDocument();
        expect(
            screen.getByText('work_session.panel.empty'),
        ).toBeInTheDocument();
        expect(
            screen.queryByText(
                'purchase_order.detail.placeholder.work_sessions',
            ),
        ).not.toBeInTheDocument();
    });

    it('panel penegas netral DA-10 tampil', () => {
        renderShow({});

        expect(screen.getByRole('note').textContent).toBe(
            'purchase_order.detail.status_note',
        );
    });
});

describe('Aksi header menurut status dan wewenang (V5, desktop)', () => {
    const draftAdmin: Partial<PoDetailCan> = {
        update_draft: true,
        issue: true,
        cancel: true,
    };
    const cases: {
        name: string;
        extra: Extra;
        expected: string[];
    }[] = [
        {
            name: 'Draft, Admin/Inventaris: empat aksi',
            extra: { status: 'draft', can: draftAdmin },
            expected: [CANCEL, EDIT, ISSUE, PRINT],
        },
        {
            name: 'Draft, Sie Sarpras: Ubah Draft, Cetak, Batalkan (tanpa Unggah)',
            extra: {
                status: 'draft',
                can: { update_draft: true, cancel: true },
            },
            expected: [CANCEL, EDIT, PRINT],
        },
        {
            name: 'Draft, Bendahara/Sekretariat/Romo: hanya Cetak',
            extra: { status: 'draft' },
            expected: [PRINT],
        },
        {
            name: 'Draft tanpa wewenang cetak (can.print false): tanpa Cetak',
            extra: { status: 'draft', can: { print: false } },
            expected: [],
        },
        {
            name: 'Terbit walau issue_limits terkirim: tanpa Unggah (bersandar pada can.issue)',
            extra: {
                status: 'terbit',
                can: { cancel: true },
                reason: 'bukan Draft',
                forceLimits: true,
            },
            expected: [CANCEL, EDIT, PRINT],
        },
        {
            name: 'Terbit: Ubah Draft nonaktif, Cetak, Batalkan; tanpa Unggah',
            extra: {
                status: 'terbit',
                can: { cancel: true },
                reason: 'bukan Draft',
            },
            expected: [CANCEL, EDIT, PRINT],
        },
        {
            name: 'Dalam Pengerjaan: sama dengan Terbit',
            extra: {
                status: 'dalam_pengerjaan',
                can: { cancel: true },
                reason: 'bukan Draft',
            },
            expected: [CANCEL, EDIT, PRINT],
        },
        {
            name: 'Selesai: Ubah Draft nonaktif dan Cetak saja',
            extra: { status: 'selesai', reason: 'bukan Draft' },
            expected: [EDIT, PRINT],
        },
        {
            name: 'Ditutup: Ubah Draft nonaktif dan Cetak saja',
            extra: { status: 'ditutup', reason: 'bukan Draft' },
            expected: [EDIT, PRINT],
        },
        {
            name: 'Dibatalkan: Ubah Draft nonaktif dan Cetak saja',
            extra: { status: 'dibatalkan', reason: 'bukan Draft' },
            expected: [EDIT, PRINT],
        },
    ];

    it.each(cases)('$name', ({ extra, expected }) => {
        renderShow(extra);

        expect(headerActions()).toEqual([...expected].sort());
        // Tanpa tombol "Ganti berkas" di status mana pun (Q4) dan tanpa pemicu menu Aksi di desktop.
        expect(screen.queryByText(/ganti|replace/i)).not.toBeInTheDocument();
        expect(
            screen.queryByRole('button', {
                name: 'purchase_order.detail.actions.trigger',
            }),
        ).not.toBeInTheDocument();
    });

    it('Cetak adalah tautan Inertia ke halaman cetak', () => {
        renderShow({ status: 'terbit' });

        const print = screen.getByRole('link', { name: PRINT });
        expect(print).toHaveAttribute('href', '/purchase-orders/po1/print');
        expect(print).toHaveAttribute('data-inertia-link');
    });
});

describe('Tab Dokumen (V17)', () => {
    const openDocuments = () =>
        fireEvent.click(
            screen.getByRole('tab', {
                name: 'purchase_order.detail.tabs.documents',
            }),
        );

    it('Terbit dengan dua berkas: tautan unduh biasa (bukan tautan Inertia), waktu unggah WIB, tanpa Ganti', () => {
        renderShow({
            status: 'terbit',
            order: {
                po_type: 'insidental',
                has_offer: true,
                has_signed_scan: true,
                issued_at: '2026-10-16T05:30:00+00:00',
            },
        });
        openDocuments();

        const offer = screen.getByRole('link', {
            name: 'purchase_order.detail.documents.offer_download',
        });
        const signed = screen.getByRole('link', {
            name: 'purchase_order.detail.documents.signed_download',
        });

        expect(offer).toHaveAttribute(
            'href',
            '/purchase-orders/po1/offer/file',
        );
        expect(signed).toHaveAttribute(
            'href',
            '/purchase-orders/po1/signed/file',
        );
        expect(offer).not.toHaveAttribute('data-inertia-link');
        expect(signed).not.toHaveAttribute('data-inertia-link');
        expect(
            screen.getByText(
                `purchase_order.detail.documents.issued_at ${JSON.stringify({
                    at: formatDateTimeWib('2026-10-16T05:30:00+00:00'),
                })}`,
            ),
        ).toBeInTheDocument();
        expect(screen.queryByText(ISSUE)).not.toBeInTheDocument();
        expect(screen.queryByText(/ganti|replace/i)).not.toBeInTheDocument();
    });

    it('Draft tanpa berkas: langkah berikutnya, tanpa tautan unduh', () => {
        renderShow({ status: 'draft' });
        openDocuments();

        expect(
            screen.getByText(
                'purchase_order.detail.documents.signed_none_draft',
            ),
        ).toBeInTheDocument();
        expect(
            screen.getByText('purchase_order.detail.documents.offer_none'),
        ).toBeInTheDocument();
        expect(
            screen.queryByRole('link', { name: /download/ }),
        ).not.toBeInTheDocument();
    });

    it('PO dibatalkan dari Draft: "tidak ada" bagi berkas bertanda tangan, bukan langkah Draft', () => {
        renderShow({ status: 'dibatalkan' });
        openDocuments();

        expect(
            screen.getByText('purchase_order.detail.documents.signed_none'),
        ).toBeInTheDocument();
        expect(
            screen.queryByText(
                'purchase_order.detail.documents.signed_none_draft',
            ),
        ).not.toBeInTheDocument();
    });
});

describe('Panel pembatalan (V18)', () => {
    it('menampilkan alasan dan waktu batal tanpa nama pelaku', () => {
        renderShow({
            status: 'dibatalkan',
            cancellation: {
                reason: 'salah vendor',
                cancelled_at: '2026-10-16T06:00:00+00:00',
            },
        });

        expect(
            screen.getByText('purchase_order.detail.cancellation.title'),
        ).toBeInTheDocument();
        expect(
            screen.getByText(
                'purchase_order.detail.cancellation.reason {"reason":"salah vendor"}',
            ),
        ).toBeInTheDocument();
        expect(
            screen.getByText(
                `purchase_order.detail.cancellation.cancelled_at ${JSON.stringify(
                    { at: formatDateTimeWib('2026-10-16T06:00:00+00:00') },
                )}`,
            ),
        ).toBeInTheDocument();
    });

    it('tidak dirender bila PO tidak dibatalkan', () => {
        renderShow({ status: 'terbit' });

        expect(
            screen.queryByText('purchase_order.detail.cancellation.title'),
        ).not.toBeInTheDocument();
    });
});

describe('Perihal dan Rencana di header Detail PO (6.6c, V29)', () => {
    it('menampilkan Perihal dan rentang Rencana lewat formatCalendarDate (tanpa nol di depan)', () => {
        renderShow({});

        expect(screen.getByText('Perawatan AC')).toBeInTheDocument();
        expect(
            screen.getByText(
                'purchase_order.detail.plan_range {"start":"8 Desember 2025","end":"19 Desember 2025"}',
            ),
        ).toBeInTheDocument();
    });

    it('PO lama tanpa Perihal dan Rencana menampilkan tanda kosong, bukan teks "null"', () => {
        renderShow({
            order: {
                subject: null,
                planned_start_date: null,
                planned_end_date: null,
            },
        });

        expect(
            screen.getAllByText('purchase_order.detail.empty_value'),
        ).toHaveLength(2);
        expect(screen.queryByText(/null/)).not.toBeInTheDocument();
    });

    it('hanya satu tanggal terisi (data tak sah) tidak menampilkan rentang separuh', () => {
        renderShow({
            order: { planned_start_date: '2025-12-08', planned_end_date: null },
        });

        expect(
            screen.queryByText(/purchase_order.detail.plan_range/),
        ).not.toBeInTheDocument();
    });
});

describe('Tab awal dari ?tab= (6.10b, FT3..FT5)', () => {
    let replaceState = vi.spyOn(window.history, 'replaceState');

    const withUrl = (url: string) => {
        page.url = url;
        page.navigations = [];
        replaceState = vi.spyOn(window.history, 'replaceState');
    };

    afterEach(() => {
        page.url = '/purchase-orders/po1';
        page.navigations = [];
        vi.restoreAllMocks();
    });

    it('FT3: ?tab=status_proposals di alamat membuka tab itu (aria-selected, panel berlabel tab itu)', () => {
        withUrl('/purchase-orders/po1?tab=status_proposals');
        renderShow({
            tabs: ALL_TABS.slice(0, 4),
            proposals: [proposalRow()],
            can: { view_status_proposals: true },
        });

        expect(
            screen.getByRole('tab', {
                name: 'purchase_order.detail.tabs.status_proposals',
            }),
        ).toHaveAttribute('aria-selected', 'true');
        expect(
            screen.getByRole('tab', {
                name: 'purchase_order.detail.tabs.assets',
            }),
        ).toHaveAttribute('aria-selected', 'false');
        expect(screen.getByRole('tabpanel')).toHaveAttribute(
            'aria-labelledby',
            'po-tab-status_proposals',
        );
    });

    it('FT3b: tab di alamat yang tidak ada di daftar server (tidak berhak) jatuh ke tab pertama', () => {
        withUrl('/purchase-orders/po1?tab=payments');
        renderShow({});

        expect(
            screen.getByRole('tab', {
                name: 'purchase_order.detail.tabs.assets',
            }),
        ).toHaveAttribute('aria-selected', 'true');
    });

    it('FT4: mengklik tab lain tidak menyentuh alamat atau riwayat peramban', () => {
        withUrl('/purchase-orders/po1?tab=status_proposals');
        renderShow({ tabs: ALL_TABS.slice(0, 4), proposals: [proposalRow()] });

        fireEvent.click(
            screen.getByRole('tab', {
                name: 'purchase_order.detail.tabs.documents',
            }),
        );

        expect(
            screen.getByRole('tab', {
                name: 'purchase_order.detail.tabs.documents',
            }),
        ).toHaveAttribute('aria-selected', 'true');
        expect(page.navigations).toEqual([]);
        expect(replaceState).not.toHaveBeenCalled();
    });

    it('FT5: render ulang dengan alamat berbeda pada pemasangan yang sama tidak mengubah tab', () => {
        withUrl('/purchase-orders/po1?tab=status_proposals');
        const view = renderShow({
            tabs: ALL_TABS.slice(0, 4),
            proposals: [proposalRow()],
        });

        page.url = '/purchase-orders/po1?tab=documents';
        view.rerender(
            showElement({
                tabs: ALL_TABS.slice(0, 4),
                proposals: [proposalRow()],
            }),
        );

        expect(
            screen.getByRole('tab', {
                name: 'purchase_order.detail.tabs.status_proposals',
            }),
        ).toHaveAttribute('aria-selected', 'true');
        expect(
            screen.getByRole('tab', {
                name: 'purchase_order.detail.tabs.documents',
            }),
        ).toHaveAttribute('aria-selected', 'false');
    });
});

describe('Tab Crosscheck dan Dokumen Konfirmasi (6.11b)', () => {
    const crosscheck: NonNullable<PoDetailProps['crosscheck']> = {
        summary: {
            items_total: 1,
            finished_total: 1,
            in_progress: 0,
            not_started: 0,
            unrepairable_count: 0,
            incomplete: [],
            passes: true,
        },
        has_open_session: false,
        assets: [
            {
                asset_number: 'SY-0102-001',
                name: 'Genset',
                state: 'finished',
                started_at: '2026-11-10T01:00:00+00:00',
                finished_at: '2026-11-10T03:00:00+00:00',
                photos_before: 1,
                photos_after: 1,
                work_note: null,
                is_unrepairable: false,
                urgent_note: null,
            },
        ],
    };

    it('tab Crosscheck hanya ada bila server mengirimnya; kliknya menampilkan panel', () => {
        const view = renderShow({
            status: 'dalam_pengerjaan',
            tabs: ['assets', 'crosscheck', 'documents'],
            crosscheck,
        });

        fireEvent.click(
            screen.getByRole('tab', {
                name: 'purchase_order.detail.tabs.crosscheck',
            }),
        );
        expect(
            screen.getByRole('heading', {
                name: 'purchase_order.crosscheck.heading',
            }),
        ).toBeInTheDocument();
        view.unmount();

        renderShow({ status: 'dalam_pengerjaan' });
        expect(
            screen.queryByRole('tab', {
                name: 'purchase_order.detail.tabs.crosscheck',
            }),
        ).not.toBeInTheDocument();
    });

    it('tab Dokumen: scan Konfirmasi ber-TTD = tautan unduh biasa; tanpa scan hanya keterangan', () => {
        const open = () =>
            fireEvent.click(
                screen.getByRole('tab', {
                    name: 'purchase_order.detail.tabs.documents',
                }),
            );
        const view = renderShow({
            status: 'ditutup',
            order: { has_confirmation_scan: true },
            confirmation: {
                issued_at: '2026-11-19T03:00:00+00:00',
                me_name: 'Budi',
                has_scan: true,
            },
        });
        open();

        const link = screen.getByRole('link', {
            name: 'purchase_order.detail.documents.confirmation_download',
        });
        expect(link).toHaveAttribute(
            'href',
            '/purchase-orders/po1/confirmation/file',
        );
        expect(link).not.toHaveAttribute('data-inertia-link');
        view.unmount();

        renderShow({ status: 'selesai' });
        open();
        expect(
            screen.queryByRole('link', {
                name: 'purchase_order.detail.documents.confirmation_download',
            }),
        ).not.toBeInTheDocument();
        expect(
            screen.getByText(
                'purchase_order.detail.documents.confirmation_none',
            ),
        ).toBeInTheDocument();
    });
});

describe('Detail PO: status pembayaran di header (6.11d)', () => {
    it('HP1: baris Pembayaran di header hanya bila server mengirim payment_status; null tampil "tidak berlaku"', () => {
        const { unmount } = renderShow({ status: 'terbit' });
        expect(
            screen.queryByText('purchase_order.detail.payment_status', {
                exact: false,
            }),
        ).not.toBeInTheDocument();
        unmount();

        const view = renderShow({
            status: 'terbit',
            order: { payment_status: 'lunas' },
        });
        expect(
            screen.getByText('purchase_order_payment.status.lunas'),
        ).toBeInTheDocument();
        view.unmount();

        renderShow({ status: 'draft', order: { payment_status: null } });
        expect(
            screen.getByText('purchase_order_payment.status.none'),
        ).toBeInTheDocument();
    });
});
