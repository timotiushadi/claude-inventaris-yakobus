import { fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { GrantDraftSummary } from '@/components/grants/types';
import AssetCreate from './create';

// useForm ditiru: `transform` dan `post` ditangkap supaya isi kiriman terbaca.
const inertia = vi.hoisted(() => ({
    transformer: null as null | ((data: unknown) => unknown),
    posted: null as null | Record<string, unknown>,
    url: null as null | string,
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
                post: (url: string) => {
                    inertia.url = url;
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

const grantSummary = (
    overrides: Partial<GrantDraftSummary> = {},
): GrantDraftSummary => ({
    transfer_number: 'SY-BP-2026-0009',
    origin_asset_number: 'SY-070-000015-2024',
    origin_item_description: 'Kursi Lipat Besi',
    origin_tenant_code: 'SY',
    valuation: {
        policy: 'original_cost',
        purchase_price: '1000000.00',
        other_costs: '50000.00',
        acquisition_value: '1050000.00',
        acquired_date: '2024-03-15',
        useful_life_years: 5,
        tax_group: 'I',
        book_value_accounting: '1050000.00',
        book_value_tax: '1050000.00',
    },
    valuation_error: false,
    ...overrides,
});

const renderWizard = (grant: GrantDraftSummary | null) =>
    render(
        <AssetCreate
            categories={[]}
            rooms={[]}
            divisions={[]}
            suppliers={[]}
            donors={[]}
            taxGroups={['I', 'II']}
            draft={{
                id: 'd1',
                payload: {
                    acquisition_source: 'hibah_antar_tenant',
                    origin_asset_number: 'SY-070-000015-2024',
                    origin_item_description: 'Kursi Lipat Besi',
                    brand: 'Chitose',
                },
                grant,
            }}
            today="2026-10-13"
            canAddItemType={false}
            canAddPartner={false}
            bulk={false}
            maxUnits={100}
            maxPhotos={5}
        />,
    );

const goToStep = (key: string, index: number) =>
    fireEvent.click(
        screen.getByRole('button', {
            name: `${index}. asset_create.steps.${key}`,
        }),
    );

beforeEach(() => {
    inertia.transformer = null;
    inertia.posted = null;
    inertia.url = null;
});

describe('AssetCreate untuk draft penerima hibah (5.6b)', () => {
    it('langkah Data barang memuat blok baca-saja Data hibah tanpa isian tanggal perolehan dan tanpa tautan invoice', () => {
        renderWizard(grantSummary());

        const panel = document.querySelector('[data-grant-panel]');
        expect(panel).not.toBeNull();
        expect(panel).toHaveTextContent('SY-070-000015-2024');
        expect(panel).toHaveTextContent('Kursi Lipat Besi');
        expect(panel).toHaveTextContent('SY-BP-2026-0009');
        expect(panel).toHaveTextContent('SY');
        expect(document.getElementById('asset-acquired-day')).toBeNull();
        expect(screen.queryByText('asset_create.invoice_start')).toBeNull();
        // Yang diisi petugas tujuan tetap ada.
        expect(
            screen.getByLabelText('asset_create.fields.brand'),
        ).toBeInTheDocument();
        expect(
            screen.getByLabelText('asset_create.fields.room'),
        ).toBeInTheDocument();
    });

    it('langkah Nilai tidak memuat satu pun isian nilai, umur, pajak, sumber, nota, atau Mitra; hanya pratinjau dari server', () => {
        renderWizard(grantSummary());
        goToStep('value', 2);

        [
            'purchase_price',
            'other_costs',
            'acquisition_source',
            'useful_life',
            'tax_group',
            'invoice_number',
            'supplier',
        ].forEach((field) => {
            expect(
                screen.queryByLabelText(`asset_create.fields.${field}`),
            ).toBeNull();
        });
        [
            'asset-price',
            'asset-other-costs',
            'asset-source',
            'asset-useful-life',
            'asset-tax-group',
            'asset-invoice-number',
            'asset-supplier',
        ].forEach((id) => {
            expect(document.getElementById(id), id).toBeNull();
        });

        const panel = document.querySelector('[data-grant-panel]');
        expect(panel).toHaveTextContent('grant_wizard.policy.original_cost');
        expect(panel).toHaveTextContent(
            'grant_wizard.value_intro.original_cost',
        );
        expect(panel).not.toHaveTextContent(
            'grant_wizard.value_intro.book_value',
        );
        expect(panel).toHaveTextContent('Rp 1.000.000');
        expect(panel).toHaveTextContent('Rp 1.050.000');
        expect(panel).toHaveTextContent('15 Maret 2024');
        expect(panel).toHaveTextContent('"count":5');
        expect(panel).toHaveTextContent('grant_wizard.preview_note');
    });

    it('label kebijakan mengikuti kebijakan dari server', () => {
        const summary = grantSummary();
        renderWizard({
            ...summary,
            valuation: summary.valuation && {
                ...summary.valuation,
                policy: 'book_value',
            },
        });

        const panel = document.querySelector('[data-grant-panel]');
        expect(panel).toHaveTextContent('grant_wizard.policy.book_value');
        expect(panel).toHaveTextContent('grant_wizard.value_intro.book_value');
        expect(panel).not.toHaveTextContent(
            'grant_wizard.value_intro.original_cost',
        );
    });

    it('nilai tak dapat dihitung: kotak galat tanpa angka palsu', () => {
        renderWizard(grantSummary({ valuation: null, valuation_error: true }));

        const alert = screen.getByRole('alert');
        expect(alert).toHaveTextContent('grant_wizard.valuation_error');
        expect(
            document.querySelector('[data-grant-panel]'),
        ).not.toHaveTextContent('Rp');
    });

    it('Simpan sebagai Draft tidak mengirim isian terkunci, hanya isian petugas', () => {
        renderWizard(grantSummary());

        fireEvent.click(
            screen.getByRole('button', {
                name: 'asset_create.actions.save_draft',
            }),
        );

        expect(inertia.url).toBe('/assets/drafts/d1');
        const sent = inertia.posted as Record<string, unknown>;

        [
            'acquired_day',
            'acquired_month',
            'acquired_year',
            'purchase_price',
            'other_costs',
            'useful_life_years',
            'tax_group',
            'acquisition_source',
            'invoice_number',
            'purchase_date',
            'mitra_id',
            'donor_id',
            'quantity',
            'bulk_units',
        ].forEach((key) => {
            expect(sent, key).not.toHaveProperty(key);
        });
        expect(sent).toHaveProperty('brand', 'Chitose');
        expect(sent).toHaveProperty('intent', 'draft');
        expect(sent).toHaveProperty('location_id');
        expect(sent).toHaveProperty('division_id');
        expect(sent).toHaveProperty('master_item_id');
    });

    it('tinjau memakai nilai dari server dan sumber Hibah antar tenant', () => {
        renderWizard(grantSummary());
        goToStep('review', 4);

        const review = screen.getByText('asset_create.review.title')
            .parentElement as HTMLElement;
        expect(review).toHaveTextContent('15 Maret 2024');
        expect(review).toHaveTextContent('Rp 1.050.000');
        expect(review).toHaveTextContent('grant_wizard.source_label');
    });

    it('draft biasa tidak memuat blok Data hibah dan tetap mengirim isian nilainya', () => {
        render(
            <AssetCreate
                categories={[]}
                rooms={[]}
                divisions={[]}
                suppliers={[]}
                donors={[]}
                taxGroups={['I']}
                draft={{ id: 'd2', payload: { brand: 'Yamaha' } }}
                today="2026-10-13"
                canAddItemType={false}
                canAddPartner={false}
                bulk={false}
                maxUnits={100}
                maxPhotos={5}
            />,
        );

        expect(document.querySelector('[data-grant-panel]')).toBeNull();
        expect(document.getElementById('asset-acquired-day')).not.toBeNull();

        fireEvent.click(
            screen.getByRole('button', {
                name: 'asset_create.actions.save_draft',
            }),
        );

        expect(inertia.posted).toHaveProperty('purchase_price');
        expect(inertia.posted).toHaveProperty('acquired_year');
    });
});
