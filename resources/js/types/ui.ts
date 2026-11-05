import type { ReactNode } from 'react';
import type { BreadcrumbItem } from '@/types/navigation';

export type AppLayoutProps = {
    children: ReactNode;
    breadcrumbs?: BreadcrumbItem[];
};

/**
 * Satu simpul menu App Shell (UI Blueprint §3, checkpoint 2.9) --
 * `MenuBuilder::build()` di server. `key` dipetakan ke label lewat
 * `shell.menu.{key}` (ADR-0010); komponen tidak menerima label jadi supaya
 * teks tetap satu sumber.
 */
export type MenuItem = {
    key: string;
    href: string;
    /**
     * Anak menu (checkpoint 3.1): Aset, Pemindahan, dan Master Data. Dirender
     * `MenuTree` -- menu samping desktop dan drawer ponsel (bercabang sama,
     * keputusan pemilik 19 Oktober 2026); `href` grup = halaman pintu masuk.
     */
    children?: SubMenuItem[];
};

/** `label_key` = kunci teks lengkap di lang/id/ui.php, mis. `master_data.entries.units`. */
export type SubMenuItem = {
    key: string;
    href: string;
    label_key: string;
};

/** `shell` dikirim `HandleInertiaRequests` begitu tenant aktif ada. */
export type Shell = {
    menu: MenuItem[];
};

/** Satu tur pengenalan yang boleh dimulai di layar ini (`help.intro`, ADR-0014). */
export type HelpTour = {
    id: string;
    title: string;
};

/** `help` HANYA ada bila layar ini punya tur untuk pengguna; kunci tidak ada = tombol Bantuan tidak dirender. */
export type Help = {
    intro: HelpTour[];
};

export type FlashToast = {
    type: 'success' | 'info' | 'warning' | 'error';
    message: string;
};

export type AuthLayoutProps = {
    children?: ReactNode;
    name?: string;
    title?: string;
    description?: string;
};

/**
 * Kantong teks antarmuka yang dikirim HandleInertiaRequests dari lang/id/ui.php.
 * Bersarang sedalam berkas PHP-nya, jadi bentuknya rekursif (ADR-0010).
 */
export type Translations = {
    [key: string]: string | Translations;
};
