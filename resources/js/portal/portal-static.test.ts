import { describe, expect, it } from 'vitest';

/**
 * Penjaga statis klien Portal Vendor (checkpoint 6.7b V5 dan V6, diperluas 6.8c C6; ADR-0013 butir 12):
 * bundel portal tidak boleh menyeret rute Wayfinder, layout, atau halaman aplikasi internal ke ponsel vendor,
 * bundel aplikasi tidak boleh mengimpor portal, dan klien portal mengikuti aturan yang tidak tertangkap jsdom
 * (satu-satunya `fetch`, tanpa penyimpanan peramban, tanpa `blob:`, kode pindai tidak diurai, tabel alasan
 * literal). Pola `dialog-callers.test.ts`: pemindai diuji dulu terhadap fixture (kontrol positif).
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

const PORTAL_DIR = '/resources/js/portal/';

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

/** Paket pihak ketiga yang boleh dimuat bundel portal (tanpa Radix portal, tanpa pustaka tur). */
const allowedPackages = new Set([
    'react',
    'react/jsx-runtime',
    '@inertiajs/react',
    'clsx',
    'tailwind-merge',
    'lucide-react',
]);

/**
 * Modul bersama (alias `@/`) yang boleh dipakai portal. Setiap modul di sini DIJALANI impornya secara
 * transitif (M-5): modul bersama yang kelak mengimpor rute atau layout aplikasi merah di sini.
 */
const allowedSharedModules = new Set([
    '@/lib/translations',
    '@/lib/utils',
    '@/lib/format',
    '@/lib/qr-detector',
    '@/lib/compress-image',
    '@/components/scan/qr-camera-view',
]);

/** Modul berisi tipe saja (terhapus saat build): diizinkan tanpa dijalani. */
const typeOnlyModules = new Set(['@/types']);

function dirname(path: string): string {
    return path.slice(0, path.lastIndexOf('/'));
}

function normalize(path: string): string {
    const out: string[] = [];

    for (const segment of path.split('/')) {
        if (segment === '' || segment === '.') {
            continue;
        }

        if (segment === '..') {
            out.pop();
        } else {
            out.push(segment);
        }
    }

    return '/' + out.join('/');
}

function resolveModule(
    from: string,
    specifier: string,
    files: Record<string, string>,
): string {
    const base = specifier.startsWith('@/')
        ? '/resources/js/' + specifier.slice(2)
        : normalize(dirname(from) + '/' + specifier);

    for (const suffix of ['', '.ts', '.tsx', '/index.ts', '/index.tsx']) {
        if (Object.hasOwn(files, base + suffix)) {
            return base + suffix;
        }
    }

    return base;
}

/**
 * Menjalani impor dari berkas masuk secara transitif. Pelanggaran: spesifier di luar daftar izin, impor
 * relatif dari berkas portal yang keluar dari direktori portal, dan segala yang dibawa modul bersama.
 * Mengembalikan juga seluruh berkas yang dikunjungi (untuk pemindaian pola).
 */
export function walkImports(
    entries: string[],
    files: Record<string, string>,
    allowed: ReadonlySet<string> = allowedSharedModules,
): { violations: string[]; visited: string[] } {
    const violations: string[] = [];
    const visited = new Set<string>();

    const visit = (path: string): void => {
        if (visited.has(path)) {
            return;
        }

        visited.add(path);

        for (const specifier of importSpecifiers(files[path] ?? '')) {
            const tag = `${path}: ${specifier}`;

            if (specifier.startsWith('.')) {
                const target = resolveModule(path, specifier, files);

                if (
                    path.startsWith(PORTAL_DIR) &&
                    !target.startsWith(PORTAL_DIR)
                ) {
                    violations.push(tag);
                } else if (Object.hasOwn(files, target)) {
                    visit(target);
                }
            } else if (specifier.startsWith('@/')) {
                if (typeOnlyModules.has(specifier)) {
                    continue;
                }

                if (!allowed.has(specifier)) {
                    violations.push(tag);

                    continue;
                }

                visit(resolveModule(path, specifier, files));
            } else if (!allowedPackages.has(specifier)) {
                violations.push(tag);
            }
        }
    };

    entries.forEach(visit);

    return { violations, visited: [...visited] };
}

