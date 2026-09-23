import type { PropsWithChildren } from 'react';

/**
 * Shell khusus SCR-A02 (dan layar sejenis di masa depan seperti SCR-A06/A07
 * — pasca-login, pra-tenant). Tanpa logo, jadi tidak memakai
 * `AuthLayout`/`auth-simple-layout` yang berlogo — lihat
 * `resources/js/app.tsx` untuk pemetaan nama halaman ke layout ini.
 *
 * Catatan penyimpangan dari frame Figma (node `36:17`): frame aslinya
 * penuh-lebar edge-to-edge. Setelah dilihat langsung di browser, terlalu
 * besar/kosong — atas permintaan user, dijadikan kotak di tengah (horizontal
 * & vertikal), bukan penuh-lebar. Isi kartunya (baris tenant, tombol Masuk)
 * tetap persis mengikuti Figma.
 */
export default function TenantSelectLayout({ children }: PropsWithChildren) {
    return (
        <div className="bg-surface flex min-h-svh items-center justify-center p-6">
            <div className="border-divider bg-background flex w-full max-w-xl flex-col gap-6 border px-6 py-10 shadow-md">
                {children}
            </div>
        </div>
    );
}
