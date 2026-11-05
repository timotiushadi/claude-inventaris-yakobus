import { createInertiaApp } from '@inertiajs/react';
import { act, screen, waitFor } from '@testing-library/react';
import type { ComponentType, ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { expect, vi } from 'vitest';
import { HelpButton } from '@/components/help/help-button';
import type { TourPayload } from '@/hooks/use-tour';
import { installMatchMedia } from '@/tests/match-media';

/**
 * Aplikasi Inertia ASLI minimal untuk bukti jsdom tur panduan (ADR-0014):
 * dua halaman dengan nama komponen sungguhan, layout persisten berisi
 * `HelpButton`, `strictMode` seperti `app.tsx`. Router Inertia adalah
 * singleton modul dan riwayat jsdom bersifat global, jadi SETIAP berkas test
 * yang memakai ini harus memuat satu skenario yang menyentuh riwayat sendiri
 * (berkas terpisah), bukan berbagi.
 */

export const translations = {
    help: {
        button: 'Bantuan',
        button_label: 'Bantuan: tur layar ini',
        menu_label: 'Bantuan: pilih tur',
        tour: {
            next: 'Lanjut',
            previous: 'Kembali',
            done: 'Selesai',
            close: 'Tutup tur',
            progress: 'Langkah :current dari :total',
            unavailable: 'Tur tidak tersedia di layar ini.',
        },
    },
};

/** Isi tur seperti yang dikirim `help.tours.show`; judul pertama sengaja ber-HTML untuk bukti escape. */
export const tourPayload: TourPayload = {
    id: 'asset-transfer',
    title: 'Memindahkan aset',
    steps: [
        {
            id: 's1',
            target: {
                desktop: 'asset.detail.move',
                mobile: 'asset.detail.move',
            },
            title: 'Tombol <b>Pindahkan</b>',
            body: 'Isi langkah satu',
        },
        {
            id: 's2',
            target: {
                desktop: 'asset.detail.actions',
                mobile: 'asset.detail.actions-menu',
            },
            title: 'Aksi lain',
            body: 'Isi langkah dua',
        },
    ],
};

function Layout({ children }: { children: ReactNode }) {
    return (
        <div>
            <header>
                <HelpButton />
            </header>
            <main>{children}</main>
        </div>
    );
}

function AssetPage() {
    return (
        <>
            <h1>Halaman Aset</h1>
            <button data-tour="asset.detail.move">Pindahkan</button>
            <div data-tour="asset.detail.actions">Kluster aksi</div>
        </>
    );
}

function AssetListPage() {
    return <h1>Daftar Aset</h1>;
}

const pages: Record<string, () => ReactNode> = {
    'assets/show': AssetPage,
    'assets/index': AssetListPage,
};

type SetupArgs = {
    el: HTMLElement | null;
    App: ComponentType<object>;
    props: object;
};

export const overlays = () =>
    document.querySelectorAll('.driver-overlay').length;
export const popovers = () =>
    document.querySelectorAll('#driver-popover-content').length;

export const helpButton = () =>
    screen.getByRole('button', { name: 'Bantuan: tur layar ini' });

/** `fetch` tiruan yang menjawab `help.tours.show` dengan isi tur uji. */
export function stubTourFetch(payload: TourPayload = tourPayload) {
    const fetchMock = vi.fn(async () => ({
        ok: true,
        status: 200,
        json: async () => payload,
    }));

    vi.stubGlobal('fetch', fetchMock);

    return fetchMock;
}

/** Pasang aplikasi, tunggu halaman Aset tampil; kembalikan pelepas. */
export async function mountHelpApp() {
    const media = installMatchMedia({ reducedMotion: true });
    let root: Root | undefined;

    // jsdom belum punya ini; driver.js dan Inertia memanggilnya.
    Element.prototype.scrollIntoView = vi.fn();
    window.scrollTo = vi.fn() as unknown as typeof window.scrollTo;
    window.history.replaceState(null, '', '/assets/1');
    document.body.innerHTML = '<div id="app"></div>';

    const options = {
        id: 'app',
        page: {
            component: 'assets/show',
            props: {
                translations,
                errors: {},
                help: {
                    intro: [
                        { id: 'asset-transfer', title: 'Memindahkan aset' },
                    ],
                },
            },
            rescuedProps: {},
            flash: {},
            rememberedState: {},
            url: '/assets/1',
            version: 'v1',
            clearHistory: false,
            encryptHistory: false,
        },
        resolve: (name: string) => pages[name],
        layout: () => Layout,
        strictMode: true,
        setup: ({ el, App, props }: SetupArgs) => {
            root = createRoot(el as HTMLElement);
            root.render(<App {...props} />);
        },
    };

    // Tipe overload `createInertiaApp` tidak bisa dipilih untuk objek ini (CSR vs auto); bentuknya sama dengan app.tsx.
    await createInertiaApp(
        options as unknown as Parameters<typeof createInertiaApp>[0],
    );

    await screen.findByRole('heading', { name: 'Halaman Aset' });

    return {
        async unmount() {
            await act(async () => {
                root?.unmount();
                root = undefined;
            });
        },
        cleanup: async function cleanup() {
            await this.unmount();
            document.body.className = '';
            document.body.innerHTML = '';
            media.uninstall();
            vi.unstubAllGlobals();
        },
    };
}

/** Klik Bantuan dan tunggu popover DAN overlay (overlay baru dibuat di frame pertama). */
export async function startTour() {
    await act(async () => {
        helpButton().click();
    });
    await waitFor(() => {
        expect(popovers()).toBe(1);
        expect(overlays()).toBe(1);
    });
}
