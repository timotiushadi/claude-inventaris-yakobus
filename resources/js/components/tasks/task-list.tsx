import { useTranslation } from '@/lib/translations';
import type { TaskItem } from '@/types/task';
import { OptionalLink } from '@/components/dashboard/optional-link';

type Props = {
    items: TaskItem[];
};

/**
 * Daftar penuh SCR-B02 -- satu baris per pekerjaan, lintas kategori (sudah
 * digabung dan diurutkan server, {@see \App\Support\Task\TaskComposer}).
 * Setiap baris menaut ke layar tempat pekerjaan dilanjutkan, berdegradasi
 * jadi teks biasa selagi layarnya belum dibangun ({@see OptionalLink}, pola
 * sama SCR-B01).
 */
export function TaskList({ items }: Props) {
    const t = useTranslation();

    if (items.length === 0) {
        return (
            <p className="text-foreground/65 text-sm" data-test="tasks-empty">
                {t('tasks.empty')}
            </p>
        );
    }

    return (
        <ul
            className="border-divider flex flex-col divide-y divide-[var(--color-divider)] border"
            data-test="tasks-list"
        >
            {items.map((item) => (
                <li
                    key={item.id}
                    className="bg-surface flex items-center justify-between gap-3 px-4 py-3"
                >
                    <div className="flex flex-col gap-0.5">
                        <span className="text-foreground text-sm">
                            {item.label}
                        </span>
                        <span className="text-foreground/60 text-xs">
                            {t(`tasks.categories.${item.category}`)}
                        </span>
                    </div>
                    <div className="flex shrink-0 items-center gap-3">
                        {item.due_at && (
                            <span className="text-foreground/60 font-mono text-xs">
                                {item.due_at}
                            </span>
                        )}
                        <OptionalLink
                            href={item.href}
                            className="text-accent-700 text-xs font-semibold"
                        >
                            {t('tasks.continue')}
                        </OptionalLink>
                    </div>
                </li>
            ))}
        </ul>
    );
}
