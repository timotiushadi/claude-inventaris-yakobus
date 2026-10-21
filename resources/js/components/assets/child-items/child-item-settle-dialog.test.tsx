import { act, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
    ChildItemSettleDialog,
    PREVIEW_DEBOUNCE_MS,
} from './child-item-settle-dialog';
import type { ChildItemA } from './types';

// Keadaan useForm dikendalikan tes (lihat child-item-dialog.test.tsx).
const inertia = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
    processing: false,
    transformer: null as null | ((data: unknown) => unknown),
    calls: [] as {
        url: string;
        payload: Record<string, unknown>;
        options: {
            onSuccess?: (page: unknown) => void;
            onFinish?: () => void;
            onStart?: () => void;
        };
    }[],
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
                transform: (callback: (data: unknown) => unknown) => {
                    inertia.transformer = callback;
                },
                post: (
                    url: string,
                    options: { onStart?: () => void } & object,
                ) => {
                    // Seperti Inertia: onStart dipanggil begitu permintaan berangkat.
                    options.onStart?.();
                    inertia.calls.push({
                        url,
                        options,
                        payload: (inertia.transformer?.(data) ??
                            data) as Record<string, unknown>,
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

const asset = { id: 'a1', asset_number: 'SY-0102-001' };

const item = (overrides: Partial<ChildItemA> = {}): ChildItemA => ({
    id: 'c1',
    name: 'STNK',
    is_active: true,
    interval_type: 'year',
    interval_value: 1,
    interval_basis: 'due',
    due_date: '2026-03-17',
    paid_date: null,
    next_due_date: null,
    active_due_date: '2026-03-17',
    due_state: 'overdue',
    due_days: -10,
    can_edit_due_date: true,
    is_finished: false,
    last_cost: null,
    ...overrides,
});

const onOpenChange = vi.fn();

const dialog = (child: ChildItemA) => (
    <ChildItemSettleDialog
        open
        onOpenChange={onOpenChange}
        asset={asset}
        item={child}
    />
);

type Deferred = {
    url: string;
    init: RequestInit;
    resolve: (body: unknown, status?: number) => void;
};
let requests: Deferred[] = [];

const submit = () =>
    fireEvent.click(
        screen.getByRole('button', {
            name: /child_item\.form\.save|child_item\.settle\.save_anyway/,
        }),
    );

// Menerima ISO demi keterbacaan, tetapi mengetik dd/mm/yyyy seperti pengguna.
const setPaid = (iso: string) => {
    const [year, month, day] = iso.split('-');

    typePaid(`${day}/${month}/${year}`);
};

const typePaid = (text: string) =>
    fireEvent.change(screen.getByLabelText('child_item.settle.paid_date'), {
        target: { value: text },
    });

const flushDebounce = () =>
    act(async () => {
        await vi.advanceTimersByTimeAsync(PREVIEW_DEBOUNCE_MS);
    });

const warning = {
    code: 'paid_before_previous',
    name: 'STNK',
    previous_paid_date: '2026-03-25',
    paid_date: '2026-03-01',
};

beforeEach(() => {
    // Popper Radix (kalender) membutuhkan ResizeObserver, yang tidak ada di jsdom.
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe() {}
            unobserve() {}
            disconnect() {}
        },
    );
    // 1 Oktober 2026 10:00 WIB = 03:00 UTC.
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'Date'] });
    vi.setSystemTime(new Date('2026-10-01T03:00:00Z'));
    inertia.errors = {};
    inertia.processing = false;
    inertia.transformer = null;
    inertia.calls = [];
    requests = [];
    onOpenChange.mockClear();
    vi.stubGlobal(
        'fetch',
        vi.fn(
            (url: string, init: RequestInit) =>
                new Promise((resolve) => {
                    requests.push({
                        url,
                        init,
                        resolve: (body, status = 200) =>
                            resolve({
                                ok: status < 400,
                                status,
                                json: async () => body,
                            }),
                    });
                }),
        ),
    );
});

afterEach(() => {
    vi.useRealTimers();
    vi.unstubAllGlobals();
});

