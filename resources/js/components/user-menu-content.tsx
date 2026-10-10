import { Link, router } from '@inertiajs/react';
import { KeyRound, LogOut, UserRound } from 'lucide-react';
import {
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import { UserInfo } from '@/components/user-info';
import { useMobileNavigation } from '@/hooks/use-mobile-navigation';
import { clearAllMoveCarts } from '@/hooks/use-move-cart';
import { useTranslation } from '@/lib/translations';
import { logout } from '@/routes';
import { edit } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type { User } from '@/types';

type Props = {
    user: User;
};

/**
 * Menu profil bilah atas (UI Blueprint §4.1/§4.2, `ui.shell.profile_menu.*`)
 * -- tiga jalan: Profil (SCR-A04), Ubah Kata Sandi (SCR-A05), Keluar. Dulu
 * cuma satu tautan "Settings" bawaan starter-kit; App Shell (checkpoint 2.9)
 * melengkapinya sesuai spesifikasi.
 */
export function UserMenuContent({ user }: Props) {
    const t = useTranslation();
    const cleanup = useMobileNavigation();

    const handleLogout = () => {
        cleanup();
        clearAllMoveCarts();
        router.flushAll();
    };

    return (
        <>
            <DropdownMenuLabel className="p-0 font-normal">
                <div className="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
                    <UserInfo user={user} showEmail={true} />
                </div>
            </DropdownMenuLabel>
            <DropdownMenuSeparator />
            <DropdownMenuGroup>
                <DropdownMenuItem asChild>
                    <Link
                        className="block w-full cursor-pointer"
                        href={edit()}
                        prefetch
                        onClick={cleanup}
                    >
                        <UserRound className="mr-2" />
                        {t('shell.profile_menu.profile')}
                    </Link>
                </DropdownMenuItem>
                <DropdownMenuItem asChild>
                    <Link
                        className="block w-full cursor-pointer"
                        href={editSecurity()}
                        prefetch
                        onClick={cleanup}
                    >
                        <KeyRound className="mr-2" />
                        {t('shell.profile_menu.change_password')}
                    </Link>
                </DropdownMenuItem>
            </DropdownMenuGroup>
            <DropdownMenuSeparator />
            <DropdownMenuItem asChild>
                <Link
                    className="block w-full cursor-pointer"
                    href={logout()}
                    as="button"
                    onClick={handleLogout}
                    data-test="logout-button"
                >
                    <LogOut className="mr-2" />
                    {t('shell.profile_menu.logout')}
                </Link>
            </DropdownMenuItem>
        </>
    );
}
