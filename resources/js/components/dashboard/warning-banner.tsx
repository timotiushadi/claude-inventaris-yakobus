import { TriangleAlert } from 'lucide-react';
import type { ReactNode } from 'react';

type Props = {
    children: ReactNode;
};

/**
 * Pita warning tenant-wide (periode audit berjalan, perpindahan Tertahan) --
 * UI Blueprint SCR-B01 ST-P1. Tidak digating role (keputusan eksplisit user,
 * checkpoint 2.11) -- lihat PHPDoc `DashboardController`.
 *
 * Memakai ramp peringatan (amber) `FOUNDATION.md` §1 sejak checkpoint 3.3c.
 * Sebelumnya `bg-accent-100 text-accent-800`, pasangan yang sama dengan kotak
 * Error sehingga warning tampil seperti error (S-03). Ikon dan garis tebal
 * atas-bawah menjadi pembeda selain warna.
 */
export function WarningBanner({ children }: Props) {
    return (
        <div className="border-warning-600 bg-warning-200 text-warning-800 dark:border-warning-500 dark:bg-warning-900 dark:text-warning-200 flex w-full items-center gap-2.5 border-y-2 px-4 py-3 text-sm">
            <TriangleAlert className="size-4 shrink-0" aria-hidden="true" />
            <div className="flex flex-1 items-center justify-between gap-3">
                {children}
            </div>
        </div>
    );
}
