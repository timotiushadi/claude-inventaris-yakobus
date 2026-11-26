import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { PoCancelDialog } from './po-cancel-dialog';

/**
 * Checkpoint 6.11d (Q-H3 = A): pemberitahuan "PO ini sudah punya pembayaran Rp x" di dialog Batalkan PO. Angka dari server (string,
 * dibekukan saat dibuka); hanya tampil bila ada nilai bukan nol; pembatalan tidak ditolak (tombol tetap aktif bila alasan terisi).
 */
vi.mock('@inertiajs/react', async () => {
    const React = await import('react');

    return {
        useForm: (initial: Record<string, unknown>) => {
            const [data, setState] = React.useState(initial);

            return {
                data,
                setData: (key: string, value: unknown) =>
                    setState((current) => ({ ...current, [key]: value })),
                errors: {},
                processing: false,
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

afterEach(() => cleanup());

const orderOf = (paid?: string | null) => ({
    id: 'po1',
    po_number: 'SY/PO/R/0001/2026',
    revision: 3,
    status: 'terbit',
    mitra: 'CV Teknik Jaya',
    asset_count: 2,
    open_work_session: null,
    pending_proposal_count: null,
    ...(paid === undefined ? {} : { paid_total: paid }),
});

describe('PoCancelDialog: pemberitahuan pembayaran (6.11d, Q-H3 = A)', () => {
    it('PC1: bernilai bukan nol -> pemberitahuan memuat nominal berformat Rupiah tepat dari string server', () => {
        render(
            <PoCancelDialog
                open
                onOpenChange={vi.fn()}
                order={orderOf('1500000.50')}
            />,
        );

        expect(screen.getByRole('dialog')).toHaveTextContent(
            'purchase_order.cancel.paid_note {"paid":"Rp 1.500.000,50"}',
        );
    });

    it.each([
        ['0.01', 'Rp 0,01'],
        ['10.00', 'Rp 10'],
    ])(
        'PC1b: nilai kecil/bulat %s tetap menampilkan pemberitahuan (%s)',
        (paid, text) => {
            render(
                <PoCancelDialog
                    open
                    onOpenChange={vi.fn()}
                    order={orderOf(paid)}
                />,
            );

            expect(screen.getByRole('dialog')).toHaveTextContent(
                `purchase_order.cancel.paid_note {"paid":"${text}"}`,
            );
        },
    );
    it.each([['0.00'], [null], [undefined]])(
        'PC2: nilai %s tidak menampilkan pemberitahuan',
        (paid) => {
            render(
                <PoCancelDialog
                    open
                    onOpenChange={vi.fn()}
                    order={orderOf(paid)}
                />,
            );

            expect(document.body.textContent).not.toContain('paid_note');
        },
    );

    it('PC3: pembatalan tidak ditolak karena pembayaran: tombol Batalkan PO tetap tersedia (aktif setelah alasan diisi)', () => {
        render(
            <PoCancelDialog
                open
                onOpenChange={vi.fn()}
                order={orderOf('100.00')}
            />,
        );

        expect(
            screen.getByRole('button', {
                name: 'purchase_order.cancel.confirm',
            }),
        ).toBeInTheDocument();
    });
});
