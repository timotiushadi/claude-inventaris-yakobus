import './strip-fragment';
import { createInertiaApp } from '@inertiajs/react';
import type { ResolvedComponent } from '@inertiajs/react';
import PortalLayout from './portal-layout';

const pages = import.meta.glob<{ default: ResolvedComponent }>(
    './pages/**/*.tsx',
    { eager: true },
);

void createInertiaApp({
    resolve: (name) => {
        const page = pages[`./pages/${name}.tsx`];

        if (page === undefined) {
            throw new Error(`Halaman portal tidak ditemukan: ${name}`);
        }

        return page;
    },
    layout: () => PortalLayout,
    strictMode: true,
    // Cookie dan header CSRF portal bernama sendiri (ADR-0013 butir 9): `XSRF-TOKEN` aplikasi
    // sengaja tidak dipakai.
    http: {
        xsrfCookieName: 'portal_xsrf',
        xsrfHeaderName: 'X-Portal-Xsrf',
    },
    progress: false,
});
