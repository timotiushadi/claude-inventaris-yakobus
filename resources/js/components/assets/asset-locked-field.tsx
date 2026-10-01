import { Lock } from 'lucide-react';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';

/**
 * Isian yang tidak dapat diubah dari Edit Aset (SCR-C11): kotak `bg-surface`
 * yang dipudarkan dengan ikon gembok di kiri nilai. Sengaja bukan input --
 * tidak dapat difokus dan tidak ikut terkirim. `mono` untuk nilai berupa
 * kode (nomor aset), seperti di Detail Aset.
 */
export function AssetLockedField({
    label,
    value,
    note,
    mono = false,
}: {
    label: string;
    value: string;
    note?: string;
    mono?: boolean;
}) {
    const t = useTranslation();

    return (
        <div className="grid gap-2" data-slot="asset-locked-field">
            <p className="text-sm font-medium">{label}</p>
            <div className="bg-surface text-foreground/70 flex min-h-9 items-center gap-2 px-3 py-1.5 text-sm">
                <Lock aria-hidden="true" className="size-3 shrink-0" />
                <span className="sr-only">
                    {t('asset_edit.locked_field')}:{' '}
                </span>
                <span className={cn(mono && 'font-mono')}>{value}</span>
            </div>
            {note && <p className="text-foreground/70 text-xs">{note}</p>}
        </div>
    );
}
