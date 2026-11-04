import { act, fireEvent, render, screen, within } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { PoIssueDialog } from './po-issue-dialog';

type PostCall = {
    url: string;
    options: {
        forceFormData?: boolean;
        preserveState?: boolean;
        onStart?: () => void;
        onSuccess?: (page: { props: unknown }) => void;
        onHttpException?: (response: { status: number }) => boolean | void;
        onFinish?: () => void;
    };
    payload: Record<string, unknown>;
};

const inertia = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
    processing: false,
    progress: null as { percentage: number } | null,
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
                progress: inertia.progress,
                // Seperti Inertia: transform dijalankan pada data saat post.
                transform: (
                    callback: (data: never) => Record<string, unknown>,
                ) => {
                    inertia.transformer = callback;
                },
                post: (url: string, options: PostCall['options']) => {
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

const limits = { max_kb: 10240, extensions: ['pdf', 'jpg', 'jpeg', 'png'] };

const orderOf = (revision = 3, status = 'draft') => ({
    id: 'po1',
    po_number: 'SY/PO/R/0001/2026',
    revision,
    status,
});

const dialog = (
    props: {
        revision?: number;
        onOpenChange?: (open: boolean) => void;
        limits?: { max_kb: number; extensions: string[] };
    } = {},
) => (
    <PoIssueDialog
        open
        onOpenChange={props.onOpenChange ?? vi.fn()}
        order={orderOf(props.revision)}
        limits={props.limits ?? limits}
    />
);

const pdf = () => new File(['%PDF'], 'ttd.pdf', { type: 'application/pdf' });
const jpg = (name = 'ttd.jpg') =>
    new File([new Uint8Array(1536)], name, { type: 'image/jpeg' });

const fileInput = () =>
    screen.getByLabelText(
        'purchase_order.issue.file_label',
    ) as HTMLInputElement;
const confirmBox = (revision = 3) =>
    screen.getByLabelText(
        `purchase_order.issue.confirm_revision {"revision":${revision}}`,
    ) as HTMLInputElement;
const submitButton = () =>
    screen.getByRole('button', {
        name: /^purchase_order\.issue\.(submit|submitting)$/,
    });
const closeButton = () =>
    screen.getByRole('button', { name: 'purchase_order.issue.close' });

const pick = (file: File) =>
    fireEvent.change(fileInput(), { target: { files: [file] } });

const urls = { next: 0 };
const objectUrl = { create: vi.fn(), revoke: vi.fn() };

beforeEach(() => {
    inertia.errors = {};
    inertia.processing = false;
    inertia.progress = null;
    inertia.transformer = null;
    inertia.calls = [];
    urls.next = 0;
    objectUrl.create = vi.fn(() => `blob:fake-${++urls.next}`);
    objectUrl.revoke = vi.fn();
    URL.createObjectURL = objectUrl.create;
    URL.revokeObjectURL = objectUrl.revoke;
});

afterEach(() => {
    vi.restoreAllMocks();
});

describe('PoIssueDialog: kirim (V9, V10)', () => {
    it('V9: Kirim terkunci bila berkas atau centang belum ada; aktif bila keduanya', () => {
        render(dialog());

        expect(submitButton()).toBeDisabled();

        pick(pdf());
        expect(submitButton()).toBeDisabled();

        fireEvent.click(confirmBox());
        expect(submitButton()).toBeEnabled();
    });

    it('V9: hanya centang tanpa berkas tetap terkunci', () => {
        render(dialog());

        fireEvent.click(confirmBox());

        expect(submitButton()).toBeDisabled();
    });

    it('V9: kirim ke rute issue sebagai multipart dengan data persis {signed_scan, expected_revision}', () => {
        render(dialog());
        const file = pdf();

        pick(file);
        fireEvent.click(confirmBox());
        fireEvent.click(submitButton());

        expect(calls()).toHaveLength(1);
        expect(calls()[0].url).toBe('/purchase-orders/po1/issue');
        expect(calls()[0].options.forceFormData).toBe(true);
        expect(calls()[0].options.preserveState).toBe(true);
        // Centang hanya penjaga di layar: tidak ikut terkirim (DA-6b-9).
        expect(Object.keys(calls()[0].payload).sort()).toEqual([
            'expected_revision',
            'signed_scan',
        ]);
        expect(calls()[0].payload.signed_scan).toBe(file);
        expect(calls()[0].payload.expected_revision).toBe(3);
    });

    it('V10: revisi dibekukan saat dialog dibuka walau props berganti', () => {
        const { rerender } = render(dialog({ revision: 3 }));

        expect(
            screen.getByText(
                'purchase_order.issue.revision_current {"revision":3}',
            ),
        ).toBeInTheDocument();

        rerender(dialog({ revision: 4 }));

        expect(
            screen.getByText(
                'purchase_order.issue.revision_current {"revision":3}',
            ),
        ).toBeInTheDocument();
        expect(screen.queryByText(/"revision":4/)).not.toBeInTheDocument();

        pick(pdf());
        fireEvent.click(confirmBox(3));
        fireEvent.click(submitButton());

        expect(calls()[0].payload.expected_revision).toBe(3);
    });
});

describe('PoIssueDialog: petunjuk berkas dari konfigurasi (MINOR-3)', () => {
    it('jenis dan ukuran maksimal dibangun dari limits, bukan teks tetap', () => {
        render(
            dialog({ limits: { max_kb: 1536, extensions: ['pdf', 'tiff'] } }),
        );

        expect(
            screen.getByText(
                'purchase_order.issue.file_hint {"types":"PDF, TIFF","max":"1,5 MB"}',
            ),
        ).toBeInTheDocument();
        expect(fileInput()).toHaveAttribute('accept', '.pdf,.tiff');
    });

    it('pesan terlalu besar memakai ukuran yang sama', () => {
        render(dialog({ limits: { max_kb: 1536, extensions: ['pdf'] } }));
        pick(pdf());
        fireEvent.click(confirmBox());
        fireEvent.click(submitButton());

        act(() => {
            calls()[0].options.onHttpException?.({ status: 413 });
        });

        expect(
            screen.getByText('purchase_order.issue.too_large {"max":"1,5 MB"}'),
        ).toBeInTheDocument();
    });
});

describe('PoIssueDialog: aturan tutup, 413, dan konflik (V11, V12)', () => {
    const submitted = (onOpenChange = vi.fn()) => {
        render(dialog({ onOpenChange }));
        pick(pdf());
        fireEvent.click(confirmBox());
        fireEvent.click(submitButton());

        return onOpenChange;
    };

    it('V11: onSuccess dengan status yang sama (konflik) menahan dialog terbuka dengan berkas dan centang utuh', () => {
        const onOpenChange = submitted();

        act(() => {
            calls()[0].options.onSuccess?.({
                props: { purchase_order: { status: 'draft' } },
            });
        });

        expect(onOpenChange).not.toHaveBeenCalled();
        expect(screen.getByText('ttd.pdf')).toBeInTheDocument();
        expect(confirmBox()).toBeChecked();
    });

    it('V11: onSuccess dengan status berubah (Terbit) menutup dialog', () => {
        const onOpenChange = submitted();

        act(() => {
            calls()[0].options.onSuccess?.({
                props: { purchase_order: { status: 'terbit' } },
            });
        });

        expect(onOpenChange).toHaveBeenCalledWith(false);
    });

    it('V12: 413 menampilkan pesan ukuran, dialog tetap terbuka, dan modal galat Inertia dicegah', () => {
        const onOpenChange = submitted();
        const handler = calls()[0].options.onHttpException;

        expect(handler).toBeTypeOf('function');

        let result: boolean | void = undefined;
        act(() => {
            result = handler?.({ status: 413 });
        });

        expect(result).toBe(false);
        expect(
            screen.getByText('purchase_order.issue.too_large {"max":"10 MB"}'),
        ).toBeInTheDocument();
        expect(fileInput()).toHaveAttribute('aria-invalid', 'true');
        expect(onOpenChange).not.toHaveBeenCalled();
        expect(screen.getByRole('dialog')).toBeInTheDocument();
    });

    it('V12: status selain 413 diteruskan ke penanganan bawaan Inertia (tidak mengembalikan false)', () => {
        submitted();

        let result: boolean | void = undefined;
        act(() => {
            result = calls()[0].options.onHttpException?.({ status: 500 });
        });

        expect(result).not.toBe(false);
        expect(
            screen.queryByText(/purchase_order\.issue\.too_large/),
        ).not.toBeInTheDocument();
    });

    it('V12: memilih berkas lagi menghapus pesan terlalu besar', () => {
        submitted();

        act(() => {
            calls()[0].options.onHttpException?.({ status: 413 });
        });
        pick(jpg());

        expect(
            screen.queryByText(/purchase_order\.issue\.too_large/),
        ).not.toBeInTheDocument();
    });
});

describe('PoIssueDialog: pratinjau berkas (V13)', () => {
    it('JPG: nama, ukuran, dan gambar dari URL objek', () => {
        render(dialog());

        pick(jpg());

        expect(screen.getByText('ttd.jpg')).toBeInTheDocument();
        expect(screen.getByText('1,5 KB')).toBeInTheDocument();
        expect(document.querySelector('img')).toHaveAttribute(
            'src',
            'blob:fake-1',
        );
    });

    it('PDF: nama dan ukuran tanpa gambar dan tanpa URL objek', () => {
        render(dialog());

        pick(pdf());

        expect(screen.getByText('ttd.pdf')).toBeInTheDocument();
        expect(document.querySelector('img')).toBeNull();
        expect(objectUrl.create).not.toHaveBeenCalled();
    });

    it('mengganti berkas membuang URL lama dan melepas dialog membuangnya juga', () => {
        const { unmount } = render(dialog());

        pick(jpg('satu.jpg'));
        pick(jpg('dua.jpg'));

        expect(objectUrl.revoke).toHaveBeenCalledWith('blob:fake-1');
        expect(document.querySelector('img')).toHaveAttribute(
            'src',
            'blob:fake-2',
        );

        unmount();

        expect(objectUrl.revoke).toHaveBeenCalledWith('blob:fake-2');
    });
});

describe('PoIssueDialog: mengunggah (V14)', () => {
    it('persen unggah, semua tombol terkunci, dan Esc tidak menutup dialog', () => {
        const onOpenChange = vi.fn();
        render(dialog({ onOpenChange }));

        pick(pdf());
        fireEvent.click(confirmBox());
        inertia.progress = { percentage: 42 };
        fireEvent.click(submitButton());

        const bar = screen.getByRole('progressbar');

        expect(bar).toHaveAttribute('aria-valuenow', '42');
        expect(submitButton()).toBeDisabled();
        expect(submitButton()).toHaveTextContent(
            'purchase_order.issue.submitting',
        );
        expect(closeButton()).toBeDisabled();
        expect(fileInput()).toBeDisabled();

        fireEvent.keyDown(screen.getByRole('dialog'), { key: 'Escape' });

        expect(onOpenChange).not.toHaveBeenCalled();
        expect(screen.getByRole('dialog')).toBeInTheDocument();
    });

    it('tanpa unggahan tidak ada progressbar dan Esc menutup dialog', () => {
        const onOpenChange = vi.fn();
        render(dialog({ onOpenChange }));

        expect(screen.queryByRole('progressbar')).toBeNull();

        fireEvent.keyDown(screen.getByRole('dialog'), { key: 'Escape' });

        expect(onOpenChange).toHaveBeenCalledWith(false);
    });
});

describe('PoIssueDialog: galat (V15)', () => {
    it('issue dan expected_revision di kotak galat; signed_scan di bawah isian berkas dengan aria-invalid', () => {
        inertia.errors = {
            issue: 'Aset penghalang pertama: SY-0102-001.',
            signed_scan: 'Berkas harus PDF, JPG, atau PNG.',
            expected_revision: 'Revisi PO wajib diisi.',
        };
        render(dialog());

        const alert = screen.getByRole('alert');

        expect(alert).toHaveTextContent(
            'Aset penghalang pertama: SY-0102-001.',
        );
        expect(alert).toHaveTextContent('Revisi PO wajib diisi.');
        expect(alert).not.toHaveTextContent('Berkas harus PDF');

        const input = fileInput();

        expect(input).toHaveAttribute('aria-invalid', 'true');
        expect(input).toHaveAccessibleDescription(
            expect.stringContaining('Berkas harus PDF, JPG, atau PNG.'),
        );
        expect(
            within(screen.getByRole('dialog')).getByText(
                'Berkas harus PDF, JPG, atau PNG.',
            ),
        ).toBeInTheDocument();
    });

    it('tanpa galat tidak ada kotak galat dan berkas tidak ditandai tidak sah', () => {
        render(dialog());

        expect(screen.queryByRole('alert')).toBeNull();
        expect(fileInput()).not.toHaveAttribute('aria-invalid');
    });
});
