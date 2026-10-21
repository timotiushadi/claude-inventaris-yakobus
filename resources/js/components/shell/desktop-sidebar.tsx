import { MenuTree } from '@/components/shell/menu-tree';
import { useTranslation } from '@/lib/translations';

/**
 * Menu samping desktop (UI Blueprint §4.1) -- isinya `MenuTree` (bersama
 * drawer ponsel); `shell.menu` sudah tersaring di server (`MenuBuilder`).
 */
export function DesktopSidebar() {
    const t = useTranslation();

    return (
        <nav
            aria-label={t('shell.menu_drawer_title')}
            className="bg-surface border-divider flex h-full w-[240px] shrink-0 flex-col overflow-y-auto border-r-[1.5px] py-4"
        >
            <MenuTree density="desktop" />
        </nav>
    );
}
