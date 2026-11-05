import {
    cleanup,
    fireEvent,
    render,
    screen,
    waitFor,
    within,
} from '@testing-library/react';
import type { ComponentProps, ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { PoFormRow } from '@/components/purchase-orders/types';
import PurchaseOrdersForm from './form';

// Keadaan useForm dikendalikan tes: galat datang dari server; data yang dikirim ditangkap lewat `transform` lalu
// `post` (beserta url dan opsinya). `onFinish` tidak dipanggil sendiri: permintaan dianggap masih berjalan.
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
    reloads: [] as Record<string, unknown>[],
}));

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');

    return {
        Head: () => null,
        Link: ({
            href,
            children,
        }: {
            href: string | { url: string };
            children: ReactNode;
        }) => (
            <a href={typeof href === 'string' ? href : href.url}>{children}</a>
        ),
        router: {
            reload: (options: Record<string, unknown>) =>
                inertia.reloads.push(options),
        },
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
                post: (url: string, options: object) => {
                    inertia.calls.push({
                        method: 'post',
                        url,
                        options: options as Record<string, unknown>,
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

const row = (overrides: Partial<PoFormRow> = {}): PoFormRow => ({
    asset_id: 'a1',
    asset_number: 'SY-070-000001-2026',
    name: 'Genset',
    room: '010-01 · Sakristi',
    blocked_reason: null,
    unit_price: '',
    quantity: 1,
    note: '',
    ...overrides,
});

type Props = ComponentProps<typeof PurchaseOrdersForm>;

const baseProps = (overrides: Partial<Props> = {}): Props => ({
    po_type: 'rutin',
    purchase_order: null,
    rows: [row()],
    unavailable_count: 0,
    truncated: false,
    mitra_options: [
        {
            id: 'm1',
            name: 'CV Teknik Jaya',
            work_category: 'AC',
            is_eligible: true,
        },
    ],
    limits: {
        max_items: 100,
        offer_max_mb: 5,
        offer_extensions: ['pdf', 'jpg'],
    },
    can: { scan_assets: true },
    ...overrides,
});

const show = (overrides: Partial<Props> = {}) =>
    render(<PurchaseOrdersForm {...baseProps(overrides)} />);

const save = () =>
    fireEvent.click(
        screen.getByRole('button', { name: 'purchase_order.form.save' }),
    );

const editOrder = (revision = 3) => ({
    id: 'po1',
    po_number: 'SY/PO/R/0001/2026',
    po_type: 'rutin',
    revision,
    mitra_id: 'm1',
    subject: 'Perihal tersimpan' as string | null,
    planned_start_date: '2025-12-08' as string | null,
    planned_end_date: '2025-12-19' as string | null,
    problem_description: null,
    note: null,
    has_offer: false,
});

beforeEach(() => {
    inertia.errors = {};
    inertia.processing = false;
    inertia.transformer = null;
    inertia.calls = [];
    inertia.reloads = [];
});

afterEach(() => {
    cleanup();
});

describe('Form PO (SCR-G04/G05, 6.5b, V7)', () => {
    it('Buat: POST ke purchase-orders, multipart, preserveState, isian dikirim tanpa kolom tampilan', () => {
        show();

        fireEvent.change(screen.getByLabelText('purchase_order.form.mitra'), {
            target: { value: 'm1' },
        });
        fireEvent.change(
            screen.getByLabelText('purchase_order.form.unit_price'),
            { target: { value: '1500000' } },
        );
        save();

        expect(inertia.calls).toHaveLength(1);
        const call = inertia.calls[0];
        expect(call.method).toBe('post');
        expect(call.url).toBe('/purchase-orders');
        expect(call.options).toMatchObject({
            forceFormData: true,
            preserveState: true,
        });
        expect(call.payload).toEqual({
            po_type: 'rutin',
            mitra_id: 'm1',
            subject: null,
            planned_start_date: null,
            planned_end_date: null,
            problem_description: null,
            note: null,
            items: [
                {
                    asset_id: 'a1',
                    unit_price: '1500000',
                    quantity: 1,
                    note: null,
                },
            ],
        });
        expect(call.payload).not.toHaveProperty('_method');
        expect(call.payload).not.toHaveProperty('expected_revision');
    });

    it('Ubah: POST dengan _method put, isian penuh (null eksplisit), semua baris, revisi dibekukan saat dibuka', () => {
        const props = baseProps({
            purchase_order: editOrder(3),
            rows: [
                row({ unit_price: '100.00', quantity: 2, note: 'catatan' }),
                row({ asset_id: 'a2', asset_number: 'SY-070-000002-2026' }),
            ],
        });
        const { rerender } = render(<PurchaseOrdersForm {...props} />);

        // Prop berubah (mis. partial reload) sesudah halaman dibuka: revisi yang dikirim tetap yang dilihat pengguna.
        rerender(
            <PurchaseOrdersForm {...props} purchase_order={editOrder(9)} />,
        );
        save();

        const call = inertia.calls[0];
        expect(call.url).toBe('/purchase-orders/po1');
        expect(call.options).toMatchObject({
            forceFormData: true,
            preserveState: true,
        });
        expect(call.payload._method).toBe('put');
        expect(call.payload.expected_revision).toBe(3);
        expect(call.payload).toHaveProperty('note', null);
        expect(call.payload).toHaveProperty('problem_description', null);
        expect(call.payload).toHaveProperty('subject', 'Perihal tersimpan');
        expect(call.payload).not.toHaveProperty('po_type');
        expect(call.payload.items).toEqual([
            {
                asset_id: 'a1',
                unit_price: '100.00',
                quantity: 2,
                note: 'catatan',
            },
            { asset_id: 'a2', unit_price: '', quantity: 1, note: null },
        ]);
    });

    it('klik ganda pada Simpan hanya mengirim satu permintaan', () => {
        show();

        save();
        save();

        expect(inertia.calls).toHaveLength(1);
    });
});

describe('Baris aset form PO (V8)', () => {
    it('Hapus membuang baris; petunjuk server tampil dan terhubung lewat aria-describedby', () => {
        show({
            rows: [
                row({ blocked_reason: 'Aset ini sudah ada di PO lain.' }),
                row({ asset_id: 'a2', asset_number: 'SY-070-000002-2026' }),
            ],
        });

        expect(screen.getAllByTestId('po-item-row')).toHaveLength(2);
        const hint = screen.getByText('Aset ini sudah ada di PO lain.');
        expect(hint.id).not.toBe('');
        expect(
            screen.getAllByLabelText('purchase_order.form.unit_price')[0],
        ).toHaveAttribute('aria-describedby', expect.stringContaining(hint.id));

        fireEvent.click(
            screen.getByRole('button', {
                name: 'purchase_order.form.remove_label {"number":"SY-070-000001-2026"}',
            }),
        );

        expect(screen.getAllByTestId('po-item-row')).toHaveLength(1);
        expect(
            screen.queryByText('Aset ini sudah ada di PO lain.'),
        ).not.toBeInTheDocument();
    });

    it('kotak cari memuat ulang hanya asset_candidates dan menambah baris dari hasil server', async () => {
        const { rerender } = show();

        fireEvent.change(
            screen.getByLabelText('purchase_order.candidates.label'),
            { target: { value: 'LAPTOP' } },
        );
        await waitFor(() => expect(inertia.reloads).toHaveLength(1));
        expect(inertia.reloads[0]).toMatchObject({
            only: ['asset_candidates', 'asset_candidates_q'],
            data: { asset_q: 'LAPTOP' },
            replace: true,
        });

        rerender(
            <PurchaseOrdersForm
                {...baseProps({
                    asset_candidates_q: 'LAPTOP',
                    asset_candidates: [
                        {
                            asset_id: 'a1',
                            asset_number: 'SY-070-000001-2026',
                            name: 'Genset',
                            room: '010-01 · Sakristi',
                            blocked_reason: null,
                        },
                        {
                            asset_id: 'a9',
                            asset_number: 'LAPTOP-09',
                            name: 'Laptop',
                            room: '010-02 · Kantor',
                            blocked_reason: null,
                        },
                    ],
                })}
            />,
        );

        // Aset yang sudah ada di daftar tidak punya tombol Tambah.
        expect(
            screen.getByText('purchase_order.candidates.in_list'),
        ).toBeInTheDocument();
        fireEvent.click(
            screen.getByRole('button', {
                name: 'purchase_order.candidates.add_label {"number":"LAPTOP-09"}',
            }),
        );

        expect(screen.getAllByTestId('po-item-row')).toHaveLength(2);
    });

    it('kata kunci satu karakter tidak memicu pencarian', async () => {
        show();

        fireEvent.change(
            screen.getByLabelText('purchase_order.candidates.label'),
            { target: { value: 'L' } },
        );
        await new Promise((resolve) => setTimeout(resolve, 400));

        expect(inertia.reloads).toHaveLength(0);
    });

    it('batas baris dari server tercapai: Tambah nonaktif dengan alasan terlihat', () => {
        // Batas dibaca dari `limits.max_items` (server, 100); 3 baris cukup membuktikannya dan menjaga jsdom tetap cepat.
        const rows = Array.from({ length: 3 }, (_, index) =>
            row({
                asset_id: `a${index}`,
                asset_number: `SY-070-${String(index).padStart(6, '0')}-2026`,
            }),
        );
        show({
            rows,
            limits: {
                max_items: 3,
                offer_max_mb: 5,
                offer_extensions: ['pdf'],
            },
            asset_candidates_q: 'LAP',
            asset_candidates: [
                {
                    asset_id: 'zz',
                    asset_number: 'LAPTOP-99',
                    name: 'Laptop',
                    room: 'R',
                    blocked_reason: null,
                },
            ],
        });

        fireEvent.change(
            screen.getByLabelText('purchase_order.candidates.label'),
            { target: { value: 'LAP' } },
        );

        const add = screen.getByRole('button', {
            name: 'purchase_order.candidates.add_label {"number":"LAPTOP-99"}',
        });
        // aria-disabled (bukan `disabled`): tetap dapat difokus dan alasannya terhubung.
        expect(add).toHaveAttribute('aria-disabled', 'true');
        const hintId = add.getAttribute('aria-describedby');
        expect(hintId).toBeTruthy();
        expect(document.getElementById(hintId as string)).toHaveTextContent(
            'purchase_order.form.max_reached {"max":3}',
        );
        fireEvent.click(add);
        expect(screen.getAllByTestId('po-item-row')).toHaveLength(3);
    });

    it('hasil hanya tampil untuk kata kunci sekarang: hasil lama disembunyikan dan jawaban tak berurutan diminta ulang', async () => {
        const stale = [
            {
                asset_id: 'a9',
                asset_number: 'LAPTOP-09',
                name: 'Laptop',
                room: 'R',
                blocked_reason: null,
            },
        ];
        const { rerender } = show();
        const withAnswer = (q: string) => (
            <PurchaseOrdersForm
                {...baseProps({
                    asset_candidates_q: q,
                    asset_candidates: stale,
                })}
            />
        );

        fireEvent.change(
            screen.getByLabelText('purchase_order.candidates.label'),
            { target: { value: 'LAPTOP' } },
        );
        await waitFor(() => expect(inertia.reloads).toHaveLength(1));

        // Hasil untuk kata kunci lain ('LAP') tidak boleh tampil untuk 'LAPTOP'.
        rerender(withAnswer('LAP'));
        expect(screen.queryByText('LAPTOP-09')).not.toBeInTheDocument();

        // Jawaban yang cocok tampil dan tidak memicu permintaan baru.
        rerender(withAnswer('LAPTOP'));
        expect(screen.getByText('LAPTOP-09')).toBeInTheDocument();
        await new Promise((resolve) => setTimeout(resolve, 400));
        expect(inertia.reloads).toHaveLength(1);

        // Jawaban lama datang belakangan menimpa: disembunyikan dan kata kunci sekarang diminta ulang.
        rerender(withAnswer('LAP'));
        expect(screen.queryByText('LAPTOP-09')).not.toBeInTheDocument();
        await waitFor(() => expect(inertia.reloads).toHaveLength(2));
        expect(inertia.reloads.at(-1)).toMatchObject({
            data: { asset_q: 'LAPTOP' },
        });
    });

    it('tanpa can.scan_assets kotak cari tidak dirender', () => {
        show({ can: { scan_assets: false } });

        expect(
            screen.queryByLabelText('purchase_order.candidates.label'),
        ).not.toBeInTheDocument();
    });
});

describe('Galat form PO (V9)', () => {
    it('items di kotak galat, mitra_id di bawah pilihan, galat baris di bawah isian; isian tetap', () => {
        inertia.errors = {
            items: 'Pilih sedikitnya satu aset.',
            mitra_id: 'Mitra belum dipilih.',
            'items.0.unit_price': 'Harga satuan tidak sah.',
        };
        show({ rows: [row({ unit_price: '1500000' })] });

        const alert = screen.getByRole('alert');
        expect(
            within(alert).getByText('Pilih sedikitnya satu aset.'),
        ).toBeInTheDocument();
        expect(
            within(alert).queryByText('Mitra belum dipilih.'),
        ).not.toBeInTheDocument();

        const select = screen.getByLabelText('purchase_order.form.mitra');
        const mitraError = screen.getByText('Mitra belum dipilih.');
        expect(select).toHaveAttribute('aria-describedby', mitraError.id);

        const price = screen.getByLabelText('purchase_order.form.unit_price');
        expect(price).toHaveAttribute(
            'aria-describedby',
            screen.getByText('Harga satuan tidak sah.').id,
        );
        // Isian tetap: nilai tidak dikosongkan oleh galat.
        expect(price).toHaveValue('1.500.000');
    });
});

describe('Sumber form PO (V10, penjaga statis)', () => {
    const sources = import.meta.glob<string>(
        [
            '/resources/js/pages/purchase-orders/form.tsx',
            '/resources/js/components/purchase-orders/po-item-rows.tsx',
            '/resources/js/components/purchase-orders/mitra-select.tsx',
        ],
        { query: '?raw', import: 'default', eager: true },
    );

    const code = (source: string) =>
        source.replace(/\/\*[\s\S]*?\*\//g, '').replace(/\n\s*\/\/.*$/gm, '');

    it('tidak ada Number(, parseFloat, atau total di form (harga string, total hanya dari server)', () => {
        expect(Object.keys(sources)).toHaveLength(3);

        for (const [path, source] of Object.entries(sources)) {
            const stripped = code(source);

            expect(stripped, path).not.toMatch(/Number\(|parseFloat|parseInt/);
            expect(stripped, path).not.toMatch(/\btotal|formatRupiah|toFixed/i);
        }
    });
});

describe('Perihal dan Rencana Pengerjaan form PO (6.6c, V28)', () => {
    it('transform SELALU mengirim ketiga kunci: kosong menjadi null, isian terisi diteruskan', () => {
        show();
        save();

        expect(inertia.calls[0].payload).toMatchObject({
            subject: null,
            planned_start_date: null,
            planned_end_date: null,
        });
        expect(inertia.calls[0].payload).toHaveProperty('subject');
        expect(inertia.calls[0].payload).toHaveProperty('planned_start_date');
        expect(inertia.calls[0].payload).toHaveProperty('planned_end_date');

        cleanup();
        inertia.calls = [];
        show();
        fireEvent.change(screen.getByLabelText('purchase_order.form.subject'), {
            target: { value: 'Perawatan AC' },
        });
        save();

        expect(inertia.calls[0].payload.subject).toBe('Perawatan AC');
    });

    it('Ubah: tiga kunci terpasang dikirim ulang apa adanya (PUT = penggantian penuh)', () => {
        show({ purchase_order: editOrder(3) });
        save();

        expect(inertia.calls[0].payload).toMatchObject({
            subject: 'Perihal tersimpan',
            planned_start_date: '2025-12-08',
            planned_end_date: '2025-12-19',
        });
    });

    it('teks mentah DateField yang belum lengkap diteruskan ke server (klien tidak membandingkan tanggal)', () => {
        show();

        fireEvent.change(
            screen.getByLabelText('purchase_order.form.plan_start'),
            { target: { value: '31022026' } },
        );
        save();

        expect(inertia.calls[0].payload.planned_start_date).toBe('31/02/2026');
        expect(inertia.calls[0].payload.planned_end_date).toBeNull();
    });

    it('Draft lama ber-Perihal null: isian kosong, tanggal kosong, bukan galat umum', () => {
        show({
            purchase_order: {
                ...editOrder(1),
                subject: null,
                planned_start_date: null,
                planned_end_date: null,
            },
        });

        expect(
            screen.getByLabelText('purchase_order.form.subject'),
        ).toHaveValue('');
        expect(
            screen.getByLabelText('purchase_order.form.plan_start'),
        ).toHaveValue('');
        expect(
            screen.getByLabelText('purchase_order.form.subject'),
        ).toHaveAttribute('maxlength', '150');
    });

    it('galat per kunci tampil di isiannya dan tidak masuk kotak galat umum', () => {
        inertia.errors = {
            subject: 'Perihal wajib diisi.',
            planned_end_date: 'Tanggal selesai tidak boleh lebih awal.',
            planned_start_date: 'Rencana harus lengkap.',
        };
        show();

        const subject = screen.getByLabelText('purchase_order.form.subject');
        expect(subject).toHaveAttribute('aria-invalid', 'true');
        const message = screen.getByText('Perihal wajib diisi.');
        expect(subject.getAttribute('aria-describedby')).toContain(message.id);
        expect(
            screen.getByLabelText('purchase_order.form.plan_end'),
        ).toHaveAttribute('aria-invalid', 'true');
        expect(
            screen.getByText('Tanggal selesai tidak boleh lebih awal.'),
        ).toBeInTheDocument();
        expect(screen.getByText('Rencana harus lengkap.')).toBeInTheDocument();
        // Satu kemunculan per pesan: tidak digandakan di kotak galat tingkat form.
        expect(screen.getAllByText('Perihal wajib diisi.')).toHaveLength(1);
    });
});