describe('ChildItemSettleDialog: kiriman', () => {
    it('mengirim period_due_date yang dibekukan walau prop item berganti', () => {
        const { rerender } = render(dialog(item()));

        rerender(dialog(item({ active_due_date: '2027-03-17' })));
        submit();

        expect(inertia.calls[0].url).toBe(
            '/assets/a1/child-items/c1/settlements',
        );
        expect(inertia.calls[0].payload).toEqual({
            period_due_date: '2026-03-17',
            paid_date: '2026-10-01',
        });
    });

    it('tanggal bayar bawaan hari ini WIB dan dibatasi sampai hari ini', () => {
        render(dialog(item()));

        const paid = screen.getByLabelText('child_item.settle.paid_date');

        expect(paid).toHaveValue('01/10/2026');

        // Batas ada di kalender: besok dan sebelum 2000 nonaktif, hari ini aktif.
        fireEvent.click(
            screen.getByRole('button', {
                name: 'component.date_field.open_calendar',
            }),
        );

        expect(
            screen.getByRole('gridcell', { name: '1 Oktober 2026' }),
        ).toBeEnabled();
        expect(
            screen.getByRole('gridcell', { name: '2 Oktober 2026' }),
        ).toBeDisabled();
    });

    it('teks belum lengkap (0110) tidak memicu pratinjau dan teks mentah dipertahankan', async () => {
        render(dialog(item()));
        await flushDebounce();
        expect(requests).toHaveLength(1);

        typePaid('0110');
        await flushDebounce();

        expect(
            screen.getByLabelText('child_item.settle.paid_date'),
        ).toHaveValue('01/10');
        expect(requests).toHaveLength(1);
    });

    it('biaya dikirim sebagai string desimal bila diisi, catatan hanya bila ada', () => {
        render(dialog(item()));

        fireEvent.change(
            screen.getByLabelText('child_item.settle.cost_optional'),
            { target: { value: '1.500.000,5' } },
        );
        fireEvent.change(
            screen.getByLabelText('child_item.settle.note_optional'),
            { target: { value: 'Lunas' } },
        );
        submit();

        expect(inertia.calls[0].payload).toMatchObject({
            cost: '1500000.5',
            note: 'Lunas',
        });
    });

    it('tanpa sukses-peringatan, dialog ditutup', () => {
        render(dialog(item()));
        submit();

        act(() => {
            inertia.calls[0].options.onSuccess?.({ flash: {} });
        });

        expect(onOpenChange).toHaveBeenCalledWith(false);
    });
});

describe('ChildItemSettleDialog: siklus kirim', () => {
    it('tombol dikunci saat mengirim dan dibuka lagi setelah selesai', () => {
        render(dialog(item()));
        submit();

        expect(
            screen.getByRole('button', { name: 'child_item.form.saving' }),
        ).toBeDisabled();
        expect(
            screen.getByRole('button', { name: 'child_item.form.cancel' }),
        ).toBeDisabled();

        act(() => {
            inertia.calls[0].options.onFinish?.();
        });

        expect(
            screen.getByRole('button', { name: 'child_item.form.save' }),
        ).toBeEnabled();
    });
});

describe('ChildItemSettleDialog: peringatan lunak', () => {
    it('menahan dialog, mengubah tombol, dan kiriman kedua memuat confirm_paid_date', () => {
        render(dialog(item({ paid_date: '2026-03-25' })));
        setPaid('2026-03-01');
        submit();

        act(() => {
            // Inertia memanggil onSuccess lalu onFinish pada akhir permintaan.
            inertia.calls[0].options.onSuccess?.({
                flash: { child_item_warning: warning },
            });
            inertia.calls[0].options.onFinish?.();
        });

        expect(onOpenChange).not.toHaveBeenCalled();
        expect(inertia.calls[0].payload).not.toHaveProperty(
            'confirm_paid_date',
        );
        expect(
            screen.getByText('child_item.settle.warning_title'),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('button', {
                name: 'child_item.settle.save_anyway',
            }),
        ).toBeInTheDocument();

        submit();

        expect(inertia.calls[1].payload.confirm_paid_date).toBe('2026-03-01');
    });

    it('mengubah tanggal bayar membatalkan konfirmasi', () => {
        render(dialog(item({ paid_date: '2026-03-25' })));
        setPaid('2026-03-01');
        submit();
        act(() => {
            // Inertia memanggil onSuccess lalu onFinish pada akhir permintaan.
            inertia.calls[0].options.onSuccess?.({
                flash: { child_item_warning: warning },
            });
            inertia.calls[0].options.onFinish?.();
        });

        setPaid('2026-03-02');

        expect(
            screen.queryByText('child_item.settle.warning_title'),
        ).toBeNull();
        expect(
            screen.getByRole('button', { name: 'child_item.form.save' }),
        ).toBeInTheDocument();

        submit();

        expect(inertia.calls[1].payload).not.toHaveProperty(
            'confirm_paid_date',
        );
    });
});

