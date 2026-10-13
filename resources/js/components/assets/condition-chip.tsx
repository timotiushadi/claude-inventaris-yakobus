import {
    ClockAlert,
    FileSignature,
    HandHelping,
    Hourglass,
    ImageOff,
} from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';

/**
 * Kondisi transaksi yang sudah punya data (PRD-02, daftar tertutup BR-170).
 * Dalam PO Aktif menyusul bersama pemiliknya (Fase 6).
 */
export type ConditionKind =
    | 'on_loan'
    | 'imported_without_photo'
    | 'grant_in_process';

const icons = {
    on_loan: HandHelping,
    imported_without_photo: ImageOff,
    grant_in_process: FileSignature,
} as const;

/**
 * Chip kondisi Kanal 2 (FOUNDATION.md §4): bergaris tepi, tanpa isian warna
 * (isian adalah bahasa Kanal 1), dan ikonnya wajib ada. Aset boleh punya
 * nol atau banyak chip; letakkan di baris berbeda dari badge status.
 * Sengaja tidak berbagi kode dengan StatusBadge dan DraftBanner.
 *
 * `variant="overdue"` (khusus `on_loan`, checkpoint 5.4b) dan `variant="held"`
 * (khusus `grant_in_process`, checkpoint 5.6a): bentuk lain dari chip induk menurut
 * FOUNDATION §5 "Chip kondisi -- varian" (`border-accent-700 text-accent-700`, garis
 * 1,5px). Ikon berbeda dari induk (`ClockAlert` / `Hourglass`) dan dari `DueMarker`
 * Item Anak (`TriangleAlert`). Label tampil tetap label induk; varian juga dinyatakan
 * dengan teks tersembunyi untuk pembaca layar, jadi warna bukan satu-satunya pembeda.
 * Bukan amber (itu milik peringatan tidak memblokir) dan bukan destructive.
 * Dalam Proses Hibah memakai ikon `FileSignature` (BA), berbeda dari semua chip lain.
 */
export function ConditionChip({
    kind,
    variant,
    className,
}: {
    kind: ConditionKind;
    variant?: 'overdue' | 'held';
    className?: string;
}) {
    const t = useTranslation();
    const overdue = kind === 'on_loan' && variant === 'overdue';
    const held = kind === 'grant_in_process' && variant === 'held';
    const accent = overdue || held;
    const Icon = overdue ? ClockAlert : held ? Hourglass : icons[kind];

    return (
        <Badge
            variant="outline"
            data-condition={kind}
            data-variant={accent ? variant : undefined}
            className={cn(
                'rounded-none bg-transparent px-2 py-0.5 text-xs font-medium',
                accent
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
            {held && (
                <span className="sr-only">
                    {t('condition_chip.grant_in_process_held_sr')}
                </span>
            )}
        </Badge>
    );
}
