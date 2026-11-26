import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
    within,
} from '@testing-library/react';
import type { AnchorHTMLAttributes, ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import AssetController from '@/actions/App/Http/Controllers/Assets/AssetController';
import FollowUpController from '@/actions/App/Http/Controllers/Maintenance/FollowUpController';
import PurchaseOrderScreenController from '@/actions/App/Http/Controllers/PurchaseOrders/PurchaseOrderScreenController';
import type { FollowUpsPageProps } from '@/components/follow-ups/types';
import { resetSkeletonRows } from '@/lib/list-skeleton-rows';
import { followUpRow, paginated } from '@/tests/follow-ups';
import { resetDeferred, setDeferredPage } from '@/tests/inertia-deferred';
import FollowUpsIndex from './index';

type PostCall = {
    url: string;
    payload: Record<string, unknown>;
};

const inertia = vi.hoisted(() => ({
    gets: [] as { url: string; params: unknown; options: unknown }[],
    posts: [] as unknown[],
    mobile: false,
}));

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');

    return {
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
        Deferred: (await import('@/tests/inertia-deferred')).Deferred,
        router: {
            get: (url: string, params: unknown, options: unknown) => {
                inertia.gets.push({ url, params, options });
            },
            reload: (await import('@/tests/inertia-deferred')).reload,
        },
        // Meniru siklus penuh Inertia: mulai, sukses, selesai (tanpa mengubah props; props diatur test lewat rerender).
        useForm: (initial: Record<string, unknown>) => {
            const [data, setState] = React.useState(initial);

            return {
                data,
                setData: (key: string, value: unknown) =>
                    setState((current) => ({ ...current, [key]: value })),
                errors: {},
                processing: false,
                post: (
                    url: string,
                    options: {
                        onStart?: () => void;
                        onSuccess?: (page: { props: unknown }) => void;
                        onFinish?: () => void;
                    },
                ) => {
                    options.onStart?.();
                    inertia.posts.push({ url, payload: data });
                    options.onSuccess?.({ props: {} });
                    options.onFinish?.();
                },
            };
        },
    };
});

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

vi.mock('@/hooks/use-mobile-shell', () => ({
    useIsMobileShell: () => inertia.mobile,
}));

const posts = () => inertia.posts as PostCall[];

const allCan = {
    view_asset: true,
    move: true,
    view_purchase_order: true,
    close: true,
};

const XSS = '<img src=x onerror=alert(1)>';

const page = (props: Partial<FollowUpsPageProps> = {}, rescued = false) => {
    const merged: FollowUpsPageProps = {
        follow_ups: paginated([followUpRow()]),
        filters: {},
        has_any: true,
        open_count: 1,
        can: allCan,
        ...props,
    };

    setDeferredPage(merged, rescued ? ['follow_ups'] : []);

    return <FollowUpsIndex {...merged} />;
};

const assetNumbers = () =>
    screen
        .getAllByText(/^SY-F\d+$/)
        .map((element) => element.textContent as string);

beforeEach(() => {
    resetDeferred();
    resetSkeletonRows();
    inertia.gets = [];
    inertia.posts = [];
    inertia.mobile = false;
});

afterEach(() => {
    cleanup();
});

