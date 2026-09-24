import { usePage } from '@inertiajs/react';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { UserMenuContent } from '@/components/user-menu-content';
import { useInitials } from '@/hooks/use-initials';

/**
 * Menu profil bilah atas (UI Blueprint §4.1 kanan / §4.2 lewat drawer) --
 * checkpoint 2.9. Menggantikan `NavUser` starter-kit yang terikat konteks
 * `SidebarProvider`; App Shell sendiri tidak lagi memakai sidebar shadcn
 * (lihat catatan di `app-sidebar-layout.tsx`).
 */
export function ProfileMenu() {
    const { auth } = usePage().props;
    const getInitials = useInitials();

    if (!auth.user) {
        return null;
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <button
                    type="button"
                    data-test="profile-menu-trigger"
                    className="focus-visible:ring-accent flex items-center gap-2 rounded-full hover:opacity-80 focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:outline-none"
                >
                    <Avatar className="size-7">
                        <AvatarImage
                            src={auth.user.avatar}
                            alt={auth.user.name}
                        />
                        <AvatarFallback className="text-xs">
                            {getInitials(auth.user.name)}
                        </AvatarFallback>
                    </Avatar>
                    <span className="text-table hidden sm:inline">
                        {auth.user.name}
                    </span>
                </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent className="w-56" align="end">
                <UserMenuContent user={auth.user} />
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
