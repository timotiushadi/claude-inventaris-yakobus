import {
    cleanup,
    fireEvent,
    render,
    screen,
    waitFor,
    within,
} from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { ConfirmationSheetData } from '@/components/purchase-orders/types';
import PurchaseOrdersConfirmationPrint from './confirmation-print';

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

const sheet = (
    extra: Partial<ConfirmationSheetData> = {},
): ConfirmationSheetData => ({
    issued_on: '2026-11-19',
    issuer: {
        name: 'Paroki St. Yakobus',
        address: 'Alamat uji',
        phone: '0317412800',
        logo_url: 'http://localhost/images/tenant-logos/sy.png',
    },
    items: [
        {
            asset_number: 'SY-0102-001',
            name: 'AC Split',
            room: '010-01 · Aula',
        },
        {
            asset_number: 'SY-0102-009',
            name: 'Genset',
            room: '010-02 · Sakristi',
        },
    ],
    me_name: 'Budi Santoso',
    mitra_name: 'CV Teknik Jaya',
    po_number: 'SY/PO/I/0007/2026',
    subject: 'Perbaikan AC aula',
    ...extra,
});

beforeEach(() => {
    window.print = vi.fn();
});

afterEach(() => {
    delete (HTMLImageElement.prototype as Partial<HTMLImageElement>).decode;
    cleanup();
    document.getElementById('app')?.remove();
});

describe('Cetak Draft Konfirmasi (SCR-G12, 6.11b)', () => {
    it('lembar memuat nomor PO, Vendor, nama M&E, daftar aset, dan tiga blok tanda tangan berlabel peran', () => {
        const { container } = render(
            <PurchaseOrdersConfirmationPrint id="po1" sheet={sheet()} />,
        );
        const view = within(container);

        for (const text of [
            'SY/PO/I/0007/2026',
            'CV Teknik Jaya',
            'Budi Santoso',
            'SY-0102-001',
            'AC Split',
            '010-01 · Aula',
            'SY-0102-009',
            'Genset',
            'Perbaikan AC aula',
        ]) {
            expect(view.getAllByText(text).length).toBeGreaterThan(0);
        }

        const signatures = container.querySelectorAll('[data-signature]');
        expect(
            [...signatures].map((element) =>
                element.getAttribute('data-signature'),
            ),
        ).toEqual(['vendor', 'me', 'sarpras']);
        expect(container.textContent).not.toMatch(/Rp |rekening|bank/i);
    });

    it('Cetak memanggil window.print sekali setelah menunggu decode gambar lembar; tidak saat dimuat', async () => {
        const decoded: string[] = [];
        HTMLImageElement.prototype.decode = function () {
            decoded.push('decode');

            return Promise.resolve();
        };
        render(<PurchaseOrdersConfirmationPrint id="po1" sheet={sheet()} />);

        expect(window.print).not.toHaveBeenCalled();

        fireEvent.click(
            screen.getByRole('button', {
                name: 'purchase_order.confirmation.print.now',
            }),
        );

        await waitFor(() => expect(window.print).toHaveBeenCalledTimes(1));
        expect(decoded.length).toBeGreaterThan(0);
    });

    it('salinan cetak ada di body di luar #app, tersembunyi dari pembaca layar; tautan kembali ke Detail PO', () => {
        const app = document.createElement('div');
        app.id = 'app';
        document.body.appendChild(app);
        render(<PurchaseOrdersConfirmationPrint id="po1" sheet={sheet()} />, {
            container: app,
        });

        const root = document.querySelector('[data-po-print-root]');
        expect(root).not.toBeNull();
        expect(app.contains(root)).toBe(false);
        expect(root).toHaveAttribute('aria-hidden', 'true');
        expect(root?.querySelector('style')?.textContent).toContain('@page');

        const back = screen.getByRole('link', {
            name: 'purchase_order.confirmation.print.back',
        });
        expect(back).toHaveAttribute('href', '/purchase-orders/po1');
    });

    it('panel identitas belum lengkap tampil hanya bila alamat, telepon, atau logo kosong', () => {
        const full = render(
            <PurchaseOrdersConfirmationPrint id="po1" sheet={sheet()} />,
        );
        expect(
            screen.queryByText(
                'purchase_order.confirmation.print.identity_missing',
            ),
        ).toBeNull();
        full.unmount();

        render(
            <PurchaseOrdersConfirmationPrint
                id="po1"
                sheet={sheet({
                    issuer: {
                        name: 'Paroki St. Yakobus',
                        address: null,
                        phone: null,
                        logo_url: null,
                    },
                })}
            />,
        );
        expect(
            screen.getByText(
                'purchase_order.confirmation.print.identity_missing',
            ),
        ).toBeInTheDocument();
    });
});
