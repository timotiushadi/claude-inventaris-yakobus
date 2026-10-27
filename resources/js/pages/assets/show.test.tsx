import { fireEvent, render, screen } from '@testing-library/react';
import type { ComponentProps, ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import AssetsShow from './show';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({
        href,
        children,
    }: {
        href: string | { url: string };
        children: ReactNode;
    }) => <a href={typeof href === 'string' ? href : href.url}>{children}</a>,
}));

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string) => key,
}));

vi.mock('@/components/assets/asset-status-change-trigger', () => ({
    AssetStatusChangeTrigger: () => null,
}));

vi.mock('@/components/assets/child-items/child-items-a-tab', () => ({
    ChildItemsATab: (props: {
        canManage: boolean;
        lockedReason: string | null;
        statusName: string;
        items: unknown[];
    }) => (
        <div data-testid="child-items-a-tab">
            {String(props.canManage)}|{props.lockedReason}|{props.statusName}|
            {props.items.length}
        </div>
    ),
}));

vi.mock('@/components/assets/child-items/child-items-b-tab', () => ({
    ChildItemsBTab: (props: {
        canManage: boolean;
        lockedReason: string | null;
        statusName: string;
        items: unknown[];
        pieceCount: { pieces: number };
    }) => (
        <div data-testid="child-items-b-tab">
            {String(props.canManage)}|{props.lockedReason}|{props.statusName}|
            {props.items.length}|{props.pieceCount.pieces}
        </div>
    ),
}));

vi.mock(
    '@/components/assets/maintenance-schedule/maintenance-schedule-tab',
    () => ({
        // Mencetak prop yang diteruskan show.tsx: canManage|lockedReason|tenggat|petunjuk kategori.
        MaintenanceScheduleTab: (props: {
            canManage: boolean;
            lockedReason: string | null;
            schedule: { next_due_at: string | null } | null;
            hint: { category_needs_schedule: boolean } | null;
        }) => (
            <div data-testid="maintenance-schedule-tab">
                {String(props.canManage)}|{props.lockedReason}|
                {props.schedule?.next_due_at}|
                {String(props.hint?.category_needs_schedule)}
            </div>
        ),
    }),
);

vi.mock(
    '@/components/assets/maintenance-records/maintenance-history-tab',
    () => ({
        // Mencetak prop yang diteruskan show.tsx: canRecord|lockedReason|jumlah catatan|jumlah opsi|tenggat jadwal.
        MaintenanceHistoryTab: (props: {
            canRecord: boolean;
            lockedReason: string | null;
            records: unknown[];
            options: unknown[] | null;
            schedule: { next_due_at: string | null } | null;
        }) => (
            <div data-testid="maintenance-history-tab">
                {String(props.canRecord)}|{props.lockedReason}|
                {props.records.length}|{props.options?.length ?? 'null'}|
                {props.schedule?.next_due_at ?? 'null'}
            </div>
        ),
    }),
);

