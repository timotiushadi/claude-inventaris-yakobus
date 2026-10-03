import { Check, Clock, Pause, TriangleAlert } from 'lucide-react';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';

export type DueMarkerState = 'none' | 'normal' | 'approaching' | 'overdue';

type Kind =
    | 'finished'
    | 'inactive'
    | 'approaching'
    | 'overdue'
    | 'normal'
    | 'unknown';

/**
 * Keadaan yang ditampilkan. Prioritas: selesai, lalu nonaktif, baru keadaan
 * dari server. `none` pada kewajiban aktif yang belum selesai berarti tidak
 * ada tenggat aktif untuk dinilai; tidak ada kata "Aman" yang bisa dijamin.
 */
export function dueMarkerKind(
    state: DueMarkerState,
    isActive: boolean,
    isFinished: boolean,
): Kind {
    if (isFinished) {
        return 'finished';
    }

    if (!isActive) {
        return 'inactive';
    }

    return state === 'none' ? 'unknown' : state;
}

const frame = 'inline-flex items-center gap-1.5 px-2 py-[3px] text-[13px]';

/**
 * Penanda tenggat Item Anak Tipe A (FR-07, BR-35), bentuk dari Figma yang
 * disetujui: mendekati berlatar peringatan bergaris tepi 1px, lewat tanpa
 * latar bergaris tepi 2px aksen, aman teks polos, nonaktif dan selesai
 * bergaris tepi netral (nonaktif dengan teks lebih redup, tanpa opacity pada seluruh penanda). Ikon (aria-hidden) dan teks selalu ada supaya warna
 * bukan satu-satunya pembeda. Memakai ramp fondasi (warning-*, accent-700),
 * bukan `text-accent` shadcn yang abu-abu.
 */
export function DueMarker({
    state,
    days,
    isActive,
    isFinished,
    className,
}: {
    state: DueMarkerState;
    days: number | null;
    isActive: boolean;
    isFinished: boolean;
    className?: string;
}) {
    const t = useTranslation();
    const kind = dueMarkerKind(state, isActive, isFinished);

    if (kind === 'unknown') {
        return (
            <span
                data-marker="unknown"
                className={cn('text-[13px]', className)}
            >
                —
            </span>
        );
    }

    if (kind === 'normal') {
        return (
            <span data-marker="normal" className={cn('text-[13px]', className)}>
                {t('child_item.marker.normal')}
            </span>
        );
    }

    if (kind === 'approaching') {
        const remaining = days ?? 0;

        return (
            <span
                data-marker="approaching"
                className={cn(
                    frame,
                    'border-warning-600 bg-warning-200 text-warning-800 dark:border-warning-500 dark:bg-warning-900 dark:text-warning-200 border font-medium',
                    className,
                )}
            >
                <Clock aria-hidden="true" className="size-3.5" />
                {remaining > 0
                    ? t('child_item.marker.approaching', { days: remaining })
                    : t('child_item.marker.today')}
            </span>
        );
    }

    if (kind === 'overdue') {
        return (
            <span
                data-marker="overdue"
                className={cn(
                    frame,
                    'border-accent-700 text-accent-700 dark:border-accent-500 dark:text-accent-500 border-2 font-bold',
                    className,
                )}
            >
                <TriangleAlert aria-hidden="true" className="size-3.5" />
                {t('child_item.marker.overdue', {
                    days: Math.abs(days ?? 0),
                })}
            </span>
        );
    }

    const Icon = kind === 'finished' ? Check : Pause;

    return (
        <span
            data-marker={kind}
            className={cn(
                frame,
                'border-foreground/40 border font-medium',
                kind === 'inactive' ? 'text-foreground/70' : 'text-foreground',
                className,
            )}
        >
            <Icon aria-hidden="true" className="size-3.5" />
            {t(`child_item.marker.${kind}`)}
        </span>
    );
}
