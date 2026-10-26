import {
    act,
    fireEvent,
    render,
    screen,
    waitFor,
} from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { MaintenanceRecordDialog } from './maintenance-record-dialog';

// Keadaan useForm dikendalikan tes: galat datang dari server, dan data yang
// dikirim ditangkap lewat `transform` lalu `post` (beserta url dan opsinya).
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

// jsdom tidak punya URL.createObjectURL: pengintai dipasang di beforeEach.
const urls = vi.hoisted(() => ({ create: vi.fn(), revoke: vi.fn() }));

// Kompresi dikendalikan tes: janji yang bisa diselesaikan kapan saja.
const compression = vi.hoisted(() => ({
    pending: [] as {
        input: File;
        resolve: (file: File) => void;
    }[],
}));

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');

    return {
        useForm: (initial: Record<string, unknown>) => {
            const [data, setState] = React.useState(initial);
            const send = (method: string) => (url: string, options: object) => {
                // Seperti Inertia: onStart dipanggil begitu permintaan berangkat.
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
            };
        },
    };
});

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

vi.mock('@/lib/compress-image', () => ({
    compressImage: (file: File) =>
        new Promise<File>((resolve) => {
            compression.pending.push({ input: file, resolve });
        }),
}));

// "Hari ini" WIB dibekukan supaya nilai awal Tanggal deterministik.
vi.mock('@/lib/format', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/lib/format')>()),
    todayInWib: () => '2026-10-26',
}));

const asset = { id: 'a1', asset_number: 'SY-0102-001' };
const options = [
    { id: 'w1', name: 'Servis AC' },
    { id: 'w2', name: 'Cat Ulang' },
];
const schedule = { next_due_at: '2026-11-30', is_active: true };

const dialog = (
    props: Partial<Parameters<typeof MaintenanceRecordDialog>[0]> = {},
) => (
    <MaintenanceRecordDialog
        open
        onOpenChange={vi.fn()}
        asset={asset}
        options={options}
        schedule={null}
        {...props}
    />
);

const show = (
    props: Partial<Parameters<typeof MaintenanceRecordDialog>[0]> = {},
) => render(dialog(props));

const save = () =>
    fireEvent.click(
        screen.getByRole('button', { name: 'maintenance_record.form.save' }),
    );

const type = (label: string, value: string) =>
    fireEvent.change(screen.getByLabelText(label), { target: { value } });

const chooseWorkType = (id = 'w1') =>
    type('maintenance_record.form.work_type', id);

const fileInputs = () =>
    Array.from(
        document.querySelectorAll<HTMLInputElement>('input[type="file"]'),
    );

const pick = (index: number, file: File) =>
    fireEvent.change(fileInputs()[index], { target: { files: [file] } });

const jpeg = (name: string) => new File(['x'], name, { type: 'image/jpeg' });

beforeEach(() => {
    inertia.errors = {};
    inertia.processing = false;
    inertia.transformer = null;
    inertia.calls = [];
    compression.pending = [];
    urls.create.mockReset().mockReturnValue('blob:pratinjau');
    urls.revoke.mockReset();
    URL.createObjectURL = urls.create;
    URL.revokeObjectURL = urls.revoke;
});

describe('MaintenanceRecordDialog: kirim', () => {
    it('V11: tanpa centang -> POST multipart ke URL aset, payload persis (biaya "0" string, catatan null, tanpa expected_next_due_at dan kunci foto)', () => {
        show();
        type('maintenance_record.form.maintenance_date', '20/10/2026');
        chooseWorkType();
        type('maintenance_record.form.cost_optional', '0');
        save();

        expect(inertia.calls).toHaveLength(1);
        expect(inertia.calls[0].method).toBe('post');
        expect(inertia.calls[0].url).toBe('/assets/a1/maintenances');
        expect(inertia.calls[0].options).toMatchObject({
            forceFormData: true,
            preserveScroll: true,
            preserveState: true,
        });
        expect(inertia.calls[0].payload).toEqual({
            maintenance_date: '2026-10-20',
            master_work_type_id: 'w1',
            cost: '0',
            condition_note: null,
            update_schedule: false,
        });
    });

    it('tanggal awal = hari ini WIB dan biaya kosong dikirim null', () => {
        show();
        chooseWorkType('w2');
        save();

        expect(inertia.calls[0].payload).toEqual({
            maintenance_date: '2026-10-26',
            master_work_type_id: 'w2',
            cost: null,
            condition_note: null,
            update_schedule: false,
        });
    });

    it('V12: tenggat dan URL aset dibekukan saat dibuka; render ulang dengan nilai BERBEDA tidak mengubahnya', () => {
        const { rerender } = show({ schedule });
        rerender(
            dialog({
                schedule: { next_due_at: '2027-01-31', is_active: true },
                asset: { id: 'a2', asset_number: 'SY-0102-002' },
            }),
        );
        chooseWorkType();
        fireEvent.click(
            screen.getByLabelText('maintenance_record.form.update_schedule'),
        );
        save();

        expect(inertia.calls[0].url).toBe('/assets/a1/maintenances');
        expect(inertia.calls[0].payload).toMatchObject({
            update_schedule: true,
            expected_next_due_at: '2026-11-30',
        });
    });

    it('V14: kirim ganda dalam satu giliran hanya menghasilkan satu permintaan', () => {
        show();
        chooseWorkType();
        const form = screen
            .getByRole('button', { name: 'maintenance_record.form.save' })
            .closest('form')!;

        // Satu `act`: React belum merender ulang di antara keduanya, jadi `busy` di
        // penutup masih false dan hanya penjaga `useRef` yang menahan.
        act(() => {
            fireEvent.submit(form);
            fireEvent.submit(form);
        });

        expect(inertia.calls).toHaveLength(1);
    });
});