describe('V5: impor klien portal', () => {
    it('pemindai menandai impor terlarang, juga yang dibawa modul bersama, pada fixture (kontrol positif)', () => {
        const files: Record<string, string> = {
            '/resources/js/portal/a.tsx': [
                "import { x } from '@/routes';",
                "import y from '@/actions/App/Http/Foo';",
                "import AppLayout from '@/layouts/app-layout';",
                "import page from '@/pages/dashboard';",
                "import ok from './b';",
                "import { createInertiaApp } from '@inertiajs/react';",
                "const lazy = import('@/routes/portal');",
                "import '@/wayfinder';",
                "import shared from '@/lib/x';",
                "import outside from '../../outside';",
                "import tour from 'driver.js';",
            ].join('\n'),
            '/resources/js/portal/b.ts': 'export const b = 1;',
            // Modul bersama yang DIIZINKAN tetapi membawa rute aplikasi (M-5).
            '/resources/js/lib/x.ts':
                "import { r } from '@/routes/portal';\nimport z from './y';",
            '/resources/js/lib/y.ts': "import { q } from '@/actions/Foo';",
            '/resources/js/outside.ts': '',
        };

        const { violations } = walkImports(
            ['/resources/js/portal/a.tsx'],
            files,
            new Set(['@/lib/x']),
        );

        expect([...violations].sort()).toEqual(
            [
                '/resources/js/portal/a.tsx: @/routes',
                '/resources/js/portal/a.tsx: @/actions/App/Http/Foo',
                '/resources/js/portal/a.tsx: @/layouts/app-layout',
                '/resources/js/portal/a.tsx: @/pages/dashboard',
                '/resources/js/portal/a.tsx: @/wayfinder',
                '/resources/js/portal/a.tsx: @/routes/portal',
                '/resources/js/portal/a.tsx: ../../outside',
                '/resources/js/portal/a.tsx: driver.js',
                '/resources/js/lib/x.ts: @/routes/portal',
                '/resources/js/lib/y.ts: @/actions/Foo',
            ].sort(),
        );
    });

    it('semua berkas resources/js/portal (dan modul bersama yang dibawanya) hanya mengimpor dari daftar izin', () => {
        const portalFiles = Object.keys(sources).filter(
            (path) => path.startsWith(PORTAL_DIR) && isProduction(path),
        );

        expect(portalFiles.length).toBeGreaterThanOrEqual(12);

        const { violations, visited } = walkImports(portalFiles, sources);

        expect(violations).toEqual([]);
        // Modul bersama sungguh ikut dijalani (bukan hanya berkas portal).
        expect(visited).toContain(
            '/resources/js/components/scan/qr-camera-view.tsx',
        );
        expect(visited).toContain('/resources/js/lib/format.ts');
        expect(visited).toContain('/resources/js/lib/compress-image.ts');
    });
});

