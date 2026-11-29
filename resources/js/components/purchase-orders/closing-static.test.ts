import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';

/**
 * Penjaga statis berkas klien 6.11b (pola `status-proposals-static.test.ts`): klien tidak menghitung tanggal, tidak menyimpan
 * apa pun, tidak memakai `dangerouslySetInnerHTML`, tidak mengurutkan, dan tidak menulis lewat `fetch`/`router.*`. `useForm`
 * HANYA di ketiga dialog. Pemindai diuji dulu terhadap fixture (kontrol positif).
 */
const stripComments = (source: string): string =>
    source.replace(/\/\*[\s\S]*?\*\//g, '').replace(/^\s*\/\/.*$/gm, '');

const read = (path: string) => stripComments(readFileSync(path, 'utf8'));

const DIALOGS = [
    'resources/js/components/purchase-orders/po-complete-dialog.tsx',
    'resources/js/components/purchase-orders/po-confirmation-issue-dialog.tsx',
    'resources/js/components/purchase-orders/po-confirmation-close-dialog.tsx',
];
const DISPLAY = [
    'resources/js/components/purchase-orders/crosscheck/po-crosscheck-panel.tsx',
    'resources/js/components/purchase-orders/confirmation-sheet.tsx',
    'resources/js/pages/purchase-orders/confirmation-print.tsx',
    // 6.11e (SV7): kotak jadwal hanya menampilkan nilai server.
    'resources/js/components/purchase-orders/po-closing-schedules-field.tsx',
];

const FORBIDDEN: [string, RegExp][] = [
    ['dangerouslySetInnerHTML', /dangerouslySetInnerHTML/],
    ['menghitung tanggal', /new Date|Date\.now|\bDate\(/],
    ['penyimpanan peramban', /localStorage|sessionStorage/],
    ['fetch langsung', /\bfetch\(/],
    ['useHttp', /useHttp/],
    ['tulis lewat router', /router\.(post|put|patch|delete)/],
    ['mengurutkan di klien', /\.sort\(/],
    ['atribut tur', /data-tour/],
];

describe('CX1: penjaga statis berkas klien 6.11b', () => {
    it('fixture berisi setiap pola terlarang dan tiap pola menandainya (kontrol positif pemindai)', () => {
        const fixture = [
            '<div dangerouslySetInnerHTML={{ __html: x }} />',
            'const d = new Date();',
            'localStorage.setItem("a", "b");',
            'void fetch("/x");',
            'const h = useHttp();',
            'router.post("/x");',
            'rows.sort((a, b) => 0);',
            '<div data-tour="x.y" />',
        ].join('\n');

        for (const [name, pattern] of FORBIDDEN) {
            expect(fixture, name).toMatch(pattern);
        }

        expect(FORBIDDEN).toHaveLength(8);
    });

    it.each(FORBIDDEN)(
        'tidak ada %s di dialog maupun berkas tampilan',
        (_, pattern) => {
            for (const path of [...DIALOGS, ...DISPLAY]) {
                expect(read(path), path).not.toMatch(pattern);
            }
        },
    );

    it('useForm hanya di dialog (tulis lewat Inertia); berkas tampilan tidak menulis apa pun', () => {
        for (const path of DIALOGS) {
            expect(read(path), path).toMatch(/useForm/);
            expect(read(path), path).toMatch(/preserveState: true/);
        }

        for (const path of DISPLAY) {
            expect(read(path), path).not.toMatch(/useForm|\.post\(/);
        }
    });

    it('dialog Unggah memakai onHttpException untuk 413 dan unduh/cetak bukan Link Inertia ke berkas', () => {
        expect(
            read(
                'resources/js/components/purchase-orders/po-confirmation-close-dialog.tsx',
            ),
        ).toMatch(/onHttpException[\s\S]*413/);

        const docs = read(
            'resources/js/components/purchase-orders/po-documents-panel.tsx',
        );
        expect(docs).toMatch(/PurchaseOrderDocumentController\.confirmation/);
        expect(docs).not.toMatch(/<Link/);
    });

    it('lembar Draft Konfirmasi tanpa loading lazy pada logo (salinan cetak di portal tersembunyi)', () => {
        expect(
            read(
                'resources/js/components/purchase-orders/confirmation-sheet.tsx',
            ),
        ).not.toMatch(/loading=["']lazy["']/);
    });
});
