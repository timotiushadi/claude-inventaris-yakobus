import { useTranslation } from '@/lib/translations';

/**
 * Placeholder animasi selagi deferred prop satu blok belum tiba (Inertia v3
 * mewajibkan empty state berdenyut/animasi untuk deferred props). Satu per
 * blok, bukan satu untuk seluruh dashboard (ST-P1).
 */
export function BlockSkeleton() {
    const t = useTranslation();

    return (
        <div
            className="bg-surface border-divider flex h-full flex-col gap-3 border p-4"
            aria-busy="true"
        >
            <div className="bg-divider/40 h-4 w-2/5 animate-pulse" />
            <div className="flex flex-col gap-2">
                <div className="bg-divider/25 h-3 w-full animate-pulse" />
                <div className="bg-divider/25 h-3 w-4/5 animate-pulse" />
            </div>
            <span className="sr-only">{t('dashboard.blocks.loading')}</span>
        </div>
    );
}