describe('Daftar Tindak Lanjut (SCR-G11): isi baris', () => {
    it('FV1: urutan DOM = urutan fixture (klien tidak mengurutkan ulang)', () => {
        render(
            page({
                follow_ups: paginated([
                    followUpRow({
                        id: 'f3',
                        created_at: '2026-11-17T03:00:00+00:00',
                    }),
                    followUpRow({
                        id: 'f1',
                        created_at: '2026-11-15T03:00:00+00:00',
                    }),
                    followUpRow({
                        id: 'f2',
                        created_at: '2026-11-16T03:00:00+00:00',
                    }),
                ]),
            }),
        );

        expect(assetNumbers()).toEqual(['SY-F3', 'SY-F1', 'SY-F2']);
    });

    it('FV2: empat asal berlabel berbeda dan "Usulan Vendor" muncul tepat empat kali', () => {
        render(
            page({
                follow_ups: paginated([
                    followUpRow({ id: 'f1', origin: 'disetujui' }),
                    followUpRow({ id: 'f2', origin: 'ditolak' }),
                    followUpRow({
                        id: 'f3',
                        origin: 'ditolak',
                        auto_rejection: 'po_dibatalkan',
                    }),
                    followUpRow({
                        id: 'f4',
                        origin: 'ditolak',
                        auto_rejection: 'po_ditutup',
                    }),
                ]),
            }),
        );

        const table = within(screen.getByRole('table'));
        expect(table.getAllByText('follow_up.row.source')).toHaveLength(4);
        expect(
            table.getAllByText('follow_up.row.origin_approved'),
        ).toHaveLength(1);
        expect(
            table.getAllByText('follow_up.row.origin_rejected'),
        ).toHaveLength(1);
        expect(
            table.getAllByText('status_proposal.auto_rejected.po_dibatalkan'),
        ).toHaveLength(1);
        expect(
            table.getAllByText('status_proposal.auto_rejected.po_ditutup'),
        ).toHaveLength(1);
    });

    it('FV3: umur ditampilkan apa adanya dari server (0 dan 7) dan baris ditutup tanpa umur', () => {
        render(
            page({
                follow_ups: paginated([
                    followUpRow({ id: 'f1', age_days: 0 }),
                    followUpRow({ id: 'f2', age_days: 7 }),
                    followUpRow({
                        id: 'f3',
                        status: 'ditutup',
                        age_days: null,
                        closed_by_name: 'Petugas Dua',
                        closed_at: '2026-11-16T03:00:00+00:00',
                        closed_note: 'selesai',
                        can: { close: false },
                    }),
                ]),
            }),
        );

        expect(
            screen.getByText('follow_up.row.age {"count":0}'),
        ).toBeInTheDocument();
        expect(
            screen.getByText('follow_up.row.age {"count":7}'),
        ).toBeInTheDocument();
        expect(screen.getAllByText(/^follow_up\.row\.age /)).toHaveLength(2);
    });

    it.each([
        [true, true, true],
        [true, false, false],
        [false, true, false],
        [false, false, false],
    ])(
        'FV4: tautan Pindahkan hanya bila view_asset=%s dan move=%s -> %s, hanya di baris terbuka',
        (viewAsset, move, shown) => {
            render(
                page({
                    can: { ...allCan, view_asset: viewAsset, move },
                    follow_ups: paginated([
                        followUpRow({ id: 'f1' }),
                        followUpRow({
                            id: 'f2',
                            status: 'ditutup',
                            age_days: null,
                            can: { close: false },
                        }),
                    ]),
                }),
            );

            const links = screen.queryAllByRole('link', {
                name: 'follow_up.actions.move',
            });

            if (shown) {
                expect(links).toHaveLength(1);
                expect(links[0]).toHaveAttribute(
                    'href',
                    AssetController.show('a-f1').url,
                );
            } else {
                expect(links).toHaveLength(0);
            }
        },
    );

    it('FV5: Penghapusan dan Penggantian nonaktif beralasan (aria-disabled, tanpa atribut disabled) dan tidak melakukan apa pun', () => {
        render(page());

        for (const [name, reason] of [
            ['follow_up.actions.dispose', 'follow_up.row.unavailable_dispose'],
            ['follow_up.actions.replace', 'follow_up.row.unavailable_replace'],
        ]) {
            const button = screen.getByRole('button', { name });
            expect(button).toHaveAttribute('aria-disabled', 'true');
            expect(button).not.toHaveAttribute('disabled');
            const described = document.getElementById(
                button.getAttribute('aria-describedby') as string,
            );
            expect(described).toHaveTextContent(reason);

            fireEvent.click(button);
        }

        expect(inertia.gets).toHaveLength(0);
        expect(inertia.posts).toHaveLength(0);
    });

    it.each([true, false])(
        'FV6: tautan "Lihat usulan" ke tab Usulan Status hanya bila view_purchase_order=%s',
        (allowed) => {
            render(page({ can: { ...allCan, view_purchase_order: allowed } }));

            const link = screen.queryByRole('link', {
                name: 'follow_up.row.view_proposal',
            });

            if (allowed) {
                expect(link).toHaveAttribute(
                    'href',
                    '/purchase-orders/po1?tab=status_proposals',
                );
                expect(link).toHaveAttribute(
                    'href',
                    PurchaseOrderScreenController.show('po1', {
                        query: { tab: 'status_proposals' },
                    }).url,
                );
            } else {
                expect(link).not.toBeInTheDocument();
            }
        },
    );

    it.each([true, false])(
        'FV7: nomor aset tautan atau teks menurut view_asset=%s',
        (allowed) => {
            render(page({ can: { ...allCan, view_asset: allowed } }));

            const link = screen.queryByRole('link', { name: 'SY-F1' });

            if (allowed) {
                expect(link).toHaveAttribute(
                    'href',
                    AssetController.show('a-f1').url,
                );
            } else {
                expect(link).not.toBeInTheDocument();
                expect(screen.getByText('SY-F1')).toBeInTheDocument();
            }
        },
    );

    it('FV8: teks bebas bermuatan HTML dirender sebagai teks (tanpa elemen img)', () => {
        const { container } = render(
            page({
                follow_ups: paginated([
                    followUpRow({
                        status: 'ditutup',
                        age_days: null,
                        can: { close: false },
                        closed_by_name: XSS,
                        closed_at: '2026-11-16T03:00:00+00:00',
                        closed_note: XSS,
                        proposal: {
                            ...followUpRow().proposal,
                            vendor_note: XSS,
                            decision_note: XSS,
                            decided_by_name: XSS,
                        },
                    }),
                ]),
            }),
        );

        fireEvent.click(
            screen.getByRole('button', { name: /^follow_up\.row\.details/ }),
        );

        expect(container.querySelectorAll('img')).toHaveLength(0);
        expect(document.body.querySelectorAll('img')).toHaveLength(0);
        expect(screen.getAllByText(XSS).length).toBeGreaterThanOrEqual(2);
    });

    it('FV9: satu cabang tata letak: tabel di desktop, daftar kartu di ponsel; tombol Tutup = jumlah baris terbuka', () => {
        const rows = [
            followUpRow({ id: 'f1' }),
            followUpRow({ id: 'f2' }),
            followUpRow({
                id: 'f3',
                status: 'ditutup',
                age_days: null,
                can: { close: false },
            }),
        ];

        const desktop = render(page({ follow_ups: paginated(rows) }));
        expect(screen.getByRole('table')).toBeInTheDocument();
        expect(desktop.container.querySelector('ul')).toBeNull();
        expect(
            screen.getAllByRole('button', { name: 'follow_up.actions.close' }),
        ).toHaveLength(2);
        desktop.unmount();

        inertia.mobile = true;
        const mobile = render(page({ follow_ups: paginated(rows) }));
        expect(screen.queryByRole('table')).not.toBeInTheDocument();
        expect(mobile.container.querySelectorAll('ul')).toHaveLength(1);
        expect(
            screen.getAllByRole('button', { name: 'follow_up.actions.close' }),
        ).toHaveLength(2);
        expect(
            screen.queryByRole('button', { name: /^follow_up\.row\.details/ }),
        ).not.toBeInTheDocument();
    });

    it('FV12: kepala memakai open_count dari server, bukan jumlah baris', () => {
        render(
            page({
                open_count: 9,
                follow_ups: paginated([
                    followUpRow({ id: 'f1' }),
                    followUpRow({ id: 'f2' }),
                ]),
            }),
        );

        expect(
            screen.getByText('follow_up.list.open_count {"count":9}'),
        ).toBeInTheDocument();
    });

    it('FV13: nama pengguna kosong tampil "—" (kunci empty_value), tidak pernah teks null', () => {
        render(
            page({
                follow_ups: paginated([
                    followUpRow({
                        proposal: {
                            ...followUpRow().proposal,
                            decided_by_name: null,
                        },
                    }),
                    followUpRow({
                        id: 'f2',
                        status: 'ditutup',
                        age_days: null,
                        can: { close: false },
                        closed_by_name: null,
                        closed_at: null,
                    }),
                ]),
            }),
        );

        for (const button of screen.getAllByRole('button', {
            name: /^follow_up\.row\.details/,
        })) {
            fireEvent.click(button);
        }

        expect(document.body.textContent).toContain(
            'status_proposal.row.empty_value',
        );
        expect(document.body.textContent).not.toMatch(/null/);
        expect(document.body.textContent).toContain(
            'status_proposal.row.decided_by {"name":"status_proposal.row.empty_value"}',
        );
        expect(document.body.textContent).toContain(
            'follow_up.row.closed_by {"name":"status_proposal.row.empty_value","time":"status_proposal.row.empty_value"}',
        );
    });

    it('FV14: baris ditutup menampilkan penutup, waktu, dan catatan; tanpa Tutup, Pindahkan, Penghapusan, Penggantian', () => {
        render(
            page({
                follow_ups: paginated([
                    followUpRow({
                        status: 'ditutup',
                        age_days: null,
                        can: { close: false },
                        closed_by_name: 'Petugas Dua',
                        closed_at: '2026-11-16T03:00:00+00:00',
                        closed_note: 'Catatan penutupan uji',
                    }),
                ]),
            }),
        );

        expect(
            screen.getByText(/^follow_up\.row\.closed_by /),
        ).toHaveTextContent('Petugas Dua');
        fireEvent.click(
            screen.getByRole('button', { name: /^follow_up\.row\.details/ }),
        );
        expect(screen.getByText('Catatan penutupan uji')).toBeInTheDocument();

        for (const name of [
            'follow_up.actions.close',
            'follow_up.actions.dispose',
            'follow_up.actions.replace',
        ]) {
            expect(
                screen.queryByRole('button', { name }),
            ).not.toBeInTheDocument();
        }

        expect(
            screen.queryByRole('link', { name: 'follow_up.actions.move' }),
        ).not.toBeInTheDocument();
    });

    it('FV15: keputusan manual = "Diputuskan oleh" + Catatan keputusan; otomatis = "Pembatal PO" + Alasan pembatalan', () => {
        render(
            page({
                follow_ups: paginated([
                    followUpRow({ id: 'f1' }),
                    followUpRow({
                        id: 'f2',
                        origin: 'ditolak',
                        auto_rejection: 'po_dibatalkan',
                    }),
                ]),
            }),
        );

        const [manual, automatic] = screen.getAllByRole('button', {
            name: /^follow_up\.row\.details/,
        });
        fireEvent.click(manual);
        let regions = screen.getAllByRole('region');
        expect(regions).toHaveLength(1);
        expect(regions[0]).toHaveTextContent('status_proposal.row.decided_by');
        expect(regions[0]).toHaveTextContent(
            'status_proposal.row.decision_note',
        );
        expect(regions[0]).not.toHaveTextContent(
            'status_proposal.row.canceller',
        );

        fireEvent.click(automatic);
        regions = screen.getAllByRole('region');
        expect(regions).toHaveLength(2);
        expect(regions[1]).toHaveTextContent('status_proposal.row.canceller');
        expect(regions[1]).toHaveTextContent(
            'status_proposal.row.cancel_reason',
        );
        expect(regions[1]).not.toHaveTextContent(
            'status_proposal.row.decided_by',
        );
    });

    it('FV15b (6.11b): keputusan otomatis saat PO ditutup = "Penutup PO" + "Catatan", bukan label pembatalan', () => {
        render(
            page({
                follow_ups: paginated([
                    followUpRow({
                        id: 'f3',
                        origin: 'ditolak',
                        auto_rejection: 'po_ditutup',
                    }),
                ]),
            }),
        );

        fireEvent.click(
            screen.getAllByRole('button', {
                name: /^follow_up\.row\.details/,
            })[0],
        );
        const region = screen.getAllByRole('region')[0];

        expect(region).toHaveTextContent('status_proposal.row.closer');
        expect(region).toHaveTextContent('status_proposal.row.closing_note');
        expect(region).not.toHaveTextContent('status_proposal.row.canceller');
        expect(region).not.toHaveTextContent(
            'status_proposal.row.cancel_reason',
        );
        expect(region).not.toHaveTextContent('status_proposal.row.decided_by');
    });
    it('FV16: prop tertunda belum ada = kerangka; server gagal = panel galat dengan Coba Lagi', () => {
        const first = render(page({ follow_ups: undefined }));
        expect(screen.getByTestId('list-skeleton')).toBeInTheDocument();
        first.unmount();

        render(page({ follow_ups: undefined }, true));
        expect(screen.getByRole('alert')).toHaveTextContent(
            'deferred_list.failed',
        );
        expect(
            screen.getByRole('button', { name: 'deferred_list.retry' }),
        ).toBeInTheDocument();
    });

    it('FV17: tombol Rincian membuka dan menutup baris rincian (aria-expanded + region)', () => {
        render(page());

        const button = screen.getByRole('button', {
            name: /^follow_up\.row\.details/,
        });
        expect(button).toHaveAttribute('aria-expanded', 'false');
        expect(screen.queryByRole('region')).not.toBeInTheDocument();

        fireEvent.click(button);
        expect(button).toHaveAttribute('aria-expanded', 'true');
        expect(screen.getByRole('region')).toHaveAttribute(
            'id',
            button.getAttribute('aria-controls') as string,
        );

        fireEvent.click(button);
        expect(screen.queryByRole('region')).not.toBeInTheDocument();
    });
});

