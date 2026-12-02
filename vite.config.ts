import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import babel from '@rolldown/plugin-babel';
import tailwindcss from '@tailwindcss/vite';
import react, { reactCompilerPreset } from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import { defineConfig, lazyPlugins } from 'vite-plus';

export default defineConfig({
    plugins: lazyPlugins(() => [
        laravel({
            // Tiga entri terakhir milik Portal Vendor (6.7b, ADR-0013 butir 12): bundel terpisah dari
            // aplikasi internal; halaman masuk statis memakai `sign-in.ts` tanpa Inertia.
            input: [
                'resources/css/app.css',
                'resources/js/app.tsx',
                'resources/css/portal.css',
                'resources/js/portal/app.tsx',
                'resources/js/portal/sign-in.ts',
            ],
            refresh: true,
            // Archivo — huruf fondasi desain (FOUNDATION.md §2).
            // Bobot 400 teks, 600 kicker, 800 judul.
            fonts: [
                bunny('Archivo', {
                    weights: [400, 600, 800],
                }),
            ],
        }),
        inertia(),
        react(),
        babel({
            presets: [reactCompilerPreset()],
        }),
        tailwindcss(),
        wayfinder({
            formVariants: true,
        }),
    ]),
    server: {
        watch: {
            ignored: [
                '**/.agents/**',
                '**/.claude/**',
                '**/.cursor/**',
                '**/.junie/**',
                '**/vendor/**',
            ],
        },
    },
    // Vitest — dijalankan lewat `vp test`. Vitest-nya dibundel vite-plus
    // (lihat README paket: memasang vitest sendiri berisiko dua versi
    // berbeda dengan mock dan expect terpisah).
    test: {
        environment: 'jsdom',
        setupFiles: ['resources/js/tests/setup.ts'],
        include: ['resources/js/**/*.{test,spec}.{ts,tsx}'],
        restoreMocks: true,
    },

    lint: {
        ignorePatterns: [
            // docs/design/_source/ memuat berkas asli Claude Design apa adanya
            // sebagai bukti asal — termasuk runtime kanvasnya. Kode pihak ketiga,
            // tidak untuk kita rapikan.
            'docs/**',

            // Hasil pemetaan graphify dan vault Obsidian (issue #129): dibangkitkan,
            // di-gitignore, dan tidak untuk dirapikan.
            'graphify-out/**',

            'vendor/**',
            'node_modules/**',
            'public/**',
            'bootstrap/ssr/**',
            'tailwind.config.js',
            'resources/js/actions/**',
            'resources/js/components/ui/*',
            'resources/js/routes/**',
            'resources/js/wayfinder/**',
        ],
        options: {
            denyWarnings: true,
            typeAware: true,
        },
    },
    fmt: {
        printWidth: 80,
        tabWidth: 4,
        singleQuote: true,
        semi: true,
        singleAttributePerLine: false,
        htmlWhitespaceSensitivity: 'css',
        ignorePatterns: [
            // Berkas hasil bangkitan Wayfinder — sudah dikecualikan dari lint,
            // tetapi sebelumnya tidak dari fmt, sehingga setiap
            // `wayfinder:generate` meninggalkan ±36 berkas ter-gitignore yang
            // dilaporkan formatter.
            'resources/js/actions/**',
            'resources/js/routes/**',
            'resources/js/wayfinder/**',

            // Hasil pemetaan graphify dan vault Obsidian (issue #129): ±480 berkas
            // JSON dan HTML bangkitan yang di-gitignore. Formatter tidak membaca
            // .gitignore, jadi tanpa ini `npm run check` gagal setiap kali
            // `/graphify` dijalankan.
            'graphify-out/**',

            // Dokumen dan berkas panduan agent dirawat tangan. Formatter pernah
            // merusak notasi wildcard `BR-*` menjadi `BR-_` di DESIGN_HISTORY.md.
            '**/*.md',
            '.claude/**',
            '.cursor/**',
            '.kiro/**',

            '.github/**',

            // Fixture workflow SALAH untuk penjaga deploy (jalur D, D.3): sengaja ditulis tangan dan dibiarkan
            // persis seperti dibaca penguji, sama seperti workflow asli di .github/**.
            'tests/Fixtures/Workflows/**',
            'resources/js/components/ui/*',
            'resources/views/mail/*',
        ],
        sortTailwindcss: {
            functions: ['clsx', 'cn', 'cva'],
            entryPoint: 'resources/css/app.css',
        },
    },
});
