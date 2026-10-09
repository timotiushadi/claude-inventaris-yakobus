import { render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { describe, expect, it, vi } from 'vitest';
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
}));

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string) => key,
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
    can: { view_detail: true, change_status: true, move: true },
    changeable_statuses: [],
    change_status_blocked_reason: null,
    move_blocked_reason: null,
    transfer_options: { rooms: [], reasons: [] },
};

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
        expect(screen.getByText('Aset sedang dipinjam.')).toBeTruthy();
    });

    it('tidak merender aksi modul yang belum ada', () => {
        render(<ScanResultCard result={base} />);

        for (const label of [/pinjam/i, /audit/i, /keranjang/i, /lend/i]) {
            expect(screen.queryByRole('button', { name: label })).toBeNull();
            expect(screen.queryByRole('link', { name: label })).toBeNull();
        }
    });
});
