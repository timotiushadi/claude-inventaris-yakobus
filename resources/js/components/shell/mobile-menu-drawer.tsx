import { Link, router, usePage } from '@inertiajs/react';
import { KeyRound, LogOut, UserRound } from 'lucide-react';
import {
    Sheet,
    SheetContent,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useMobileNavigation } from '@/hooks/use-mobile-navigation';
import { clearAllMoveCarts } from '@/hooks/use-move-cart';
import { useTranslation } from '@/lib/translations';
import { logout } from '@/routes';
import { edit } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
};

/**
 * Drawer "Menu Lainnya" mobile (UI Blueprint §4.2) -- bagian atas daftar
 * `shell.menu` yang sama dengan menu samping desktop, sudah tersaring
 * kapabilitas dan rute terdaftar (N-06) di server (`MenuBuilder`). Dibuka
 * dari tombol ☰ di header maupun slot "Lainnya" di navigasi bawah -- satu
 * drawer, dua pemicu.
 *
 * Bagian bawah (Profil/Ubah Kata Sandi/Keluar) menggantikan menu profil
 * bilah atas desktop (`UserMenuContent`) -- header mobile Figma (`Kerangka
 * Ponsel — dasar`, node 34:74) tidak punya slot profil sama sekali, jadi
 * satu-satunya jalan ke SCR-A04/A05/keluar di mobile ada di sini
 * (klarifikasi pemilik proyek 23 September 2026).
 */
export function MobileMenuDrawer({ open, onOpenChange }: Props) {
    const { shell, auth } = usePage().props;
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const t = useTranslation();
    const cleanup = useMobileNavigation();

    const handleLogout = () => {
        onOpenChange(false);
        cleanup();
        clearAllMoveCarts();
        router.flushAll();
    };

    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent
                side="left"
                className="bg-surface flex w-64 flex-col p-0"
            >
                <SheetHeader className="border-divider border-b-[1.5px] px-4 py-3 text-left">
                    <SheetTitle className="text-[13px] font-semibold">
                        {t('shell.menu_drawer_title')}
                    </SheetTitle>
                </SheetHeader>

                <nav className="flex-1 overflow-y-auto py-2">
                    {shell?.menu.map((item) => {
                        const active = isCurrentOrParentUrl(item.href);

                        return (
                            <Link
                                key={item.key}
                                href={item.href}
                                onClick={() => onOpenChange(false)}
                                className={`block px-4 py-2.5 text-[13px] ${
                                    active
                                        ? 'bg-accent text-foreground font-semibold'
                                        : 'text-foreground hover:bg-ink/[0.07] font-normal'
                                }`}
                            >
                                {t(`shell.menu.${item.key}`)}
                            </Link>
                        );
                    })}
                </nav>

                {auth.user && (
                    <nav className="border-divider flex flex-col border-t-[1.5px] py-2">
                        <Link
                            href={edit()}
                            prefetch
                            onClick={() => onOpenChange(false)}
                            className="text-foreground hover:bg-ink/[0.07] flex items-center gap-2 px-4 py-2.5 text-[13px] font-normal"
                        >
                            <UserRound className="size-4" />
                            {t('shell.profile_menu.profile')}
                        </Link>
                        <Link
                            href={editSecurity()}
                            prefetch
                            onClick={() => onOpenChange(false)}
                            className="text-foreground hover:bg-ink/[0.07] flex items-center gap-2 px-4 py-2.5 text-[13px] font-normal"
                        >
                            <KeyRound className="size-4" />
                            {t('shell.profile_menu.change_password')}
                        </Link>
                        <Link
                            href={logout()}
                            as="button"
                            onClick={handleLogout}
                            data-test="logout-button"
                            className="text-foreground hover:bg-ink/[0.07] flex w-full items-center gap-2 px-4 py-2.5 text-left text-[13px] font-normal"
                        >
                            <LogOut className="size-4" />
                            {t('shell.profile_menu.logout')}
                        </Link>
                    </nav>
                )}
            </SheetContent>
        </Sheet>
    );
}