describe('ChildItemSettleDialog: pratinjau tenggat berikutnya', () => {
    it('memuat, memanggil endpoint dengan header JSON, lalu menampilkan tanggal', async () => {
        render(dialog(item()));

        const preview = screen.getByTestId('settle-preview');

        expect(preview).toHaveTextContent('child_item.settle.preview_loading');
        expect(requests).toHaveLength(0);

        await flushDebounce();

        expect(requests).toHaveLength(1);
        expect(requests[0].url).toBe(
            '/assets/a1/child-items/c1/settlements/preview?paid_date=2026-10-01',
        );
        expect(requests[0].init.headers).toMatchObject({
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        });

        await act(async () => {
            requests[0].resolve({
                next_due_date: '2027-03-17',
                period_due_date: '2026-03-17',
            });
        });

        expect(preview).toHaveTextContent('17 Maret 2027');
    });

    it('tanpa tenggat berikutnya menampilkan keterangan tidak ada', async () => {
        render(dialog(item({ interval_type: 'once' })));
        await flushDebounce();
        await act(async () => {
            requests[0].resolve({
                next_due_date: null,
                period_due_date: '2026-03-17',
            });
        });

        expect(screen.getByTestId('settle-preview')).toHaveTextContent(
            'child_item.settle.preview_none',
        );
    });

    it('galat 422 bukan fatal: pratinjau tidak tersedia dan tombol tetap aktif', async () => {
        render(dialog(item()));
        await flushDebounce();
        await act(async () => {
            requests[0].resolve({ errors: {} }, 422);
        });

        expect(screen.getByTestId('settle-preview')).toHaveTextContent(
            'child_item.settle.preview_unavailable',
        );
        expect(
            screen.getByRole('button', { name: 'child_item.form.save' }),
        ).toBeEnabled();
    });

    it('422 dengan pesan aset menampilkan pesan itu, bukan teks umum', async () => {
        render(dialog(item()));
        await flushDebounce();
        await act(async () => {
            requests[0].resolve(
                {
                    errors: {
                        type: ['Tipe belum didukung.'],
                        asset: ['Aset sedang dipegang proses resminya.'],
                    },
                },
                422,
            );
        });

        const preview = screen.getByTestId('settle-preview');

        expect(preview).toHaveTextContent(
            'Aset sedang dipegang proses resminya.',
        );
        expect(preview).not.toHaveTextContent('preview_unavailable');
        expect(
            screen.getByRole('button', { name: 'child_item.form.save' }),
        ).toBeEnabled();
    });

    it('status lain (500, 403) hanya "tidak tersedia" tanpa memblokir simpan', async () => {
        render(dialog(item()));
        await flushDebounce();
        await act(async () => {
            requests[0].resolve({ message: 'Server Error' }, 500);
        });

        expect(screen.getByTestId('settle-preview')).toHaveTextContent(
            'child_item.settle.preview_unavailable',
        );
        expect(
            screen.getByRole('button', { name: 'child_item.form.save' }),
        ).toBeEnabled();
    });

    it('respons usang diabaikan bila tanggal berganti sebelum jawabannya tiba', async () => {
        render(dialog(item()));
        await flushDebounce();

        setPaid('2026-09-01');
        await flushDebounce();

        expect(requests).toHaveLength(2);
        expect((requests[0].init.signal as AbortSignal).aborted).toBe(true);

        await act(async () => {
            requests[1].resolve({
                next_due_date: '2027-03-17',
                period_due_date: '2026-03-17',
            });
        });
        // Jawaban permintaan pertama tiba terlambat dan tidak boleh menimpa.
        await act(async () => {
            requests[0].resolve({
                next_due_date: '2030-01-01',
                period_due_date: '2026-03-17',
            });
        });

        const preview = screen.getByTestId('settle-preview');

        expect(preview).toHaveTextContent('17 Maret 2027');
        expect(preview).not.toHaveTextContent('2030');
    });

    it('mengetik cepat hanya menembak server sekali (debounce)', async () => {
        render(dialog(item()));

        setPaid('2026-09-01');
        await act(async () => {
            await vi.advanceTimersByTimeAsync(100);
        });
        setPaid('2026-09-02');
        await flushDebounce();

        expect(requests).toHaveLength(1);
        expect(requests[0].url).toContain('paid_date=2026-09-02');
    });

    it('tanggal masa depan tidak dipratinjau', async () => {
        render(dialog(item()));
        await flushDebounce();
        setPaid('2026-10-02');
        await flushDebounce();

        expect(requests).toHaveLength(1);
        expect(screen.getByTestId('settle-preview')).toHaveTextContent(
            'child_item.settle.preview_unavailable',
        );
    });
});

describe('ChildItemSettleDialog: galat', () => {
    it('galat period_due_date dan asset tampil di kotak form', () => {
        inertia.errors = {
            period_due_date: 'Tenggat sudah berubah.',
            asset: 'Aset dipegang proses.',
        };
        render(dialog(item()));

        const box = screen.getByRole('alert');

        expect(box).toHaveTextContent('Tenggat sudah berubah.');
        expect(box).toHaveTextContent('Aset dipegang proses.');
    });

    it('galat bidang terhubung ke bidangnya', () => {
        inertia.errors = { paid_date: 'Tidak boleh melewati hari ini.' };
        render(dialog(item()));

        const input = screen.getByLabelText('child_item.settle.paid_date');

        expect(input).toHaveAttribute('aria-invalid', 'true');
        expect(input.getAttribute('aria-describedby')).toContain(
            screen.getByText('Tidak boleh melewati hari ini.').id,
        );
        expect(screen.queryByRole('alert')).toBeNull();
    });
});
