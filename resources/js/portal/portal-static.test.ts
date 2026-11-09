import { describe, expect, it } from 'vitest';

/**
 * Penjaga statis klien Portal Vendor (checkpoint 6.7b, V5 dan V6; ADR-0013 butir 12): bundel
 * portal tidak boleh menyeret rute Wayfinder, layout, atau halaman aplikasi internal ke ponsel
 * vendor, dan bundel aplikasi tidak boleh mengimpor portal. Pola `dialog-callers.test.ts`: pemindai
 * diuji dulu terhadap fixture (kontrol positif).
 */
const sources = import.meta.glob<string>('/resources/js/**/*.{ts,tsx}', {
    query: '?raw',
    import: 'default',
    eager: true,
});

const generated = [
    '/resources/js/actions/',
    '/resources/js/routes/',
    '/resources/js/wayfinder/',
    '/resources/js/tests/',
];

function isProduction(path: string): boolean {
    return (
        !/\.test\.tsx?$/.test(path) &&
        !generated.some((prefix) => path.startsWith(prefix))
    );
}

/** Seluruh spesifier impor (statis, side-effect, dinamis, re-export) pada sebuah sumber. */
export function importSpecifiers(source: string): string[] {
    const found: string[] = [];
    const patterns = [
        /\bfrom\s*['"]([^'"]+)['"]/g,
        /^\s*import\s*['"]([^'"]+)['"]/gm,
        /\bimport\s*\(\s*['"]([^'"]+)['"]/g,
    ];

    for (const pattern of patterns) {
        for (const match of source.matchAll(pattern)) {
            found.push(match[1]);
        }
    }

    return found;
}

/** Komponen shadcn yang boleh dipakai portal; ditambah eksplisit per kebutuhan. */
const allowedUiComponents = new Set<string>();

export function isAllowedPortalImport(specifier: string): boolean {
    if (specifier.startsWith('./') || specifier.startsWith('../')) {
        return true;
    }

    if (
        ['react', 'react/jsx-runtime', '@inertiajs/react'].includes(specifier)
    ) {
        return true;
    }

    if (['@/lib/translations', '@/lib/utils'].includes(specifier)) {
        return true;
    }

    const ui = /^@\/components\/ui\/([\w-]+)$/.exec(specifier);

    return ui !== null && allowedUiComponents.has(ui[1]);
}

describe('V5: impor klien portal', () => {
    it('pemindai menandai impor terlarang pada fixture (kontrol positif)', () => {
        const fixture = [
            "import { x } from '@/routes';",
            "import y from '@/actions/App/Http/Foo';",
            "import AppLayout from '@/layouts/app-layout';",
            "import page from '@/pages/dashboard';",
            "import ok from './portal-layout';",
            "import { createInertiaApp } from '@inertiajs/react';",
            "const lazy = import('@/routes/portal');",
            "import '@/wayfinder';",
        ].join('\n');

        const rejected = importSpecifiers(fixture).filter(
            (specifier) => !isAllowedPortalImport(specifier),
        );

        expect(rejected).toEqual([
            '@/routes',
            '@/actions/App/Http/Foo',
            '@/layouts/app-layout',
            '@/pages/dashboard',
            '@/wayfinder',
            '@/routes/portal',
        ]);
    });

    it('semua berkas resources/js/portal hanya mengimpor dari daftar izin', () => {
        const portalFiles = Object.entries(sources).filter(
            ([path]) =>
                path.startsWith('/resources/js/portal/') && isProduction(path),
        );

        expect(portalFiles.length).toBeGreaterThanOrEqual(4);

        const violations: string[] = [];

        for (const [path, source] of portalFiles) {
            for (const specifier of importSpecifiers(source)) {
                if (!isAllowedPortalImport(specifier)) {
                    violations.push(`${path}: ${specifier}`);
                }
            }
        }

        expect(violations).toEqual([]);
    });
});

describe('V6: aplikasi tidak mengimpor portal', () => {
    it('tidak ada berkas di luar resources/js/portal yang mengimpor portal', () => {
        const outside = Object.entries(sources).filter(
            ([path]) =>
                !path.startsWith('/resources/js/portal/') && isProduction(path),
        );

        expect(outside.length).toBeGreaterThan(50);
        expect(outside.some(([path]) => path === '/resources/js/app.tsx')).toBe(
            true,
        );
        expect(
            outside.some(([path]) => path.startsWith('/resources/js/pages/')),
        ).toBe(true);

        const importsPortal = (specifier: string): boolean =>
            /(^|\/)portal(\/|$)/.test(specifier);

        // Kontrol positif untuk predikat.
        expect(importsPortal('@/portal/app')).toBe(true);
        expect(importsPortal('../portal/portal-layout')).toBe(true);
        expect(importsPortal('@/portal/pages/portal/error')).toBe(true);
        expect(importsPortal('@/components/assets/portfolio')).toBe(false);

        const violations: string[] = [];

        for (const [path, source] of outside) {
            for (const specifier of importSpecifiers(source)) {
                if (importsPortal(specifier)) {
                    violations.push(`${path}: ${specifier}`);
                }
            }
        }

        expect(violations).toEqual([]);
    });
});
