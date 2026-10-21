import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import type { ReactNode } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import AssetEditController from '@/actions/App/Http/Controllers/Assets/AssetEditController';
import AssetEdit from './edit';

// Keadaan useForm dikendalikan tes: galat datang dari server, dan data yang
// akan dikirim ditangkap lewat `transform` + `post` (beserta url dan opsinya).
const inertia = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
    processing: false,
    transformer: null as null | ((data: unknown) => unknown),
    posted: null as null | Record<string, unknown>,
    posts: [] as {
        url: string;
        options: Record<string, unknown> & { onFinish?: () => void };
    }[],
    visit: vi.fn(),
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
        router: { visit: inertia.visit },
        Form: () => null,
        useForm: (initial: Record<string, unknown>) => {
            const [data, setState] = React.useState(initial);
            const setData = (
                key: string | ((current: typeof initial) => typeof initial),
                value?: unknown,
            ) =>
                setState((current) =>
                    typeof key === 'function'
                        ? key(current)
                        : { ...current, [key]: value },
                );

            return {
                data,
                setData,
                errors: inertia.errors,
                processing: inertia.processing,
                transform: (callback: (data: unknown) => unknown) => {
                    inertia.transformer = callback;
                },
                post: (url: string, options: Record<string, unknown>) => {
                    inertia.posts.push({ url, options });
                    inertia.posted = (inertia.transformer?.(data) ??
                        data) as Record<string, unknown>;
                },
            };
        },
    };
});

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

const option = (id: string, label: string) => ({ id, label, inactive: false });

const baseProps = (override: Record<string, unknown> = {}) => {
    const { asset: assetOverride, ...rest } = override;

    return {
        asset: {
            id: 'a1',
            master_item_id: 'i1',
            name_note: 'Catatan',
            brand: 'Yamaha',
            model_type: 'X1',
            serial_number: 'SN1',
            acquired_day: 3,
            acquired_month: 4,
            acquired_year: 2020,
            division_id: 'd1',
            unit_type: 'benda_sendiri',
            acquisition_source: 'pembelian',
            invoice_number: 'INV-1',
            purchase_date: '2020-04-03',
            mitra_id: 'm1',
            donor_id: null,
            requires_photo: false,
            imported_without_photo: false,
            custom_fields: [
                {
                    id: 'cf1',
                    name: 'Warna',
                    data_type: 'text',
                    options: [],
                    is_required: false,
                    value: 'Hitam',
                },
            ],
            photos: [],
            ...(assetOverride as Record<string, unknown> | undefined),
        },
        locked: {
            asset_number: 'SY-0102-001',
            category: '01 · Furnitur',
            subcategory: 'Kursi',
            room: '0102 · Aula',
            status: 'Baik',
        },
        status_badge: {
            name: 'Baik',
            dihitung_aset_aktif: true,
            wajib_diaudit: true,
            mengunci_transaksi: false,
        },
        readonly: {
            purchase_price: '900000.00',
            other_costs: '100000.00',
            acquisition_value: '1000000.00',
            useful_life_years: 4,
            tax_group: 'Kelompok 1',
            book_value_accounting: '800000.00',
            book_value_tax: '700000.00',
        },
        options: {
            items: [option('i1', 'Kursi Lipat')],
            divisions: [option('d1', 'Liturgi')],
            suppliers: [option('m1', 'Toko A')],
            donors: [option('dn1', 'Donatur A')],
        },
        subcategory_id: 's1',
        restricted: false,
        restricted_reason: null,
        restricted_fields: [],
        updated_at: '2026-09-30T10:00:00+07:00',
        today: '2026-09-30',
        maxPhotos: 5,
        canAddItemType: false,
        canAddPartner: false,
        ...rest,
    };
};

const renderPage = (override: Record<string, unknown> = {}) => {
    const props = baseProps(override) as unknown as Parameters<
        typeof AssetEdit
    >[0];

    return render(<AssetEdit {...props} />);
};

const submitForm = () =>
    fireEvent.submit(
        screen
            .getByRole('button', { name: 'asset_edit.actions.save' })
            .closest('form') as HTMLFormElement,
    );

const createObjectURL = vi.fn();
const revokeObjectURL = vi.fn();