describe('Daftar Tindak Lanjut (SCR-G11): keadaan kosong dan filter', () => {
    const empty = paginated([], { total: 0 });

    it('FV10: empat keadaan kosong tidak tertukar; Reset hanya di keadaan tersaring', () => {
        // (1) belum ada sama sekali (filters: [] dari PHP)
        const none = render(
            page({
                follow_ups: empty,
                has_any: false,
                open_count: 0,
                filters: [],
            }),
        );
        expect(screen.getByText('follow_up.empty.none')).toBeInTheDocument();
        expect(screen.queryByRole('search')).not.toBeInTheDocument();
        expect(
            screen.queryByRole('button', { name: 'follow_up.filters.reset' }),
        ).not.toBeInTheDocument();
        none.unmount();

        // (2) semua sudah ditangani
        const done = render(
            page({ follow_ups: empty, open_count: 0, filters: [] }),
        );
        expect(
            screen.getByText('follow_up.empty.all_done'),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('link', { name: 'follow_up.empty.see_closed' }),
        ).toHaveAttribute(
            'href',
            FollowUpController.index({ query: { status: 'ditutup' } }).url,
        );
        expect(
            screen.queryByRole('button', { name: 'follow_up.filters.reset' }),
        ).not.toBeInTheDocument();
        done.unmount();

        // (3) tersaring kosong
        const filtered = render(
            page({ follow_ups: empty, filters: { asset: 'zzz' } }),
        );
        expect(
            screen.getByText('follow_up.empty.filtered'),
        ).toBeInTheDocument();
        expect(
            screen.getAllByRole('button', { name: 'follow_up.filters.reset' }),
        ).toHaveLength(2);
        filtered.unmount();

        // (4) halaman di luar jangkauan
        render(
            page({
                follow_ups: paginated([], {
                    total: 5,
                    current_page: 9,
                    last_page: 1,
                }),
            }),
        );
        expect(
            screen.getByText('deferred_list.out_of_range'),
        ).toBeInTheDocument();
        expect(
            screen.queryByText('follow_up.empty.all_done'),
        ).not.toBeInTheDocument();
        expect(
            screen.queryByText('follow_up.empty.filtered'),
        ).not.toBeInTheDocument();
    });

    it('FV11: Terapkan mengirim hanya kunci terisi dan sah (tanpa status bawaan atau tanggal belum lengkap); Atur Ulang mengirim kosong', () => {
        render(page({ filters: { asset: 'A1' } }));

        fireEvent.change(screen.getByLabelText('follow_up.filters.asset'), {
            target: { value: 'A1' },
        });
        fireEvent.change(screen.getByLabelText('follow_up.filters.from'), {
            target: { value: '01/11/2026' },
        });
        fireEvent.change(screen.getByLabelText('follow_up.filters.to'), {
            target: { value: '15/1' },
        });
        fireEvent.submit(screen.getByRole('search'));

        expect(inertia.gets).toHaveLength(1);
        expect(inertia.gets[0].url).toBe(FollowUpController.index().url);
        expect(inertia.gets[0].params).toEqual({
            asset: 'A1',
            from: '2026-11-01',
        });
        expect(inertia.gets[0].options).toEqual({
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });

        fireEvent.click(
            screen.getAllByRole('button', {
                name: 'follow_up.filters.reset',
            })[0],
        );
        expect(inertia.gets).toHaveLength(2);
        expect(inertia.gets[1].params).toEqual({});
    });

    it('FV11b: status selain bawaan dan asal dikirim; status terbuka (bawaan) tidak', () => {
        render(page());

        fireEvent.change(screen.getByLabelText('follow_up.filters.status'), {
            target: { value: 'semua' },
        });
        fireEvent.change(screen.getByLabelText('follow_up.filters.origin'), {
            target: { value: 'ditolak' },
        });
        fireEvent.submit(screen.getByRole('search'));
        expect(inertia.gets[0].params).toEqual({
            status: 'semua',
            origin: 'ditolak',
        });

        fireEvent.change(screen.getByLabelText('follow_up.filters.status'), {
            target: { value: 'terbuka' },
        });
        fireEvent.submit(screen.getByRole('search'));
        expect(inertia.gets[1].params).toEqual({ origin: 'ditolak' });
    });
});

