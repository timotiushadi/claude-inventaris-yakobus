import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';

/**
 * Penjaga statis tur panduan (ADR-0014), pola `dialog-callers.test.ts`: muat
 * malas driver.js (V7), warna hanya dari token (V11), skin CSS. Penjaga
 * sasaran `data-tour` (G3) ada di sisi PHP
 * (`tests/Feature/Help/TourFilesGuardTest.php`) karena sumber kebenaran
 * sasaran adalah berkas tur PHP.
 */
const sources = import.meta.glob<string>('/resources/js/**/*.{ts,tsx}', {
    query: '?raw',
    import: 'default',
    eager: true,
});
// CSS dibaca lewat fs: `?raw` untuk .css dikosongkan oleh pemrosesan CSS Vitest.
const skin = readFileSync(
    resolve(process.cwd(), 'resources/css/tour.css'),
    'utf8',
);

const productionSources = Object.entries(sources).filter(
    ([path]) =>
        !/\.test\.tsx?$/.test(path) &&
        !path.startsWith('/resources/js/tests/') &&
        !path.startsWith('/resources/js/actions/') &&
        !path.startsWith('/resources/js/routes/') &&
        !path.startsWith('/resources/js/wayfinder/'),
);

describe('muat malas driver.js', () => {
    it('tidak ada impor statis driver.js (selain tipe), dan impor dinamis hanya di load-driver.ts', () => {
        const staticImports: string[] = [];
        const dynamicImports: string[] = [];
        let scanned = 0;

        for (const [path, source] of productionSources) {
            scanned++;

            for (const line of source.split('\n')) {
                const trimmed = line.trim();

                if (
                    /^(import|export)\b[^(]*\bfrom\s+['"]driver\.js/.test(
                        trimmed,
                    ) &&
                    !trimmed.startsWith('import type')
                ) {
                    staticImports.push(`${path}: ${trimmed}`);
                }

                if (
                    /^import\s+['"][^'"]*(driver\.js|tour\.css)/.test(trimmed)
                ) {
                    staticImports.push(`${path}: ${trimmed}`);
                }

                if (
                    /\bimport\(\s*['"][^'"]*(driver\.js|tour\.css)/.test(
                        trimmed,
                    )
                ) {
                    dynamicImports.push(path);
                }
            }
        }

        expect(scanned).toBeGreaterThan(100);
        expect(staticImports).toEqual([]);
        expect([...new Set(dynamicImports)]).toEqual([
            '/resources/js/lib/tour/load-driver.ts',
        ]);
    });
});

describe('warna tur', () => {
    const tourFiles = productionSources.filter(
        ([path]) =>
            path.startsWith('/resources/js/components/help/') ||
            path.startsWith('/resources/js/lib/tour/') ||
            path === '/resources/js/hooks/use-tour.ts',
    );
    const paletteClass =
        /\b(?:bg|text|border|ring|fill|stroke|from|to|via|outline|divide|shadow|decoration)-(?:red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose|slate|gray|zinc|neutral|stone|white|black)(?:-\d{2,3})?\b/;

    it('berkas tur memuat sumber yang dipindai', () => {
        expect(tourFiles.map(([path]) => path)).toEqual(
            expect.arrayContaining([
                '/resources/js/components/help/help-button.tsx',
                '/resources/js/hooks/use-tour.ts',
                '/resources/js/lib/tour/load-driver.ts',
            ]),
        );
    });

    it('tanpa kelas palet Tailwind, hex, atau rgb()/hsl() di komponen dan pustaka tur', () => {
        for (const [path, source] of tourFiles) {
            expect(source, path).not.toMatch(paletteClass);
            expect(source, path).not.toMatch(/#[0-9a-fA-F]{3,8}\b/);
            expect(source, path).not.toMatch(/\b(rgb|rgba|hsl|hsla|oklch)\(/);
        }
    });

    it('kontrol positif: pola palet menolak kelas di luar token', () => {
        expect('class="text-red-600"').toMatch(paletteClass);
        expect('class="bg-green-500 p-2"').toMatch(paletteClass);
        expect('class="text-destructive bg-surface"').not.toMatch(paletteClass);
    });
});

describe('skin tur', () => {
    it('hanya token fondasi: tanpa hex, rgb/hsl, bayangan, radius selain 0, !important, atau warna sukses', () => {
        // Komentar blok dibuang dulu; yang diperiksa hanya aturan CSS.
        const rules = skin.replace(/\/\*[\s\S]*?\*\//g, '');

        expect(rules.length).toBeGreaterThan(500);
        expect(rules).not.toMatch(/#[0-9a-fA-F]{3,8}\b/);
        expect(rules).not.toMatch(/\b(rgb|rgba|hsl|hsla|oklch)\(/);
        expect(rules).not.toMatch(/\b(green|lime|emerald|teal)\b/i);
        expect(rules).not.toMatch(/box-shadow:\s*(?!none\b)\S/);
        expect(rules).not.toMatch(/border-radius:\s*(?!0\b)\S/);
        expect(rules).not.toContain('!important');
        expect(rules).toContain('border: 2px solid var(--foreground)');
        expect(rules).toContain('background-color: var(--primary)');
    });

    /** Selektor tunggal (dipecah per koma) dari setiap aturan, di dalam atau di luar @media. */
    const selectorsOf = (css: string): string[] =>
        [...css.matchAll(/(^|[{}])\s*([^{}@;]+)\{/g)]
            .flatMap((match) => match[2].split(','))
            .map((selector) => selector.trim())
            .filter((selector) => selector !== '');

    it('SETIAP selektor, satu per satu, memuat .driver-popover.yakobus-tour (spesifisitas melawan driver.css)', () => {
        const rules = skin.replace(/\/\*[\s\S]*?\*\//g, '');
        const selectors = selectorsOf(rules);

        expect(selectors.length).toBeGreaterThan(10);
        expect(
            selectors.filter(
                (selector) =>
                    !selector.includes('.driver-popover.yakobus-tour'),
            ),
        ).toEqual([]);
    });

    it('kontrol positif: pemeriksa selektor menangkap selektor tanpa awalan lengkap', () => {
        const bad = selectorsOf(
            '.driver-popover.yakobus-tour .a, .yakobus-tour .b { color: red; } @media (x) { .driver-fade .driver-overlay { animation: none; } }',
        );

        expect(
            bad.filter(
                (selector) =>
                    !selector.includes('.driver-popover.yakobus-tour'),
            ),
        ).toEqual(['.yakobus-tour .b', '.driver-fade .driver-overlay']);
    });

    it('override CSS kurang dari 150 baris', () => {
        expect(skin.split('\n').length).toBeLessThan(150);
    });

    it('overlay memakai variabel eksplisit di app.css, bukan variabel tema Tailwind yang bisa terbuang', () => {
        const app = readFileSync(
            resolve(process.cwd(), 'resources/css/app.css'),
            'utf8',
        );
        const hook = productionSources.find(
            ([path]) => path === '/resources/js/hooks/use-tour.ts',
        )?.[1];

        expect(app).toMatch(/:root\s*{[^}]*--tour-overlay:\s*#2d2b2b;/s);
        expect(hook).toContain("overlayColor: 'var(--tour-overlay)'");
    });
});
