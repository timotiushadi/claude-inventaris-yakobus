import { ClockAlert, HandHelping, ImageOff } from 'lucide-react';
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
 *
 * `variant="overdue"` (khusus `on_loan`, checkpoint 5.4b): bentuk lain dari chip
 * induk menurut FOUNDATION §5 "Chip kondisi -- varian" (`border-accent-700
 * text-accent-700`, garis 1,5px). Ikon berbeda dari induk (`ClockAlert`) dan dari
 * `DueMarker` Item Anak (`TriangleAlert`). Label tampil tetap "Sedang Dipinjamkan";
 * keterlambatan juga dinyatakan dengan teks tersembunyi untuk pembaca layar, jadi
 * warna bukan satu-satunya pembeda. Bukan amber (itu milik peringatan tidak
 * memblokir) dan bukan destructive.
 */
export function ConditionChip({
    kind,
    variant,
    className,
}: {
    kind: ConditionKind;
    variant?: 'overdue';
    className?: string;
}) {
    const t = useTranslation();
    const overdue = kind === 'on_loan' && variant === 'overdue';
    const Icon = overdue ? ClockAlert : icons[kind];

    return (
        <Badge
            variant="outline"
            data-condition={kind}
            data-variant={overdue ? 'overdue' : undefined}
            className={cn(
                'rounded-none bg-transparent px-2 py-0.5 text-xs font-medium',
                overdue
                    ? 'border-accent-700 text-accent-700 dark:border-accent-500 dark:text-accent-500 border-[1.5px]'
                    : 'text-foreground border-neutral-700',
                className,
            )}
        >
            <Icon aria-hidden="true" />
            {t(`condition_chip.${kind}`)}
            {overdue && (
                <span className="sr-only">
                    {t('condition_chip.on_loan_overdue_sr')}
                </span>
            )}
        </Badge>
    );
}
