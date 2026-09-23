import { Link, usePage } from '@inertiajs/react';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useTranslation } from '@/lib/translations';

/**
 * Menu samping desktop (UI Blueprint §4.1) -- daftar `shell.menu` yang
 * dikirim server sudah tersaring kapabilitas (K-04/N-01) dan rute terdaftar
 * (N-06, `MenuBuilder`); komponen ini hanya merender, tidak menyaring apa
 * pun sendiri.
 */
export function DesktopSidebar() {
    const { shell } = usePage().props;
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const t = useTranslation();

    return (
        <nav
            aria-label={t('shell.menu_drawer_title')}
            className="bg-surface border-divider flex h-full w-[240px] shrink-0 flex-col overflow-y-auto border-r-[1.5px] py-4"
        >
            {shell?.menu.map((item) => {
                const active = isCurrentOrParentUrl(item.href);

                return (
                    <Link
                        key={item.key}
                        href={item.href}
                        className={`py-2.5 pr-3 pl-6 text-[13px] ${
                            active
                                ? 'bg-accent text-foreground font-semibold'
                                : 'text-foreground hover:bg-background font-normal'
                        }`}
                    >
                        {t(`shell.menu.${item.key}`)}
                    </Link>
                );
            })}
        </nav>
    );
}
