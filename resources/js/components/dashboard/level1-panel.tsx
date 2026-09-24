import { useTranslation } from '@/lib/translations';
import { formatRupiah } from '@/lib/format';
import type { DashboardLevel1 } from '@/types/dashboard';
import { OptionalLink } from './optional-link';
import { QueueList } from './queue-list';
import { Row } from './block-body';

type Props = {
    level1: DashboardLevel1;
};

/**
 * Level 1 -- blok paling menonjol SCR-B01, bentuknya beda per role (lihat
 * PHPDoc `App\Support\Dashboard\DashboardComposer`). Tidak dirender sama
 * sekali untuk `kind: 'empty'` (tanpa role) -- tidak ada apa pun yang berarti
 * untuk ditampilkan di kasus itu.
 */
export function Level1Panel({ level1 }: Props) {
    const t = useTranslation();

    if (level1.kind === 'empty') {
        return null;
    }

    return (
        <div className="bg-surface border-divider flex w-full flex-col gap-3 border p-4">
            <p className="text-h5 text-foreground font-extrabold">
                {t('dashboard.level1.title')}
            </p>

            {level1.kind === 'queue' && (
                <>
                    <QueueList
                        items={level1.items}
                        emptyLabel={t('dashboard.level1.empty')}
                    />
                    {'detailHref' in level1 && level1.total > 0 && (
                        <OptionalLink
                            href={level1.detailHref}
                            className="text-accent-700 self-start text-xs font-semibold"
                        >
                            {t('dashboard.level1.see_all', {
                                total: level1.total,
                            })}
                        </OptionalLink>
                    )}
                </>
            )}

            {level1.kind === 'value' && (
                <dl className="flex flex-col gap-1.5 text-sm">
                    <Row
                        label={t('dashboard.level1.value_acquisition_label')}
                        value={formatRupiah(level1.data.acquisition_value)}
                    />
                    <Row
                        label={t('dashboard.level1.value_book_label')}
                        value={formatRupiah(level1.data.book_value)}
                    />
                </dl>
            )}

            {level1.kind === 'notifications' &&
                (level1.items.length === 0 ? (
                    <p className="text-foreground/65 text-xs">
                        {t('dashboard.level1.notifications_empty')}
                    </p>
                ) : (
                    <ul className="flex flex-col gap-1.5">
                        {level1.items.map((notification) => (
                            <li
                                key={notification.id}
                                className="text-foreground text-sm"
                            >
                                {notification.message}
                            </li>
                        ))}
                    </ul>
                ))}

            {level1.kind === 'single_row' && (
                <QueueList
                    items={level1.items}
                    emptyLabel={t('dashboard.level1.suspended_audit_empty')}
                />
            )}
        </div>
    );
}
