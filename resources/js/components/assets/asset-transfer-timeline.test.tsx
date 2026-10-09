import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { AssetTransferTimeline } from './asset-transfer-timeline';
import type { TransferEntry } from './asset-transfer-timeline';

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

const entry = (overrides: Partial<TransferEntry> = {}): TransferEntry => ({
    id: 't1',
    created_at: '2026-10-09T17:30:00+00:00',
    kind: 'permanen',
    from_room: '0102 · Aula',
    to_room: '0103 · Sakristi',
    reason: 'Renovasi',
    actor: 'Petugas Satu',
    during_audit_period: false,
    is_cancellation: false,
    cancels: null,
    cancelled_at: null,
    ...overrides,
});

describe('AssetTransferTimeline', () => {
    it('menampilkan baris dengan waktu WIB, asal ke tujuan, alasan, pelaku, dan bentuk', () => {
        render(<AssetTransferTimeline transfers={[entry()]} canMove={false} />);

        // 17.30 UTC tanggal 9 = 00.30 WIB tanggal 10.
        expect(
            screen.getByText(/10 Oktober 2026 pukul 00[.:]30/),
        ).toBeInTheDocument();
        expect(
            screen.getByText(
                'movement_history.transition {"from":"0102 · Aula","to":"0103 · Sakristi"}',
            ),
        ).toBeInTheDocument();
        expect(
            screen.getByText(
                /Renovasi · movement_history\.by \{"name":"Petugas Satu"\} · movement_history\.kind\.permanen/,
            ),
        ).toBeInTheDocument();
    });

    it('baris yang ruangan atau alasannya sudah dibuang tetap tampil namanya', () => {
        render(
            <AssetTransferTimeline
                transfers={[
                    entry({
                        from_room: '0999 · Ruang Lama',
                        reason: 'Alasan Lama',
                    }),
                ]}
                canMove
            />,
        );

        expect(screen.getByText(/0999 · Ruang Lama/)).toBeInTheDocument();
        expect(screen.getByText(/Alasan Lama/)).toBeInTheDocument();
    });

    it('penanda periode audit belum dirender', () => {
        render(
            <AssetTransferTimeline
                transfers={[entry({ during_audit_period: true })]}
                canMove
            />,
        );

        expect(screen.queryByText(/audit/i)).toBeNull();
    });

    it('baris pembatalan diberi penanda teks dan menyebut baris yang dibatalkan, tanpa tombol', () => {
        render(
            <AssetTransferTimeline
                transfers={[
                    entry({
                        id: 'c1',
                        is_cancellation: true,
                        cancels: {
                            id: 't1',
                            occurred_at: '2026-10-09T08:00:00+00:00',
                        },
                    }),
                ]}
                canMove
            />,
        );

        expect(
            screen.getByText('movement_history.cancellation_badge'),
        ).toBeInTheDocument();
        expect(
            screen.getByText(
                /movement_history\.cancels \{"date":"9 Oktober 2026 pukul 15[.:]00"\}/,
            ),
        ).toBeInTheDocument();
        expect(screen.queryByRole('button')).toBeNull();
    });

    it('baris yang sudah dibatalkan dicoret dan diberi penanda teks, tanpa tombol Koreksi', () => {
        render(
            <AssetTransferTimeline
                transfers={[
                    entry({ cancelled_at: '2026-10-09T09:00:00+00:00' }),
                ]}
                canMove
            />,
        );

        expect(
            screen.getByText('movement_history.cancelled_badge'),
        ).toBeInTheDocument();
        expect(
            screen.getByText(
                'movement_history.transition {"from":"0102 · Aula","to":"0103 · Sakristi"}',
            ),
        ).toHaveClass('line-through');
        expect(screen.queryByRole('button')).toBeNull();
        expect(screen.queryByText('movement_correction.trigger')).toBeNull();
    });
    it('keadaan kosong punya dua varian menurut wewenang pindah', () => {
        const { rerender } = render(
            <AssetTransferTimeline transfers={[]} canMove />,
        );
        expect(
            screen.getByText('asset_detail.movement_empty'),
        ).toBeInTheDocument();

        rerender(<AssetTransferTimeline transfers={[]} canMove={false} />);
        expect(
            screen.getByText('asset_detail.movement_empty_readonly'),
        ).toBeInTheDocument();
    });

    it('hanya-tambah: tanpa tombol maupun tautan', () => {
        render(
            <AssetTransferTimeline
                transfers={[entry(), entry({ id: 't2' })]}
                canMove
            />,
        );

        expect(screen.queryByRole('button')).toBeNull();
        expect(screen.queryByRole('link')).toBeNull();
        expect(
            screen.getByText('movement_history.append_only'),
        ).toBeInTheDocument();
    });
});
