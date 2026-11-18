import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import FollowUpController from '@/actions/App/Http/Controllers/Maintenance/FollowUpController';
import { FollowUpCloseDialog } from './follow-up-close-dialog';

type PostCall = {
    url: string;
    options: {
        preserveState?: boolean;
        preserveScroll?: boolean;
        onStart?: () => void;
        onFinish?: () => void;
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
                post: (url: string, options: PostCall['options']) => {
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

const target = {
    id: 'f1',
    assetNumber: 'SY-0102-001',
    assetName: 'Genset',
    originLabel: 'follow_up.row.origin_approved',
    proposedStatusName: 'Rusak Berat',
};

const dialog = (
    props: Partial<Parameters<typeof FollowUpCloseDialog>[0]> = {},
) => (
    <FollowUpCloseDialog
        open
        target={target}
        waiting={false}
        onClose={vi.fn()}
        onCloseAutoFocus={vi.fn()}
        {...props}
    />
);

const noteBox = () =>
    screen.getByLabelText('follow_up.dialog.note_label') as HTMLTextAreaElement;
const confirmButton = () =>
    screen.getByRole('button', {
        name: /^follow_up\.dialog\.(confirm|saving)$/,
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

describe('Dialog Tutup Tindak Lanjut (FD1..FD3, FD6, FD7, FD9)', () => {
    it('FD1: judul memuat nomor aset, deskripsi menyebut asal dan status diusulkan, penegas tidak dapat dibuka ulang', () => {
        render(dialog());

        const box = screen.getByRole('dialog');
        expect(box).toHaveTextContent(
            'follow_up.dialog.title {"asset":"SY-0102-001"}',
        );
        expect(box).toHaveTextContent(
            'follow_up.dialog.description {"asset":"SY-0102-001 · Genset","origin":"follow_up.row.origin_approved","status":"Rusak Berat"}',
        );
        expect(screen.getByRole('note')).toHaveTextContent(
            'follow_up.dialog.notice',
        );
    });

    it('FD2: catatan kosong atau spasi mengunci Kirim; teks sah membukanya; maxLength 1000', () => {
        render(dialog());

        expect(confirmButton()).toBeDisabled();
        type('   ');
        expect(confirmButton()).toBeDisabled();
        type('ok');
        expect(confirmButton()).toBeEnabled();
        expect(noteBox().maxLength).toBe(1000);
        expect(
            screen.getByText(/follow_up\.dialog\.counter/),
        ).toHaveTextContent('"count":2,"max":1000');
    });

    it('FD2b: selama daftar dimuat ulang (waiting) Kirim tetap nonaktif walau catatan terisi', () => {
        render(dialog({ waiting: true }));
        type('ok');

        expect(confirmButton()).toBeDisabled();
        expect(screen.getByRole('status')).toHaveTextContent(
            'follow_up.dialog.waiting',
        );
        fireEvent.submit(noteBox().closest('form') as HTMLFormElement);
        expect(calls()).toHaveLength(0);
    });

    it('FD3: Kirim memanggil alamat Tutup baris itu dengan badan persis {note} mentah dan state dipertahankan', () => {
        render(dialog());
        type('  ok  ');
        fireEvent.click(confirmButton());

        expect(calls()).toHaveLength(1);
        expect(calls()[0].url).toBe(
            FollowUpController.close({ followUpItem: 'f1' }).url,
        );
        expect(calls()[0].payload).toEqual({ note: '  ok  ' });
        expect(calls()[0].options.preserveState).toBe(true);
        expect(calls()[0].options.preserveScroll).toBe(true);
    });

    it('FD6: galat note tampil di bawah textarea dengan aria-invalid; galat lain di kotak form', () => {
        inertia.errors = { note: 'E1', other: 'E2' };
        render(dialog());

        expect(noteBox()).toHaveAttribute('aria-invalid', 'true');
        expect(screen.getByText('E1')).toBeInTheDocument();
        expect(screen.getByRole('alert')).toHaveTextContent('E2');
        expect(screen.getByRole('alert')).not.toHaveTextContent('E1');
    });

    it('FD7: dua pengiriman dalam satu act hanya menghasilkan satu POST; selama memproses Esc tidak menutup dan Batal nonaktif', () => {
        const onClose = vi.fn();
        render(dialog({ onClose }));
        type('ok');

        const form = noteBox().closest('form') as HTMLFormElement;
        act(() => {
            fireEvent.submit(form);
            fireEvent.submit(form);
        });

        expect(calls()).toHaveLength(1);
        expect(
            screen.getByRole('button', { name: 'follow_up.dialog.back' }),
        ).toBeDisabled();

        fireEvent.keyDown(screen.getByRole('dialog'), { key: 'Escape' });
        expect(onClose).not.toHaveBeenCalled();
    });

    it('FD9: Esc di keadaan diam menutup lewat onClose; fokus pasca-tutup dipercayakan ke onCloseAutoFocus pemanggil', () => {
        const onClose = vi.fn();
        const onCloseAutoFocus = vi.fn();
        const { rerender } = render(dialog({ onClose, onCloseAutoFocus }));

        fireEvent.keyDown(screen.getByRole('dialog'), { key: 'Escape' });
        expect(onClose).toHaveBeenCalledTimes(1);

        // Pemanggil menutup (open=false): Radix memanggil onCloseAutoFocus (fokus sungguhan diuji di U6.10, bukan jsdom).
        rerender(dialog({ open: false, onClose, onCloseAutoFocus }));
        expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    });
});
