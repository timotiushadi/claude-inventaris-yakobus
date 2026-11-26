import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { PoPaymentRecordDialog } from './po-payment-record-dialog';

/**
 * Checkpoint 6.11d: dialog Catat Pembayaran. Yang dibuktikan: badan persis dan nominal string MENTAH, id dan hitungan baris
 * DIBEKUKAN saat dibuka, aturan tutup (G-290 T2: HANYA bila `payments.expected_entry_count` di props berubah; konflik dan
 * `errors.amount` menahan dialog), 413 lewat `onHttpException`, dan berkas tanpa `capture`.
 */
type Options = {
    onStart?: () => void;
    onSuccess?: (page: { props: unknown }) => void;
    onHttpException?: (response: { status: number }) => boolean | void;
    preserveState?: boolean;
    forceFormData?: boolean;
};
type PostCall = {
    url: string;
    options: Options;
    payload: Record<string, unknown>;
};

const inertia = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
    processing: false,
    transformer: null as ((data: never) => Record<string, unknown>) | null,
    calls: [] as unknown[],
}));

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');

    return {
        useForm: (initial: Record<string, unknown>) => {
            const [data, setState] = React.useState(initial);

            return {
                data,
                setData: (key: string, value: unknown) =>
                    setState((current) => ({ ...current, [key]: value })),
                errors: inertia.errors,
                processing: inertia.processing,
                progress: null,
                transform: (
                    callback: (data: never) => Record<string, unknown>,
                ) => {
                    inertia.transformer = callback;
                },
                post: (url: string, options: Options) => {
                    options.onStart?.();
                    inertia.calls.push({
                        url,
                        options,
                        payload: inertia.transformer
                            ? inertia.transformer(data as never)
                            : data,
                    });
                },
            };
        },
    };
});

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

const calls = () => inertia.calls as PostCall[];

beforeEach(() => {
    inertia.errors = {};
    inertia.processing = false;
    inertia.transformer = null;
    inertia.calls = [];
});

afterEach(() => cleanup());

const limits = {
    note_max: 1000,
    invoice_max_kb: 10240,
    invoice_extensions: ['pdf', 'jpg', 'png'],
};

const payments = (count = 2, remaining = '400.00') => ({
    expected_entry_count: count,
    remaining,
    limits,
});

const dialog = (
    props: { count?: number; onOpenChange?: (open: boolean) => void } = {},
) => (
    <PoPaymentRecordDialog
        open
        onOpenChange={props.onOpenChange ?? vi.fn()}
        order={{ id: 'po1', po_number: 'SY/PO/R/0001/2026' }}
        payments={payments(props.count)}
    />
);

const amountBox = () =>
    screen.getByLabelText(
        'purchase_order_payment.record_dialog.amount_label',
    ) as HTMLInputElement;
const submitButton = () =>
    screen.getByRole('button', {
        name: /^purchase_order_payment\.record_dialog\.(submit|saving)$/,
    });
const typeAmount = (value: string) =>
    fireEvent.change(amountBox(), { target: { value } });

