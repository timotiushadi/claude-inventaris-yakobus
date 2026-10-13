import { render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { GrantDraftSummary } from '@/components/grants/types';
import AssetFinalize from './finalize';

const inertia = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
    processing: false,
}));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({
        href,
        children,
    }: {
        href: string | { url: string };
        children: ReactNode;
    }) => <a href={typeof href === 'string' ? href : href.url}>{children}</a>,
    Form: ({
        children,
        className,
    }: {
        children: (state: {
            processing: boolean;
            errors: Record<string, string>;
        }) => ReactNode;
        className?: string;
    }) => (
        <form className={className}>
            {children({
                processing: inertia.processing,
                errors: inertia.errors,
            })}
        </form>
    ),
}));

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

const draft = (overrides: Record<string, unknown> = {}) => ({
    id: 'd1',
    item_name: 'Kursi Lipat Besi',
    category: '070 · Furnitur › Kursi',
    name_note: null,
    brand: 'Chitose',
    model_type: null,
    serial_number: null,
    acquired_date: '2024-03-15',
    room: '0102 · Aula',
    division: 'Liturgi',
    unit_type: 'benda_sendiri',
    purchase_price: null,
    other_costs: null,
    acquisition_source: 'hibah_antar_tenant',
    supplier: null,
    donor: null,
    photo_count: 1,
    number_preview: 'JP-070-······-2024',
    quantity: null,
    units: [],
    ...overrides,
});

const grant: GrantDraftSummary = {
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
};

beforeEach(() => {
    inertia.errors = {};
    inertia.processing = false;
});

describe('AssetFinalize', () => {
    it('draft hibah: blok Data hibah, ringkasan nilai dari server, pratinjau nomor, tanpa baris harga atau Mitra', () => {
        render(<AssetFinalize draft={draft()} problems={[]} grant={grant} />);

        const panel = document.querySelector('[data-grant-panel]');
        expect(panel).toHaveTextContent('SY-070-000015-2024');
        expect(panel).toHaveTextContent('Rp 1.050.000');
        expect(panel).toHaveTextContent('15 Maret 2024');
        expect(screen.getByText('JP-070-······-2024')).toBeInTheDocument();
        expect(
            screen.getByText('grant_wizard.source_label'),
        ).toBeInTheDocument();
        expect(
            screen.queryByText('asset_finalize.fields.purchase_price'),
        ).toBeNull();
        expect(screen.queryByText('asset_finalize.fields.supplier')).toBeNull();
        expect(screen.queryByText('asset_finalize.fields.donor')).toBeNull();
        expect(
            screen.getByRole('button', {
                name: 'asset_finalize.actions.finalize',
            }),
        ).toBeEnabled();
    });

    it('nilai hibah tak dapat dihitung: Finalkan nonaktif dan kotak galat tampil', () => {
        render(
            <AssetFinalize
                draft={draft()}
                problems={[]}
                grant={{ ...grant, valuation: null, valuation_error: true }}
            />,
        );

        expect(
            screen.getByRole('button', {
                name: 'asset_finalize.actions.finalize',
            }),
        ).toBeDisabled();
        expect(
            screen.getByText('grant_wizard.valuation_error'),
        ).toBeInTheDocument();
    });

    it('galat tingkat halaman (tenant penerima nonaktif) tampil sebagai daftar beralarm', () => {
        inertia.errors = { incoming: 'Tenant tujuan sedang nonaktif.' };
        render(<AssetFinalize draft={draft()} problems={[]} grant={grant} />);

        expect(
            screen.getAllByRole('alert').map((node) => node.textContent),
        ).toContain('Tenant tujuan sedang nonaktif.');
    });

    it('draft biasa tidak memuat blok hibah dan tetap menampilkan baris harga', () => {
        render(
            <AssetFinalize
                draft={draft({
                    acquisition_source: 'pembelian',
                    purchase_price: '900000.00',
                })}
                problems={[]}
            />,
        );

        expect(document.querySelector('[data-grant-panel]')).toBeNull();
        expect(
            screen.getByText('asset_finalize.fields.purchase_price'),
        ).toBeInTheDocument();
        expect(
            screen.getByText('asset_finalize.fields.supplier'),
        ).toBeInTheDocument();
    });
});