describe('Dialog Tutup di halaman (FD4, FD5, FD8, FD9)', () => {
    const rows = () => [followUpRow({ id: 'f1' }), followUpRow({ id: 'f2' })];

    const openDialogOnF1 = () => {
        fireEvent.click(
            screen.getAllByRole('button', {
                name: 'follow_up.actions.close',
            })[0],
        );
        fireEvent.change(screen.getByLabelText('follow_up.dialog.note_label'), {
            target: { value: 'catatan' },
        });
    };

    const submit = () =>
        fireEvent.click(
            screen.getByRole('button', { name: 'follow_up.dialog.confirm' }),
        );

    it('FD4: dialog terbuka tetap menutup baris f1 walau props diganti dengan baris baru di depan', () => {
        const { rerender } = render(page({ follow_ups: paginated(rows()) }));
        openDialogOnF1();

        rerender(
            page({
                follow_ups: paginated([followUpRow({ id: 'f0' }), ...rows()]),
            }),
        );
        submit();

        expect(posts()).toHaveLength(1);
        expect(posts()[0].url).toBe(
            FollowUpController.close({ followUpItem: 'f1' }).url,
        );
        expect(posts()[0].payload).toEqual({ note: 'catatan' });
    });

    it('FD5: aturan tutup diturunkan dari prop follow_ups: kerangka dan baris masih terbuka bertahan; baris ditutup atau hilang menutup', () => {
        const base = () => paginated(rows());

        // (a) kerangka: bertahan, Kirim nonaktif, catatan utuh
        const a = render(page({ follow_ups: base() }));
        openDialogOnF1();
        submit();
        a.rerender(page({ follow_ups: undefined }));
        expect(screen.getByRole('dialog')).toBeInTheDocument();
        expect(
            screen.getByLabelText('follow_up.dialog.note_label'),
        ).toHaveValue('catatan');
        expect(
            screen.getByRole('button', { name: 'follow_up.dialog.confirm' }),
        ).toBeDisabled();
        a.unmount();

        // (b) baris masih terbuka ("coba lagi"): bertahan dengan catatan utuh
        inertia.posts = [];
        const b = render(page({ follow_ups: base() }));
        openDialogOnF1();
        submit();
        b.rerender(page({ follow_ups: base() }));
        expect(screen.getByRole('dialog')).toBeInTheDocument();
        expect(
            screen.getByLabelText('follow_up.dialog.note_label'),
        ).toHaveValue('catatan');
        b.unmount();

        // (c) baris menjadi ditutup: dialog tertutup
        const c = render(page({ follow_ups: base() }));
        openDialogOnF1();
        submit();
        c.rerender(
            page({
                follow_ups: paginated([
                    followUpRow({
                        id: 'f1',
                        status: 'ditutup',
                        age_days: null,
                        can: { close: false },
                        closed_by_name: 'Petugas Satu',
                        closed_at: '2026-11-16T03:00:00+00:00',
                        closed_note: 'catatan',
                    }),
                    followUpRow({ id: 'f2' }),
                ]),
            }),
        );
        expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
        c.unmount();

        // (d) baris hilang dari tampilan: dialog tertutup
        const d = render(page({ follow_ups: base() }));
        openDialogOnF1();
        submit();
        d.rerender(
            page({ follow_ups: paginated([followUpRow({ id: 'f2' })]) }),
        );
        expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    });

    it('FD8: saat daftar kembali ke kerangka dialog dan catatan tetap ada (dialog hidup di luar DeferredList)', () => {
        const { rerender } = render(page({ follow_ups: paginated(rows()) }));
        openDialogOnF1();

        rerender(page({ follow_ups: undefined }));

        expect(screen.getByTestId('list-skeleton')).toBeInTheDocument();
        expect(screen.getByRole('dialog')).toBeInTheDocument();
        expect(
            screen.getByLabelText('follow_up.dialog.note_label'),
        ).toHaveValue('catatan');
    });

    it('FD9: sesudah dialog tertutup karena baris tidak lagi terbuka, dialog tidak terbuka lagi bila baris itu muncul kembali', () => {
        const { rerender } = render(page({ follow_ups: paginated(rows()) }));
        openDialogOnF1();
        rerender(page({ follow_ups: paginated([followUpRow({ id: 'f2' })]) }));
        expect(screen.queryByRole('dialog')).not.toBeInTheDocument();

        // Baris f1 terbuka kembali (mis. pengguna berpindah filter): dialog TIDAK boleh muncul sendiri.
        rerender(page({ follow_ups: paginated(rows()) }));
        expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
        act(() => {});
    });
});
