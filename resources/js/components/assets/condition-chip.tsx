import { HandHelping, ImageOff } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';

/**
 * Kondisi transaksi yang sudah punya data (PRD-02, daftar tertutup BR-170).
 * Dalam PO Aktif dan Dalam Proses Hibah Antar Tenant menyusul bersama
 * pemiliknya.
 */
export type ConditionKind = 'on_loan' | 'imported_without_photo';

const icons = {
    on_loan: HandHelping,
    imported_without_photo: ImageOff,
} as const;

/**
 * Chip kondisi Kanal 2 (FOUNDATION.md §4): bergaris tepi, tanpa isian warna
 * (isian adalah bahasa Kanal 1), dan ikonnya wajib ada. Aset boleh punya
 * nol atau banyak chip; letakkan di baris berbeda dari badge status.
 * Sengaja tidak berbagi kode dengan StatusBadge dan DraftBanner.
 */
export function ConditionChip({
    kind,
    className,
}: {
    kind: ConditionKind;
    className?: string;
}) {
    const t = useTranslation();
    const Icon = icons[kind];

    return (
        <Badge
            variant="outline"
            data-condition={kind}
            className={cn(
                'text-foreground rounded-none border-neutral-700 bg-transparent px-2 py-0.5 text-xs font-medium',
                className,
            )}
        >
            <Icon aria-hidden="true" />
            {t(`condition_chip.${kind}`)}
        </Badge>
    );
}
