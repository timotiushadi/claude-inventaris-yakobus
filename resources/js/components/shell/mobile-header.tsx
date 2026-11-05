import { Menu } from 'lucide-react';
import { HelpButton } from '@/components/help/help-button';
import { TenantSwitcherTrigger } from '@/components/tenant-switcher/trigger';
import { useTranslation } from '@/lib/translations';

type Props = {
    onOpenMenu: () => void;
};

/**
 * Header mobile (UI Blueprint §4.2; dicocokkan dengan Figma `Kerangka
 * Ponsel — dasar`, node 34:74): tombol menu · Indikator Tenant Aktif · tombol
 * Bantuan di kanan (hanya di layar yang punya tur, ADR-0014).
 * Tidak ada slot profil di sini -- beda dengan bilah atas desktop --
 * Figma memang tidak menaruhnya di header mobile. Profil/Ubah Kata
 * Sandi/Keluar karena itu ada di drawer "Menu Lainnya" (`MobileMenuDrawer`),
 * bukan di sini (klarifikasi pemilik proyek 23 September 2026 setelah
 * membandingkan implementasi awal dengan Figma).
 *
 * Pencarian dan lonceng notifikasi disembunyikan sementara, alasan sama
 * dengan `DesktopTopBar`.
 */
export function MobileHeader({ onOpenMenu }: Props) {
    const t = useTranslation();

    return (
        <header className="bg-background border-divider flex h-14 shrink-0 items-center gap-3 border-b-[1.5px] px-3">
            <button
                type="button"
                onClick={onOpenMenu}
                aria-label={t('shell.menu_drawer_title')}
                className="focus-visible:ring-accent hover:bg-ink/[0.07] flex size-9 items-center justify-center focus-visible:ring-2 focus-visible:outline-none"
            >
                <Menu className="size-5" />
            </button>

            <TenantSwitcherTrigger />

            <HelpButton className="ml-auto" />
        </header>
    );
}