const asset = {
    id: 'a1',
    asset_number: 'SY-0102-001',
    name: 'Kursi Lipat',
    name_note: null,
    location_id: 'loc-1',
    brand: null,
    model_type: null,
    serial_number: null,
    category: '01 · Furnitur',
    main_location: null,
    room: 'Aula',
    division: 'Liturgi',
    unit_type: 'benda_sendiri',
    status: {
        name: 'Baik',
        dihitung_aset_aktif: true,
        wajib_diaudit: true,
        mengunci_transaksi: false,
    },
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

const renderShow = (
    edit: boolean,
    tabs: string[] = ['summary'],
    lockedReason: string | null = null,
    extra: Partial<ComponentProps<typeof AssetsShow>> = {},
) =>
    render(
        <AssetsShow
            asset={asset}
            status_history={[]}
            tabs={tabs}
            changeable_statuses={[]}
            change_status_blocked_reason={null}
            child_items_a={[]}
            child_item_settlements={[]}
            child_items_locked_reason={lockedReason}
            child_items_b={[]}
            child_item_status_history={[]}
            piece_count={{
                unit_type: 'benda_sendiri',
                counted_parent: true,
                pieces: 1,
            }}
            child_item_b_options={null}
            move_blocked_reason={null}
            transfer_options={null}
            transfers={[]}
            current_loan={null}
            lend_blocked_reason={null}
            loan_options={null}
            loans={[]}
            can={{
                change_status: false,
                manage_child_items: true,
                print_sticker: false,
                edit,
                move: false,
                lend: false,
                return_loan: false,
            }}
            {...extra}
        />,
    );

describe('Detail Aset: tombol Edit', () => {
    it('tidak dirender tanpa can.edit', () => {
        renderShow(false);

        expect(
            screen.queryByRole('link', { name: 'asset_detail.edit' }),
        ).toBeNull();
    });

    it('dirender sebagai tautan ke halaman edit bila can.edit', () => {
        renderShow(true);

        expect(
            screen.getByRole('link', { name: 'asset_detail.edit' }),
        ).toHaveAttribute('href', '/assets/a1/edit');
    });
});

describe('Detail Aset: tab Item Anak', () => {
    it('tab Tipe A merender komponen tab dengan prop server, bukan placeholder', () => {
        renderShow(false, ['summary', 'child_a', 'child_b'], 'alasan');

        fireEvent.click(
            screen.getByRole('tab', { name: 'asset_detail.tabs.child_a' }),
        );

        expect(screen.getByTestId('child-items-a-tab')).toHaveTextContent(
            'true|alasan|Baik|0',
        );
        expect(
            screen.queryByText('asset_detail.placeholder.child_a'),
        ).toBeNull();
    });

    it('tab Tipe B merender komponen tab dengan prop server, bukan placeholder', () => {
        renderShow(false, ['summary', 'child_a', 'child_b'], 'alasan');

        fireEvent.click(
            screen.getByRole('tab', { name: 'asset_detail.tabs.child_b' }),
        );

        expect(screen.getByTestId('child-items-b-tab')).toHaveTextContent(
            'true|alasan|Baik|0|1',
        );
        expect(
            screen.queryByText('asset_detail.placeholder.child_b'),
        ).toBeNull();
        expect(screen.queryByTestId('child-items-a-tab')).toBeNull();
    });

    it('tab fase lain (Riwayat Penyusutan) tetap placeholder', () => {
        renderShow(false, ['summary', 'depreciation_history']);

        fireEvent.click(
            screen.getByRole('tab', {
                name: 'asset_detail.tabs.depreciation_history',
            }),
        );

        expect(
            screen.getByText('asset_detail.placeholder.depreciation_history'),
        ).toBeInTheDocument();
    });

    it('tab Riwayat Pemeliharaan merender komponen tab dengan prop server dan bukan placeholder', () => {
        renderShow(false, ['summary', 'maintenance_history'], null, {
            maintenance_records: [
                {
                    id: 'r1',
                    maintenance_date: '2026-10-20',
                    work_type_name: 'Servis AC',
                    cost: '1250000.50',
                    condition_note: null,
                    photo_before_url: null,
                    photo_after_url: null,
                    created_by_name: 'Budi',
                    created_at: '2026-10-20T03:00:00+00:00',
                },
            ],
            maintenance_record_locked_reason: 'terkunci',
            maintenance_record_options: [{ id: 'w1', name: 'Servis AC' }],
            maintenance_record_schedule: {
                next_due_at: '2026-11-30',
                is_active: true,
            },
            can: {
                change_status: false,
                manage_child_items: false,
                record_maintenance: true,
                print_sticker: false,
                edit: false,
                move: false,
                lend: false,
                return_loan: false,
            },
        });

        fireEvent.click(
            screen.getByRole('tab', {
                name: 'asset_detail.tabs.maintenance_history',
            }),
        );

        expect(screen.getByTestId('maintenance-history-tab')).toHaveTextContent(
            'true|terkunci|1|1|2026-11-30',
        );
        expect(
            screen.queryByText('asset_detail.placeholder.maintenance_history'),
        ).toBeNull();
    });

    it('tab Jadwal meneruskan can.manage_maintenance_schedule apa adanya (true) walau Item Anak tidak berwenang', () => {
        renderShow(false, ['summary', 'schedule'], null, {
            maintenance_schedule_hint: { category_needs_schedule: false },
            can: {
                change_status: false,
                manage_child_items: false,
                manage_maintenance_schedule: true,
                print_sticker: false,
                edit: false,
                move: false,
                lend: false,
                return_loan: false,
            },
        });

        fireEvent.click(
            screen.getByRole('tab', { name: 'asset_detail.tabs.schedule' }),
        );

        expect(
            screen.getByTestId('maintenance-schedule-tab'),
        ).toHaveTextContent('true|');
    });

    it('tab Jadwal merender komponen tab dengan prop jadwal sendiri, terpisah dari Item Anak', () => {
        renderShow(false, ['summary', 'schedule'], 'alasan-anak', {
            maintenance_schedule: {
                is_active: true,
                interval_type: 'month',
                interval_value: 6,
                interval_basis: 'paid',
                last_maintained_at: '2026-04-30',
                next_due_at: '2026-10-31',
            },
            maintenance_schedule_hint: { category_needs_schedule: true },
            maintenance_schedule_locked_reason: 'alasan-jadwal',
            can: {
                change_status: false,
                manage_child_items: true,
                manage_maintenance_schedule: false,
                print_sticker: false,
                edit: false,
                move: false,
                lend: false,
                return_loan: false,
            },
        });

        fireEvent.click(
            screen.getByRole('tab', { name: 'asset_detail.tabs.schedule' }),
        );

        expect(
            screen.getByTestId('maintenance-schedule-tab'),
        ).toHaveTextContent('false|alasan-jadwal|2026-10-31|true');
        expect(
            screen.queryByText('asset_detail.placeholder.schedule'),
        ).toBeNull();
    });
});

describe('Detail Aset: baris tab (TabStrip)', () => {
    const NINE_TABS = [
        'summary',
        'child_a',
        'child_b',
        'status_history',
        'movement_history',
        'files',
        'schedule',
        'maintenance_history',
        'depreciation_history',
    ];
    const scrollTo = vi.fn();
    const original = Object.getOwnPropertyDescriptor(
        HTMLElement.prototype,
        'scrollTo',
    );
    const originalScrollIntoView = Object.getOwnPropertyDescriptor(
        HTMLElement.prototype,
        'scrollIntoView',
    );
    const scrollIntoView = vi.fn();
    const windowScrollTo = vi.fn();

    const prepare = () => {
        Object.defineProperty(HTMLElement.prototype, 'scrollTo', {
            configurable: true,
            writable: true,
            value: scrollTo,
        });
        Object.defineProperty(HTMLElement.prototype, 'scrollIntoView', {
            configurable: true,
            writable: true,
            value: scrollIntoView,
        });
        vi.stubGlobal('scrollTo', windowScrollTo);
        scrollTo.mockClear();
    };

    afterEach(() => {
        if (original) {
            Object.defineProperty(HTMLElement.prototype, 'scrollTo', original);
        } else {
            delete (HTMLElement.prototype as unknown as Record<string, unknown>)
                .scrollTo;
        }

        // Pulihkan scrollIntoView yang dipasang prepare() (jangan bocor antar test).
        if (originalScrollIntoView) {
            Object.defineProperty(
                HTMLElement.prototype,
                'scrollIntoView',
                originalScrollIntoView,
            );
        } else {
            delete (HTMLElement.prototype as unknown as Record<string, unknown>)
                .scrollIntoView;
        }

        vi.unstubAllGlobals();
        scrollIntoView.mockClear();
        windowScrollTo.mockClear();
    });

    it('T1 sembilan tab satu garis: tepat satu terpilih, tidak membungkus, tiap tab target sentuh 44px', () => {
        renderShow(false, NINE_TABS);

        const list = screen.getByRole('tablist', {
            name: 'asset_detail.tabs_label',
        });
        const tabs = screen.getAllByRole('tab');

        expect(tabs).toHaveLength(9);
        expect(
            tabs.filter((tab) => tab.getAttribute('aria-selected') === 'true'),
        ).toHaveLength(1);
        expect(list.classList).toContain('flex-nowrap');
        expect(list.classList).toContain('overflow-x-auto');
        expect(list.classList).not.toContain('flex-wrap');
        for (const tab of tabs) {
            expect(tab.classList).toContain('min-h-11');
            expect(tab.classList).toContain('shrink-0');
            expect(tab.classList).toContain('whitespace-nowrap');
        }
    });

    it('T1b garis fokus keyboard ke DALAM tombol di kedua cabang kelas (tab aktif dan tidak aktif), supaya tidak terpotong overflow-x-auto', () => {
        renderShow(false, NINE_TABS);

        const tabs = screen.getAllByRole('tab');
        const active = tabs.filter(
            (tab) => tab.getAttribute('aria-selected') === 'true',
        );
        const inactive = tabs.filter(
            (tab) => tab.getAttribute('aria-selected') !== 'true',
        );

        expect(active).toHaveLength(1);
        expect(inactive.length).toBeGreaterThan(0);
        for (const tab of [...active, ...inactive]) {
            expect(tab.classList).toContain('focus-visible:-outline-offset-2');
        }
    });

    it('T1c remah roti terakhir menunjuk Detail Aset yang sedang dibuka (bukan Daftar Aset)', () => {
        const layout = (
            AssetsShow as unknown as {
                layout: (props: { asset: { id: string } }) => {
                    breadcrumbs: { href: { url: string } }[];
                };
            }
        ).layout({ asset: { id: 'a-9' } });

        expect(layout.breadcrumbs[0].href.url.endsWith('/assets')).toBe(true);
        expect(layout.breadcrumbs[1].href.url.endsWith('/assets/a-9')).toBe(
            true,
        );
    });

    it('T2 tab aktif digulir lewat scrollTo milik daftar (bukan scrollIntoView / jendela)', () => {
        prepare();
        renderShow(false, NINE_TABS);

        const list = screen.getByRole('tablist');
        const eighth = screen.getAllByRole('tab')[7];
        Object.defineProperty(list, 'clientWidth', {
            configurable: true,
            value: 390,
        });
        Object.defineProperty(eighth, 'offsetLeft', {
            configurable: true,
            value: 700,
        });
        Object.defineProperty(eighth, 'offsetWidth', {
            configurable: true,
            value: 100,
        });
        scrollTo.mockClear();

        fireEvent.click(eighth);

        // 700 - (390 - 100) / 2
        expect(scrollTo).toHaveBeenCalledTimes(1);
        expect(scrollTo).toHaveBeenCalledWith({ left: 555 });
        expect(scrollTo.mock.contexts[0]).toBe(list);
        expect(scrollIntoView).toHaveBeenCalledTimes(0);
        expect(windowScrollTo).toHaveBeenCalledTimes(0);
    });

    it('T3 End lalu ArrowRight kembali ke tab pertama: fokus pindah dan daftar digulir ke kiri', () => {
        prepare();
        renderShow(false, NINE_TABS);

        const tabs = screen.getAllByRole('tab');
        fireEvent.keyDown(tabs[0], { key: 'End' });
        expect(tabs[8]).toHaveAttribute('aria-selected', 'true');
        expect(tabs[8]).toHaveFocus();

        scrollTo.mockClear();
        fireEvent.keyDown(tabs[8], { key: 'ArrowRight' });

        expect(tabs[0]).toHaveAttribute('aria-selected', 'true');
        expect(tabs[0]).toHaveFocus();
        expect(scrollTo).toHaveBeenCalledTimes(1);
        expect(scrollTo).toHaveBeenCalledWith({ left: 0 });
    });

    it('T4 bayangan tepi mengikuti posisi gulir: awal terbuka di kiri, terbalik di ujung kanan', () => {
        const widths = { scrollWidth: 900, clientWidth: 390 };
        const saved = ['scrollWidth', 'clientWidth'].map((name) => [
            name,
            Object.getOwnPropertyDescriptor(Element.prototype, name),
        ]) as [string, PropertyDescriptor | undefined][];
        for (const [name] of saved) {
            Object.defineProperty(Element.prototype, name, {
                configurable: true,
                get() {
                    return (this as Element).getAttribute('role') === 'tablist'
                        ? widths[name as keyof typeof widths]
                        : 0;
                },
            });
        }

        try {
            renderShow(false, NINE_TABS);

            const list = screen.getByRole('tablist');
            const strip = list.parentElement as HTMLElement;

            // Diukur saat dipasang (scrollLeft 0, 390 < 900).
            expect(strip).toHaveAttribute('data-overflow-start', 'false');
            expect(strip).toHaveAttribute('data-overflow-end', 'true');
            const shadows = strip.querySelectorAll('[aria-hidden="true"]');
            expect(shadows).toHaveLength(2);
            for (const shadow of Array.from(shadows)) {
                expect(shadow.classList).toContain('pointer-events-none');
                expect(shadow.className).toContain('from-background');
            }

            Object.defineProperty(list, 'scrollLeft', {
                configurable: true,
                writable: true,
                value: 510,
            });
            fireEvent.scroll(list);

            expect(strip).toHaveAttribute('data-overflow-start', 'true');
            expect(strip).toHaveAttribute('data-overflow-end', 'false');
        } finally {
            for (const [name, descriptor] of saved) {
                if (descriptor) {
                    Object.defineProperty(Element.prototype, name, descriptor);
                }
            }
        }
    });
});

describe('Detail Aset: tab awal dari ?tab= (K-7, 6.4b)', () => {
    afterEach(() => {
        window.history.replaceState({}, '', '/');
    });

    const open = (query: string, tabs: string[]) => {
        window.history.replaceState({}, '', `/assets/a1${query}`);

        return renderShow(false, tabs);
    };

    const selected = () =>
        screen
            .getAllByRole('tab')
            .filter((tab) => tab.getAttribute('aria-selected') === 'true')
            .map((tab) => tab.textContent);

    it('V5: tab yang sah dan ada di tabs server dibuka langsung', () => {
        open('?tab=maintenance_history', ['summary', 'maintenance_history']);

        expect(selected()).toEqual(['asset_detail.tabs.maintenance_history']);
        expect(
            screen.getByTestId('maintenance-history-tab'),
        ).toBeInTheDocument();
    });

    it('V5: nilai tak dikenal jatuh ke tab pertama', () => {
        open('?tab=tidak_ada', ['summary', 'maintenance_history']);

        expect(selected()).toEqual(['asset_detail.tabs.summary']);
    });

    it('V5: tab yang tidak ada di tabs server (tidak berwenang) jatuh ke tab pertama', () => {
        // Auditor tidak mendapat tab `schedule` dari server; URL tidak dapat membukanya.
        open('?tab=schedule', ['summary', 'maintenance_history']);

        expect(selected()).toEqual(['asset_detail.tabs.summary']);
        expect(
            screen.queryByTestId('maintenance-schedule-tab'),
        ).not.toBeInTheDocument();
    });

    it('V5: tanpa ?tab= tab pertama', () => {
        open('', ['summary', 'maintenance_history']);

        expect(selected()).toEqual(['asset_detail.tabs.summary']);
    });
});
