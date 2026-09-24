import type { DashboardQueueItem } from '@/types/dashboard';

type Props = {
    items: DashboardQueueItem[];
    emptyLabel: string;
};

/**
 * Daftar baris `{label, due_at}` generik -- dipakai berulang di banyak blok
 * Level 1/2/3 (SCR-B01) yang bentuk datanya sama walau sumbernya berbeda-beda.
 */
export function QueueList({ items, emptyLabel }: Props) {
    if (items.length === 0) {
        return <p className="text-foreground/65 text-xs">{emptyLabel}</p>;
    }

    return (
        <ul className="flex flex-col gap-1.5">
            {items.map((item) => (
                <li
                    key={item.id}
                    className="flex items-baseline justify-between gap-3 text-sm"
                >
                    <span className="text-foreground">{item.label}</span>
                    {item.due_at && (
                        <span className="text-foreground/60 shrink-0 font-mono text-xs">
                            {item.due_at}
                        </span>
                    )}
                </li>
            ))}
        </ul>
    );
}
