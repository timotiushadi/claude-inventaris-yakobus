import { Link } from '@inertiajs/react';
import AppLogo from '@/components/app-logo';
import { HelpButton } from '@/components/help/help-button';
import { ProfileMenu } from '@/components/profile-menu';
import { TenantSwitcherTrigger } from '@/components/tenant-switcher/trigger';
import { dashboard } from '@/routes';

/**
 * Bilah atas desktop (UI Blueprint §4.1): logo+nama sistem (kiri, tautan ke
 * Dashboard) · Indikator Tenant Aktif (tengah) · tombol Bantuan (hanya di
 * layar yang punya tur, ADR-0014) dan menu profil (kanan).
 *
 * Pencarian global dan lonceng notifikasi SENGAJA belum dirender -- target
 * keduanya (pencarian aset Grup C, Pusat Notifikasi SCR-N03 Grup N) belum
 * dibangun, dan gerbang fase (`docs/INDEX.md`) melarang Grup C/N sebagai
 * kode sekarang. Keputusan pemilik proyek 23 September 2026: sembunyikan
 * dulu, bukan tampil nonaktif -- tambahkan begitu Grup C/N masing-masing
 * berdiri, bukan sebelumnya.
 */
export function DesktopTopBar() {
    return (
        <header className="bg-background border-divider flex h-[60px] shrink-0 items-center justify-between border-b-[1.5px] px-6">
            <Link
                href={dashboard()}
                prefetch
                className="flex items-center hover:opacity-80"
            >
                <AppLogo />
            </Link>

            <TenantSwitcherTrigger />

            <div className="flex items-center gap-4">
                <HelpButton showLabel />
                <ProfileMenu />
            </div>
        </header>
    );
}
