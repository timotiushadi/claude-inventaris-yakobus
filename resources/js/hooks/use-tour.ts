import { router, usePage } from '@inertiajs/react';
import type { Driver } from 'driver.js';
import { useCallback, useEffect, useRef, useState } from 'react';
import type { RefObject } from 'react';
import TourController from '@/actions/App/Http/Controllers/Help/TourController';
import { useIsMobileShell } from '@/hooks/use-mobile-shell';
import { escapeHtml } from '@/lib/tour/escape-html';
import { loadDriver } from '@/lib/tour/load-driver';
import { useTranslation } from '@/lib/translations';

/** Isi satu tur dari `help.tours.show`: teks Indonesia sudah digabung dan disaring kapabilitas di server. */
export type TourPayload = {
    id: string;
    title: string;
    steps: {
        id: string;
        /** Nilai literal `data-tour` per kerangka; null = tidak ada sasaran di kerangka itu. */
        target: { desktop: string | null; mobile: string | null };
        title: string;
        body: string;
    }[];
};

type ResolvedStep = {
    selector: string;
    title: string;
    body: string;
};

/** Batas tunggu elemen sasaran muncul (ms); langkah disaring lebih dulu, ini hanya jaring pengaman. */
const WAIT_FOR_ELEMENT_MS = 2000;

function prefersReducedMotion(): boolean {
    return (
        typeof window !== 'undefined' &&
        typeof window.matchMedia === 'function' &&
        window.matchMedia('(prefers-reduced-motion: reduce)').matches
    );
}

/** Jalur URL tanpa query dan hash: perubahan query (tab, filter) tidak mengakhiri tur. */
function pathOf(url: string): string {
    return new URL(url, window.location.origin).pathname;
}

/**
 * Langkah untuk kerangka sekarang, hanya yang elemennya ada di DOM. Selektor
 * dibangun dari nilai literal `data-tour` (DA-10), bukan kelas CSS. Gerbang
 * kapabilitas SELURUHNYA di server; ini lapis kedua: elemen tak ada = dilewati.
 */
function resolveSteps(tour: TourPayload, isMobile: boolean): ResolvedStep[] {
    const resolved: ResolvedStep[] = [];

    for (const step of tour.steps) {
        const name = isMobile ? step.target.mobile : step.target.desktop;

        if (name === null) {
            continue;
        }

        const selector = `[data-tour="${name}"]`;

        if (document.querySelector(selector) !== null) {
            resolved.push({ selector, title: step.title, body: step.body });
        }
    }

    return resolved;
}

