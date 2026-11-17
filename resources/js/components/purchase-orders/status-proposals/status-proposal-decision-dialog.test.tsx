import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import StatusProposalController from '@/actions/App/Http/Controllers/PurchaseOrders/StatusProposalController';
import { proposalRow } from '@/tests/status-proposals';
import { StatusProposalDecisionDialog } from './status-proposal-decision-dialog';
import type { DecisionKind } from './status-proposal-decision-dialog';

type PostCall = {
    url: string;
    options: {
        preserveState?: boolean;
        preserveScroll?: boolean;
        onSuccess?: (page: { props: unknown }) => void;
    };
    payload: Record<string, unknown>;
};

const inertia = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
    processing: false,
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
                transform: () => {},
                post: (
                    url: string,
                    options: PostCall['options'] & { onStart?: () => void },
                ) => {
                    options.onStart?.();
                    inertia.calls.push({ url, options, payload: data });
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

const target = (kind: DecisionKind = 'approve') => ({
    orderId: 'po1',
    proposalId: 'p1',
    kind,
    assetNumber: 'SY-0102-001',
    assetName: 'Genset',
    currentStatus: 'Baik',
    proposedStatus: 'Rusak Berat',
});

const trigger = { current: null as HTMLElement | null };
const heading = { current: null as HTMLElement | null };

const dialog = (
    kind: DecisionKind = 'approve',
    onOpenChange: (open: boolean) => void = vi.fn(),
) => (
    <StatusProposalDecisionDialog
        open
        onOpenChange={onOpenChange}
        target={target(kind)}
        restoreFocusTo={trigger}
        fallbackFocusTo={heading}
    />
);

const noteBox = () =>
    screen.getByLabelText(
        'status_proposal.dialog.note_label',
    ) as HTMLTextAreaElement;
const confirmButton = () =>
    screen.getByRole('button', {
        name: /^status_proposal\.dialog\.(confirm_approve|confirm_reject|saving)$/,
    });
const type = (value: string) =>
    fireEvent.change(noteBox(), { target: { value } });

beforeEach(() => {
    inertia.errors = {};
    inertia.processing = false;
    inertia.calls = [];
});

afterEach(() => {
    cleanup();
});

describe('Dialog Setujui/Tolak usulan status (SD1..SD3)', () => {
    it('SD1: judul memuat nomor aset; penegas Setujui menyebut status tujuan; Tolak menyebut status tidak berubah', () => {
        const { unmount } = render(dialog('approve'));

        const approve = screen.getByRole('dialog');
        expect(approve).toHaveTextContent(
            'status_proposal.dialog.approve_title {"asset":"SY-0102-001"}',
        );
        expect(approve).toHaveTextContent(
            'status_proposal.dialog.approve_body {"asset":"SY-0102-001 · Genset","from":"Baik","to":"Rusak Berat"}',
        );
        unmount();

        render(dialog('reject'));
        const reject = screen.getByRole('dialog');
        expect(reject).toHaveTextContent(
            'status_proposal.dialog.reject_title {"asset":"SY-0102-001"}',
        );
        expect(reject).toHaveTextContent(
            'status_proposal.dialog.reject_body {"asset":"SY-0102-001 · Genset"}',
        );
        expect(reject).not.toHaveTextContent('approve_body');
    });

    it('SD2: catatan kosong atau spasi mengunci Kirim; teks sah membukanya; maxLength 1000 dan penghitung', () => {
        render(dialog());

        expect(confirmButton()).toBeDisabled();
        type('   ');
        expect(confirmButton()).toBeDisabled();
        type('ok');
        expect(confirmButton()).toBeEnabled();
        expect(noteBox().maxLength).toBe(1000);
        expect(
            screen.getByText(
                'status_proposal.dialog.counter {"count":2,"max":1000}',
            ),
        ).toBeInTheDocument();
    });

    it('SD3: Setujui dan Tolak memakai rute masing-masing; badan persis {note} mentah; preserveState dan preserveScroll', () => {
        const { unmount } = render(dialog('approve'));
        type('  ok  ');
        fireEvent.click(confirmButton());

        expect(calls()).toHaveLength(1);
        expect(calls()[0].url).toBe(
            StatusProposalController.approve({
                purchaseOrder: 'po1',
                statusProposal: 'p1',
            }).url,
        );
        expect(calls()[0].payload).toEqual({ note: '  ok  ' });
        expect(Object.keys(calls()[0].payload)).toEqual(['note']);
        expect(calls()[0].options.preserveState).toBe(true);
        expect(calls()[0].options.preserveScroll).toBe(true);
        unmount();

        inertia.calls = [];
        render(dialog('reject'));
        type('tolak');
        fireEvent.click(confirmButton());

        expect(calls()[0].url).toBe(
            StatusProposalController.reject({
                purchaseOrder: 'po1',
                statusProposal: 'p1',
            }).url,
        );
    });
});

describe('Penutupan hanya bila baris final atau hilang (SD5)', () => {
    const submitThen = (props: unknown) => {
        const onOpenChange = vi.fn();
        render(dialog('approve', onOpenChange));
        type('ok');
        fireEvent.click(confirmButton());
        act(() => {
            calls()[0].options.onSuccess?.({ props });
        });

        return onOpenChange;
    };

    it('baris masih menunggu (konflik tampak sukses): dialog tetap terbuka dan catatan utuh', () => {
        const onOpenChange = submitThen({
            status_proposals: [proposalRow({ id: 'p1' })],
        });

        expect(onOpenChange).not.toHaveBeenCalled();
        expect(noteBox().value).toBe('ok');
    });

    it('baris sudah final, hilang, atau tab tidak lagi dikirim: dialog menutup', () => {
        for (const props of [
            {
                status_proposals: [
                    proposalRow({ id: 'p1', decision: 'disetujui' }),
                ],
            },
            { status_proposals: [proposalRow({ id: 'p9' })] },
            { status_proposals: null },
        ]) {
            inertia.calls = [];
            const onOpenChange = submitThen(props);

            expect(onOpenChange).toHaveBeenCalledWith(false);
            cleanup();
        }
    });
});

describe('Galat dan penguncian (SD6, SD7)', () => {
    it('SD6: galat catatan di bawah textarea (aria-invalid); galat kunci lain di kotak form', () => {
        inertia.errors = { note: 'E1', other: 'E2' };
        render(dialog());

        expect(screen.getByText('E1')).toBeInTheDocument();
        expect(noteBox()).toHaveAttribute('aria-invalid', 'true');
        expect(
            document.getElementById(
                noteBox().getAttribute('aria-describedby')?.split(' ')[0] ?? '',
            ),
        ).toHaveTextContent('E1');
        expect(screen.getByRole('alert')).toHaveTextContent('E2');
    });

    it('SD7: dua pengiriman dalam satu act hanya satu permintaan; selama memproses Esc ditolak dan Kembali nonaktif', () => {
        const onOpenChange = vi.fn();
        render(dialog('approve', onOpenChange));
        type('ok');

        act(() => {
            const form = noteBox().closest('form') as HTMLFormElement;
            fireEvent.submit(form);
            fireEvent.submit(form);
        });

        expect(calls()).toHaveLength(1);
        expect(
            screen.getByRole('button', { name: 'status_proposal.dialog.back' }),
        ).toBeDisabled();

        fireEvent.keyDown(screen.getByRole('dialog'), { key: 'Escape' });
        expect(onOpenChange).not.toHaveBeenCalled();
    });
});
