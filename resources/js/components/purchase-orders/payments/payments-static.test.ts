import { readdirSync, readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';

/**
 * Penjaga statis tab Pembayaran (checkpoint 6.11d, aturan uang): klien tidak mengubah uang ke angka, tidak berhitung, tidak merakit
 * URL berkas, dan tidak menulis lewat `router`. Pola `status-proposals-static.test.ts`: pemindai diuji dulu terhadap fixture
 * (kontrol positif). Kode dibaca TANPA komentar.
 */
const DIR = 'resources/js/components/purchase-orders/payments';

const stripComments = (source: string): string =>
    source.replace(/\/\*[\s\S]*?\*\//g, '').replace(/^\s*\/\/.*$/gm, '');

const files = readdirSync(DIR)
    .filter((name) => /\.(ts|tsx)$/.test(name) && !/\.test\./.test(name))
    .map((name) => ({
        name,
        code: stripComments(readFileSync(`${DIR}/${name}`, 'utf8')),
    }));

const FORBIDDEN: [string, RegExp][] = [
    ['Number(', /\bNumber\s*\(/],
    ['parseFloat', /parseFloat/],
    ['parseInt', /parseInt/],
    [
        '+amount (plus unar)',
        /\+\s*(?:amount|data\.amount|paid|remaining|total)\b/,
    ],
    ['toFixed', /toFixed/],
    ['Intl.NumberFormat uang', /Intl\.NumberFormat/],
    ['dangerouslySetInnerHTML', /dangerouslySetInnerHTML/],
    ['router.post', /router\.(post|put|patch|delete)/],
    ['fetch langsung', /\bfetch\(/],
    ['penyimpanan peramban', /localStorage|sessionStorage/],
    ['menghitung tanggal', /new Date|Date\.now/],
    ['atribut capture', /\bcapture\s*=/],
    ['mengurutkan di klien', /\.sort\(/],
    ['atribut tur', /data-tour/],
];

describe('PX1: penjaga statis berkas tab Pembayaran', () => {
    it('memindai semua berkas komponen (kontrol positif jumlah)', () => {
        expect(files.map((file) => file.name).sort()).toEqual([
            'money-text.ts',
            'po-payment-record-dialog.tsx',
            'po-payment-void-dialog.tsx',
            'po-payments-panel.tsx',
        ]);
    });

    it('fixture berisi setiap pola terlarang dan tiap pola menandainya (kontrol positif pemindai)', () => {
        const fixture = [
            'const a = Number(value);',
            'const b = parseFloat(value);',
            'const c = parseInt(value, 10);',
            'const d = +amount;',
            'const e = total.toFixed(2);',
            'const f = new Intl.NumberFormat("id-ID");',
            '<div dangerouslySetInnerHTML={{ __html: x }} />',
            'router.post("/x");',
            'void fetch("/x");',
            'localStorage.setItem("a", "b");',
            'const g = new Date();',
            '<input capture="environment" />',
            'rows.sort((a, b) => 0);',
            '<div data-tour="x.y" />',
        ].join('\n');

        for (const [name, pattern] of FORBIDDEN) {
            expect(fixture, name).toMatch(pattern);
        }

        expect(FORBIDDEN).toHaveLength(14);
    });

    it.each(FORBIDDEN)('tidak ada %s', (_, pattern) => {
        for (const file of files) {
            expect(file.code, file.name).not.toMatch(pattern);
        }
    });

    it('setiap pemanggilan post() memasang preserveState: true dan kedua dialog memakai URL Wayfinder (bukan teks jalur)', () => {
        for (const name of [
            'po-payment-record-dialog.tsx',
            'po-payment-void-dialog.tsx',
        ]) {
            const code = files.find((file) => file.name === name)?.code ?? '';

            expect(code.match(/\.post\(/g)?.length, name).toBe(1);
            expect(code, name).toMatch(/preserveState:\s*true/);
            expect(code, name).toMatch(/PurchaseOrderPaymentController\./);
            expect(code, name).not.toMatch(/['"`]\/?purchase-orders\//);
        }
    });

    it('baris vendor Riwayat Pemeliharaan tidak punya tombol (hanya tautan PO)', () => {
        const code = stripComments(
            readFileSync(
                'resources/js/components/assets/maintenance-records/maintenance-history-tab.tsx',
                'utf8',
            ),
        );
        const start = code.indexOf('function VendorRow');

        expect(start).toBeGreaterThan(0);
        expect(code.slice(start)).not.toMatch(/<Button|<button|onClick/);
    });
});
