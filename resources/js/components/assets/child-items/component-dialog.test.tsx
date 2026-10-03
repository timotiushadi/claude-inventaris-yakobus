import { act, fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { ComponentDialog } from './component-dialog';
import type { ChildItemB, ChildItemBOptions } from './types';

// Keadaan useForm dikendalikan tes: galat datang dari server, dan data yang
// dikirim ditangkap lewat `transform` lalu `post`/`patch` (beserta url dan opsinya).
const inertia = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
    processing: false,
    transformer: null as null | ((data: unknown) => unknown),
    calls: [] as {
        method: string;
        url: string;
        payload: Record<string, unknown>;
        options: Record<string, unknown>;
    }[],
}));

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');

    return {
        useForm: (initial: Record<string, unknown>) => {
            const [data, setState] = React.useState(initial);
            const send = (method: string) => (url: string, options: object) => {
                (options as { onStart?: () => void }).onStart?.();
                inertia.calls.push({
                    method,
                    url,
                    options: options as Record<string, unknown>,
                    payload: (inertia.transformer?.(data) ?? data) as Record<
                        string,
                        unknown
                    >,
                });
            };

            return {
                data,
                setData: (key: string, value: unknown) =>
                    setState((current) => ({ ...current, [key]: value })),
                errors: inertia.errors,
                processing: inertia.processing,
                transform: (callback: (data: unknown) => unknown) => {
                    inertia.transformer = callback;
                },
                post: send('post'),
                patch: send('patch'),
            };
        },
    };
});

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

const asset = { id: 'a1', asset_number: 'SY-0102-001' };

const baik = {
    id: 'st1',
    name: 'Baik',
    dihitung_aset_aktif: true,
    wajib_diaudit: true,
    mengunci_transaksi: false,
};
const rusak = { ...baik, id: 'st2', name: 'Rusak Ringan' };

const options: ChildItemBOptions = {
    units: [
        { id: 'u1', name: 'Buah' },
        { id: 'u2', name: 'Meter' },
    ],
    statuses: [baik, rusak],
    default_status_id: 'st1',
};

const component = (overrides: Partial<ChildItemB> = {}): ChildItemB => ({
    id: 'b1',
    name: 'Ban Serep',
    quantity: 2,
    unit: { id: 'u1', name: 'Buah' },
    status: baik,
    is_status_owned_by_process: false,
    ...overrides,
});

const show = (item?: ChildItemB) =>
    render(
        <ComponentDialog
            open
            onOpenChange={vi.fn()}
            asset={asset}
            options={options}
            item={item}
        />,
    );

const save = () =>
    fireEvent.click(
        screen.getByRole('button', { name: 'child_item.form.save' }),
    );

beforeEach(() => {
    inertia.errors = {};
    inertia.processing = false;
    inertia.transformer = null;
    inertia.calls = [];
});

describe('ComponentDialog: Tambah', () => {
    it('mengirim payload lengkap termasuk type B ke rute store', () => {
        show();
        fireEvent.change(screen.getByLabelText('child_item_b.form.name'), {
            target: { value: 'Kursi Bar' },
        });
        fireEvent.change(screen.getByLabelText('child_item_b.form.unit'), {
            target: { value: 'u2' },
        });
        fireEvent.change(screen.getByLabelText('child_item_b.form.quantity'), {
            target: { value: '4' },
        });
        save();

        expect(inertia.calls).toHaveLength(1);
        expect(inertia.calls[0].method).toBe('post');
        expect(inertia.calls[0].url).toBe('/assets/a1/child-items');
        expect(inertia.calls[0].payload).toEqual({
            type: 'B',
            name: 'Kursi Bar',
            quantity: 4,
            master_unit_id: 'u2',
            master_status_id: 'st1',
        });
    });

    it('status awal bawaan dari server dan pilihan tidak memuat status milik proses', () => {
        show();

        const select = screen.getByLabelText(
            'child_item_b.form.initial_status',
        ) as HTMLSelectElement;

        expect(select.value).toBe('st1');
        expect(Array.from(select.options).map((option) => option.text)).toEqual(
            ['Baik', 'Rusak Ringan'],
        );
        expect(
            screen.getByText('child_item_b.form.initial_status_hint'),
        ).toBeInTheDocument();
    });

    it('pilihan jumlah dibatasi 1-999 dan berinputMode numerik', () => {
        show();
        const quantity = screen.getByLabelText('child_item_b.form.quantity');

        expect(quantity).toHaveAttribute('min', '1');
        expect(quantity).toHaveAttribute('max', '999');
        expect(quantity).toHaveAttribute('inputmode', 'numeric');
    });

    it('galat per bidang tampil di bidangnya dengan aria-invalid dan aria-describedby', () => {
        inertia.errors = {
            name: 'Nama wajib diisi.',
            master_unit_id: 'Satuan belum dipilih.',
            quantity: 'Jumlah harus bilangan bulat 1 sampai 999.',
        };
        show();

        for (const [label, message] of [
            ['child_item_b.form.name', 'Nama wajib diisi.'],
            ['child_item_b.form.unit', 'Satuan belum dipilih.'],
            [
                'child_item_b.form.quantity',
                'Jumlah harus bilangan bulat 1 sampai 999.',
            ],
        ]) {
            const field = screen.getByLabelText(label);
            const error = screen.getByText(message);

            expect(field).toHaveAttribute('aria-invalid', 'true');
            expect(field.getAttribute('aria-describedby')).toContain(error.id);
        }

        expect(screen.queryByRole('alert')).toBeNull();
    });

    it('jumlah 1000 ditolak server dan galatnya tampil di bidang Jumlah', () => {
        inertia.errors = { quantity: 'Jumlah tidak boleh lebih dari 999.' };
        show();
        fireEvent.change(screen.getByLabelText('child_item_b.form.quantity'), {
            target: { value: '1000' },
        });
        save();

        expect(inertia.calls[0].payload.quantity).toBe(1000);
        expect(
            screen.getByText('Jumlah tidak boleh lebih dari 999.'),
        ).toBeInTheDocument();
    });

    it('galat tanpa bidang (asset) tampil di kotak form beralert', () => {
        inertia.errors = { asset: 'Aset sedang dipegang proses.' };
        show();

        const alert = screen.getByRole('alert');

        expect(alert).toHaveTextContent('child_item_b.form.error_title');
        expect(alert).toHaveTextContent('Aset sedang dipegang proses.');
    });

    it('saat mengirim: tombol nonaktif dan berlabel menyimpan', () => {
        inertia.processing = true;
        show();

        expect(
            screen.getByRole('button', { name: 'child_item.form.saving' }),
        ).toBeDisabled();
        expect(
            screen.getByRole('button', { name: 'child_item.form.cancel' }),
        ).toBeDisabled();
    });
});

