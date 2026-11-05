import { router } from '@inertiajs/react';
import { act, waitFor } from '@testing-library/react';
import { expect, it } from 'vitest';
import {
    mountHelpApp,
    overlays,
    popovers,
    startTour,
    stubTourFetch,
} from '@/tests/help-app';

/**
 * Tombol Kembali peramban dengan Inertia ASLI (ADR-0014, DA-7): popstate hanya
 * memicu peristiwa `navigate`, TIDAK `start` (Inertia core
 * `handlePopstateEvent`), jadi hook wajib mendengar `navigate`. Berkas
 * tersendiri karena router Inertia dan riwayat jsdom bersifat global.
 */
it('tombol Kembali peramban memicu navigate (bukan start) dan tidak meninggalkan overlay', async () => {
    stubTourFetch();

    const app = await mountHelpApp();
    const seen: string[] = [];

    router.on('start', () => seen.push('start'));
    router.on('navigate', () => seen.push('navigate'));

    // Aset lain: komponen sama, jalur beda (/assets/1 -> /assets/2); tur dimulai di sini.
    await act(async () => {
        router.push({
            component: 'assets/show',
            url: '/assets/2',
            props: (current) => current,
        });
    });
    await waitFor(() => expect(window.location.pathname).toBe('/assets/2'));
    await startTour();
    seen.length = 0;

    await act(async () => {
        window.history.back();
    });
    await waitFor(() => expect(window.location.pathname).toBe('/assets/1'));
    await waitFor(() => expect(overlays()).toBe(0));

    expect(seen).toContain('navigate');
    expect(seen).not.toContain('start');
    expect(popovers()).toBe(0);
    expect(document.body).not.toHaveClass('driver-active');
    expect(document.querySelector('.driver-active-element')).toBeNull();

    await app.cleanup();
});
