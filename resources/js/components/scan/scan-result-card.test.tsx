import { fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { clearAllMoveCarts } from '@/hooks/use-move-cart';
import { ScanResultCard } from './scan-result-card';
import type { ScanResult } from './scan-result-card';

vi.mock('@inertiajs/react', () => ({
    Link: ({
        href,
        children,
    }: {
        href: string | { url: string };
        children: ReactNode;
    }) => <a href={typeof href === 'string' ? href : href.url}>{children}</a>,
    usePage: () => ({
        props: { auth: { user: { id: 7 }, active_tenant: { id: 'sy' } } },
    }),
}));

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

vi.mock('@/components/assets/asset-status-change-trigger', () => ({
    AssetStatusChangeTrigger: ({
        allowed,
        blockedReason,
    }: {
        allowed: boolean;
        blockedReason: string | null;
    }) =>
        allowed ? (
            <button
                type="button"
                aria-disabled={blockedReason !== null}
                data-testid="trigger"
            >
                asset_status_change.trigger
                {blockedReason && <span>{blockedReason}</span>}
            </button>
        ) : null,
}));

vi.mock('@/components/assets/asset-transfer-trigger', () => ({
    AssetTransferTrigger: ({
        allowed,
        blockedReason,
        asset,
    }: {
        allowed: boolean;
        blockedReason: string | null;
        asset: { location_id: string };
    }) =>
        allowed ? (
            <button
                type="button"
                aria-disabled={blockedReason !== null}
                data-testid="transfer-trigger"
            >
                {asset.location_id}
                {blockedReason && <span>{blockedReason}</span>}
            </button>
        ) : null,
}));

const base: ScanResult = {
    id: 'a1',
    location_id: 'loc-1',
    asset_number: 'SY-070-000015-2026',
    name: 'Kursi Lipat',
    category: 'Perabot › Kursi',
    room: '0102 · Aula',
    main_location: 'Gedung Utama',
    status: {
        name: 'Baik',
        dihitung_aset_aktif: true,
        wajib_diaudit: true,
        mengunci_transaksi: false,
    },
    is_on_loan: false,
    photo_url: null,
    can: {
        view_detail: true,
        change_status: true,
        move: true,
        lend: false,
        return_loan: false,
    },
    changeable_statuses: [],
    change_status_blocked_reason: null,
    move_blocked_reason: null,
    transfer_options: { rooms: [], reasons: [] },
    current_loan: null,
    lend_blocked_reason: null,
    loan_options: null,
};

const CART_ID = '00000000-0000-4000-8000-000000000001';

beforeEach(() => {
    clearAllMoveCarts();
    window.sessionStorage.clear();
});

describe('ScanResultCard', () => {
    it('menampilkan ringkasan aset dan tautan Lihat Detail', () => {
        render(<ScanResultCard result={base} />);

        expect(screen.getByText('SY-070-000015-2026')).toBeTruthy();
        expect(screen.getByText('Kursi Lipat')).toBeTruthy();
        expect(screen.getByText('Perabot › Kursi')).toBeTruthy();
        expect(screen.getByText('Gedung Utama › 0102 · Aula')).toBeTruthy();
        expect(
            screen.getByRole('link', { name: 'asset_scan.view_detail' }),
        ).toHaveAttribute('href', '/assets/a1');
        expect(
            screen.getByRole('link', { name: 'asset_scan.scan_again' }),
        ).toHaveAttribute('href', '/scan');
    });

    it('memindahkan fokus ke judul kartu saat muncul', () => {
        render(<ScanResultCard result={base} />);

        expect(
            screen.getByRole('heading', { name: 'Kursi Lipat' }),
        ).toHaveFocus();
    });

    it('menampilkan penanda kondisi dipinjamkan hanya bila is_on_loan', () => {
        const { rerender } = render(<ScanResultCard result={base} />);
        expect(screen.queryByText('condition_chip.on_loan')).toBeNull();

        rerender(<ScanResultCard result={{ ...base, is_on_loan: true }} />);
        expect(screen.getByText('condition_chip.on_loan')).toBeTruthy();
    });

    it('V5 menampilkan chip Dalam PO Aktif hanya bila in_active_purchase_order dari server', () => {
        const { rerender } = render(<ScanResultCard result={base} />);
        expect(
            screen.queryByText('condition_chip.in_active_purchase_order'),
        ).toBeNull();

        rerender(
            <ScanResultCard
                result={{ ...base, in_active_purchase_order: true }}
            />,
        );
        expect(
            screen.getByText('condition_chip.in_active_purchase_order'),
        ).toHaveAttribute('data-condition', 'in_active_purchase_order');
    });

    it('merender Ubah Status hanya bila can.change_status', () => {
        const { rerender } = render(<ScanResultCard result={base} />);
        expect(screen.getByTestId('trigger')).toBeTruthy();

        rerender(
            <ScanResultCard
                result={{
                    ...base,
                    can: {
                        view_detail: true,
                        change_status: false,
                        move: true,
                        lend: false,
                        return_loan: false,
                    },
                }}
            />,
        );
        expect(screen.queryByTestId('trigger')).toBeNull();
    });

    it('meneruskan alasan terkunci ke tombol Ubah Status', () => {
        render(
            <ScanResultCard
                result={{
                    ...base,
                    change_status_blocked_reason: 'Status dikunci proses.',
                }}
            />,
        );

        expect(screen.getByTestId('trigger')).toHaveAttribute(
            'aria-disabled',
            'true',
        );
        expect(screen.getByText('Status dikunci proses.')).toBeTruthy();
    });

    it('merender Pindahkan hanya bila can.move dan meneruskan lokasi terkini', () => {
        const { rerender } = render(<ScanResultCard result={base} />);
        expect(screen.getByTestId('transfer-trigger')).toHaveTextContent(
            'loc-1',
        );

        rerender(
            <ScanResultCard
                result={{
                    ...base,
                    can: {
                        view_detail: true,
                        change_status: true,
                        move: false,
                        lend: false,
                        return_loan: false,
                    },
                    transfer_options: null,
                }}
            />,
        );
        expect(screen.queryByTestId('transfer-trigger')).toBeNull();
    });

    it('meneruskan alasan terhalang ke tombol Pindahkan', () => {
        render(
            <ScanResultCard
                result={{
                    ...base,
                    move_blocked_reason: 'Aset sedang dipinjam.',
                    transfer_options: null,
                }}
            />,
        );

        expect(screen.getByTestId('transfer-trigger')).toHaveAttribute(
            'aria-disabled',
            'true',
        );
        expect(
            screen.getAllByText('Aset sedang dipinjam.').length,
        ).toBeGreaterThan(0);
    });

    it('tidak merender aksi modul yang belum ada', () => {
        render(<ScanResultCard result={base} />);

        for (const label of [/pinjam/i, /audit/i, /lend/i]) {
            expect(screen.queryByRole('button', { name: label })).toBeNull();
            expect(screen.queryByRole('link', { name: label })).toBeNull();
        }
    });

    describe('Keranjang Pemindahan Massal (add_to_bulk_move)', () => {
        const cartCard = (overrides: Partial<ScanResult> = {}) => (
            <ScanResultCard result={{ ...base, id: CART_ID, ...overrides }} />
        );

        it('tidak merender tombol keranjang tanpa wewenang pindah', () => {
            render(
                cartCard({
                    can: {
                        view_detail: true,
                        change_status: true,
                        move: false,
                        lend: false,
                        return_loan: false,
                    },
                }),
            );

            expect(screen.queryByText('asset_scan.cart.add')).toBeNull();
        });

        it('menambahkan aset ke keranjang lalu menampilkan hitungan dan tautan', () => {
            render(cartCard());

            fireEvent.click(screen.getByText('asset_scan.cart.add'));

            expect(
                screen.getByText(
                    'asset_scan.cart.in_cart {"count":1,"max":100}',
                ),
            ).toBeTruthy();
            expect(
                screen.getByRole('link', { name: 'asset_scan.cart.open' }),
            ).toHaveAttribute('href', `/movements/bulk?ids%5B%5D=${CART_ID}`);
            expect(
                JSON.parse(
                    window.sessionStorage.getItem(
                        'inventaris.move-cart.v1:sy:7',
                    ) ?? '',
                ).ids,
            ).toEqual([CART_ID]);
        });

        it('menampilkan "Sudah di keranjang" dan dapat mengeluarkannya kembali', () => {
            window.sessionStorage.setItem(
                'inventaris.move-cart.v1:sy:7',
                JSON.stringify({ v: 1, ids: [CART_ID] }),
            );
            render(cartCard());

            expect(screen.getByText('asset_scan.cart.already')).toBeTruthy();

            fireEvent.click(screen.getByText('asset_scan.cart.remove'));

            expect(screen.getByText('asset_scan.cart.add')).toBeTruthy();
            expect(
                window.sessionStorage.getItem('inventaris.move-cart.v1:sy:7'),
            ).toBeNull();
        });

        it('nonaktif beralasan bila aset terhalang dan tidak menambah', () => {
            render(
                cartCard({
                    move_blocked_reason: 'Aset sedang dipinjam.',
                    transfer_options: null,
                }),
            );

            const button = screen.getByRole('button', {
                name: 'asset_scan.cart.add',
            });

            expect(button).toHaveAttribute('aria-disabled', 'true');
            expect(button).toHaveAccessibleDescription('Aset sedang dipinjam.');

            fireEvent.click(button);

            expect(
                window.sessionStorage.getItem('inventaris.move-cart.v1:sy:7'),
            ).toBeNull();
        });

        it('memberi tahu bila keranjang sudah penuh', () => {
            window.sessionStorage.setItem(
                'inventaris.move-cart.v1:sy:7',
                JSON.stringify({
                    v: 1,
                    ids: Array.from(
                        { length: 100 },
                        (_, index) =>
                            `00000000-0000-4000-8000-${String(index + 10).padStart(12, '0')}`,
                    ),
                }),
            );
            render(cartCard());

            fireEvent.click(screen.getByText('asset_scan.cart.add'));

            expect(
                screen.getByText('asset_scan.cart.full {"max":100}'),
            ).toBeTruthy();
            expect(screen.getByText('asset_scan.cart.add')).toBeTruthy();
        });
    });
});

describe('ScanResultCard peminjaman (5.4b)', () => {
    const openLoan = {
        id: 'l1',
        borrower: {
            name: 'Komunitas Lansia',
            institution: 'Paroki Barat',
            internal_tenant: null,
        },
        loan_date: '2026-10-01',
        planned_return_date: '2026-10-05',
        note: null,
        state: 'running' as const,
        days_overdue: null,
        days_remaining: 2,
    };

    it('Pinjamkan hanya bagi pemegang wewenang dan tidak ada bila sudah dipinjam', () => {
        const { rerender } = render(<ScanResultCard result={base} />);
        expect(
            screen.queryByRole('button', { name: 'asset_loan.trigger' }),
        ).toBeNull();

        rerender(
            <ScanResultCard
                result={{
                    ...base,
                    can: { ...base.can, lend: true, return_loan: true },
                    loan_options: { borrowers: [] },
                }}
            />,
        );
        expect(
            screen.getByRole('button', { name: 'asset_loan.trigger' }),
        ).toBeTruthy();

        rerender(
            <ScanResultCard
                result={{
                    ...base,
                    can: { ...base.can, lend: true, return_loan: true },
                    current_loan: openLoan,
                }}
            />,
        );
        expect(
            screen.queryByRole('button', { name: 'asset_loan.trigger' }),
        ).toBeNull();
        expect(
            screen.getByRole('button', { name: 'asset_loan.return_trigger' }),
        ).toBeTruthy();
    });

    it('keadaan macet: Pinjamkan nonaktif beralasan dan tanpa tombol Kembalikan', () => {
        render(
            <ScanResultCard
                result={{
                    ...base,
                    is_on_loan: true,
                    can: { ...base.can, lend: true, return_loan: true },
                    lend_blocked_reason:
                        'Aset ini sudah tercatat sedang dipinjam.',
                }}
            />,
        );

        expect(
            screen.getByRole('button', { name: 'asset_loan.trigger' }),
        ).toHaveAttribute('aria-disabled', 'true');
        expect(
            screen.getByText('Aset ini sudah tercatat sedang dipinjam.'),
        ).toBeTruthy();
        expect(
            screen.queryByRole('button', { name: 'asset_loan.return_trigger' }),
        ).toBeNull();
    });

    it('peminjaman ke Peminjam Internal menandai panel dengan penanda teks sekunder', () => {
        render(
            <ScanResultCard
                result={{
                    ...base,
                    is_on_loan: true,
                    current_loan: {
                        ...openLoan,
                        borrower: {
                            ...openLoan.borrower,
                            internal_tenant: { code: 'KJP' },
                        },
                    },
                }}
            />,
        );

        expect(
            screen.getByText('borrower_internal.tag {"code":"KJP"}'),
        ).toBeTruthy();
    });

    it('peminjaman terlambat memberi chip varian terlambat', () => {
        const { container } = render(
            <ScanResultCard
                result={{
                    ...base,
                    is_on_loan: true,
                    current_loan: {
                        ...openLoan,
                        state: 'overdue',
                        days_overdue: 4,
                        days_remaining: null,
                    },
                }}
            />,
        );

        expect(
            container.querySelector(
                '[data-condition="on_loan"][data-variant="overdue"]',
            ),
        ).not.toBeNull();
    });
});

describe('ScanResultCard kondisi Hibah (5.6a)', () => {
    it('menampilkan chip Dalam Proses Hibah, varian Tertahan bila held', () => {
        const normal = render(
            <ScanResultCard
                result={{
                    ...base,
                    conditions: { grant_in_process: true, held: false },
                }}
            />,
        );
        expect(
            document.querySelector(
                '[data-condition="grant_in_process"]:not([data-variant])',
            ),
        ).not.toBeNull();
        normal.unmount();

        render(
            <ScanResultCard
                result={{
                    ...base,
                    conditions: { grant_in_process: true, held: true },
                }}
            />,
        );
        expect(
            document.querySelector(
                '[data-condition="grant_in_process"][data-variant="held"]',
            ),
        ).not.toBeNull();
    });

    it('tanpa hibah tidak ada chip hibah', () => {
        render(
            <ScanResultCard
                result={{
                    ...base,
                    conditions: { grant_in_process: false, held: false },
                }}
            />,
        );

        expect(
            document.querySelector('[data-condition="grant_in_process"]'),
        ).toBeNull();
    });
});
