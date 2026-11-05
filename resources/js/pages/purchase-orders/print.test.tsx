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
import { PO_PRINT_CSS } from '@/components/purchase-orders/po-sheet';
import type { PoSheetData } from '@/components/purchase-orders/types';
import poSheetSource from '@/components/purchase-orders/po-sheet.tsx?raw';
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
    document_date: '2026-10-04',
    issued_by: 'Paroki St. Yakobus',
    issuer: {
        name: 'Paroki St. Yakobus',
        address: 'Puri Widya Kencana Blok LL01, Citraland, Surabaya',
        phone: '0317412800',
        logo_url: 'http://localhost/images/tenant-logos/sy.png',
    },
    po_number: 'SY/PO/I/0007/2026',
    po_type: 'insidental',
    status: 'terbit',
    revision: 3,
    subject: 'Perbaikan AC aula',
    planned_start_date: '2025-12-08',
    planned_end_date: '2025-12-19',
    mitra: {
        name: 'CV Teknik Jaya',
        address: 'Jl. Contoh 1, Medan',
        contact_pic: 'Bu Contoh',
        phone: '0812-555',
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
    // Tiruan decode() V27 dibersihkan di sini supaya tidak bocor bila test gagal di tengah.
    delete (HTMLImageElement.prototype as Partial<HTMLImageElement>).decode;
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
                    phone: '0812-555',
                    bank_account: 'REK-7788-UNIK',
                } as PoSheetData['mitra'],
            }),
        );
        const view = within(container);

        for (const text of [
            'SY/PO/I/0007/2026',
            'CV Teknik Jaya',
            'Jl. Contoh 1, Medan',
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

        // Jenis, status, dan "Revisi N" tetap ada (kecil, di bawah baris "No.").
        expect(container.textContent).toContain(
            'purchase_order.type.insidental · purchase_order.status.terbit · purchase_order.sheet.revision {"number":3}',
        );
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

    it('V2: Cetak memanggil window.print tepat sekali dan tidak saat dimuat', async () => {
        renderPage();

        expect(window.print).not.toHaveBeenCalled();

        fireEvent.click(
            screen.getByRole('button', { name: 'purchase_order.print.now' }),
        );

        await waitFor(() => expect(window.print).toHaveBeenCalledTimes(1));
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

describe('Header lembar PO (6.6c)', () => {
    it('V22: logo berupa <img> ber-alt TANPA atribut loading; logo null = teks nama tanpa <img>', () => {
        const { container, unmount } = renderPage();
        const logo = container.querySelector('[data-po-sheet] img');

        expect(logo).not.toBeNull();
        expect(logo).toHaveAttribute(
            'alt',
            'purchase_order.sheet.logo_alt {"name":"Paroki St. Yakobus"}',
        );
        expect(logo).toHaveAttribute(
            'src',
            'http://localhost/images/tenant-logos/sy.png',
        );
        expect(logo).not.toHaveAttribute('loading');
        // Salinan cetak di portal juga memuat logo yang sama.
        expect(
            document.querySelector('[data-po-print-root] img'),
        ).not.toHaveAttribute('loading');
        unmount();

        const none = renderPage(
            sheet({
                issuer: { ...sheet().issuer, logo_url: null },
            }),
        );

        expect(none.container.querySelector('[data-po-sheet] img')).toBeNull();
        expect(
            within(none.container).getAllByText('Paroki St. Yakobus').length,
        ).toBeGreaterThan(0);
    });

    it('V23: meta Tanggal lewat formatCalendarDate (tanpa nol di depan), rentang Rencana, dan "—" bila kosong', () => {
        const { container, unmount } = renderPage(
            sheet({ document_date: '2025-12-04' }),
        );

        expect(container.textContent).toContain('4 Desember 2025');
        expect(container.textContent).not.toContain('04 Desember');
        expect(container.textContent).toContain(
            'purchase_order.sheet.plan_range {"start":"8 Desember 2025","end":"19 Desember 2025"}',
        );
        unmount();

        const empty = renderPage(
            sheet({
                subject: null,
                planned_start_date: null,
                planned_end_date: null,
            }),
        );
        const dds = [...empty.container.querySelectorAll('dd')].map(
            (node) => node.textContent,
        );

        // Perihal dan Rencana kosong keduanya "—".
        expect(dds.filter((text) => text === '—')).toHaveLength(2);
        expect(empty.container.textContent).not.toContain('plan_range');
    });

    it('V24: Penerbit dan Tujuan: "Telp : —" bila telepon null, PIC tercetak, tanpa rekening', () => {
        const { container } = renderPage(
            sheet({
                issuer: { ...sheet().issuer, phone: null },
                mitra: { ...sheet().mitra, phone: null },
            }),
        );

        expect(
            container.textContent?.match(
                /purchase_order\.sheet\.phone \{"value":"—"\}/g,
            ),
        ).toHaveLength(2);
        expect(container.textContent).toContain(
            'purchase_order.sheet.pic {"value":"Bu Contoh"}',
        );
        expect(container.textContent).not.toMatch(/rekening|bank/i);

        const headings = [...container.querySelectorAll('h3')].map(
            (node) => node.textContent,
        );
        expect(headings).toContain('purchase_order.sheet.issuer');
        expect(headings).toContain('purchase_order.sheet.recipient');
    });

    it('V25: "Revisi N" tetap tampil, total dari string server, sumber tanpa Number( atau parseFloat', () => {
        const { container } = renderPage();

        expect(container.textContent).toContain(
            'purchase_order.sheet.revision {"number":3}',
        );
        expect(
            within(container).getAllByText('Rp 9.999.899.999.999.900,01'),
        ).toHaveLength(3);
        expect(poSheetSource).not.toMatch(/Number\(|parseFloat/);
    });

    it('V26: CSS cetak menjaga header utuh dan tidak memuat huruf serif (batas jujur: hanya teks CSS)', () => {
        expect(PO_PRINT_CSS).toMatch(
            /\[data-po-header\]\s*\{\s*break-inside:\s*avoid/,
        );
        expect(PO_PRINT_CSS).not.toMatch(/serif/i);
        expect(poSheetSource).not.toMatch(/font-serif|font-\[[^\]]*serif/i);
    });

    it('V27: Cetak menunggu decode() semua gambar lalu mencetak; tetap mencetak bila decode ditolak', async () => {
        let resolveDecode: () => void = () => {};
        // jsdom tidak punya HTMLImageElement.decode: pasang tiruan lalu bersihkan di akhir.
        const decode = vi.fn(
            () => new Promise<void>((resolve) => (resolveDecode = resolve)),
        );
        Object.defineProperty(HTMLImageElement.prototype, 'decode', {
            configurable: true,
            writable: true,
            value: decode,
        });

        renderPage();
        fireEvent.click(
            screen.getByRole('button', { name: 'purchase_order.print.now' }),
        );

        await waitFor(() => expect(decode).toHaveBeenCalled());
        expect(window.print).not.toHaveBeenCalled();

        resolveDecode();
        await waitFor(() => expect(window.print).toHaveBeenCalledTimes(1));

        decode.mockReset();
        decode.mockImplementation(() => Promise.reject(new Error('gagal')));
        (window.print as ReturnType<typeof vi.fn>).mockClear();
        fireEvent.click(
            screen.getByRole('button', { name: 'purchase_order.print.now' }),
        );

        await waitFor(() => expect(window.print).toHaveBeenCalledTimes(1));
    });

    it('panel peringatan identitas: tanpa panel bila alamat, telepon, dan logo terisi', () => {
        renderPage();

        expect(
            screen.queryByText('purchase_order.print.identity_missing'),
        ).toBeNull();
    });

    it.each([
        ['alamat', { address: null }],
        ['telepon', { phone: null }],
        ['logo', { logo_url: null }],
    ] as const)(
        'panel peringatan muncul di pratinjau bila hanya %s kosong dan tidak ikut tercetak',
        (_name, patch) => {
            renderPage(sheet({ issuer: { ...sheet().issuer, ...patch } }));

            const note = screen.getByText(
                'purchase_order.print.identity_missing',
            );
            expect(note).toBeInTheDocument();
            expect(note.closest('[data-po-print-root]')).toBeNull();
            expect(
                document.querySelector('[data-po-print-root]')?.textContent,
            ).not.toContain('identity_missing');
        },
    );
});
