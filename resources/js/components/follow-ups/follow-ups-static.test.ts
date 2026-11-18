import { readdirSync, readFileSync, statSync } from 'node:fs';
import { describe, expect, it } from 'vitest';

/**
 * Penjaga statis layar Daftar Tindak Lanjut dan Usulan Status Vendor (checkpoint 6.10b, FT-static): klien tidak menghitung umur
 * atau tanggal, tidak mengurutkan, tidak menyimpan apa pun, tidak menulis lewat router, dan tidak memasang HTML mentah. Pola
 * `status-proposals-static.test.ts`: pemindai diuji dulu terhadap fixture (kontrol positif). `useForm` hanya diizinkan di dialog Tutup;
 * berkas aksi baris tidak boleh memakai atribut `disabled=` (nonaktif beralasan = `aria-disabled`).
 */
const ROOTS = [
    'resources/js/components/follow-ups',
    'resources/js/components/status-proposals-list',
    'resources/js/pages/follow-ups',
    'resources/js/pages/status-proposals',
];

const stripComments = (source: string): string =>
    source.replace(/\/\*[\s\S]*?\*\//g, '').replace(/^\s*\/\/.*$/gm, '');

function listFiles(directory: string): string[] {
    return readdirSync(directory).flatMap((name) => {
        const path = `${directory}/${name}`;

        return statSync(path).isDirectory() ? listFiles(path) : [path];
    });
}

const files = ROOTS.flatMap(listFiles)
    .filter((path) => /\.(ts|tsx)$/.test(path) && !/\.test\./.test(path))
    .map((path) => ({
        path,
        code: stripComments(readFileSync(path, 'utf8')),
    }));

const FORBIDDEN: [string, RegExp][] = [
    ['dangerouslySetInnerHTML', /dangerouslySetInnerHTML/],
    ['menghitung tanggal', /new Date|Date\.now|\bDate\(/],
    ['penyimpanan peramban', /localStorage|sessionStorage/],
    ['fetch langsung', /\bfetch\(/],
    ['useHttp', /useHttp/],
    ['tulis lewat router', /router\.(post|put|patch|delete)/],
    ['mengurutkan di klien', /\.sort\(/],
    ['atribut tur', /data-tour/],
    ['isian tanggal bawaan peramban', /type="date"/],
    ['menghitung umur di klien', /\bdiffIn|\bdifferenceIn/],
];

/** Berkas aksi baris: nonaktif beralasan lewat `aria-disabled`, bukan atribut `disabled`. */
const ROW_ACTION_FILES = [
    'follow-up-row-parts.tsx',
    'follow-up-table.tsx',
    'follow-up-cards.tsx',
];

const DISABLED_ATTRIBUTE = /\sdisabled=/;

describe('Penjaga statis berkas Daftar Tindak Lanjut dan Usulan Status Vendor', () => {
    it('memindai berkas yang diharapkan (kontrol positif jumlah dan nama)', () => {
        const names = files.map((file) => file.path.split('/').pop());

        for (const expected of [
            'follow-up-close-dialog.tsx',
            'follow-up-filters.tsx',
            'follow-up-list.tsx',
            'follow-up-row-parts.tsx',
            'follow-up-table.tsx',
            'follow-up-cards.tsx',
            'pending-proposal-list.tsx',
            'pending-proposal-table.tsx',
            'pending-proposal-cards.tsx',
            'pending-proposal-parts.tsx',
        ]) {
            expect(names, expected).toContain(expected);
        }

        expect(names.filter((name) => name === 'index.tsx')).toHaveLength(2);
        expect(files.length).toBeGreaterThanOrEqual(12);
    });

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
            '<input type="date" />',
            'const n = diffInDays(a, b);',
        ].join('\n');

        for (const [name, pattern] of FORBIDDEN) {
            expect(fixture, name).toMatch(pattern);
        }

        expect(FORBIDDEN).toHaveLength(10);
        expect('<Button disabled={x} />').toMatch(DISABLED_ATTRIBUTE);
        expect('<Button aria-disabled="true" />').not.toMatch(
            DISABLED_ATTRIBUTE,
        );
    });

    it.each(FORBIDDEN)('tidak ada %s', (_, pattern) => {
        for (const file of files) {
            expect(file.code, file.path).not.toMatch(pattern);
        }
    });

    it('useForm hanya di dialog Tutup', () => {
        const users = files
            .filter((file) => /\buseForm\b/.test(file.code))
            .map((file) => file.path.split('/').pop());

        expect(users).toEqual(['follow-up-close-dialog.tsx']);
    });

    it('berkas aksi baris tidak memakai atribut disabled', () => {
        for (const name of ROW_ACTION_FILES) {
            const file = files.find((candidate) =>
                candidate.path.endsWith(`/${name}`),
            );
            expect(file, name).toBeDefined();
            expect(file?.code, name).not.toMatch(DISABLED_ATTRIBUTE);
        }
    });

    it('tautan Detail PO selalu membawa ?tab=status_proposals dan tidak ada tautan hasil rakitan sendiri', () => {
        for (const name of [
            'follow-up-row-parts.tsx',
            'pending-proposal-parts.tsx',
        ]) {
            const file = files.find((candidate) =>
                candidate.path.endsWith(`/${name}`),
            );
            expect(file?.code, name).toContain("tab: 'status_proposals'");
        }

        for (const file of files) {
            expect(file.code, file.path).not.toMatch(/href=\{`/);
            expect(file.code, file.path).not.toMatch(/\/purchase-orders\//);
        }
    });
});
