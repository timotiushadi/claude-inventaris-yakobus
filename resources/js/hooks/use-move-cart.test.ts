import { act, renderHook } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { clearAllMoveCarts, useMoveCart } from './use-move-cart';

const shared = vi.hoisted(() => ({
    auth: {
        user: { id: 7 },
        active_tenant: { id: 'tenant-sy' },
    } as {
        user: { id: number } | null;
        active_tenant: { id: string } | null;
    },
}));

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ props: { auth: shared.auth } }),
}));

const KEY = 'inventaris.move-cart.v1:tenant-sy:7';

/** UUID huruf kecil yang sah, berbeda per nomor. */
const uuid = (n: number) =>
    `00000000-0000-4000-8000-${String(n).padStart(12, '0')}`;

beforeEach(() => {
    shared.auth = { user: { id: 7 }, active_tenant: { id: 'tenant-sy' } };
    clearAllMoveCarts();
    window.sessionStorage.clear();
});

describe('useMoveCart', () => {
    it('adds ids, persists them, and reports persistent', () => {
        const { result } = renderHook(() => useMoveCart());

        let outcome = { added: 0, alreadyIn: 0, overflow: 0 };
        act(() => {
            outcome = result.current.add([uuid(1), uuid(2)]);
        });

        expect(outcome).toEqual({ added: 2, alreadyIn: 0, overflow: 0 });
        expect(result.current.ids).toEqual([uuid(1), uuid(2)]);
        expect(result.current.count).toBe(2);
        expect(result.current.has(uuid(1))).toBe(true);
        expect(result.current.has(uuid(9))).toBe(false);
        expect(result.current.max).toBe(100);
        expect(result.current.persistent).toBe(true);
        expect(JSON.parse(window.sessionStorage.getItem(KEY) ?? '')).toEqual({
            v: 1,
            ids: [uuid(1), uuid(2)],
        });
    });

    it('drops duplicates and counts them as already in the cart', () => {
        const { result } = renderHook(() => useMoveCart());

        act(() => {
            result.current.add([uuid(1)]);
        });

        let outcome = { added: 0, alreadyIn: 0, overflow: 0 };
        act(() => {
            outcome = result.current.add([uuid(1), uuid(2), uuid(2)]);
        });

        expect(outcome).toEqual({ added: 1, alreadyIn: 2, overflow: 0 });
        expect(result.current.ids).toEqual([uuid(1), uuid(2)]);
    });

    it('stops at 100 and reports the overflow', () => {
        const { result } = renderHook(() => useMoveCart());
        const many = Array.from({ length: 103 }, (_, index) => uuid(index + 1));

        let outcome = { added: 0, alreadyIn: 0, overflow: 0 };
        act(() => {
            outcome = result.current.add(many);
        });

        expect(outcome).toEqual({ added: 100, alreadyIn: 0, overflow: 3 });
        expect(result.current.count).toBe(100);

        act(() => {
            outcome = result.current.add([uuid(200)]);
        });

        expect(outcome).toEqual({ added: 0, alreadyIn: 0, overflow: 1 });
    });

    it('ignores values that are not lowercase uuids', () => {
        const { result } = renderHook(() => useMoveCart());

        act(() => {
            result.current.add(['bukan-uuid', '']);
        });

        expect(result.current.ids).toEqual([]);
    });

    it('removes ids and clears the cart', () => {
        const { result } = renderHook(() => useMoveCart());

        act(() => {
            result.current.add([uuid(1), uuid(2), uuid(3)]);
        });
        act(() => {
            result.current.remove([uuid(2)]);
        });

        expect(result.current.ids).toEqual([uuid(1), uuid(3)]);

        act(() => {
            result.current.clear();
        });

        expect(result.current.ids).toEqual([]);
        expect(window.sessionStorage.getItem(KEY)).toBeNull();
    });

    it('syncs two hook instances in the same tab', () => {
        const first = renderHook(() => useMoveCart());
        const second = renderHook(() => useMoveCart());

        act(() => {
            first.result.current.add([uuid(1)]);
        });

        expect(second.result.current.ids).toEqual([uuid(1)]);
    });

    it('reads a stored cart and sanitises corrupt contents', () => {
        window.sessionStorage.setItem(
            KEY,
            JSON.stringify({
                v: 1,
                ids: [
                    uuid(1),
                    uuid(1),
                    'rusak',
                    42,
                    'AAAAAAAA-AAAA-4AAA-8AAA-AAAAAAAAAAAA',
                ],
            }),
        );

        const { result } = renderHook(() => useMoveCart());

        expect(result.current.ids).toEqual([uuid(1)]);
    });

    it.each([
        ['bukan JSON', '{rusak'],
        ['versi lain', JSON.stringify({ v: 2, ids: [uuid(1)] })],
        ['ids bukan array', JSON.stringify({ v: 1, ids: 'x' })],
    ])('treats %s as an empty cart', (_name, raw) => {
        window.sessionStorage.setItem(KEY, raw);

        const { result } = renderHook(() => useMoveCart());

        expect(result.current.ids).toEqual([]);
    });

    it('truncates stored carts longer than 100', () => {
        window.sessionStorage.setItem(
            KEY,
            JSON.stringify({
                v: 1,
                ids: Array.from({ length: 120 }, (_, index) => uuid(index + 1)),
            }),
        );

        const { result } = renderHook(() => useMoveCart());

        expect(result.current.count).toBe(100);
    });

    it('keeps working in memory when setItem throws', () => {
        vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
            throw new DOMException('penuh', 'QuotaExceededError');
        });

        const { result } = renderHook(() => useMoveCart());

        act(() => {
            result.current.add([uuid(1)]);
        });

        expect(result.current.ids).toEqual([uuid(1)]);
        expect(result.current.persistent).toBe(false);
    });

    it('keeps working in memory when storage cannot be read', () => {
        vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => {
            throw new DOMException('ditolak', 'SecurityError');
        });
        vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
            throw new DOMException('ditolak', 'SecurityError');
        });

        const { result } = renderHook(() => useMoveCart());

        expect(result.current.persistent).toBe(false);

        act(() => {
            result.current.add([uuid(1)]);
        });

        expect(result.current.ids).toEqual([uuid(1)]);
    });

    it('discards carts of another tenant or user when mounted', () => {
        const other = 'inventaris.move-cart.v1:tenant-jp:7';
        const otherUser = 'inventaris.move-cart.v1:tenant-sy:8';
        const unrelated = 'bukan-keranjang';
        const payload = JSON.stringify({ v: 1, ids: [uuid(1)] });

        window.sessionStorage.setItem(other, payload);
        window.sessionStorage.setItem(otherUser, payload);
        window.sessionStorage.setItem(KEY, payload);
        window.sessionStorage.setItem(unrelated, 'x');

        const { result } = renderHook(() => useMoveCart());

        expect(window.sessionStorage.getItem(other)).toBeNull();
        expect(window.sessionStorage.getItem(otherUser)).toBeNull();
        expect(window.sessionStorage.getItem(unrelated)).toBe('x');
        expect(result.current.ids).toEqual([uuid(1)]);
    });

    it('clearAllMoveCarts empties every cart and notifies mounted hooks', () => {
        const { result } = renderHook(() => useMoveCart());

        act(() => {
            result.current.add([uuid(1)]);
        });
        act(() => {
            clearAllMoveCarts();
        });

        expect(result.current.ids).toEqual([]);
        expect(window.sessionStorage.getItem(KEY)).toBeNull();
    });
});
