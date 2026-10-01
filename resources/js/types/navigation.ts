import type { InertiaLinkProps } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';

/**
 * Satu butir remah roti. Judulnya boleh teks jadi (`title`, halaman lama) atau
 * kunci teks (`titleKey`, mis. `asset_breadcrumb.list`) yang diterjemahkan oleh
 * komponen Breadcrumbs lewat useTranslation() (ADR-0010). Objek `Page.layout`
 * statis tidak dapat memanggil hook, jadi halaman memberi kunci, bukan teks.
 */
export type BreadcrumbItem = {
    href: NonNullable<InertiaLinkProps['href']>;
} & ({ title: string; titleKey?: never } | { titleKey: string; title?: never });

export type NavItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon | null;
    isActive?: boolean;
};
