import { useTranslation } from '@/lib/translations';

export type MasterScope = 'shared' | 'tenant' | 'mixed';

/**
 * Panel penegas jangkauan (UI Blueprint Grup L, D-11/U-63) -- pola "Panel
 * penegas" `FOUNDATION.md` §5 (`bg-surface`), tanpa warna tambahan.
 */
export function ScopeNotice({ scope }: { scope: MasterScope }) {
    const t = useTranslation();

    return (
        <p className="bg-surface text-foreground w-full px-3 py-2.5 text-[13px]">
            {t(`master_data.scope.${scope}`)}
        </p>
    );
}
