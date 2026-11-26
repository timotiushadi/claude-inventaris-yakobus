import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { PoCompleteDialog } from './po-complete-dialog';
import { PoConfirmationCloseDialog } from './po-confirmation-close-dialog';
import { PoConfirmationIssueDialog } from './po-confirmation-issue-dialog';

/**
 * Checkpoint 6.11b: dialog Nyatakan Selesai, Terbitkan Draft Konfirmasi, dan Unggah Draft Konfirmasi bertanda tangan. Yang
 * dibuktikan: badan POST persis, id/revisi beku, aturan tutup (G-290 T2: HANYA bila keadaan di props berubah), kunci galat, 413
 * lewat `onHttpException`, dan pemberitahuan usulan menunggu.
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

const completeOrder = (revision = 4) => ({
    id: 'po1',
    po_number: 'SY/PO/R/0001/2026',
    revision,
    status: 'dalam_pengerjaan',
    mitra: 'CV Teknik Jaya',
    asset_count: 2,
});

describe('PoCompleteDialog', () => {
    it('mengirim persis {expected_revision} ke rute completion dengan revisi yang DIBEKUKAN saat dibuka', () => {
        const view = render(
            <PoCompleteDialog
                open
                onOpenChange={vi.fn()}
                order={completeOrder(4)}
            />,
        );

        view.rerender(
            <PoCompleteDialog
                open
                onOpenChange={vi.fn()}
                order={completeOrder(9)}
            />,
        );
        fireEvent.click(
            screen.getByRole('button', {
                name: 'purchase_order.complete.confirm',
            }),
        );

        expect(calls()).toHaveLength(1);
        expect(calls()[0].url).toMatch(/\/purchase-orders\/po1\/completion$/);
        expect(calls()[0].payload).toEqual({ expected_revision: 4 });
        expect(calls()[0].options.preserveState).toBe(true);
        expect(screen.getByRole('dialog')).toHaveTextContent(
            'SY/PO/R/0001/2026',
        );
        expect(screen.getByRole('dialog')).toHaveTextContent('CV Teknik Jaya');
    });

    it('menutup HANYA bila status di props berubah; status sama (konflik 302 + toast) membiarkannya terbuka', () => {
        const onOpenChange = vi.fn();
        render(
            <PoCompleteDialog
                open
                onOpenChange={onOpenChange}
                order={completeOrder()}
            />,
        );

        fireEvent.click(
            screen.getByRole('button', {
                name: 'purchase_order.complete.confirm',
            }),
        );
        calls()[0].options.onSuccess?.({
            props: { purchase_order: { status: 'dalam_pengerjaan' } },
        });
        expect(onOpenChange).not.toHaveBeenCalled();

        calls()[0].options.onSuccess?.({
            props: { purchase_order: { status: 'selesai' } },
        });
        expect(onOpenChange).toHaveBeenCalledWith(false);
    });

    it('galat penolakan bisnis pada kunci completion tampil di dalam dialog', () => {
        inertia.errors = {
            completion: 'PO belum dapat dinyatakan Selesai uji.',
        };
        render(
            <PoCompleteDialog
                open
                onOpenChange={vi.fn()}
                order={completeOrder()}
            />,
        );

        expect(screen.getByRole('dialog')).toHaveTextContent(
            'PO belum dapat dinyatakan Selesai uji.',
        );
    });

    it('klik ganda cepat hanya mengirim sekali', () => {
        render(
            <PoCompleteDialog
                open
                onOpenChange={vi.fn()}
                order={completeOrder()}
            />,
        );
        const button = screen.getByRole('button', {
            name: 'purchase_order.complete.confirm',
        });

        fireEvent.click(button);
        fireEvent.click(button);

        expect(calls()).toHaveLength(1);
    });
});

describe('PoConfirmationIssueDialog', () => {
    const order = (revision = 5) => ({
        id: 'po1',
        po_number: 'SY/PO/R/0001/2026',
        revision,
    });
    const nameBox = () =>
        screen.getByLabelText(
            'purchase_order.confirmation.issue.me_label',
        ) as HTMLInputElement;
    const submit = () =>
        screen.getByRole('button', {
            name: /^purchase_order\.confirmation\.issue\.(submit|submitting)$/,
        });

    it('nama kosong atau spasi mengunci Terbitkan; batas 100 sebagai maxLength', () => {
        render(
            <PoConfirmationIssueDialog
                open
                onOpenChange={vi.fn()}
                order={order()}
            />,
        );

        expect(submit()).toBeDisabled();
        fireEvent.change(nameBox(), { target: { value: '   ' } });
        expect(submit()).toBeDisabled();
        expect(nameBox()).toHaveAttribute('maxlength', '100');

        fireEvent.change(nameBox(), { target: { value: 'Budi' } });
        expect(submit()).not.toBeDisabled();
    });

    it('mengirim persis {me_name, expected_revision} dengan revisi beku', () => {
        const view = render(
            <PoConfirmationIssueDialog
                open
                onOpenChange={vi.fn()}
                order={order(5)}
            />,
        );
        fireEvent.change(nameBox(), { target: { value: 'Budi Santoso' } });
        view.rerender(
            <PoConfirmationIssueDialog
                open
                onOpenChange={vi.fn()}
                order={order(8)}
            />,
        );
        fireEvent.click(submit());

        expect(calls()[0].url).toMatch(/\/purchase-orders\/po1\/confirmation$/);
        expect(calls()[0].payload).toEqual({
            me_name: 'Budi Santoso',
            expected_revision: 5,
        });
    });

    it('menutup HANYA bila confirmation.issued_at di props menjadi terisi (status/revisi tidak berubah pada Terbitkan)', () => {
        const onOpenChange = vi.fn();
        render(
            <PoConfirmationIssueDialog
                open
                onOpenChange={onOpenChange}
                order={order()}
            />,
        );
        fireEvent.change(nameBox(), { target: { value: 'Budi' } });
        fireEvent.click(submit());

        for (const props of [
            { confirmation: null },
            { purchase_order: { status: 'selesai' }, confirmation: null },
            {},
        ]) {
            calls()[0].options.onSuccess?.({ props });
            expect(onOpenChange).not.toHaveBeenCalled();
        }

        calls()[0].options.onSuccess?.({
            props: { confirmation: { issued_at: '2026-11-19T03:00:00+00:00' } },
        });
        expect(onOpenChange).toHaveBeenCalledWith(false);
    });

    it('galat me_name tampil di bawah isian, galat lain di kotak galat', () => {
        inertia.errors = {
            me_name: 'Nama petugas M&E wajib diisi uji.',
            expected_revision: 'Revisi uji.',
        };
        render(
            <PoConfirmationIssueDialog
                open
                onOpenChange={vi.fn()}
                order={order()}
            />,
        );

        expect(nameBox()).toHaveAttribute('aria-invalid', 'true');
        expect(screen.getByRole('dialog')).toHaveTextContent(
            'Nama petugas M&E wajib diisi uji.',
        );
        expect(screen.getByRole('dialog')).toHaveTextContent('Revisi uji.');
    });
});

describe('PoConfirmationCloseDialog', () => {
    const limits = { max_kb: 10240, extensions: ['pdf', 'jpg'] };
    const order = (
        pending: number | null = null,
        revision = 6,
        status = 'selesai',
    ) => ({
        id: 'po1',
        po_number: 'SY/PO/R/0001/2026',
        revision,
        status,
        pending_proposal_count: pending,
    });
    const dialog = (
        o = order(),
        onOpenChange: (open: boolean) => void = vi.fn(),
    ) => (
        <PoConfirmationCloseDialog
            open
            onOpenChange={onOpenChange}
            order={o}
            limits={limits}
        />
    );
    const fileInput = () =>
        screen.getByLabelText(
            'purchase_order.confirmation.upload.file_label',
        ) as HTMLInputElement;
    const checkbox = () => screen.getByRole('checkbox');
    const submit = () =>
        screen.getByRole('button', {
            name: /^purchase_order\.confirmation\.upload\.(submit|submitting)$/,
        });
    const pdf = () =>
        new File(['x'], 'konfirmasi.pdf', { type: 'application/pdf' });

    it('Unggah terkunci tanpa berkas ATAU tanpa centang; nomor PO tampil', () => {
        render(dialog());

        expect(screen.getByRole('dialog')).toHaveTextContent(
            'SY/PO/R/0001/2026',
        );
        expect(submit()).toBeDisabled();

        fireEvent.click(checkbox());
        expect(submit()).toBeDisabled();

        fireEvent.change(fileInput(), { target: { files: [pdf()] } });
        expect(submit()).not.toBeDisabled();

        fireEvent.click(checkbox());
        expect(submit()).toBeDisabled();
    });

    it('mengirim multipart persis {confirmation_scan, expected_revision} dengan revisi beku', () => {
        const view = render(dialog(order(null, 6)));
        const file = pdf();
        fireEvent.change(fileInput(), { target: { files: [file] } });
        fireEvent.click(checkbox());
        view.rerender(dialog(order(null, 11)));
        fireEvent.click(submit());

        expect(calls()[0].url).toMatch(
            /\/purchase-orders\/po1\/confirmation\/scan$/,
        );
        expect(calls()[0].options.forceFormData).toBe(true);
        expect(calls()[0].options.preserveState).toBe(true);
        expect(calls()[0].payload).toEqual({
            confirmation_scan: file,
            expected_revision: 6,
        });
    });

    it('pemberitahuan usulan menunggu hanya bila angka server > 0, dengan angka itu', () => {
        const { unmount } = render(dialog(order(3)));
        expect(screen.getByRole('note')).toHaveTextContent(
            'purchase_order.confirmation.upload.proposals_note {"count":3}',
        );
        unmount();

        for (const count of [0, null]) {
            const view = render(dialog(order(count)));
            expect(screen.queryByRole('note')).toBeNull();
            view.unmount();
        }
    });

    it('menutup HANYA bila status berubah; konflik (status sama) membiarkan dialog terbuka', () => {
        const onOpenChange = vi.fn();
        render(dialog(order(), onOpenChange));
        fireEvent.change(fileInput(), { target: { files: [pdf()] } });
        fireEvent.click(checkbox());
        fireEvent.click(submit());

        calls()[0].options.onSuccess?.({
            props: { purchase_order: { status: 'selesai' } },
        });
        expect(onOpenChange).not.toHaveBeenCalled();

        calls()[0].options.onSuccess?.({
            props: { purchase_order: { status: 'ditutup' } },
        });
        expect(onOpenChange).toHaveBeenCalledWith(false);
    });

    it('413 ditangani onHttpException (return false, pesan ukuran); status lain diteruskan', () => {
        render(dialog());
        fireEvent.change(fileInput(), { target: { files: [pdf()] } });
        fireEvent.click(checkbox());
        fireEvent.click(submit());

        expect(
            calls()[0].options.onHttpException?.({ status: 500 }),
        ).toBeUndefined();

        expect(calls()[0].options.onHttpException?.({ status: 413 })).toBe(
            false,
        );
    });

    it('galat confirmation_scan tampil di bawah isian; closing masuk kotak galat', () => {
        inertia.errors = {
            confirmation_scan: 'Berkas tidak sah uji.',
            closing: 'Draft Konfirmasi belum terbit uji.',
        };
        render(dialog());

        expect(fileInput()).toHaveAttribute('aria-invalid', 'true');
        expect(screen.getByRole('dialog')).toHaveTextContent(
            'Berkas tidak sah uji.',
        );
        expect(screen.getByRole('dialog')).toHaveTextContent(
            'Draft Konfirmasi belum terbit uji.',
        );
    });
});
