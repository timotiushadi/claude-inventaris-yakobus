import { fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import AssetEdit from './edit';

// Edit Aset untuk aset hasil Terima Hibah antar tenant (5.6b): sumber dan tanggal perolehan terkunci.
const inertia = vi.hoisted(() => ({
    transformer: null as null | ((data: unknown) => unknown),
    posted: null as null | Record<string, unknown>,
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
        router: { visit: vi.fn() },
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
                errors: {},
                processing: false,
                transform: (callback: (data: unknown) => unknown) => {
                    inertia.transformer = callback;
                },
                post: () => {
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

const renderPage = (override: Record<string, unknown> = {}) => {
    const props = {
        asset: {
            id: 'a1',
            master_item_id: 'i1',
            name_note: null,
            brand: 'Chitose',
            model_type: null,
            serial_number: null,
            acquired_day: 15,
            acquired_month: 3,
            acquired_year: 2024,
            division_id: 'd1',
            unit_type: 'benda_sendiri',
            acquisition_source: 'hibah_antar_tenant',
            invoice_number: null,
            purchase_date: null,
            mitra_id: null,
            donor_id: null,
            requires_photo: false,
            imported_without_photo: false,
            custom_fields: [],
            photos: [],
        },
        locked: {
            asset_number: 'JP-070-000001-2024',
            category: '070 · Furnitur',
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
            purchase_price: '1000000.00',
            other_costs: '50000.00',
            acquisition_value: '1050000.00',
            useful_life_years: 5,
            tax_group: 'I',
            book_value_accounting: '1050000.00',
            book_value_tax: '1050000.00',
        },
        options: {
            items: [option('i1', 'Kursi Lipat')],
            divisions: [option('d1', 'Liturgi')],
            suppliers: [],
            donors: [],
        },
        subcategory_id: 's1',
        restricted: false,
        restricted_reason: null,
        restricted_fields: [],
        grant_locked: true,
        origin_asset_number: 'SY-070-000015-2024',
        updated_at: '2026-10-13T10:00:00+07:00',
        today: '2026-10-13',
        maxPhotos: 5,
        canAddItemType: false,
        canAddPartner: false,
        ...override,
    } as unknown as Parameters<typeof AssetEdit>[0];

    return render(<AssetEdit {...props} />);
};

beforeEach(() => {
    inertia.transformer = null;
    inertia.posted = null;
    URL.createObjectURL = vi.fn(() => 'blob:x');
    URL.revokeObjectURL = vi.fn();
});

describe('AssetEdit aset hasil hibah (5.6b)', () => {
    it('menjelaskan kunci dengan nomor aset asal, dan tanggal perolehan tampil terkunci', () => {
        renderPage();

        expect(document.querySelector('[data-grant-locked]')).toHaveTextContent(
            'asset_edit.grant_locked {"number":"SY-070-000015-2024"}',
        );
        expect(document.getElementById('asset-acquired-day')).toBeNull();
        expect(screen.getByText('15/3/2024')).toBeInTheDocument();
        expect(
            screen.getAllByText('asset_edit.grant_locked_field').length,
        ).toBeGreaterThan(0);
    });

    it('pilihan sumber perolehan memuat Hibah antar tenant, terpilih dan nonaktif', () => {
        renderPage();

        const hibah = screen.getByRole('radio', {
            name: 'asset_create.fields.sources.hibah_antar_tenant',
        });
        expect(hibah).toBeChecked();
        expect(hibah).toBeDisabled();
        expect(
            screen.getByRole('radio', {
                name: 'asset_create.fields.sources.pembelian',
            }),
        ).toBeDisabled();
    });

    it('menyimpan mengirim sumber dan tanggal yang SAMA dengan yang tersimpan', () => {
        renderPage();

        fireEvent.submit(
            screen
                .getByRole('button', { name: 'asset_edit.actions.save' })
                .closest('form') as HTMLFormElement,
        );

        expect(inertia.posted).toMatchObject({
            acquisition_source: 'hibah_antar_tenant',
            acquired_day: '15',
            acquired_month: '3',
            acquired_year: '2024',
        });
    });

    it('aset biasa tidak menampilkan penjelasan kunci hibah dan tetap bisa mengubah tanggal', () => {
        renderPage({
            grant_locked: false,
            origin_asset_number: null,
            asset: {
                id: 'a2',
                master_item_id: 'i1',
                name_note: null,
                brand: null,
                model_type: null,
                serial_number: null,
                acquired_day: 1,
                acquired_month: 1,
                acquired_year: 2020,
                division_id: 'd1',
                unit_type: 'benda_sendiri',
                acquisition_source: 'donasi',
                invoice_number: null,
                purchase_date: null,
                mitra_id: null,
                donor_id: null,
                requires_photo: false,
                imported_without_photo: false,
                custom_fields: [],
                photos: [],
            },
        });

        expect(document.querySelector('[data-grant-locked]')).toBeNull();
        expect(document.getElementById('asset-acquired-day')).not.toBeNull();
    });
});
