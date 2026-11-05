import { router } from '@inertiajs/react';
import { act, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import {
    helpButton,
    mountHelpApp,
    overlays,
    popovers,
    startTour,
    stubTourFetch,
} from '@/tests/help-app';

/**
 * Bukti jsdom dengan driver.js ASLI dan Inertia ASLI (bukan tiruan), ADR-0014:
 * StrictMode tidak menggandakan overlay (P-9), `overlayColor` menerima `var()`
 * (P-11), layout persisten tidak di-remount lalu tur berhenti saat berpindah
 * halaman (P-12), teks tombol Indonesia dari lang, Esc + fokus kembali,
 * pelepasan komponen. Skenario Kembali peramban ada di
 * `help-button.back.test.tsx` (riwayat jsdom global, satu skenario per berkas).
 * Fokus Radix, `pointer-events`, tampilan, dan pembaca layar tidak tertangkap
 * jsdom: daftar uji asap pemilik.
 */
describe('HelpButton dengan driver.js dan Inertia asli', () => {
    let app: Awaited<ReturnType<typeof mountHelpApp>>;

    beforeEach(async () => {
        stubTourFetch();
        app = await mountHelpApp();
    });

    afterEach(async () => {
        await app.cleanup();
    });

    it('dalam StrictMode hanya satu overlay dan satu popover, teks tombol Indonesia dan judul ter-escape', async () => {
        await startTour();

        expect(overlays()).toBe(1);
        expect(popovers()).toBe(1);

        const popover = document.querySelector(
            '#driver-popover-content',
        ) as HTMLElement;

        expect(popover).toHaveAttribute('role', 'dialog');
        expect(
            popover.querySelector('.driver-popover-title'),
        ).toHaveTextContent('Tombol <b>Pindahkan</b>');
        expect(popover.querySelector('.driver-popover-title b')).toBeNull();
        expect(
            popover.querySelector('.driver-popover-next-btn'),
        ).toHaveTextContent('Lanjut');
        expect(
            popover.querySelector('.driver-popover-prev-btn'),
        ).toHaveTextContent('Kembali');
        expect(
            popover.querySelector('.driver-popover-close-btn'),
        ).toHaveAttribute('aria-label', 'Tutup tur');
        expect(
            popover.querySelector('.driver-popover-progress-text'),
        ).toHaveTextContent('Langkah 1 dari 2');
        expect(document.body).toHaveClass('driver-active');
        // Selaras rencana: popover tidak memakai aria-modal.
        expect(popover).not.toHaveAttribute('aria-modal');
    });

    it('overlayColor var(--...) dipakai apa adanya sebagai isian overlay', async () => {
        await startTour();

        const path = document.querySelector(
            '.driver-overlay path',
        ) as SVGPathElement;

        expect(path.style.fill).toBe('var(--tour-overlay)');
    });

    it('menutup tur lewat Esc: sisa DOM bersih dan fokus kembali ke tombol Bantuan', async () => {
        await startTour();

        await act(async () => {
            window.dispatchEvent(new KeyboardEvent('keyup', { key: 'Escape' }));
            await Promise.resolve();
        });

        expect(overlays()).toBe(0);
        expect(popovers()).toBe(0);
        expect(document.body).not.toHaveClass('driver-active');
        expect(document.querySelector('.driver-active-element')).toBeNull();
        expect(helpButton()).toHaveFocus();
        // Atribut ARIA sasaran dipulihkan (driver.js menambah aria-haspopup/expanded/controls).
        expect(screen.getByText('Pindahkan')).not.toHaveAttribute(
            'aria-haspopup',
        );
    });

    it('tur dua langkah: fokus kembali ke tombol Bantuan juga setelah langkah terakhir', async () => {
        await startTour();

        await act(async () => {
            (
                document.querySelector(
                    '.driver-popover-next-btn',
                ) as HTMLButtonElement
            ).click();
        });
        await act(async () => {
            (
                document.querySelector(
                    '.driver-popover-next-btn',
                ) as HTMLButtonElement
            ).click();
            await Promise.resolve();
        });

        expect(overlays()).toBe(0);
        expect(helpButton()).toHaveFocus();
    });

    it('berpindah halaman lewat Inertia tidak me-remount layout, dan tur ikut berhenti', async () => {
        const button = helpButton();

        await startTour();

        await act(async () => {
            router.push({
                component: 'assets/index',
                url: '/assets',
                props: (current) => current,
            });
        });
        await screen.findByRole('heading', { name: 'Daftar Aset' });

        // Elemen DOM yang sama = komponen layout tidak di-remount.
        expect(helpButton()).toBe(button);
        expect(overlays()).toBe(0);
        expect(popovers()).toBe(0);
        expect(document.body).not.toHaveClass('driver-active');
    });

    it('melepas komponen di tengah tur tidak meninggalkan overlay, kelas body, atau popover', async () => {
        await startTour();

        await app.unmount();

        expect(overlays()).toBe(0);
        expect(popovers()).toBe(0);
        expect(document.body).not.toHaveClass('driver-active');
    });
});
