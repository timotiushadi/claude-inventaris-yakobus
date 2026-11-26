import type {
    PoPaymentEntry,
    PoPayments,
} from '@/components/purchase-orders/types';

/** Perlengkapan test tab Pembayaran (6.11d): pembangun persis daftar putih `PurchaseOrderPaymentPayload`. */
export function paymentEntry(
    overrides: Partial<PoPaymentEntry> & { id?: string } = {},
): PoPaymentEntry {
    const id = overrides.id ?? 'e1';

    return {
        id,
        kind: 'payment',
        paid_on: '2026-10-15',
        amount: '600.00',
        note: null,
        has_invoice: false,
        invoice_url: null,
        voided: false,
        voided_note: null,
        voids_entry_id: null,
        created_by_name: 'Bendahara Uji',
        created_at: '2026-10-15T03:00:00+00:00',
        can_void: true,
        ...overrides,
    };
}

export function paymentsFixture(
    overrides: Partial<PoPayments> = {},
): PoPayments {
    return {
        status: 'dibayar_sebagian',
        total_value: '1000.00',
        paid_total: '600.00',
        remaining: '400.00',
        entries: [paymentEntry()],
        expected_entry_count: 1,
        can: { record: true, void: true },
        record_blocked_reason: null,
        limits: {
            note_max: 1000,
            invoice_max_kb: 10240,
            invoice_extensions: ['pdf', 'jpg', 'png'],
        },
        ...overrides,
    };
}
