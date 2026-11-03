import {
    ClockAlert,
    FileSignature,
    HandHelping,
    Hourglass,
    ImageOff,
    Wrench,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useRef, useState } from 'react';
import type { FocusEvent } from 'react';
import { Badge } from '@/components/ui/badge';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';

/**
 * Kondisi transaksi yang sudah punya data (PRD-02, daftar tertutup BR-170).
 * Dalam PO Aktif (6.5b, DA-5): ikon `Wrench`, tanpa varian.
 */
export type ConditionKind =
    | 'on_loan'
    | 'imported_without_photo'
    | 'grant_in_process'
    | 'in_active_purchase_order';

const icons = {
    on_loan: HandHelping,
    imported_without_photo: ImageOff,
    grant_in_process: FileSignature,
    in_active_purchase_order: Wrench,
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
 *
 * `compact` (issue #192, R1, amandemen FOUNDATION §4 20 Oktober 2026): chip
 * kecil bergaris tepi berisi IKON saja, untuk daftar dan kartu yang padat.
 * Label penuh (dan teks varian) muncul di popover saat diketuk (ponsel),
 * disorot kursor atau difokus keyboard (desktop); Esc menutupnya. Teks
 * `sr-only` di dalam tombol menjaga pembaca layar tetap membaca label penuh.
 * Bentuk, garis, dan ikon sama dengan chip penuh, jadi tetap Kanal 2.
 */
export function ConditionChip({
    kind,
    variant,
    className,
    compact = false,
}: {
    kind: ConditionKind;
    variant?: 'overdue' | 'held';
    className?: string;
    compact?: boolean;
}) {
    const t = useTranslation();
    const overdue = kind === 'on_loan' && variant === 'overdue';
    const held = kind === 'grant_in_process' && variant === 'held';
    const accent = overdue || held;
    const Icon = overdue ? ClockAlert : held ? Hourglass : icons[kind];

    if (compact) {
        const variantText = overdue
            ? t('condition_chip.on_loan_overdue_sr')
            : held
              ? t('condition_chip.grant_in_process_held_sr')
              : null;

        return (
            <CompactChip
                kind={kind}
                variant={accent ? variant : undefined}
                label={t(`condition_chip.${kind}`)}
                variantText={variantText}
                icon={Icon}
                accent={accent}
                className={className}
            />
        );
    }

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

/** Fokus dari keyboard (`:focus-visible`); lingkungan tanpa dukungan dianggap ya. */
function isKeyboardFocus(element: HTMLElement): boolean {
    try {
        return element.matches(':focus-visible');
    } catch {
        return true;
    }
}

/**
 * Tombol chip ikon + popover label. Terbuka: ketuk (sentuh, ketukan kedua
 * menutup), kursor mouse di atasnya, atau fokus keyboard. Tertutup: Esc,
 * kursor pergi, fokus pindah, atau ketuk di luar. Area ketuk 44px dibuat
 * dengan `after:` yang menjorok keluar, jadi tidak memakan tempat di baris.
 * `relative z-10`: berdiri di atas tautan baris yang diperluas.
 */
function CompactChip({
    kind,
    variant,
    label,
    variantText,
    icon: Icon,
    accent,
    className,
}: {
    kind: ConditionKind;
    variant?: 'overdue' | 'held';
    label: string;
    variantText: string | null;
    icon: LucideIcon;
    accent: boolean;
    className?: string;
}) {
    const [open, setOpen] = useState(false);
    const touched = useRef(false);

    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverTrigger asChild>
                <button
                    type="button"
                    data-condition={kind}
                    data-variant={variant}
                    data-compact="true"
                    onPointerDown={(event) => {
                        touched.current = event.pointerType !== 'mouse';
                    }}
                    onPointerEnter={(event) => {
                        if (event.pointerType === 'mouse') {
                            setOpen(true);
                        }
                    }}
                    onPointerLeave={(event) => {
                        if (event.pointerType === 'mouse') {
                            setOpen(false);
                        }
                    }}
                    onFocus={(event: FocusEvent<HTMLButtonElement>) => {
                        if (isKeyboardFocus(event.currentTarget)) {
                            setOpen(true);
                        }
                    }}
                    onBlur={() => setOpen(false)}
                    onClick={(event) => {
                        // Pembalik bawaan Popover dimatikan: sentuh membalik,
                        // mouse/keyboard (sudah terbuka lewat sorot/fokus)
                        // tetap terbuka.
                        event.preventDefault();
                        setOpen((current) =>
                            touched.current ? !current : true,
                        );
                        touched.current = false;
                    }}
                    className={cn(
                        "relative z-10 inline-flex size-7 shrink-0 items-center justify-center bg-transparent after:absolute after:-inset-2 after:content-[''] [&>svg]:size-3.5",
                        accent
                            ? 'border-accent-700 text-accent-700 dark:border-accent-500 dark:text-accent-500 border-[1.5px]'
                            : 'text-foreground border border-neutral-700',
                        className,
                    )}
                >
                    <Icon aria-hidden="true" />
                    <span className="sr-only">
                        {label}
                        {variantText ? ` (${variantText})` : ''}
                    </span>
                </button>
            </PopoverTrigger>
            <PopoverContent
                side="bottom"
                align="start"
                aria-label={label}
                collisionPadding={8}
                onOpenAutoFocus={(event) => event.preventDefault()}
                onCloseAutoFocus={(event) => event.preventDefault()}
                className="max-w-[min(18rem,calc(100vw-2rem))] px-3 py-2 text-[13px]"
            >
                <p className="font-bold">{label}</p>
                {variantText && (
                    <p className="text-accent-700 dark:text-accent-500">
                        {variantText}
                    </p>
                )}
            </PopoverContent>
        </Popover>
    );
}
