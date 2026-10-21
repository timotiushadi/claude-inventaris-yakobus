import { Link, usePage } from '@inertiajs/react';
import { ChevronDown, ChevronRight } from 'lucide-react';
import { useState } from 'react';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useTranslation } from '@/lib/translations';
import type { MenuItem, SubMenuItem } from '@/types/ui';

/**
 * `desktop` = menu samping (UI Blueprint §4.1); `touch` = drawer ponsel
 * (§4.2, target sentuh 44px, FOUNDATION §9).
 */
export type MenuDensity = 'desktop' | 'touch';

type Props = {
    density: MenuDensity;
    /** Dipanggil setelah tautan (tulisan induk atau anak) diketuk, mis. menutup drawer. Tidak dipanggil oleh panah. */
    onNavigate?: () => void;
};

const itemClass = (active: boolean, density: MenuDensity) =>
    active
        ? 'bg-accent text-foreground font-semibold'
        : density === 'touch'
          ? 'text-foreground hover:bg-ink/[0.07] font-normal'
          : 'text-foreground hover:bg-background font-normal';

/**
 * Pohon menu bersama menu samping desktop dan drawer ponsel: daftar
 * `shell.menu` yang dikirim server sudah tersaring kapabilitas (K-04/N-01)
 * dan rute terdaftar (N-06, `MenuBuilder`); komponen ini hanya merender,
 * tidak menyaring apa pun sendiri. Grup beranak mengikuti keputusan
 * navigasi pemilik proyek (checkpoint 3.1, ditegaskan 19 Oktober 2026
 * untuk ponsel): tulisan induk membuka halaman induk, panah membuka atau
 * melipat anak.
 */
export function MenuTree({ density, onNavigate }: Props) {
    const { shell } = usePage().props;

    return (
        <>
            {shell?.menu.map((item) =>
                item.children && item.children.length > 0 ? (
                    <MenuGroup
                        key={item.key}
                        item={item}
                        subItems={item.children}
                        density={density}
                        onNavigate={onNavigate}
                    />
                ) : (
                    <MenuLink
                        key={item.key}
                        item={item}
                        density={density}
                        onNavigate={onNavigate}
                    />
                ),
            )}
        </>
    );
}

function MenuLink({ item, density, onNavigate }: { item: MenuItem } & Props) {
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const t = useTranslation();
    const layout =
        density === 'touch'
            ? 'flex min-h-11 items-center px-4 py-2.5'
            : 'py-2.5 pr-3 pl-6';

    return (
        <Link
            href={item.href}
            onClick={onNavigate}
            className={`${layout} text-[13px] ${itemClass(isCurrentOrParentUrl(item.href), density)}`}
        >
            {t(`shell.menu.${item.key}`)}
        </Link>
    );
}

function MenuGroup({
    item,
    subItems,
    density,
    onNavigate,
}: {
    item: MenuItem;
    subItems: SubMenuItem[];
} & Props) {
    const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();
    const t = useTranslation();
    const label = t(`shell.menu.${item.key}`);
    const insideGroup = isCurrentOrParentUrl(item.href);
    const [open, setOpen] = useState(insideGroup);
    const touch = density === 'touch';
    const listId = `${touch ? 'drawer-submenu' : 'submenu'}-${item.key}`;

    return (
        <div className="flex flex-col">
            <div
                className={`flex items-center ${touch ? 'pr-2 pl-1' : 'pr-3 pl-3'} ${itemClass(isCurrentUrl(item.href), density)}`}
            >
                <button
                    type="button"
                    aria-expanded={open}
                    aria-controls={listId}
                    aria-label={t('shell.submenu_toggle', { label })}
                    onClick={() => setOpen((value) => !value)}
                    className={`text-foreground hover:bg-ink/[0.07] flex shrink-0 items-center justify-center ${touch ? 'size-11' : 'size-6'}`}
                >
                    {open ? (
                        <ChevronDown className="size-3.5" />
                    ) : (
                        <ChevronRight className="size-3.5" />
                    )}
                </button>
                <Link
                    href={item.href}
                    onClick={onNavigate}
                    className={`flex-1 text-[13px] ${touch ? 'flex min-h-11 items-center py-2.5 pl-1' : 'py-2.5 pl-1'} ${insideGroup ? 'font-semibold' : 'font-normal'}`}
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
                            onClick={onNavigate}
                            className={`text-[13px] ${touch ? 'flex min-h-11 items-center py-2 pr-3 pl-10' : 'py-2 pr-3 pl-10'} ${itemClass(isCurrentOrParentUrl(child.href), density)}`}
                        >
                            {t(child.label_key)}
                        </Link>
                    ))}
                </div>
            )}
        </div>
    );
}
