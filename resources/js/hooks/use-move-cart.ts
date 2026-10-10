import { usePage } from '@inertiajs/react';
import { useCallback, useEffect, useMemo, useSyncExternalStore } from 'react';

/**
 * Keranjang Pemindahan Massal (SCR-F03, checkpoint 5.3, G-125). Hanya
 * daftar id aset, disimpan di `sessionStorage` per tenant + pengguna (per tab;
 * tidak disinkronkan antar tab). Satu-satunya jalur keranjang pindah: Daftar
 * Aset, kartu scan, halaman F03, dan tombol di Riwayat Pemindahan semuanya
 * lewat `useMoveCart`. Keranjang hanya petunjuk: server menilai ulang semua
 * aset yang dikirim saat simpan.
 */

export const MOVE_CART_MAX = 100;

const KEY_PREFIX = 'inventaris.move-cart.v1:';
const CHANGE_EVENT = 'inventaris:move-cart';
const UUID_PATTERN =
    /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/;

type Snapshot = { ids: string[]; persistent: boolean };

const EMPTY: Snapshot = { ids: [], persistent: true };
const EMPTY_VOLATILE: Snapshot = { ids: [], persistent: false };

/** Keranjang yang gagal ditulis ke storage: tetap hidup di memori tab ini. */
const volatile = new Map<string, Snapshot>();
/** Snapshot terakhir per kunci, dibandingkan lewat teks mentah supaya referensinya stabil. */
const cache = new Map<string, { raw: string | null; snapshot: Snapshot }>();

export type AddResult = { added: number; alreadyIn: number; overflow: number };

function cartKey(tenantId: string | null, userId: string | number | null) {
    return `${KEY_PREFIX}${tenantId ?? 'none'}:${userId ?? 'none'}`;
}

/** Id yang sah: huruf kecil, pola UUID, tanpa ulangan, dipotong ke batas. */
function sanitize(candidates: unknown): string[] {
    if (!Array.isArray(candidates)) {
        return [];
    }

    const seen = new Set<string>();

    for (const candidate of candidates) {
        if (
            typeof candidate === 'string' &&
            UUID_PATTERN.test(candidate) &&
            !seen.has(candidate)
        ) {
            seen.add(candidate);
        }
    }

    return [...seen].slice(0, MOVE_CART_MAX);
}

function parse(raw: string | null): string[] {
    if (raw === null) {
        return [];
    }

    try {
        const value: unknown = JSON.parse(raw);

        if (
            typeof value === 'object' &&
            value !== null &&
            (value as { v?: unknown }).v === 1
        ) {
            return sanitize((value as { ids?: unknown }).ids);
        }
    } catch {
        // Isi rusak: dianggap keranjang kosong.
    }

    return [];
}

function read(key: string): Snapshot {
    if (typeof window === 'undefined') {
        return EMPTY;
    }

    const held = volatile.get(key);

    if (held) {
        return held;
    }

    let raw: string | null;

    try {
        raw = window.sessionStorage.getItem(key);
    } catch {
        return EMPTY_VOLATILE;
    }

    const cached = cache.get(key);

    if (cached && cached.raw === raw) {
        return cached.snapshot;
    }

    const snapshot: Snapshot = { ids: parse(raw), persistent: true };
    cache.set(key, { raw, snapshot });

    return snapshot;
}

function notify(): void {
    window.dispatchEvent(new CustomEvent(CHANGE_EVENT));
}

function write(key: string, ids: string[]): void {
    if (ids.length === 0) {
        try {
            window.sessionStorage.removeItem(key);
            volatile.delete(key);
            cache.delete(key);
        } catch {
            volatile.set(key, { ids: [], persistent: false });
        }

        notify();

        return;
    }

    try {
        window.sessionStorage.setItem(key, JSON.stringify({ v: 1, ids }));
        volatile.delete(key);
        cache.delete(key);
    } catch {
        volatile.set(key, { ids, persistent: false });
    }

    notify();
}

function subscribe(onChange: () => void): () => void {
    window.addEventListener(CHANGE_EVENT, onChange);

    return () => window.removeEventListener(CHANGE_EVENT, onChange);
}

/** Buang keranjang tenant/pengguna lain (mis. setelah ganti tenant). */
function purgeForeignCarts(ownKey: string): void {
    for (const key of volatile.keys()) {
        if (key !== ownKey) {
            volatile.delete(key);
        }
    }

    try {
        const storage = window.sessionStorage;

        for (let index = storage.length - 1; index >= 0; index--) {
            const key = storage.key(index);

            if (key !== null && key.startsWith(KEY_PREFIX) && key !== ownKey) {
                storage.removeItem(key);
                cache.delete(key);
            }
        }
    } catch {
        // Storage tidak tersedia: tidak ada yang perlu dibuang.
    }
}

/** Kosongkan semua keranjang di tab ini; dipanggil saat Keluar. */
export function clearAllMoveCarts(): void {
    if (typeof window === 'undefined') {
        return;
    }

    volatile.clear();
    cache.clear();

    try {
        const storage = window.sessionStorage;

        for (let index = storage.length - 1; index >= 0; index--) {
            const key = storage.key(index);

            if (key !== null && key.startsWith(KEY_PREFIX)) {
                storage.removeItem(key);
            }
        }
    } catch {
        // Storage tidak tersedia: memori sudah dikosongkan.
    }

    notify();
}

export type MoveCart = {
    ids: string[];
    count: number;
    max: number;
    has: (id: string) => boolean;
    add: (ids: string[]) => AddResult;
    remove: (ids: string[]) => void;
    clear: () => void;
    /** false bila storage tidak dapat dipakai: keranjang hanya hidup selama halaman tidak dimuat ulang. */
    persistent: boolean;
};

export function useMoveCart(): MoveCart {
    const { auth } = usePage().props;
    const key = cartKey(auth.active_tenant?.id ?? null, auth.user?.id ?? null);

    const snapshot = useSyncExternalStore(
        subscribe,
        () => read(key),
        () => EMPTY,
    );

    useEffect(() => {
        purgeForeignCarts(key);
    }, [key]);

    const ids = snapshot.ids;
    const idSet = useMemo(() => new Set(ids), [ids]);

    const has = useCallback((id: string) => idSet.has(id), [idSet]);

    const add = useCallback(
        (incoming: string[]): AddResult => {
            const current = read(key).ids;
            const next = [...current];
            const known = new Set(current);
            const result: AddResult = { added: 0, alreadyIn: 0, overflow: 0 };

            for (const raw of incoming) {
                const id = typeof raw === 'string' ? raw.toLowerCase() : '';

                if (!UUID_PATTERN.test(id)) {
                    continue;
                }

                if (known.has(id)) {
                    result.alreadyIn++;
                } else if (next.length >= MOVE_CART_MAX) {
                    result.overflow++;
                } else {
                    next.push(id);
                    known.add(id);
                    result.added++;
                }
            }

            if (result.added > 0) {
                write(key, next);
            }

            return result;
        },
        [key],
    );

    const remove = useCallback(
        (removed: string[]) => {
            const drop = new Set(removed);
            const current = read(key).ids;
            const next = current.filter((id) => !drop.has(id));

            if (next.length !== current.length) {
                write(key, next);
            }
        },
        [key],
    );

    const clear = useCallback(() => write(key, []), [key]);

    return {
        ids,
        count: ids.length,
        max: MOVE_CART_MAX,
        has,
        add,
        remove,
        clear,
        persistent: snapshot.persistent,
    };
}
