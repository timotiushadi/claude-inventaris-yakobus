import type { ReactNode } from 'react';

type Props = {
    children: ReactNode;
};

/**
 * Pita warning tenant-wide (periode audit berjalan, perpindahan Tertahan) --
 * UI Blueprint SCR-B01 ST-P1. Tidak digating role (keputusan eksplisit user,
 * checkpoint 2.11) -- lihat PHPDoc `DashboardController`.
 *
 * `bg-accent-100`/`text-accent-800` — satu-satunya pasangan token yang
 * dipakai untuk pita warning di seluruh sistem (`FOUNDATION.md`), bukan
 * warna baru di luar ramp fondasi.
 */
export function WarningBanner({ children }: Props) {
    return (
        <div className="bg-accent-100 text-accent-800 flex w-full items-center justify-between gap-3 px-4 py-3 text-sm">
            {children}
        </div>
    );
}
