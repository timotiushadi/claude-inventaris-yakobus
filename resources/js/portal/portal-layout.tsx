import type { PropsWithChildren } from 'react';

/**
 * Kerangka tunggal Portal Vendor (ADR-0013 butir 12): kolom sempit untuk ponsel, tanpa menu,
 * indikator tenant, pencarian, atau tombol Bantuan. Di bawah `sm` kartu tanpa pinggiran, bayangan, dan
 * bantalan luar (DA-6.8c-8): lebar 360 px dipakai penuh, tanpa gulir mendatar.
 */
export default function PortalLayout({ children }: PropsWithChildren) {
    return (
        <main className="bg-background sm:bg-surface flex min-h-dvh items-start justify-center sm:items-center sm:p-4">
            <div className="bg-background sm:border-divider flex w-full max-w-md min-w-0 flex-col gap-4 px-4 py-6 sm:border sm:px-6 sm:py-8 sm:shadow-md">
                {children}
            </div>
        </main>
    );
}
