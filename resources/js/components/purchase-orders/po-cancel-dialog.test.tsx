import { act, fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { PoCancelDialog } from './po-cancel-dialog';

type PostCall = {
    url: string;
    options: {
        preserveState?: boolean;
        onSuccess?: (page: { props: unknown }) => void;
    };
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
                post: (
                    url: string,
                    options: PostCall['options'] & { onStart?: () => void },
                ) => {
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

const orderOf = (
    revision = 3,
    status = 'terbit',
    pendingProposalCount: number | null = null,
) => ({
    id: 'po1',
    po_number: 'SY/PO/R/0001/2026',
    revision,
    status,
    mitra: 'CV Teknik Jaya',
    asset_count: 2,
    open_work_session: null,
    pending_proposal_count: pendingProposalCount,
});

const dialog = (
    props: {
        revision?: number;
        status?: string;
        pendingProposalCount?: number | null;
        onOpenChange?: (open: boolean) => void;
    } = {},
) => (
    <PoCancelDialog
        open
        onOpenChange={props.onOpenChange ?? vi.fn()}
        order={orderOf(
            props.revision,
            props.status,
            props.pendingProposalCount,
        )}
    />
);

const reasonBox = () =>
    screen.getByLabelText(
        'purchase_order.cancel.reason_label',
    ) as HTMLTextAreaElement;
const confirmButton = () =>
    screen.getByRole('button', {
        name: /^purchase_order\.cancel\.(confirm|saving)$/,
    });

const type = (value: string) =>
    fireEvent.change(reasonBox(), { target: { value } });

beforeEach(() => {
    inertia.errors = {};
    inertia.processing = false;
    inertia.transformer = null;
    inertia.calls = [];
});

describe('PoCancelDialog (V16)', () => {
    it('ringkasan memuat nomor, Mitra, status, jumlah aset, dan sesi kerja "—"', () => {
        render(dialog());

        const dialogElement = screen.getByRole('dialog');

        expect(dialogElement).toHaveTextContent('SY/PO/R/0001/2026');
        expect(dialogElement).toHaveTextContent('CV Teknik Jaya');
        expect(dialogElement).toHaveTextContent('purchase_order.status.terbit');
        expect(dialogElement).toHaveTextContent(
            /purchase_order\.cancel\.summary\.assets:\s*2/,
        );
        expect(dialogElement).toHaveTextContent(
            /purchase_order\.cancel\.summary\.sessions:\s*purchase_order\.cancel\.sessions_none/,
        );
    });

    it('alasan kosong atau hanya spasi mengunci Batalkan; teks sah membukanya', () => {
        render(dialog());

        expect(confirmButton()).toBeDisabled();

        type('   ');
        expect(confirmButton()).toBeDisabled();

        type('salah vendor');
        expect(confirmButton()).toBeEnabled();
    });

    it('penghitung menghitung karakter dan textarea dibatasi 1000', () => {
        render(dialog());

        expect(
            screen.getByText(
                'purchase_order.cancel.counter {"count":0,"max":1000}',
            ),
        ).toBeInTheDocument();

        type('abcde');

        expect(
            screen.getByText(
                'purchase_order.cancel.counter {"count":5,"max":1000}',
            ),
        ).toBeInTheDocument();
        expect(reasonBox()).toHaveAttribute('maxlength', '1000');
    });

    it('mengirim ke rute pembatalan dengan data persis {reason, expected_revision} yang dibekukan', () => {
        const { rerender } = render(dialog({ revision: 3 }));

        rerender(dialog({ revision: 4 }));
        type('salah vendor');
        fireEvent.click(confirmButton());

        expect(calls()).toHaveLength(1);
        expect(calls()[0].url).toBe('/purchase-orders/po1/cancellation');
        expect(calls()[0].options.preserveState).toBe(true);
        expect(Object.keys(calls()[0].payload).sort()).toEqual([
            'expected_revision',
            'reason',
        ]);
        expect(calls()[0].payload).toEqual({
            reason: 'salah vendor',
            expected_revision: 3,
        });
    });

    it('errors.reason di bawah textarea dengan aria-invalid; galat lain di kotak form', () => {
        inertia.errors = {
            reason: 'Alasan pembatalan wajib diisi.',
            expected_revision: 'Revisi PO wajib diisi.',
        };
        render(dialog());

        expect(reasonBox()).toHaveAttribute('aria-invalid', 'true');
        expect(reasonBox()).toHaveAccessibleDescription(
            expect.stringContaining('Alasan pembatalan wajib diisi.'),
        );

        const alert = screen.getByRole('alert');

        expect(alert).toHaveTextContent('Revisi PO wajib diisi.');
        expect(alert).not.toHaveTextContent('Alasan pembatalan wajib diisi.');
    });

    it('status tetap sama sesudah kirim (konflik): dialog terbuka dan alasan tetap; Dibatalkan: tutup', () => {
        const onOpenChange = vi.fn();
        render(dialog({ onOpenChange }));

        type('salah vendor');
        fireEvent.click(confirmButton());

        act(() => {
            calls()[0].options.onSuccess?.({
                props: { purchase_order: { status: 'terbit' } },
            });
        });

        expect(onOpenChange).not.toHaveBeenCalled();
        expect(reasonBox()).toHaveValue('salah vendor');

        act(() => {
            calls()[0].options.onSuccess?.({
                props: { purchase_order: { status: 'dibatalkan' } },
            });
        });

        expect(onOpenChange).toHaveBeenCalledWith(false);
    });

    it('selama mengirim Esc tidak menutup dialog dan Kembali terkunci', () => {
        const onOpenChange = vi.fn();
        render(dialog({ onOpenChange }));

        type('salah vendor');
        fireEvent.click(confirmButton());

        expect(
            screen.getByRole('button', { name: 'purchase_order.cancel.back' }),
        ).toBeDisabled();

        fireEvent.keyDown(screen.getByRole('dialog'), { key: 'Escape' });

        expect(onOpenChange).not.toHaveBeenCalled();
    });

    it('NIT: teks peringatan netral untuk Draft (aset belum terikat) dan menyebut aset dilepas untuk PO aktif', () => {
        const { unmount } = render(dialog({ status: 'draft' }));

        expect(
            screen.getByText('purchase_order.cancel.warning_draft'),
        ).toBeInTheDocument();
        expect(
            screen.queryByText('purchase_order.cancel.warning'),
        ).not.toBeInTheDocument();
        unmount();

        render(dialog({ status: 'terbit' }));

        expect(
            screen.getByText('purchase_order.cancel.warning'),
        ).toBeInTheDocument();
        expect(
            screen.queryByText('purchase_order.cancel.warning_draft'),
        ).not.toBeInTheDocument();
    });

    it('NIT: penghitung tidak diumumkan setiap ketikan (tanpa aria-live)', () => {
        render(dialog());
        type('abc');

        const counter = screen.getByText(
            'purchase_order.cancel.counter {"count":3,"max":1000}',
        );

        expect(counter).not.toHaveAttribute('aria-live');
    });
});

describe('PoCancelDialog: sesi kerja berjalan (V11, 6.7c)', () => {
    it('sesi berjalan: SPK sebagai teks dan catatan bahwa sesi ikut ditutup', () => {
        const spk = '<img src=x onerror=alert(1)>';
        const { container } = render(
            <PoCancelDialog
                open
                onOpenChange={vi.fn()}
                order={{
                    ...orderOf(),
                    open_work_session: {
                        spk_number: spk,
                        state: 'open',
                        deadline_date: '2026-12-20',
                    },
                }}
            />,
        );

        const dialogElement = screen.getByRole('dialog');

        expect(dialogElement).toHaveTextContent(
            `purchase_order.cancel.sessions_running ${JSON.stringify({ spk })}`,
        );
        expect(dialogElement).not.toHaveTextContent(
            'purchase_order.cancel.sessions_none',
        );
        expect(
            screen.getByText('purchase_order.cancel.sessions_close_note'),
        ).toBeInTheDocument();
        expect(document.querySelector('img')).toBeNull();
        expect(container.querySelector('img')).toBeNull();
    });

    it('tanpa sesi berjalan: "—" dan tanpa catatan', () => {
        render(dialog());

        expect(screen.getByRole('dialog')).toHaveTextContent(
            /purchase_order\.cancel\.summary\.sessions:\s*purchase_order\.cancel\.sessions_none/,
        );
        expect(
            screen.queryByText('purchase_order.cancel.sessions_close_note'),
        ).not.toBeInTheDocument();
    });
});

describe('Pemberitahuan usulan status menunggu (SC1)', () => {
    const note = () => screen.queryByRole('note');

    it('angka > 0 dari server tampil di role="note"; 0 dan null tidak dirender (tanpa teks "null")', () => {
        const { unmount } = render(dialog({ pendingProposalCount: 3 }));
        expect(note()).toHaveTextContent(
            'purchase_order.cancel.proposals_note {"count":3}',
        );
        unmount();

        for (const value of [0, null]) {
            const view = render(dialog({ pendingProposalCount: value }));
            expect(note()).toBeNull();
            expect(document.body.textContent).not.toContain('proposals_note');
            expect(document.body.textContent).not.toContain('null');
            view.unmount();
        }
    });

    it('angka dibekukan saat dialog dibuka: props baru (5) tidak mengubah 3', () => {
        const view = render(dialog({ pendingProposalCount: 3 }));

        view.rerender(dialog({ pendingProposalCount: 5 }));

        expect(note()).toHaveTextContent('"count":3');
        expect(note()).not.toHaveTextContent('"count":5');
    });
});
