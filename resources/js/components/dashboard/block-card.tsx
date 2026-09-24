import type { ReactNode } from 'react';
import { useTranslation } from '@/lib/translations';
import { OptionalLink } from './optional-link';

type Props = {
    title: string;
    detailHref?: string | null;
    children: ReactNode;
};

/**
 * Bingkai kartu blok Level 2/3 -- mengikuti token kartu wireframe SCR-B01
 * (Figma node `45:29`): `bg-surface`/`border-divider`, judul `text-h5`
 * ExtraBold. Sama untuk seluruh blok terlepas bentuk datanya; isinya diisi
 * pemanggil ({@see BlockBody}).
 */
export function BlockCard({ title, detailHref, children }: Props) {
    const t = useTranslation();

    return (
        <div className="bg-surface border-divider flex h-full flex-col gap-3 border p-4">
            <div className="flex items-center justify-between gap-2">
                <p className="text-h5 text-foreground font-extrabold">
                    {title}
                </p>
                {detailHref !== undefined && (
                    <OptionalLink
                        href={detailHref}
                        className="text-accent-700 shrink-0 text-xs font-semibold"
                    >
                        {t('dashboard.blocks.see_all')}
                    </OptionalLink>
                )}
            </div>
            {children}
        </div>
    );
}
