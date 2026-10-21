import type { ReactNode } from 'react';

/**
 * Tiruan bersama `<Deferred>` dan `router.reload` dari `@inertiajs/react` untuk test layar daftar
 * yang barisnya dimuat tertunda (issue #192, G-191). Meniru KEPUTUSAN `Deferred` asli (3.7):
 *
 * - semua kunci `data` terdefinisi dan tidak ada yang di `rescuedProps` -> `children`;
 * - ada kunci di `rescuedProps` dan `rescue` diberikan -> `rescue`;
 * - selain itu -> `fallback`.
 *
 * Sengaja BUKAN tiruan yang selalu merender children atau selalu fallback: itu membuat asersi
 * kerangka/galat lulus palsu. Pakai di `vi.mock('@inertiajs/react', ...)`:
 *
 *     const deferred = await import('@/tests/inertia-deferred');
 *     return { Deferred: deferred.Deferred, router: { get, reload: deferred.reload } };
 *
 * lalu panggil `setDeferredPage(props, rescuedProps)` dengan props yang sama yang diberikan ke halaman.
 */
const state = {
    props: {} as Record<string, unknown>,
    rescuedProps: [] as string[],
    reloads: [] as unknown[],
    reloading: false,
};

export function setDeferredPage(
    props: Record<string, unknown>,
    rescuedProps: string[] = [],
): void {
    state.props = props;
    state.rescuedProps = rescuedProps;
}

/** Menyetel `reloading` yang diteruskan ke `rescue`/`children` fungsi (memuat ulang sedang berjalan). */
export function setDeferredReloading(reloading: boolean): void {
    state.reloading = reloading;
}

export function resetDeferred(): void {
    state.reloading = false;
    state.props = {};
    state.rescuedProps = [];
    state.reloads.length = 0;
}

/** Argumen tiap pemanggilan `router.reload(...)`. */
export function deferredReloads(): unknown[] {
    return state.reloads;
}

export function reload(options: unknown): void {
    state.reloads.push(options);
}

export function Deferred({
    data,
    fallback,
    rescue,
    children,
}: {
    data: string | string[];
    fallback: ReactNode;
    rescue?: ReactNode | ((options: { reloading: boolean }) => ReactNode);
    children: ReactNode | ((options: { reloading: boolean }) => ReactNode);
}) {
    const keys = Array.isArray(data) ? data : [data];
    const defined = keys.every((key) => state.props[key] !== undefined);
    const rescued = keys.some((key) => state.rescuedProps.includes(key));

    if (defined && !rescued) {
        return typeof children === 'function'
            ? children({ reloading: state.reloading })
            : children;
    }

    if (rescued && rescue !== undefined) {
        return typeof rescue === 'function'
            ? rescue({ reloading: state.reloading })
            : rescue;
    }

    return fallback;
}
