import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { PurchaseOrderTable } from './po-table';
import type { PurchaseOrderRow } from './po-table';

/**
 * Checkpoint 6.11d: kolom status pembayaran di Daftar PO. Hanya ada bila server mengirim `payment_status` (pemegang
 * `po.payment.view`); teks biasa, bukan badge; null = "tidak berlaku".
 */
vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children }: { href: unknown; children: unknown }) => (
        <a href={typeof href === 'string' ? href : '#'}>{children as string}</a>
    ),
}));

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

afterEach(() => cleanup());

const row = (overrides: Partial<PurchaseOrderRow> = {}): PurchaseOrderRow => ({
    id: 'po1',
    po_number: 'SY/PO/R/0001/2026',
    po_type: 'rutin',
    status: 'terbit',
    mitra_name: 'CV Teknik Jaya',
    subject: null,
    asset_count: 2,
    total_value: '1000.00',
    number_year: 2026,
    ...overrides,
});

describe('PurchaseOrderTable: kolom pembayaran (6.11d)', () => {
    it('PT1: tanpa payment_status di baris, kolom Pembayaran tidak ada sama sekali', () => {
        render(<PurchaseOrderTable rows={[row()]} />);

        expect(
            screen.queryByText('purchase_order.list.columns.payment'),
        ).not.toBeInTheDocument();
        expect(document.body.textContent).not.toContain(
            'purchase_order_payment.status',
        );
    });

    it('PT2: dengan payment_status, kolom ada dan menampilkan teks status per baris (null = tidak berlaku)', () => {
        const { container } = render(
            <PurchaseOrderTable
                rows={[
                    row({ id: 'a', payment_status: 'lunas' }),
                    row({ id: 'b', payment_status: 'belum_dibayar' }),
                    row({ id: 'c', payment_status: null }),
                ]}
            />,
        );

        expect(
            screen.getAllByText('purchase_order.list.columns.payment').length,
        ).toBeGreaterThan(0);
        const body = container.querySelector('tbody') as HTMLElement;
        expect(body).toHaveTextContent('purchase_order_payment.status.lunas');
        expect(body).toHaveTextContent(
            'purchase_order_payment.status.belum_dibayar',
        );
        expect(body).toHaveTextContent('purchase_order_payment.status.none');
        // Teks biasa, bukan badge/status role.
        expect(screen.queryByRole('status')).not.toBeInTheDocument();
    });
});
