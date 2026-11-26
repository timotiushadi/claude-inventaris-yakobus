import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { createRef } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { PoPaymentVoidDialog } from './po-payment-void-dialog';
import type { VoidTarget } from './po-payment-void-dialog';

/**
 * Checkpoint 6.11d: dialog Batalkan Pembayaran. Yang dibuktikan: alasan wajib, badan persis {reason, expected_entry_count} dengan
 * id dan hitungan DIBEKUKAN, ringkasan beku, dan aturan tutup (G-290 T2: HANYA bila hitungan baris di props berubah).
 */
type Options = {
    onStart?: () => void;
    onSuccess?: (page: { props: unknown }) => void;
    preserveState?: boolean;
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

const target = (count = 3): VoidTarget => ({
    orderId: 'po1',
    paymentId: 'pay1',
    paidOn: '2026-10-15',
    amount: '600.00',
    expectedEntryCount: count,
    reasonMax: 1000,
});

const dialog = (
    props: { count?: number; onOpenChange?: (open: boolean) => void } = {},
) => (
    <PoPaymentVoidDialog
        open
        onOpenChange={props.onOpenChange ?? vi.fn()}
        target={target(props.count)}
        restoreFocusTo={createRef<HTMLElement>()}
        fallbackFocusTo={createRef<HTMLElement>()}
    />
);

const reasonBox = () =>
    screen.getByLabelText(
        'purchase_order_payment.void_dialog.reason_label',
    ) as HTMLTextAreaElement;
const confirmButton = () =>
    screen.getByRole('button', {
        name: /^purchase_order_payment\.void_dialog\.(confirm|saving)$/,
    });
const type = (value: string) =>
    fireEvent.change(reasonBox(), { target: { value } });

describe('PoPaymentVoidDialog', () => {
    it('PW1: alasan wajib: kosong atau spasi mengunci Batalkan Pembayaran dan tidak mengirim', () => {
        render(dialog());

        expect(confirmButton()).toBeDisabled();
        type('   ');
        expect(confirmButton()).toBeDisabled();
        fireEvent.click(confirmButton());
        expect(calls()).toHaveLength(0);

        type('Salah catat');
        expect(confirmButton()).toBeEnabled();
    });

    it('PW2: mengirim persis {reason, expected_entry_count} ke rute void dengan hitungan yang DIBEKUKAN saat dibuka', () => {
        const view = render(dialog({ count: 3 }));

        view.rerender(dialog({ count: 8 }));
        type('Salah catat');
        fireEvent.click(confirmButton());

        expect(calls()).toHaveLength(1);
        expect(calls()[0].url).toMatch(
            /\/purchase-orders\/po1\/payments\/pay1\/void$/,
        );
        expect(calls()[0].options.preserveState).toBe(true);
        expect(calls()[0].payload).toEqual({
            reason: 'Salah catat',
            expected_entry_count: 3,
        });
    });

    it('PW3: ringkasan tanggal dan nominal dari server tampil sebagai teks dan batas 1000 dipasang sebagai maxLength', () => {
        render(dialog());

        const summary = screen.getByRole('dialog');
        expect(summary).toHaveTextContent('15 Oktober 2026');
        expect(summary).toHaveTextContent('Rp 600');
        expect(reasonBox().maxLength).toBe(1000);
    });

    it('PW6: batas alasan dibaca dari target (nilai server), bukan konstanta klien', () => {
        render(
            <PoPaymentVoidDialog
                open
                onOpenChange={vi.fn()}
                target={{ ...target(), reasonMax: 321 }}
                restoreFocusTo={createRef<HTMLElement>()}
                fallbackFocusTo={createRef<HTMLElement>()}
            />,
        );

        expect(reasonBox().maxLength).toBe(321);
        expect(screen.getByRole('dialog')).toHaveTextContent('"max":321');
    });

    it('PW4: menutup HANYA bila expected_entry_count di props berubah; hitungan sama membiarkannya terbuka dengan alasan utuh', () => {
        const onOpenChange = vi.fn();
        render(dialog({ count: 3, onOpenChange }));
        type('Salah catat');
        fireEvent.click(confirmButton());

        calls()[0].options.onSuccess?.({
            props: { payments: { expected_entry_count: 3 } },
        });
        expect(onOpenChange).not.toHaveBeenCalled();
        expect(reasonBox().value).toBe('Salah catat');

        calls()[0].options.onSuccess?.({
            props: { payments: { expected_entry_count: 4 } },
        });
        expect(onOpenChange).toHaveBeenCalledWith(false);
    });

    it('PW5: galat reason tampil di bawah isian; galat lain (payment) masuk kotak galat form', () => {
        inertia.errors = {
            reason: 'Alasan uji.',
            payment: 'Baris pembatalan uji.',
        };
        render(dialog());

        expect(screen.getByRole('dialog')).toHaveTextContent('Alasan uji.');
        expect(screen.getByRole('dialog')).toHaveTextContent(
            'Baris pembatalan uji.',
        );
        expect(reasonBox()).toHaveAttribute('aria-invalid', 'true');
    });
});
