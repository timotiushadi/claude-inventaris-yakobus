import { act, renderHook } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { useIsMobileShell } from './use-mobile-shell';

afterEach(() => {
    vi.stubGlobal('matchMedia', undefined);
});

describe('useIsMobileShell', () => {
    it('tanpa matchMedia dianggap desktop', () => {
        vi.stubGlobal('matchMedia', undefined);

        expect(renderHook(() => useIsMobileShell()).result.current).toBe(false);
    });

    it('membaca query shell (lg) pada render pertama dan mengikuti perubahan', () => {
        const listeners = new Set<() => void>();
        const state = { matches: true };
        const queries: string[] = [];

        vi.stubGlobal('matchMedia', (query: string) => {
            queries.push(query);

            return {
                get matches() {
                    return state.matches;
                },
                media: query,
                addEventListener: (_: string, cb: () => void) =>
                    listeners.add(cb),
                removeEventListener: (_: string, cb: () => void) =>
                    listeners.delete(cb),
            };
        });

        const { result } = renderHook(() => useIsMobileShell());

        // Render pertama sudah benar (tanpa kedipan cabang salah).
        expect(result.current).toBe(true);
        expect(queries[0]).toContain('1023');

        act(() => {
            state.matches = false;
            listeners.forEach((cb) => cb());
        });

        expect(result.current).toBe(false);
    });
});