async function fetchTour(
    id: string,
    signal: AbortSignal,
): Promise<TourPayload | null> {
    try {
        const response = await fetch(TourController.show.url(id), {
            signal,
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        return response.ok ? ((await response.json()) as TourPayload) : null;
    } catch {
        return null;
    }
}

/**
 * Memulai tur pengenalan driver.js (ADR-0014, DA-6, DA-7). Instance dibuat
 * saat klik (bukan di effect), disimpan di ref, dan dihentikan oleh: navigasi
 * Inertia yang mengubah komponen atau jalur URL (`start` DAN `navigate`:
 * tombol Kembali peramban hanya memicu `navigate`; kunjungan sebagian seperti
 * reload, polling, dan prop tertunda TIDAK menghentikan tur), pergantian
 * kerangka (`useIsMobileShell`), dan pelepasan komponen. Semua teks tombol dari
 * `useTranslation()`; judul dan isi dari server di-escape. `returnFocusRef`
 * menerima fokus saat tur berakhir, lewat `queueMicrotask`: driver.js sendiri
 * memulihkan fokus SESUDAH `onDestroyed` ke elemen yang sudah dilepas.
 */
export function useTour(returnFocusRef: RefObject<HTMLElement | null>) {
    const t = useTranslation();
    const isMobile = useIsMobileShell();
    const page = usePage();
    const [announcement, setAnnouncement] = useState('');
    const instance = useRef<Driver | null>(null);
    // Dinaikkan setiap tur dihentikan; pemuatan yang tertunda membatalkan diri bila angkanya berubah.
    const generation = useRef(0);
    const request = useRef<AbortController | null>(null);
    const detachScroll = useRef<(() => void) | null>(null);
    // Layar tempat tur dimulai; navigasi ke komponen atau jalur lain mengakhirinya.
    const origin = useRef<{ component: string; path: string } | null>(null);

    const stop = useCallback(() => {
        generation.current += 1;
        request.current?.abort();
        request.current = null;
        detachScroll.current?.();
        detachScroll.current = null;
        origin.current = null;

        const running = instance.current;

        instance.current = null;
        running?.destroy();
    }, []);

    useEffect(() => {
        const leaves = (component: string | null, url: string): boolean =>
            origin.current !== null &&
            ((component !== null && component !== origin.current.component) ||
                pathOf(url) !== origin.current.path);

        // `start` menutup kunjungan biasa; tombol Kembali/Maju peramban (popstate) TIDAK memicu `start`, hanya
        // `navigate` (Inertia core `handlePopstateEvent`), jadi keduanya wajib didengar (P-5).
        const offStart = router.on('start', (event) => {
            // Kunjungan baru belum punya komponen: hanya jalurnya yang dibandingkan.
            if (leaves(null, event.detail.visit.url.href)) {
                stop();
            }
        });
        const offNavigate = router.on('navigate', (event) => {
            if (leaves(event.detail.page.component, event.detail.page.url)) {
                stop();
            }
        });

        return () => {
            offStart();
            offNavigate();
        };
    }, [stop]);

    // Pergantian kerangka (lintas 1024px) dan pelepasan komponen: cleanup effect ini menghentikan tur.
    useEffect(() => stop, [isMobile, stop]);

    const announceUnavailable = useCallback(() => {
        setAnnouncement(t('help.tour.unavailable'));
    }, [t]);

    const start = useCallback(
        async (tourId: string) => {
            stop();
            setAnnouncement('');

            // Asal tur dicatat sebelum pengambilan isi: navigasi selagi isi/pustaka dimuat juga membatalkan.
            origin.current = {
                component: page.component,
                path: pathOf(page.url),
            };

            const ticket = generation.current;
            const controller = new AbortController();

            request.current = controller;

            const tour = await fetchTour(tourId, controller.signal);

            if (ticket !== generation.current) {
                return;
            }

            request.current = null;

            if (tour === null || resolveSteps(tour, isMobile).length === 0) {
                announceUnavailable();

                return;
            }

            let driver: Awaited<ReturnType<typeof loadDriver>>;

            try {
                driver = await loadDriver();
            } catch {
                // Chunk gagal dimuat (jaringan putus, deploy baru): umumkan, jangan biarkan penolakan tak tertangani.
                if (ticket === generation.current) {
                    origin.current = null;
                    announceUnavailable();
                }

                return;
            }

            if (ticket !== generation.current) {
                return;
            }

            // Layar bisa berubah selama pustaka dimuat: saring ulang sebelum dipakai.
            const steps = resolveSteps(tour, isMobile);

            if (steps.length === 0) {
                announceUnavailable();

                return;
            }

            const reduced = prefersReducedMotion();
            const created: Driver = driver({
                steps: steps.map(({ selector, title, body }) => ({
                    element: selector,
                    popover: {
                        title: escapeHtml(title),
                        description: escapeHtml(body),
                    },
                })),
                showProgress: true,
                progressText: t('help.tour.progress', {
                    current: '{{current}}',
                    total: '{{total}}',
                }),
                nextBtnText: t('help.tour.next'),
                prevBtnText: t('help.tour.previous'),
                doneBtnText: t('help.tour.done'),
                closeBtnLabel: t('help.tour.close'),
                animate: !reduced,
                smoothScroll: !reduced,
                disableActiveInteraction: true,
                overlayClickBehavior: 'close',
                // Overlay gelap di kedua tema: variabel eksplisit di app.css (bukan `--ink`, yang terang di tema gelap).
                overlayColor: 'var(--tour-overlay)',
                overlayOpacity: 0.7,
                stagePadding: 4,
                stageRadius: 0,
                waitForElement: WAIT_FOR_ELEMENT_MS,
                popoverClass: 'yakobus-tour',
                onDestroyed: () => {
                    if (instance.current === created) {
                        instance.current = null;
                    }

                    detachScroll.current?.();
                    detachScroll.current = null;

                    // driver.js memulihkan fokus ke elemen yang aktif saat langkah terakhir dimulai (popover yang sudah
                    // dilepas pada tur multi-langkah), dan itu berjalan SETELAH hook ini; microtask membuat fokus kita menang.
                    queueMicrotask(() => returnFocusRef.current?.focus());
                },
            });

            instance.current = created;
            created.drive();

            // driver.js hanya mendengar gulir `window`; `<main>` adalah wadah gulir aplikasi, jadi sorotan disegarkan di sini.
            const main = document.querySelector('main');
            let frame = 0;
            const onScroll = () => {
                if (frame !== 0) {
                    return;
                }

                frame = window.requestAnimationFrame(() => {
                    frame = 0;
                    created.refresh();
                });
            };

            main?.addEventListener('scroll', onScroll, { passive: true });
            detachScroll.current = () => {
                main?.removeEventListener('scroll', onScroll);
                window.cancelAnimationFrame(frame);
            };
        },
        [
            announceUnavailable,
            isMobile,
            page.component,
            page.url,
            returnFocusRef,
            stop,
            t,
        ],
    );

    return { start, stop, announcement };
}
