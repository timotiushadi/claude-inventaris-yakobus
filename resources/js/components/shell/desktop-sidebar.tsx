import { Link, usePage } from '@inertiajs/react';
import { ChevronDown, ChevronRight } from 'lucide-react';
import { useState } from 'react';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useTranslation } from '@/lib/translations';
import type { MenuItem, SubMenuItem } from '@/types/ui';

const itemClass = (active: boolean) =>
    active
        ? 'bg-accent text-foreground font-semibold'
        : 'text-foreground hover:bg-background font-normal';

/**
 * Menu samping desktop (UI Blueprint §4.1) -- daftar `shell.menu` yang
 * dikirim server sudah tersaring kapabilitas (K-04/N-01) dan rute terdaftar
 * (N-06, `MenuBuilder`); komponen ini hanya merender, tidak menyaring apa
 * pun sendiri.
 */
export function DesktopSidebar() {
    const { shell } = usePage().props;
    const t = useTranslation();

    return (
        <nav
            aria-label={t('shell.menu_drawer_title')}
            className="bg-surface border-divider flex h-full w-[240px] shrink-0 flex-col overflow-y-auto border-r-[1.5px] py-4"
        >
            {shell?.menu.map((item) =>
                item.children && item.children.length > 0 ? (
                    <MenuGroup
                        key={item.key}
                        item={item}
                        subItems={item.children}
                    />
                ) : (
                    <MenuLink key={item.key} item={item} />
                ),
            )}
        </nav>
    );
}

function MenuLink({ item }: { item: MenuItem }) {
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const t = useTranslation();

    return (
        <Link
            href={item.href}
            className={`py-2.5 pr-3 pl-6 text-[13px] ${itemClass(isCurrentOrParentUrl(item.href))}`}
        >
            {t(`shell.menu.${item.key}`)}
        </Link>
    );
}

/**
 * Grup beranak (checkpoint 3.1, keputusan navigasi pemilik proyek): klik
 * tulisan grup membuka halaman pintu masuknya, klik panah membuka/melipat
 * anak menu. Terbuka sendiri bila layar yang sedang dibuka ada di dalamnya.
 */
function MenuGroup({
    item,
    subItems,
}: {
    item: MenuItem;
    subItems: SubMenuItem[];
}) {
    const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();
    const t = useTranslation();
    const label = t(`shell.menu.${item.key}`);
    const insideGroup = isCurrentOrParentUrl(item.href);
    const [open, setOpen] = useState(insideGroup);
    const listId = `submenu-${item.key}`;

    return (
        <div className="flex flex-col">
            <div
                className={`flex items-center pr-3 pl-3 ${itemClass(isCurrentUrl(item.href))}`}
            >
                <button
                    type="button"
                    aria-expanded={open}
                    aria-controls={listId}
                    aria-label={t('shell.submenu_toggle', { label })}
                    onClick={() => setOpen((value) => !value)}
                    className="text-foreground hover:bg-ink/[0.07] flex size-6 shrink-0 items-center justify-center"
                >
                    {open ? (
                        <ChevronDown className="size-3.5" />
                    ) : (
                        <ChevronRight className="size-3.5" />
                    )}
                </button>
                <Link
                    href={item.href}
                    className={`flex-1 py-2.5 pl-1 text-[13px] ${insideGroup ? 'font-semibold' : 'font-normal'}`}
                >
                    {label}
                </Link>
            </div>

            {open && (
                <div id={listId} className="flex flex-col">
                    {subItems.map((child) => (
                        <Link
                            key={child.key}
                            href={child.href}
                            className={`py-2 pr-3 pl-10 text-[13px] ${itemClass(isCurrentOrParentUrl(child.href))}`}
                        >
                            {t(child.label_key)}
                        </Link>
                    ))}
                </div>
            )}
        </div>
    );
}