beforeEach(() => {
    inertia.errors = {};
    inertia.processing = false;
    inertia.transformer = null;
    inertia.posted = null;
    inertia.posts = [];
    inertia.visit.mockClear();
    let counter = 0;
    createObjectURL.mockReset();
    createObjectURL.mockImplementation(() => `blob:preview-${counter++}`);
    revokeObjectURL.mockReset();
    URL.createObjectURL = createObjectURL;
    URL.revokeObjectURL = revokeObjectURL;
});

const photo = (id: string, isPrimary = false) => ({
    id,
    url: `/storage/${id}.jpg`,
    is_primary: isPrimary,
});

const RESTRICTED_KEYS = [
    'master_item_id',
    'division_id',
    'unit_type',
    'acquired_day',
    'acquired_month',
    'acquired_year',
    'acquisition_source',
    'invoice_number',
    'purchase_date',
    'mitra_id',
    'donor_id',
];

describe('AssetEdit', () => {
    it('merender keenam sekat dan tombol Kembali serta Simpan', () => {
        renderPage();

        [
            'identity',
            'item',
            'acquisition',
            'values',
            'custom_fields',
            'photos',
        ].forEach((key) => {
            expect(
                screen.getByRole('region', {
                    name: `asset_edit.sections.${key}`,
                }),
            ).toBeInTheDocument();
        });
        expect(
            screen.getByRole('link', { name: 'asset_edit.actions.back' }),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('button', { name: 'asset_edit.actions.save' }),
        ).toBeEnabled();
    });

    it('nomor aset di judul dan di kotak terkunci memakai font-mono', () => {
        renderPage();

        const heading = screen.getByRole('heading', { level: 1 });
        expect(heading).toHaveTextContent('asset_edit.title');
        expect(screen.getAllByText('SY-0102-001')).toHaveLength(2);
        screen
            .getAllByText('SY-0102-001')
            .forEach((node) => expect(node).toHaveClass('font-mono'));
    });

    it('remah roti kedua menunjuk Detail Aset yang sedang diedit', () => {
        const layout = (
            AssetEdit as unknown as {
                layout: (props: { asset: { id: string } }) => {
                    breadcrumbs: { titleKey: string; href: { url: string } }[];
                };
            }
        ).layout({ asset: { id: 'a1' } });

        expect(layout.breadcrumbs[1].titleKey).toBe('asset_breadcrumb.edit');
        expect(layout.breadcrumbs[1].href.url).toMatch(/\/assets\/a1$/);
    });

    it('panel nilai memuat tujuh baris dengan Harga barang terpisah dari Nilai perolehan', () => {
        const { container } = renderPage();
        const panel = container.querySelector(
            '[data-slot="asset-value-readonly-panel"]',
        ) as HTMLElement;

        expect(panel.querySelectorAll('dt')).toHaveLength(7);
        expect(panel).toHaveTextContent('asset_detail.fields.purchase_price');
        expect(panel).toHaveTextContent(
            'asset_detail.fields.acquisition_value',
        );
    });

    it('mengirim ke url update dengan forceFormData, preserveState, dan preserveScroll', () => {
        renderPage();
        submitForm();

        expect(inertia.posts).toHaveLength(1);
        expect(inertia.posts[0].url).toBe(AssetEditController.update('a1').url);
        expect(inertia.posts[0].options).toMatchObject({
            forceFormData: true,
            preserveState: true,
            preserveScroll: true,
        });
    });

    it('tetap mengirim kunci dengan nilai kosong saat isian dikosongkan', () => {
        renderPage();

        fireEvent.change(screen.getByLabelText('asset_create.fields.brand'), {
            target: { value: '' },
        });
        fireEvent.change(screen.getByLabelText('Warna'), {
            target: { value: '' },
        });
        submitForm();

        expect(inertia.posted).toMatchObject({
            brand: '',
            updated_at: '2026-09-30T10:00:00+07:00',
            custom_fields: { cf1: '' },
        });
        expect(inertia.posted).toHaveProperty('name_note', 'Catatan');
    });

    it('tanggal perolehan dikosongkan tetap mengirim ketiga kuncinya', () => {
        renderPage();

        ['day', 'month', 'year'].forEach((part) =>
            fireEvent.change(
                screen.getByLabelText(`asset_create.placeholders.${part}`),
                { target: { value: '' } },
            ),
        );
        submitForm();

        expect(inertia.posted).toMatchObject({
            acquired_day: '',
            acquired_month: '',
            acquired_year: '',
        });
    });

    it('tanggal pembelian tampil dd/mm/yyyy dan dikirim ISO dari ketikan', () => {
        renderPage();

        const field = screen.getByLabelText(
            'asset_edit.fields.purchase_date',
        ) as HTMLInputElement;

        expect(field).toHaveValue('03/04/2020');

        fireEvent.change(field, { target: { value: '17/03/2026' } });
        submitForm();

        expect(inertia.posted).toMatchObject({ purchase_date: '2026-03-17' });
    });

    it('ganti sumber ke Donasi mengosongkan data pembelian yang dikirim', () => {
        renderPage();

        fireEvent.click(
            screen.getByRole('radio', {
                name: 'asset_create.fields.sources.donasi',
            }),
        );
        submitForm();

        expect(inertia.posted).toMatchObject({
            acquisition_source: 'donasi',
            invoice_number: '',
            purchase_date: '',
            mitra_id: '',
        });
    });

    it('ganti sumber ke Pembelian mengosongkan donatur yang dikirim', () => {
        renderPage({
            asset: {
                acquisition_source: 'donasi',
                donor_id: 'dn1',
                invoice_number: null,
                purchase_date: null,
                mitra_id: null,
            },
        });

        fireEvent.click(
            screen.getByRole('radio', {
                name: 'asset_create.fields.sources.pembelian',
            }),
        );
        submitForm();

        expect(inertia.posted).toMatchObject({
            acquisition_source: 'pembelian',
            donor_id: '',
        });
    });

    it('sedang memproses: tombol berlabel Menyimpan dan nonaktif', () => {
        inertia.processing = true;
        renderPage();

        expect(
            screen.getByRole('button', { name: 'asset_edit.actions.saving' }),
        ).toBeDisabled();
    });

    it('dua kirim beruntun hanya menghasilkan satu post sampai selesai', () => {
        renderPage();

        submitForm();
        submitForm();
        expect(inertia.posts).toHaveLength(1);

        inertia.posts[0].options.onFinish?.();
        submitForm();
        expect(inertia.posts).toHaveLength(2);
    });

    it('varian dibatasi: bagian terkunci tampil terkunci dan tidak dikirim', () => {
        renderPage({
            restricted: true,
            restricted_fields: RESTRICTED_KEYS,
        });

        expect(
            screen.getByText(/asset_edit\.restricted\.title/),
        ).toBeInTheDocument();
        expect(screen.queryByLabelText('asset_edit.fields.item')).toBeNull();
        expect(
            screen.queryByLabelText('asset_edit.fields.division'),
        ).toBeNull();
        expect(
            screen.getByLabelText('asset_create.fields.brand'),
        ).toBeEnabled();
        screen
            .getAllByRole('radio')
            .forEach((radio) => expect(radio).toBeDisabled());

        submitForm();

        expect(inertia.posted).not.toHaveProperty('master_item_id');
        expect(inertia.posted).not.toHaveProperty('division_id');
        expect(inertia.posted).not.toHaveProperty('acquired_year');
        expect(inertia.posted).toHaveProperty('brand', 'Yamaha');
    });

    it('varian dibatasi: semua kunci terbatas tidak terkirim, kunci keterangan tetap', () => {
        renderPage({
            restricted: true,
            restricted_fields: RESTRICTED_KEYS,
        });
        fireEvent.change(screen.getByLabelText('asset_create.fields.brand'), {
            target: { value: 'Baru' },
        });
        submitForm();

        RESTRICTED_KEYS.forEach((key) =>
            expect(inertia.posted).not.toHaveProperty(key),
        );
        expect(inertia.posted).toMatchObject({
            brand: 'Baru',
            name_note: 'Catatan',
            model_type: 'X1',
            serial_number: 'SN1',
            custom_fields: { cf1: 'Hitam' },
            updated_at: '2026-09-30T10:00:00+07:00',
        });
    });

    it('keterangan Bentuk Barang tampil kecil dan terhubung ke pilihannya', () => {
        renderPage();

        const hint = screen.getByText('asset_edit.fields.unit_type_hint');
        const group = screen
            .getByRole('radio', {
                name: 'asset_edit.fields.unit_types.wadah_set',
            })
            .closest('fieldset') as HTMLElement;

        expect(hint).toHaveAttribute('id', 'unit-type-hint');
        expect(hint).not.toHaveAttribute('role', 'alert');
        expect(group).toHaveAttribute(
            'aria-describedby',
            expect.stringContaining('unit-type-hint'),
        );
    });

    it('keterangan Bentuk Barang tidak tampil bila kontrolnya terkunci', () => {
        renderPage({ restricted: true, restricted_fields: RESTRICTED_KEYS });

        expect(
            screen.queryByText('asset_edit.fields.unit_type_hint'),
        ).toBeNull();
    });

    it('pil terpilih memakai accent-700 berteks putih, pil lain bersorot hover', () => {
        renderPage();

        const chosen = screen.getByRole('radio', {
            name: 'asset_create.fields.sources.pembelian',
        });
        const span = chosen.nextElementSibling as HTMLElement;

        expect(span).toHaveClass(
            'peer-checked:bg-accent-700',
            'peer-checked:text-white',
            'peer-checked:border-accent-700',
            'hover:bg-ink/[0.07]',
        );
        expect(span).not.toHaveClass('peer-checked:bg-primary');
        expect(chosen).toBeChecked();
    });

    describe('galat validasi', () => {
        it('ringkasan di atas dan field bermasalah ditandai', () => {
            inertia.errors = { brand: 'Merek terlalu panjang.' };
            renderPage();

            expect(
                screen.getByText(/asset_edit\.errors\.summary/),
            ).toBeInTheDocument();
            const brand = screen.getByLabelText('asset_create.fields.brand');
            expect(brand).toHaveAttribute('aria-invalid', 'true');
            expect(brand).toHaveAttribute(
                'aria-describedby',
                'asset-brand-error',
            );
            expect(
                screen.getAllByText('Merek terlalu panjang.').length,
            ).toBeGreaterThan(0);
        });

        it('pesan per field tidak beralarm; hanya ringkasan yang role alert dan berfokus', () => {
            inertia.errors = { brand: 'Merek terlalu panjang.' };
            renderPage();

            const alerts = screen.getAllByRole('alert');
            expect(alerts).toHaveLength(1);
            expect(alerts[0]).toHaveAttribute(
                'data-slot',
                'asset-error-summary',
            );
            expect(alerts[0]).toHaveFocus();
        });

        it('jumlah di judul = jumlah butir setelah pesan sama digabung', () => {
            inertia.errors = {
                acquired_day: 'Tanggal perolehan tidak valid.',
                acquired_month: 'Tanggal perolehan tidak valid.',
                acquired_year: 'Tanggal perolehan tidak valid.',
                brand: 'Merek terlalu panjang.',
            };
            renderPage();

            const summary = screen.getByRole('alert');
            expect(summary).toHaveTextContent(
                'asset_edit.errors.summary {"count":2}',
            );
            expect(summary.querySelectorAll('li')).toHaveLength(2);
        });

        it('butir bertaut ke field dan klik memindahkan fokus tanpa mengubah hash', () => {
            inertia.errors = {
                brand: 'Merek terlalu panjang.',
                'custom_fields.cf1': 'Warna tidak valid.',
                acquired_year: 'Tahun tidak valid.',
            };
            renderPage();

            const brandLink = screen.getByRole('link', {
                name: 'Merek terlalu panjang.',
            });
            expect(brandLink).toHaveAttribute('href', '#asset-brand');
            fireEvent.click(brandLink);
            expect(
                screen.getByLabelText('asset_create.fields.brand'),
            ).toHaveFocus();

            fireEvent.click(
                screen.getByRole('link', { name: 'Warna tidak valid.' }),
            );
            expect(screen.getByLabelText('Warna')).toHaveFocus();

            fireEvent.click(
                screen.getByRole('link', { name: 'Tahun tidak valid.' }),
            );
            expect(
                screen.getByLabelText('asset_create.placeholders.year'),
            ).toHaveFocus();
            expect(window.location.hash).toBe('');
        });

        it('galat foto menaut ke area foto', () => {
            inertia.errors = { 'photos.0': 'Foto bukan gambar.' };
            const { container } = renderPage();

            fireEvent.click(
                screen.getByRole('link', { name: 'Foto bukan gambar.' }),
            );

            expect(container.querySelector('#asset-photos-area')).toHaveFocus();
        });

        it('kunci yang tidak dikenal tampil sebagai teks biasa, bukan tautan', () => {
            inertia.errors = { entah: 'Ada yang salah.' };
            renderPage();

            expect(screen.getByText('Ada yang salah.')).toBeInTheDocument();
            expect(
                screen.queryByRole('link', { name: 'Ada yang salah.' }),
            ).toBeNull();
        });
    });

    it('data diubah orang lain: panel khusus dan tombol Muat Ulang', () => {
        inertia.errors = {
            updated_at: 'Data aset ini sudah diubah orang lain.',
        };
        renderPage();

        expect(
            screen.getByText('asset_edit.errors.stale_title'),
        ).toBeInTheDocument();
        expect(
            screen.queryByRole('button', { name: 'asset_edit.actions.save' }),
        ).toBeNull();

        fireEvent.click(
            screen.getByRole('button', { name: 'asset_edit.actions.reload' }),
        );

        expect(inertia.visit).toHaveBeenCalledWith(
            expect.stringContaining('/assets/a1/edit'),
            expect.objectContaining({ preserveState: false }),
        );
    });

    it('aset tanpa foto menampilkan placeholder foto yang sudah ada', () => {
        renderPage();

        expect(screen.getByText('asset_detail.no_photo')).toBeInTheDocument();
    });

    describe('foto', () => {
        const fileInput = (container: HTMLElement) =>
            container.querySelector('input[type="file"]') as HTMLInputElement;
        const addPhoto = async (container: HTMLElement) => {
            fireEvent.change(fileInput(container), {
                target: {
                    files: [
                        new File(['x'], 'baru.jpg', { type: 'image/jpeg' }),
                    ],
                },
            });
            await waitFor(() => expect(createObjectURL).toHaveBeenCalled());
        };

        it('mengirim foto baru, foto yang dibuang, dan foto utama pilihan', async () => {
            const { container } = renderPage({
                asset: { photos: [photo('p1', true), photo('p2')] },
            });

            fireEvent.click(
                screen.getAllByRole('button', {
                    name: 'asset_create.fields.remove_photo',
                })[1],
            );
            await addPhoto(container);
            fireEvent.click(
                await screen.findByRole('button', {
                    name: 'asset_create.fields.make_primary',
                }),
            );
            submitForm();

            expect(inertia.posted?.photos).toHaveLength(1);
            expect(inertia.posted).toMatchObject({
                remove_photos: ['p2'],
                primary_photo: 'new:0',
            });
        });

        it('pratinjau foto baru dibebaskan saat foto dibuang dan saat halaman dilepas', async () => {
            const { container, unmount } = renderPage();

            await addPhoto(container);
            fireEvent.click(
                await screen.findByRole('button', {
                    name: 'asset_create.fields.remove_photo',
                }),
            );
            expect(revokeObjectURL).toHaveBeenCalledWith('blob:preview-0');

            await addPhoto(container);
            revokeObjectURL.mockClear();
            unmount();
            expect(revokeObjectURL).toHaveBeenCalledWith('blob:preview-1');
        });

        it('Wajib Foto: Hapus foto terakhir nonaktif beserta alasannya', () => {
            renderPage({
                asset: { requires_photo: true, photos: [photo('p1', true)] },
            });

            const remove = screen.getByRole('button', {
                name: 'asset_create.fields.remove_photo',
            });
            expect(remove).toBeDisabled();
            expect(remove).toHaveAttribute(
                'aria-describedby',
                'asset-photo-locked-note',
            );
            expect(
                screen.getByText('asset_edit.photos.last_locked'),
            ).toHaveAttribute('id', 'asset-photo-locked-note');
        });

        it('Wajib Foto: dengan dua foto, atau foto pengganti baru, Hapus aktif', async () => {
            const { container, unmount } = renderPage({
                asset: {
                    requires_photo: true,
                    photos: [photo('p1', true), photo('p2')],
                },
            });
            screen
                .getAllByRole('button', {
                    name: 'asset_create.fields.remove_photo',
                })
                .forEach((button) => expect(button).toBeEnabled());
            unmount();

            const second = renderPage({
                asset: { requires_photo: true, photos: [photo('p1', true)] },
            });
            await addPhoto(second.container);
            (
                await screen.findAllByRole('button', {
                    name: 'asset_create.fields.remove_photo',
                })
            ).forEach((button) => expect(button).toBeEnabled());
            expect(container).toBeDefined();
        });

        it('bukan Wajib Foto: foto terakhir boleh dihapus', () => {
            renderPage({ asset: { photos: [photo('p1', true)] } });

            expect(
                screen.getByRole('button', {
                    name: 'asset_create.fields.remove_photo',
                }),
            ).toBeEnabled();
        });
    });
});