describe('PoPaymentRecordDialog', () => {
    it('PV1: mengirim multipart persis {amount, paid_on, note, expected_entry_count} dengan nominal STRING mentah dan hitungan yang DIBEKUKAN', () => {
        const view = render(dialog({ count: 2 }));

        // Props berubah sesudah dibuka (mis. render ulang dengan hitungan baru): yang terkirim tetap hitungan saat dibuka.
        view.rerender(dialog({ count: 9 }));
        typeAmount('1500000');
        fireEvent.click(submitButton());

        expect(calls()).toHaveLength(1);
        expect(calls()[0].url).toMatch(/\/purchase-orders\/po1\/payments$/);
        expect(calls()[0].options.forceFormData).toBe(true);
        expect(calls()[0].options.preserveState).toBe(true);
        expect(Object.keys(calls()[0].payload).sort()).toEqual([
            'amount',
            'expected_entry_count',
            'note',
            'paid_on',
        ]);
        expect(calls()[0].payload.amount).toBe('1500000');
        expect(typeof calls()[0].payload.amount).toBe('string');
        expect(calls()[0].payload.note).toBeNull();
        expect(calls()[0].payload.expected_entry_count).toBe(2);
        expect(calls()[0].payload.paid_on).toMatch(/^\d{4}-\d{2}-\d{2}$/);
    });

    it('PV2: nominal desimal tetap string mentah ("1500000.5"), tidak diubah menjadi angka', () => {
        render(dialog());
        typeAmount('1.500.000,5');
        fireEvent.click(submitButton());

        expect(calls()[0].payload.amount).toBe('1500000.5');
        expect(typeof calls()[0].payload.amount).toBe('string');
    });

    it('PV3: Simpan terkunci selama nominal kosong; sisa tagihan dari server tampil sebagai teks Rupiah', () => {
        render(dialog());

        expect(submitButton()).toBeDisabled();
        expect(screen.getByRole('dialog')).toHaveTextContent(
            'purchase_order_payment.record_dialog.remaining_note {"remaining":"Rp 400"}',
        );
        fireEvent.click(submitButton());
        expect(calls()).toHaveLength(0);
    });

    it('PV4: invoice hanya ikut bila dipilih, dan isian berkas tanpa atribut capture', () => {
        render(dialog());
        const input = screen.getByLabelText(
            'purchase_order_payment.record_dialog.invoice_label',
        ) as HTMLInputElement;

        expect(input).not.toHaveAttribute('capture');
        expect(input.getAttribute('accept')).toBe('.pdf,.jpg,.png');

        typeAmount('100');
        const file = new File(['x'], 'invoice.pdf', {
            type: 'application/pdf',
        });
        fireEvent.change(input, { target: { files: [file] } });
        fireEvent.click(submitButton());

        expect(calls()[0].payload.invoice).toBe(file);
    });

    it('PV5: menutup HANYA bila expected_entry_count di props berubah; hitungan sama (konflik 302 + toast) membiarkannya terbuka', () => {
        const onOpenChange = vi.fn();
        render(dialog({ count: 2, onOpenChange }));
        typeAmount('100');
        fireEvent.click(submitButton());

        calls()[0].options.onSuccess?.({
            props: { payments: { expected_entry_count: 2 } },
        });
        expect(onOpenChange).not.toHaveBeenCalled();

        calls()[0].options.onSuccess?.({ props: { payments: null } });
        expect(onOpenChange).not.toHaveBeenCalled();

        calls()[0].options.onSuccess?.({
            props: { payments: { expected_entry_count: 3 } },
        });
        expect(onOpenChange).toHaveBeenCalledWith(false);
    });

    it('PV6: errors.amount (lebih bayar) tampil di bawah isian, dialog tetap terbuka dengan isian utuh', () => {
        inertia.errors = { amount: 'Nominal melebihi sisa tagihan uji.' };
        const onOpenChange = vi.fn();
        render(dialog({ onOpenChange }));
        typeAmount('5000');

        expect(screen.getByRole('dialog')).toHaveTextContent(
            'Nominal melebihi sisa tagihan uji.',
        );
        expect(amountBox()).toHaveAttribute('aria-invalid', 'true');

        fireEvent.click(submitButton());
        calls()[0].options.onSuccess?.({
            props: { payments: { expected_entry_count: 2 } },
        });

        expect(onOpenChange).not.toHaveBeenCalled();
        expect(amountBox().value).toBe('5.000');
    });

    it('PV7: 413 ditangani onHttpException (return false, pesan ukuran lokal); status lain diteruskan', () => {
        render(dialog());
        typeAmount('100');
        fireEvent.click(submitButton());

        const handler = calls()[0].options.onHttpException;
        let result: boolean | void = true;

        act(() => {
            result = handler?.({ status: 413 });
        });

        expect(result).toBe(false);
        expect(screen.getByRole('dialog')).toHaveTextContent(
            'purchase_order_payment.record_dialog.invoice_too_large {"max":"10 MB"}',
        );
        expect(handler?.({ status: 500 })).toBeUndefined();
    });

    it('PV9: mengetik "1500000.50" (titik) mengirim "150000050": titik dibaca pemisah ribuan, sen hanya lewat koma (perilaku isian)', () => {
        render(dialog());
        typeAmount('1500000.50');
        expect(amountBox().value).toBe('150.000.050');
        fireEvent.click(submitButton());
        expect(calls()[0].payload.amount).toBe('150000050');

        cleanup();
        inertia.calls = [];
        render(dialog());
        typeAmount('1.500.000,50');
        fireEvent.click(submitButton());
        expect(calls()[0].payload.amount).toBe('1500000.50');
    });

    it('PV8: klik ganda cepat hanya mengirim sekali', () => {
        render(dialog());
        typeAmount('100');
        const button = submitButton();

        fireEvent.click(button);
        fireEvent.click(button);

        expect(calls()).toHaveLength(1);
    });
});