describe('MaintenanceRecordDialog: kotak jadwal', () => {
    it('V13: tanpa jadwal aktif kotak tidak ada; dengan jadwal ada, TIDAK dicentang, tenggat saat ini terformat, tanpa pratinjau tenggat baru', () => {
        const { unmount } = show();
        expect(
            screen.queryByLabelText('maintenance_record.form.update_schedule'),
        ).toBeNull();
        unmount();

        show({ schedule });
        const box = screen.getByLabelText(
            'maintenance_record.form.update_schedule',
        );

        expect(box).not.toBeChecked();
        expect(screen.getByText(/update_schedule_current/)).toHaveTextContent(
            '"date":"30 November 2026"',
        );
        // Hanya tenggat saat ini yang tampil: tidak ada tanggal hasil hitung di klien.
        expect(screen.queryByText(/2027|Desember 2026|Januari/)).toBeNull();
    });
});

describe('MaintenanceRecordDialog: foto', () => {
    it('V15: Simpan terkunci dan indikator tampil selama kompresi; yang dikirim berkas HASIL kompresi; hapus -> kunci tidak dikirim', async () => {
        show();
        chooseWorkType();
        const original = jpeg('asli.jpg');
        const compressed = jpeg('kecil.jpg');

        pick(0, original);

        expect(
            screen.getByText('maintenance_record.form.photo_compressing'),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('button', {
                name: 'maintenance_record.form.save',
            }),
        ).toBeDisabled();
        expect(compression.pending[0].input).toBe(original);

        await act(async () => compression.pending[0].resolve(compressed));

        expect(
            screen.queryByText('maintenance_record.form.photo_compressing'),
        ).toBeNull();
        expect(
            screen.getByRole('button', {
                name: 'maintenance_record.form.save',
            }),
        ).toBeEnabled();
        expect(urls.create).toHaveBeenCalledWith(compressed);
        expect(
            screen.getByText('maintenance_record.form.photo_compressed_note'),
        ).toBeInTheDocument();

        save();
        expect(inertia.calls[0].payload.photo_before).toBe(compressed);
        expect(inertia.calls[0].payload).not.toHaveProperty('photo_after');
    });

    it('menghapus foto mencabut pratinjau dan tidak mengirim kuncinya', async () => {
        show();
        chooseWorkType();
        const compressed = jpeg('kecil.jpg');

        pick(1, jpeg('asli.jpg'));
        await act(async () => compression.pending[0].resolve(compressed));
        fireEvent.click(
            screen.getByRole('button', {
                name: 'maintenance_record.form.photo_after maintenance_record.form.photo_remove',
            }),
        );

        expect(urls.revoke).toHaveBeenCalledWith('blob:pratinjau');
        save();
        expect(inertia.calls[0].payload).not.toHaveProperty('photo_after');
        expect(inertia.calls[0].payload).not.toHaveProperty('photo_before');
    });

    it('pratinjau dicabut saat dialog dilepas', async () => {
        const { unmount } = show();

        pick(0, jpeg('asli.jpg'));
        await act(async () => compression.pending[0].resolve(jpeg('k.jpg')));
        unmount();

        expect(urls.revoke).toHaveBeenCalledWith('blob:pratinjau');
    });

    it('isian berkas hanya menerima gambar dan tanpa atribut capture', () => {
        show();

        for (const input of fileInputs()) {
            expect(input).toHaveAttribute(
                'accept',
                'image/jpeg,image/png,image/webp',
            );
            expect(input).not.toHaveAttribute('capture');
        }
        expect(fileInputs()).toHaveLength(2);
    });
});

