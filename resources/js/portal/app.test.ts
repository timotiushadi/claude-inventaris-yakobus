import { beforeEach, describe, expect, it, vi } from 'vitest';

const { createInertiaApp } = vi.hoisted(() => ({
    createInertiaApp: vi.fn(() => Promise.resolve()),
}));

vi.mock('@inertiajs/react', () => ({ createInertiaApp }));

/**
 * V8 (checkpoint 6.7b; ADR-0013 butir 9, F9): entri portal memberi klien XHR Inertia nama cookie
 * dan header CSRF portal sendiri, mematikan progress bar (DA-6.7b-9), dan tidak mempunyai layout
 * aplikasi.
 */
describe('V8: argumen createInertiaApp portal', () => {
    beforeEach(() => {
        createInertiaApp.mockClear();
        vi.resetModules();
    });

    it('memakai cookie dan header CSRF portal, tanpa progress', async () => {
        await import('./app');

        expect(createInertiaApp).toHaveBeenCalledTimes(1);

        const options = (
            createInertiaApp.mock.calls as unknown as [
                {
                    http: { xsrfCookieName: string; xsrfHeaderName: string };
                    progress: unknown;
                    resolve: (name: string) => unknown;
                },
            ][]
        )[0][0];

        expect(options.http.xsrfCookieName).toBe('portal_xsrf');
        expect(options.http.xsrfHeaderName).toBe('X-Portal-Xsrf');
        expect(options.progress).toBe(false);
        // Impor dingin memuat SEMUA halaman portal (glob eager): di suite penuh yang paralel bisa melewati 5 detik bawaan.
    }, 30_000);

    it('V4: fragmen sudah dibuang SEBELUM createInertiaApp dipanggil', async () => {
        const seen: { href: string; state: unknown }[] = [];
        createInertiaApp.mockImplementationOnce(() => {
            seen.push({
                href: window.location.href,
                state: window.history.state,
            });

            return Promise.resolve();
        });
        window.history.replaceState(null, '', '/portal?q=1#SY.rahasia');

        await import('./app');

        expect(seen).toHaveLength(1);
        expect(seen[0].href).not.toContain('#');
        expect(seen[0].href).toContain('/portal?q=1');
        expect(seen[0].state).toBeNull();
    });

    it('strip-fragment adalah impor PERTAMA app.tsx', async () => {
        const { readFileSync } = await import('node:fs');
        const source = readFileSync('resources/js/portal/app.tsx', 'utf8');
        const first = /^\s*import\s[^;]*?['"]([^'"]+)['"]/m.exec(source);

        expect(first?.[1]).toBe('./strip-fragment');
    });

    it('resolve memuat halaman portal dan menolak nama yang tidak ada', async () => {
        await import('./app');

        const { resolve } = (
            createInertiaApp.mock.calls as unknown as [
                { resolve: (name: string) => { default: unknown } },
            ][]
        )[0][0];

        expect(resolve('portal/error').default).toBeTypeOf('function');
        expect(() => resolve('dashboard')).toThrow();
    });
});