describe('V6: aplikasi tidak mengimpor portal', () => {
    it('tidak ada berkas di luar resources/js/portal yang mengimpor portal', () => {
        const outside = Object.entries(sources).filter(
            ([path]) => !path.startsWith(PORTAL_DIR) && isProduction(path),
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

/** Komentar dibuang supaya kata terlarang di dokumentasi tidak dianggap pemakaian. */
export function stripComments(source: string): string {
    return source
        .replace(/\/\*[\s\S]*?\*\//g, '')
        .replace(/(^|[^:\\'"`])\/\/.*$/gm, '$1');
}

/** Pola yang dilarang di klien portal (6.8c, C6b). `fetch(` hanya sah di `portal-http.ts`. */
const forbiddenPatterns: Array<[string, RegExp]> = [
    ['fetch', /\bfetch\s*\(/],
    ['router.write', /\brouter\.(post|put|patch|delete)\b/],
    ['useForm', /\buseForm\b/],
    ['useHttp', /\buseHttp\b/],
    ['localStorage', /\blocalStorage\b/],
    ['sessionStorage', /\bsessionStorage\b/],
    ['createObjectURL', /\bcreateObjectURL\b/],
    ['capture', /\bcapture\s*=/],
    ['dangerouslySetInnerHTML', /dangerouslySetInnerHTML/],
    ['innerHTML', /\binnerHTML\b/],
    ['insertAdjacentHTML', /\binsertAdjacentHTML\b/],
    ['readAsDataURL', /\breadAsDataURL\b/],
    ['data-tour', /data-tour/],
    ['useIsMobileShell', /useIsMobileShell/],
    ['new Date(string)', /new Date\(\s*['"`]/],
];

export function forbiddenHits(path: string, source: string): string[] {
    const code = stripComments(source);

    return forbiddenPatterns
        .filter(
            ([name, pattern]) =>
                !(name === 'fetch' && path === PORTAL_DIR + 'portal-http.ts') &&
                pattern.test(code),
        )
        .map(([name]) => name);
}

/** Berkas yang menangani kode pindai: kode dikirim MENTAH, klien tidak mengurainya (C6c). */
const scanFiles = [
    PORTAL_DIR + 'pages/portal/scan.tsx',
    PORTAL_DIR + 'portal-qr-camera.tsx',
    '/resources/js/components/scan/qr-camera-view.tsx',
];

const codeParsing =
    /\.(toUpperCase|toLowerCase|normalize|split|match|replace|replaceAll|trim|trimStart|trimEnd)\s*\(|\bRegExp\b/;

describe('C6: aturan klien portal', () => {
    it('pemindai pola menandai setiap pola terlarang pada fixture dan mengabaikan komentar (kontrol positif)', () => {
        const fixtures: Record<string, string> = {
            fetch: "await fetch('/x');",
            'router.write': "router.post('/x');",
            useForm: 'const f = useForm({});',
            useHttp: 'const h = useHttp({});',
            localStorage: "localStorage.setItem('a', 'b');",
            sessionStorage: "sessionStorage.getItem('a');",
            createObjectURL: 'URL.createObjectURL(file);',
            capture: '<input capture="environment" />',
            dangerouslySetInnerHTML:
                '<div dangerouslySetInnerHTML={{ __html: x }} />',
            innerHTML: 'node.innerHTML = x;',
            insertAdjacentHTML: "node.insertAdjacentHTML('beforeend', x);",
            readAsDataURL: 'reader.readAsDataURL(file);',
            'data-tour': '<div data-tour="a.b" />',
            useIsMobileShell: 'const m = useIsMobileShell();',
            'new Date(string)': "new Date('2026-11-12');",
        };

        for (const [name, snippet] of Object.entries(fixtures)) {
            expect(
                forbiddenHits('/resources/js/portal/x.tsx', snippet),
            ).toEqual([name]);
            // Hanya di komentar: bukan pemakaian.
            expect(
                forbiddenHits('/resources/js/portal/x.tsx', `// ${snippet}`),
            ).toEqual([]);
            expect(
                forbiddenHits('/resources/js/portal/x.tsx', `/* ${snippet} */`),
            ).toEqual([]);
        }

        // `fetch(` sah hanya di portal-http.ts.
        expect(
            forbiddenHits(PORTAL_DIR + 'portal-http.ts', fixtures.fetch),
        ).toEqual([]);
        expect(forbiddenHits(PORTAL_DIR + 'other.ts', fixtures.fetch)).toEqual([
            'fetch',
        ]);
    });

    it('berkas portal dan modul bersama yang dibawanya bebas dari pola terlarang; fetch hanya di portal-http.ts', () => {
        const portalFiles = Object.keys(sources).filter(
            (path) => path.startsWith(PORTAL_DIR) && isProduction(path),
        );
        const { visited } = walkImports(portalFiles, sources);
        const hits: string[] = [];

        for (const path of visited) {
            for (const name of forbiddenHits(path, sources[path] ?? '')) {
                hits.push(`${path}: ${name}`);
            }
        }

        expect(visited.length).toBeGreaterThan(portalFiles.length);
        expect(hits).toEqual([]);
        expect(stripComments(sources[PORTAL_DIR + 'portal-http.ts'])).toMatch(
            /\bfetch\s*\(/,
        );
    });

    it('berkas pindai tidak mengurai kode (kontrol positif lalu berkas sungguhan)', () => {
        for (const snippet of [
            'code.toUpperCase()',
            'code.toLowerCase()',
            "code.normalize('NFKC')",
            "code.split('-')",
            'code.match(/x/)',
            'new RegExp(x)',
            "code.replace('a', 'b')",
            'code.trim()',
        ]) {
            expect(codeParsing.test(snippet)).toBe(true);
        }

        for (const path of scanFiles) {
            expect(sources[path], path).toBeDefined();
            expect(codeParsing.test(stripComments(sources[path])), path).toBe(
                false,
            );
        }
    });
});

/** Salinan `PortalJsonError::reasons()` (STATUS + `VendorWorkException::CONFLICT_REASONS`); paritas dengan lang dijaga B17 (PHP). */
export const serverReasons = [
    'not_in_po',
    'session_ended',
    'invalid',
    'concurrency_retry',
    'not_acceptable',
    'server_error',
    'not_found',
    'method_not_allowed',
    'photo_too_large',
    'csrf_mismatch',
    'rate_limited',
    'unavailable',
    'already_started',
    'already_finished',
    'not_started',
    'photos_incomplete',
    'photo_limit',
    'work_in_progress',
    'nothing_to_submit',
    'po_changed',
    'not_worked_in_session',
    'proposal_pending',
    'proposal_limit',
    'status_changed',
];

/** Salinan `PortalJsonError::fieldErrors()`. */
export const serverFieldErrors = [
    'required',
    'invalid',
    'invalid_type',
    'too_long',
    'photo_too_large',
    'photo_type',
    'photo_heic',
    'photo_pixels',
];

/** Alasan/kode yang tidak punya cabang literal `t('<prefix>.<kode>')` di sumber (H8 PHP hanya memindai literal). */
export function missingBranches(
    source: string,
    prefix: string,
    codes: string[],
): string[] {
    const code = stripComments(source);

    return codes.filter(
        (item) => !new RegExp(`\\bt\\(\\s*'${prefix}\\.${item}'`).test(code),
    );
}

/** Kunci literal `t('<prefix>.x')` di sumber yang tidak ada di daftar server. */
export function strayBranches(
    source: string,
    prefix: string,
    codes: string[],
): string[] {
    const code = stripComments(source);
    const found = [
        ...code.matchAll(new RegExp(`\\bt\\(\\s*'${prefix}\\.([a-z_]+)'`, 'g')),
    ].map((match) => match[1]);

    return found.filter((item) => !codes.includes(item));
}

describe('C6d: tabel alasan klien', () => {
    const source = sources[PORTAL_DIR + 'portal-messages.ts'];

    it('pemindai menemukan alasan tanpa cabang literal dan kunci yang dirakit (kontrol positif)', () => {
        const fixture = [
            'const t = useTranslation();',
            "case 'a': return t('reason.a');",
            'default: return t(`reason.${reason}`);',
        ].join('\n');

        expect(
            missingBranches(fixture, 'reason', ['a', 'alasan_fiktif']),
        ).toEqual(['alasan_fiktif']);
        expect(
            strayBranches("t('reason.a'); t('reason.z');", 'reason', ['a']),
        ).toEqual(['z']);
    });

    it('setiap alasan dan kode galat isian server punya cabang t(...) literal; penerjemah bernama t', () => {
        expect(source).toBeDefined();
        expect(missingBranches(source, 'reason', serverReasons)).toEqual([]);
        expect(
            missingBranches(source, 'field_error', serverFieldErrors),
        ).toEqual([]);
        expect(strayBranches(source, 'reason', serverReasons)).toEqual([]);
        expect(strayBranches(source, 'field_error', serverFieldErrors)).toEqual(
            [],
        );
        expect(source).toMatch(/const t = useTranslation\(\)/);
    });
});
