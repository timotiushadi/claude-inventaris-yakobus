import { Link, usePage } from '@inertiajs/react';
import {
    Bell,
    LayoutGrid,
    ListChecks,
    Menu,
    Package,
    ScanLine,
} from 'lucide-react';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useTranslation } from '@/lib/translations';
import type { MenuItem } from '@/types';

type Props = {
    onOpenMenu: () => void;
};

function findItem(menu: MenuItem[] | undefined, key: string) {
    return menu?.find((item) => item.key === key);
}

/**
 * Navigasi bawah mobile, 5 slot (UI Blueprint §4.2): Dashboard · Aset · SCAN
 * · slot keempat · Lainnya. SCAN belum punya kamera sungguhan (Grup D belum
 * dibangun) -- tombolnya baru tampil begitu `shell.menu` memuat `scan`
 * (rute `scan.index` terdaftar, N-06), sama seperti slot Aset dan slot
 * keempat. Slot keempat memilih Tugas Saya atau Notifikasi berdasarkan mana
 * yang benar-benar ada di `shell.menu` (H-11/U-25), bukan nama role --
 * MenuBuilder sendiri yang sudah menjawab kapabilitasnya.
 */
export function MobileBottomNav({ onOpenMenu }: Props) {
    const { shell } = usePage().props;
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const t = useTranslation();

    const dashboardItem = findItem(shell?.menu, 'dashboard');
    const assetItem = findItem(shell?.menu, 'asset');
    const scanItem = findItem(shell?.menu, 'scan');
    const taskItem = findItem(shell?.menu, 'task');
    const notificationItem = findItem(shell?.menu, 'notification');
    const fourthItem = taskItem ?? notificationItem;
    const fourthIcon = taskItem ? ListChecks : Bell;
    const fourthKey = taskItem ? 'task' : 'notification';

    return (
        <nav className="bg-background border-divider fixed inset-x-0 bottom-0 flex h-[62px] items-stretch justify-between border-t-[1.5px] px-3">
            <NavSlot
                item={dashboardItem}
                icon={LayoutGrid}
                label={t('shell.bottom_nav.dashboard')}
                active={
                    !!dashboardItem && isCurrentOrParentUrl(dashboardItem.href)
                }
            />
            <NavSlot
                item={assetItem}
                icon={Package}
                label={t('shell.bottom_nav.asset')}
                active={!!assetItem && isCurrentOrParentUrl(assetItem.href)}
            />

            {scanItem && (
                <Link
                    href={scanItem.href}
                    className="bg-accent text-background focus-visible:ring-accent -mt-4 flex size-12 items-center justify-center self-center rounded-full hover:opacity-80 focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:outline-none"
                >
                    <ScanLine className="size-6" />
                </Link>
            )}

            <NavSlot
                item={fourthItem}
                icon={fourthIcon}
                label={t(`shell.bottom_nav.${fourthKey}`)}
                active={!!fourthItem && isCurrentOrParentUrl(fourthItem.href)}
            />

            <button
                type="button"
                onClick={onOpenMenu}
                className="hover:bg-ink/[0.07] flex flex-1 flex-col items-center justify-center gap-0.5"
            >
                <Menu className="text-foreground/60 size-[22px]" />
                <span className="text-foreground/60 text-[10px]">
                    {t('shell.bottom_nav.more')}
                </span>
            </button>
        </nav>
    );
}

function NavSlot({
    item,
    icon: Icon,
    label,
    active,
}: {
    item?: MenuItem;
    icon: typeof LayoutGrid;
    label: string;
    active: boolean;
}) {
    if (!item) {
        return <div className="flex-1" />;
    }

    return (
        <Link
            href={item.href}
            className="hover:bg-ink/[0.07] flex flex-1 flex-col items-center justify-center gap-0.5"
        >
            <Icon
                className={`size-[22px] ${active ? 'text-accent' : 'text-foreground/60'}`}
            />
            <span
                className={`text-[10px] ${active ? 'text-foreground font-semibold' : 'text-foreground/60'}`}
            >
                {label}
            </span>
        </Link>
    );
}
