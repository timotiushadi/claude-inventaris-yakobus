import type { PropsWithChildren } from 'react';

/**
 * Kerangka tunggal Portal Vendor (ADR-0013 butir 12): kolom sempit untuk ponsel, tanpa menu,
 * indikator tenant, pencarian, atau tombol Bantuan.
 */
export default function PortalLayout({ children }: PropsWithChildren) {
    return (
        <main className="bg-surface flex min-h-dvh items-center justify-center p-4">
            <div className="border-divider bg-background flex w-full max-w-md flex-col gap-4 border px-6 py-8 shadow-md">
                {children}
            </div>
        </main>
    );
}
