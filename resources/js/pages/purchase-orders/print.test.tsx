import {
    cleanup,
    fireEvent,
    render,
    screen,
    within,
} from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { PO_PRINT_CSS } from '@/components/purchase-orders/po-sheet';
import type { PoSheetData } from '@/components/purchase-orders/types';
import PurchaseOrdersPrint from './print';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({
        href,
        children,
    }: {
        href: string | { url: string };
        children: ReactNode;
    }) => (
        <a data-inertia-link href={typeof href === 'string' ? href : href.url}>
            {children}
        </a>
    ),
}));

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

const sheet = (overrides: Partial<PoSheetData> = {}): PoSheetData => ({
    tenant_name: 'Paroki St. Yakobus',
    po_number: 'SY/PO/I/0007/2026',
    po_type: 'insidental',
    status: 'terbit',
    revision: 3,
    created_at: '2026-10-15T03:00:00+00:00',
    mitra: {
        name: 'CV Teknik Jaya',
        address: 'Jl. Contoh 1, Medan',
        contact_pic: 'Bu Contoh',
    },
    problem_description: 'AC aula bocor',
    note: 'Segera dikerjakan',
    items: [
        {
            asset_number: 'SY-0102-001',
            name: 'AC Split',
            room: '010-01 · Aula',
            note: 'catatan baris',
            unit_price: '1500000.50',
            quantity: 3,
            total_price: '4500001.50',
        },
        {
            asset_number: 'SY-0102-009',
            name: 'Genset',
            room: '010-02 · Sakristi',
            note: null,
            unit_price: '9999899999999900.01',
            quantity: 1,
            total_price: '9999899999999900.01',
        },
    ],
    total_value: '9999899999999900.01',
    ...overrides,
});

const renderPage = (data: PoSheetData = sheet()) =>
    render(<PurchaseOrdersPrint id="po1" sheet={data} />);

beforeEach(() => {
    window.print = vi.fn();
});

afterEach(() => {
    cleanup();
    document.getElementById('app')?.remove();
});

describe('Cetak PO (SCR-G07, 6.6b)', () => {
    it('V1: lembar memuat semua isian Q2, uang persis dari string server, tanpa rekening dan terbilang', () => {
        const { container } = renderPage(
            sheet({
                mitra: {
                    name: 'CV Teknik Jaya',
                    address: 'Jl. Contoh 1, Medan',
                    contact_pic: 'Bu Contoh',
                    // Kunci di luar daftar putih tidak boleh dirender walau terkirim.
                    bank_account: 'REK-7788-UNIK',
                } as PoSheetData['mitra'],
            }),
        );
        const view = within(container);

        for (const text of [
            'Paroki St. Yakobus',
            'SY/PO/I/0007/2026',
            'purchase_order.type.insidental',
            'purchase_order.status.terbit',
            'purchase_order.sheet.revision {"number":3}',
            'CV Teknik Jaya',
            'Jl. Contoh 1, Medan',
            'Bu Contoh',
            'AC aula bocor',
            'Segera dikerjakan',
            'SY-0102-001',
            'AC Split',
            '010-01 · Aula',
            'catatan baris',
            'Rp 1.500.000,50',
            'Rp 4.500.001,50',
            'SY-0102-009',
            'Genset',
            '010-02 · Sakristi',
        ]) {
            expect(view.getByText(text)).toBeInTheDocument();
        }

        // Tanggal dibuat menurut WIB (03:00 UTC = 10.00 WIB).
        expect(container.textContent).toMatch(/15 Oktober 2026/);
        expect(container.textContent).toMatch(/10\.00/);
        // 9999899999999900.01 melewati 2^53: tidak boleh lewat Number.
        expect(view.getAllByText('Rp 9.999.899.999.999.900,01')).toHaveLength(
            3,
        );
        expect(container.textContent).not.toMatch(
            /REK-7788|rekening|bank|terbilang/i,
        );
    });

    it('V1b: deskripsi masalah dan catatan tidak dirender bila kosong (Rutin)', () => {
        const { container } = renderPage(
            sheet({ problem_description: null, note: null }),
        );

        expect(container.textContent).not.toContain(
            'purchase_order.sheet.problem',
        );
        expect(container.textContent).not.toContain(
            'purchase_order.sheet.note',
        );
    });

    it('V2: Cetak memanggil window.print tepat sekali dan tidak saat dimuat', () => {
        renderPage();

        expect(window.print).not.toHaveBeenCalled();

        fireEvent.click(
            screen.getByRole('button', { name: 'purchase_order.print.now' }),
        );

        expect(window.print).toHaveBeenCalledTimes(1);
    });

    it('V2b: judul, petunjuk Simpan sebagai PDF, dan tautan kembali ke Detail PO (tautan Inertia)', () => {
        renderPage();

        expect(
            screen.getByRole('heading', {
                name: 'purchase_order.print.title {"number":"SY/PO/I/0007/2026"}',
            }),
        ).toBeInTheDocument();
        expect(
            screen.getByText('purchase_order.print.pdf_hint'),
        ).toBeInTheDocument();

        const back = screen.getByRole('link', {
            name: 'purchase_order.print.back',
        });
        expect(back).toHaveAttribute('href', '/purchase-orders/po1');
        expect(back).toHaveAttribute('data-inertia-link');
    });

    it('V3: salinan cetak ada di body di luar #app, tersembunyi dari pembaca layar, dengan CSS cetak multi-halaman', () => {
        const app = document.createElement('div');
        app.id = 'app';
        document.body.appendChild(app);

        const { unmount } = render(
            <PurchaseOrdersPrint id="po1" sheet={sheet()} />,
            { container: app },
        );
        const root = document.querySelector('[data-po-print-root]');

        expect(root).not.toBeNull();
        expect(app.contains(root)).toBe(false);
        expect(root?.parentElement).toBe(document.body);
        expect(root).toHaveAttribute('aria-hidden', 'true');
        expect(root?.querySelector('[data-po-sheet]')).not.toBeNull();
        expect(root?.querySelector('style')?.textContent).toBe(PO_PRINT_CSS);

        // Pratinjau di layar (di dalam #app) tidak tersembunyi dari pembaca layar.
        expect(
            app
                .querySelector('[data-po-sheet]')
                ?.closest('[aria-hidden="true"]'),
        ).toBeNull();

        expect(PO_PRINT_CSS).toMatch(/#app\s*\{\s*display:\s*none/);
        expect(PO_PRINT_CSS).toContain('table-header-group');
        expect(PO_PRINT_CSS).toContain('@page');
        expect(PO_PRINT_CSS).toContain('break-inside: avoid');

        unmount();
        expect(document.querySelector('[data-po-print-root]')).toBeNull();
    });

    it('V4: tepat dua blok tanda tangan berlabel peran saja, tanpa nama dan tanggal', () => {
        const { container } = renderPage();
        const blocks = container.querySelectorAll('[data-signature]');

        expect(blocks).toHaveLength(2);
        expect(blocks[0].textContent).toBe('purchase_order.sheet.sign_sarpras');
        expect(blocks[1].textContent).toBe('purchase_order.sheet.sign_romo');
    });
});