describe('MaintenanceRecordDialog: galat server', () => {
    const mapping: [string, () => HTMLElement][] = [
        [
            'maintenance_date',
            () =>
                screen.getByLabelText(
                    'maintenance_record.form.maintenance_date',
                ),
        ],
        [
            'master_work_type_id',
            () => screen.getByLabelText('maintenance_record.form.work_type'),
        ],
        [
            'cost',
            () =>
                screen.getByLabelText('maintenance_record.form.cost_optional'),
        ],
        [
            'condition_note',
            () =>
                screen.getByLabelText('maintenance_record.form.note_optional'),
        ],
        [
            'photo_before',
            () =>
                screen.getByRole('button', {
                    name: 'maintenance_record.form.photo_before maintenance_record.form.photo_choose',
                }),
        ],
        [
            'photo_after',
            () =>
                screen.getByRole('button', {
                    name: 'maintenance_record.form.photo_after maintenance_record.form.photo_choose',
                }),
        ],
        [
            'update_schedule',
            () =>
                screen.getByLabelText(
                    'maintenance_record.form.update_schedule',
                ),
        ],
        [
            'expected_next_due_at',
            () =>
                screen.getByLabelText(
                    'maintenance_record.form.update_schedule',
                ),
        ],
    ];

    it.each(mapping)(
        'V16: galat %s tampil di bawah isiannya (aria-describedby) dan TIDAK di kotak galat form',
        (key, field) => {
            inertia.errors = { [key]: `Pesan khusus ${key}.` };
            show({ schedule });

            const message = screen.getByText(`Pesan khusus ${key}.`);

            // Id kosong membuat `aria-describedby` lulus palsu (toContain('') selalu benar).
            expect(message.id).not.toBe('');

            expect(field().getAttribute('aria-describedby')).toContain(
                message.id,
            );
            expect(screen.getAllByText(`Pesan khusus ${key}.`)).toHaveLength(1);
            expect(screen.queryByRole('alert')).toBeNull();
        },
    );

    it('V16: galat `asset` dan kunci tak dikenal hanya di kotak galat form, tidak di bawah isian mana pun', () => {
        inertia.errors = {
            asset: 'Aset sedang dipegang proses.',
            sesuatu_lain: 'Kunci asing.',
        };
        show({ schedule });

        const box = screen.getByRole('alert');

        expect(box).toHaveTextContent('Aset sedang dipegang proses.');
        expect(box).toHaveTextContent('Kunci asing.');
        expect(
            screen.getAllByText('Aset sedang dipegang proses.'),
        ).toHaveLength(1);
        expect(
            screen
                .getByLabelText('maintenance_record.form.maintenance_date')
                .getAttribute('aria-invalid'),
        ).toBeNull();
    });

    it('V17: galat 422 membiarkan dialog terbuka dengan isian dan foto utuh; onSuccess menutup dialog', async () => {
        const onOpenChange = vi.fn();
        show({ onOpenChange });
        chooseWorkType('w2');
        type('maintenance_record.form.note_optional', 'Kondisi baik');
        pick(0, jpeg('asli.jpg'));
        await act(async () => compression.pending[0].resolve(jpeg('k.jpg')));
        save();
        // Server menolak: tidak ada onSuccess, hanya onFinish.
        await act(async () =>
            (inertia.calls[0].options.onFinish as () => void)(),
        );

        expect(onOpenChange).not.toHaveBeenCalled();
        expect(
            screen.getByLabelText('maintenance_record.form.work_type'),
        ).toHaveValue('w2');
        expect(
            screen.getByLabelText('maintenance_record.form.note_optional'),
        ).toHaveValue('Kondisi baik');
        expect(
            screen.getByRole('button', {
                name: 'maintenance_record.form.photo_before maintenance_record.form.photo_remove',
            }),
        ).toBeInTheDocument();

        (inertia.calls[0].options.onSuccess as () => void)();
        expect(onOpenChange).toHaveBeenCalledWith(false);
    });
});

describe('MaintenanceRecordDialog: menutup', () => {
    it('V18: saat mengirim, Esc dan Batal tidak menutup dialog', async () => {
        const onOpenChange = vi.fn();
        show({ onOpenChange });
        chooseWorkType();
        save();

        await waitFor(() =>
            expect(
                screen.getByRole('button', {
                    name: 'maintenance_record.form.cancel',
                }),
            ).toBeDisabled(),
        );
        fireEvent.keyDown(screen.getByRole('dialog'), { key: 'Escape' });
        fireEvent.click(
            screen.getByRole('button', {
                name: 'maintenance_record.form.cancel',
            }),
        );

        expect(onOpenChange).not.toHaveBeenCalled();
    });

    it('di luar pengiriman, Batal menutup dialog', () => {
        const onOpenChange = vi.fn();
        show({ onOpenChange });

        fireEvent.click(
            screen.getByRole('button', {
                name: 'maintenance_record.form.cancel',
            }),
        );

        expect(onOpenChange).toHaveBeenCalledWith(false);
    });
});
