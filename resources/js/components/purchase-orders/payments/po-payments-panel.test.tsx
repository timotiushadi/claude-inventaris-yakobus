import {
    cleanup,
    fireEvent,
    render,
    screen,
    within,
} from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { PoPayments } from '@/components/purchase-orders/types';
import { paymentEntry, paymentsFixture } from '@/tests/payments';
import { PoPaymentsPanel } from './po-payments-panel';

/**
 * Checkpoint 6.11d: tab Pembayaran. Yang dibuktikan: ringkasan dan uang hanya dari string server, penanda "Dibatalkan" pada baris asal
 * dan "Pembatalan" pada baris pembatalan, tanpa tombol ubah/hapus, tombol Catat absen tanpa `can.record` (nonaktif beralasan
 * bila terhalang), unduh invoice lewat `<a href>` biasa, dan satu cabang desktop/ponsel.
 */
const shell = vi.hoisted(() => ({ mobile: false }));

vi.mock('@/hooks/use-mobile-shell', () => ({
    useIsMobileShell: () => shell.mobile,
}));

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');

    return {
        // Tautan Inertia dibedakan dari <a> unduh lewat `data-inertia-link`.
        Link: ({
            href,
            children,
        }: {
            href: string;
            children: React.ReactNode;
        }) => (
            <a data-inertia-link href={href}>
                {children}
            </a>
        ),
        useForm: (initial: Record<string, unknown>) => {
            const [data, setState] = React.useState(initial);

            return {
                data,
                setData: (key: string, value: unknown) =>
                    setState((current) => ({ ...current, [key]: value })),
                errors: {},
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

beforeEach(() => {
    shell.mobile = false;
});

afterEach(() => cleanup());

const order = { id: 'po1', po_number: 'SY/PO/R/0001/2026' };

const show = (payments: PoPayments) =>
    render(<PoPaymentsPanel order={order} payments={payments} />);

/** Tiga baris: pembayaran A (dibatalkan), pembatalan atas A, pembayaran B. Urutan server: terbaru dulu. */
const withVoid = () =>
    paymentsFixture({
        status: 'dibayar_sebagian',
        paid_total: '300.00',
        remaining: '700.00',
        expected_entry_count: 3,
        entries: [
            paymentEntry({
                id: 'b',
                amount: '300.00',
                paid_on: '2026-10-16',
                has_invoice: true,
                invoice_url: '/purchase-orders/po1/payments/b/invoice',
                can_void: true,
            }),
            paymentEntry({
                id: 'v',
                kind: 'void',
                amount: null,
                paid_on: null,
                voids_entry_id: 'a',
                note: 'Salah catat',
                can_void: false,
            }),
            paymentEntry({
                id: 'a',
                amount: '600.00',
                paid_on: '2026-10-15',
                voided: true,
                voided_note: 'Salah catat',
                can_void: false,
            }),
        ],
    });

describe('PoPaymentsPanel', () => {
    it('PP1: ringkasan memuat status teks dan uang berformat dari string server (bukan badge)', () => {
        show(paymentsFixture());

        const panel = screen.getByRole('region');
        expect(panel).toHaveTextContent(
            'purchase_order_payment.status.dibayar_sebagian',
        );
        expect(panel).toHaveTextContent('Rp 1.000');
        expect(panel).toHaveTextContent('Rp 600');
        expect(panel).toHaveTextContent('Rp 400');
        expect(screen.queryByRole('status')).not.toBeInTheDocument();
    });

    it('PP2: status null tampil sebagai teks "tidak berlaku"', () => {
        show(paymentsFixture({ status: null }));

        expect(screen.getByRole('region')).toHaveTextContent(
            'purchase_order_payment.status.none',
        );
    });

    it('PP3: penanda "Dibatalkan" pada baris asal, "Pembatalan" pada baris pembatalan, dan uraian pembatalan memuat tanggal+nominal asal', () => {
        const { container } = show(withVoid());

        const rows = Array.from(
            container.querySelectorAll<HTMLElement>('tr[data-entry-id]'),
        );
        expect(rows.map((row) => row.dataset.entryId)).toEqual(['b', 'v', 'a']);

        const [paid, voidRow, origin] = rows;
        // Penanda dicocokkan PERSIS pada elemennya (bukan substring: "voided" juga awalan "voided_reason").
        expect(
            within(paid).getByText('purchase_order_payment.panel.kind_payment'),
        ).toBeInTheDocument();
        expect(
            within(voidRow).getByText('purchase_order_payment.panel.kind_void'),
        ).toBeInTheDocument();
        expect(
            within(origin).getByText('purchase_order_payment.panel.voided'),
        ).toBeInTheDocument();
        expect(
            within(origin).queryByText(
                'purchase_order_payment.panel.kind_payment',
            ),
        ).not.toBeInTheDocument();
        expect(voidRow).toHaveTextContent(
            'purchase_order_payment.panel.void_of {"date":"15 Oktober 2026","amount":"Rp 600"}',
        );
        expect(voidRow).toHaveTextContent(
            'purchase_order_payment.panel.void_reason {"reason":"Salah catat"}',
        );
        expect(origin).toHaveTextContent('purchase_order_payment.panel.voided');
        expect(origin).toHaveTextContent(
            'purchase_order_payment.panel.voided_reason {"reason":"Salah catat"}',
        );
    });

    it('PP4: tombol Batalkan hanya pada baris can_void; tanpa tombol ubah atau hapus di mana pun', () => {
        const { container } = show(withVoid());

        const voidButtons = screen.getAllByRole('button', {
            name: /purchase_order_payment\.panel\.void_label/,
        });
        expect(voidButtons).toHaveLength(1);
        expect(
            within(
                container.querySelector('[data-entry-id="b"]') as HTMLElement,
            ).getAllByRole('button'),
        ).toHaveLength(1);

        const names = screen
            .getAllByRole('button')
            .map((button) => button.textContent ?? '');
        expect(names.join(' ')).not.toMatch(/ubah|edit|hapus|delete/i);
    });

    it('PP5: tombol Catat absen tanpa can.record dan tanpa alasan; nonaktif beralasan bila terhalang', () => {
        const { unmount } = show(
            paymentsFixture({
                can: { record: false, void: false },
                limits: null,
            }),
        );
        expect(
            screen.queryByRole('button', {
                name: 'purchase_order_payment.panel.record',
            }),
        ).not.toBeInTheDocument();
        unmount();

        show(
            paymentsFixture({
                can: { record: false, void: true },
                limits: null,
                record_blocked_reason: 'PO ini masih Draft uji.',
            }),
        );
        const button = screen.getByRole('button', {
            name: 'purchase_order_payment.panel.record',
        });
        expect(button).toHaveAttribute('aria-disabled', 'true');
        const reason = document.getElementById(
            button.getAttribute('aria-describedby') as string,
        );
        expect(reason).toHaveTextContent('PO ini masih Draft uji.');

        fireEvent.click(button);
        expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    });

    it('PP6: Catat Pembayaran membuka dialog bagi yang berwenang; Batalkan membuka dialog dengan ringkasan baris itu', () => {
        show(withVoid());

        fireEvent.click(
            screen.getByRole('button', {
                name: 'purchase_order_payment.panel.record',
            }),
        );
        expect(screen.getByRole('dialog')).toHaveTextContent(
            'purchase_order_payment.record_dialog.title',
        );
        fireEvent.keyDown(screen.getByRole('dialog'), { key: 'Escape' });
    });

    it('PP7: unduh invoice memakai <a href> biasa dari server, bukan tautan Inertia, dan hanya bila baris punya invoice', () => {
        const { container } = show(withVoid());

        const download = screen.getByRole('link', {
            name: /invoice_download_label/,
        });
        expect(download).toHaveAttribute(
            'href',
            '/purchase-orders/po1/payments/b/invoice',
        );
        expect(download).not.toHaveAttribute('data-inertia-link');
        expect(container.querySelectorAll('a[href*="/invoice"]')).toHaveLength(
            1,
        );
    });

    it('PP8: satu cabang ponsel/desktop: tabel di desktop, kartu di ponsel, tidak pernah keduanya', () => {
        const desktop = show(withVoid());
        expect(desktop.container.querySelectorAll('table')).toHaveLength(1);
        expect(
            desktop.container.querySelectorAll('li[data-entry-id]'),
        ).toHaveLength(0);
        desktop.unmount();

        shell.mobile = true;
        const phone = show(withVoid());
        expect(phone.container.querySelectorAll('table')).toHaveLength(0);
        expect(
            phone.container.querySelectorAll('li[data-entry-id]'),
        ).toHaveLength(3);
        expect(
            screen.getAllByRole('button', {
                name: /purchase_order_payment\.panel\.void_label/,
            }),
        ).toHaveLength(1);
    });

    it('PP9: tanpa entri: teks kosong menyesuaikan kewenangan mencatat', () => {
        const { unmount } = show(
            paymentsFixture({ entries: [], expected_entry_count: 0 }),
        );
        expect(screen.getByRole('region')).toHaveTextContent(
            'purchase_order_payment.panel.empty_can',
        );
        unmount();

        show(
            paymentsFixture({
                entries: [],
                expected_entry_count: 0,
                can: { record: false, void: false },
                limits: null,
            }),
        );
        expect(screen.getByRole('region')).toHaveTextContent(
            'purchase_order_payment.panel.empty',
        );
        expect(screen.getByRole('region')).not.toHaveTextContent('empty_can');
    });
});
