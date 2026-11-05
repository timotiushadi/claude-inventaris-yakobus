import { act } from '@testing-library/react';
import { vi } from 'vitest';

type Options = {
    /** Di bawah 1024px (`useIsMobileShell`). */
    mobile?: boolean;
    /** `prefers-reduced-motion: reduce`. */
    reducedMotion?: boolean;
};

/**
 * `window.matchMedia` tiruan (jsdom tidak punya) yang menjawab dua kueri:
 * kerangka ponsel (`max-width: 1023.98px`) dan `prefers-reduced-motion`.
 * `setMobile()` mengubah jawaban dan memanggil pendengar `change`, seperti
 * mengubah ukuran jendela melewati 1024px. Panggil `uninstall()` di afterEach.
 */
export function installMatchMedia(options: Options = {}) {
    const state = {
        mobile: options.mobile ?? false,
        reduced: options.reducedMotion ?? false,
    };
    const listeners = new Set<() => void>();

    const impl = (query: string) => ({
        get matches() {
            if (query.includes('prefers-reduced-motion')) {
                return state.reduced;
            }

            return query.includes('max-width: 1023') ? state.mobile : false;
        },
        media: query,
        addEventListener: (_type: string, callback: () => void) => {
            listeners.add(callback);
        },
        removeEventListener: (_type: string, callback: () => void) => {
            listeners.delete(callback);
        },
    });

    Object.defineProperty(window, 'matchMedia', {
        configurable: true,
        writable: true,
        value: vi.fn(impl),
    });

    return {
        setMobile(mobile: boolean) {
            state.mobile = mobile;
            act(() => {
                listeners.forEach((callback) => callback());
            });
        },
        uninstall() {
            Reflect.deleteProperty(window, 'matchMedia');
        },
    };
}
