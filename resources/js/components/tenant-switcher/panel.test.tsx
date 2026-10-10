import { act, render } from '@testing-library/react';
import type { ReactNode } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { clearAllMoveCarts } from '@/hooks/use-move-cart';
import { TenantSwitcherPanel } from './panel';

const form = vi.hoisted(() => ({
    onSuccess: null as null | (() => void),
}));

vi.mock('@inertiajs/react', () => ({
    Form: ({
        children,
        onSuccess,
    }: {
        children: (state: { processing: boolean }) => ReactNode;
        onSuccess?: () => void;
    }) => {
        form.onSuccess = onSuccess ?? null;

        return <form>{children({ processing: false })}</form>;
    },
}));

vi.mock('@/routes/tenant/selection', () => ({
    store: { form: () => ({ action: '/tenant', method: 'post' }) },
}));

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string) => key,
}));

const CART_KEY = 'inventaris.move-cart.v1:sy:7';

beforeEach(() => {
    clearAllMoveCarts();
    window.sessionStorage.clear();
});

describe('TenantSwitcherPanel', () => {
    it('discards the move cart once the tenant switch succeeded', () => {
        window.sessionStorage.setItem(
            CART_KEY,
            JSON.stringify({
                v: 1,
                ids: ['00000000-0000-4000-8000-000000000001'],
            }),
        );
        const onOpenChange = vi.fn();

        render(
            <TenantSwitcherPanel
                open
                onOpenChange={onOpenChange}
                activeTenant={
                    { id: 'sy', code: 'SY', name: 'Paroki SY' } as never
                }
                tenants={[]}
            />,
        );

        expect(window.sessionStorage.getItem(CART_KEY)).not.toBeNull();
        expect(form.onSuccess).not.toBeNull();

        act(() => form.onSuccess?.());

        expect(window.sessionStorage.getItem(CART_KEY)).toBeNull();
        expect(onOpenChange).toHaveBeenCalledWith(false);
    });
});