describe('ComponentDialog: Ubah', () => {
    it('mengisi isian lama dan mengirim patch tanpa status, is_active, dan type', () => {
        show(component());

        expect(screen.getByLabelText('child_item_b.form.name')).toHaveValue(
            'Ban Serep',
        );
        expect(screen.getByLabelText('child_item_b.form.unit')).toHaveValue(
            'u1',
        );
        expect(screen.getByLabelText('child_item_b.form.quantity')).toHaveValue(
            2,
        );

        fireEvent.change(screen.getByLabelText('child_item_b.form.quantity'), {
            target: { value: '5' },
        });
        save();

        expect(inertia.calls[0].method).toBe('patch');
        expect(inertia.calls[0].url).toBe('/assets/a1/child-items/b1');
        expect(inertia.calls[0].payload).toEqual({
            name: 'Ban Serep',
            quantity: 5,
            master_unit_id: 'u1',
        });
        expect(inertia.calls[0].payload).not.toHaveProperty('type');
        expect(inertia.calls[0].payload).not.toHaveProperty('is_active');
        expect(inertia.calls[0].payload).not.toHaveProperty('master_status_id');
    });

    it('status tampil hanya baca dengan petunjuk, tanpa pilihan status', () => {
        show(component());

        expect(
            screen.queryByLabelText('child_item_b.form.initial_status'),
        ).toBeNull();
        expect(
            screen.getByText('child_item_b.form.status_readonly_hint'),
        ).toBeInTheDocument();
        expect(
            screen.getByText('child_item_b.form.edit_notice'),
        ).toBeInTheDocument();
        expect(screen.getByText(/Baik/)).toBeInTheDocument();
    });

    it('satuan komponen yang sudah tidak ada di pilihan tetap tampil', () => {
        show(component({ unit: { id: 'u9', name: 'Lusin' } }));

        const select = screen.getByLabelText(
            'child_item_b.form.unit',
        ) as HTMLSelectElement;

        expect(select.value).toBe('u9');
        expect(
            Array.from(select.options).map((option) => option.text),
        ).toContain('Lusin');
    });
});

describe('ComponentDialog: status awal tanpa bawaan', () => {
    it('tanpa default_status_id: pengguna memilih, tidak ditebak, dan kosong tidak dikirim', () => {
        render(
            <ComponentDialog
                open
                onOpenChange={vi.fn()}
                asset={asset}
                options={{ ...options, default_status_id: null }}
            />,
        );

        const select = screen.getByLabelText(
            'child_item_b.form.initial_status',
        ) as HTMLSelectElement;

        expect(select.value).toBe('');
        expect(select).toBeRequired();
        expect(select.options[0].text).toBe(
            'child_item_b.form.status_placeholder',
        );

        save();
        expect(inertia.calls[0].payload).not.toHaveProperty('master_status_id');
    });
});

describe('ComponentDialog: siklus kirim', () => {
    const open = () => {
        const onOpenChange = vi.fn();
        render(
            <ComponentDialog
                open
                onOpenChange={onOpenChange}
                asset={asset}
                options={options}
            />,
        );

        return onOpenChange;
    };
    const cancel = () =>
        screen.getByRole('button', { name: 'child_item.form.cancel' });
    const fire = (name: 'onSuccess' | 'onFinish') =>
        act(() => {
            (inertia.calls[0].options as Record<string, () => void>)[name]();
        });

    it('tidak dapat ditutup saat mengirim, lalu processing direset saat selesai', () => {
        const onOpenChange = open();
        fireEvent.change(screen.getByLabelText('child_item_b.form.name'), {
            target: { value: 'Kursi' },
        });
        fireEvent.change(screen.getByLabelText('child_item_b.form.unit'), {
            target: { value: 'u1' },
        });
        save();

        expect(cancel()).toBeDisabled();
        fireEvent.click(cancel());
        expect(onOpenChange).not.toHaveBeenCalled();

        fire('onFinish');
        expect(cancel()).toBeEnabled();
    });

    it('menutup setelah sukses', () => {
        const onOpenChange = open();
        save();

        fire('onSuccess');

        expect(onOpenChange).toHaveBeenCalledWith(false);
    });
});
