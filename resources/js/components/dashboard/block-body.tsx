import { formatRupiah } from '@/lib/format';
import { useTranslation } from '@/lib/translations';
import type {
    DashboardActiveLoansData,
    DashboardAssetCountsData,
    DashboardAssetStatisticsData,
    DashboardBlockDataByKey,
    DashboardBlockKey,
    DashboardChildItemDueDatesData,
    DashboardDepreciationData,
    DashboardMaintenanceExpenseData,
    DashboardMaintenanceQueueData,
    DashboardProcurementStatusData,
    DashboardReportShortcutsData,
    DashboardRoomCharacteristicsData,
    DashboardStockOpnameProgressData,
    DashboardValueData,
} from '@/types/dashboard';
import { OptionalLink } from './optional-link';
import { QueueList } from './queue-list';

type Props<K extends DashboardBlockKey> = {
    blockKey: K;
    data: DashboardBlockDataByKey[K];
};

/**
 * Isi tiap blok Level 2/3 -- satu cabang per kunci blok, bentuk data
 * mengikuti `App\Contracts\Dashboard\DashboardDataProvider` /
 * `DashboardController::resolveBlock()` apa adanya (checkpoint 2.11).
 */
export function BlockBody<K extends DashboardBlockKey>({
    blockKey,
    data,
}: Props<K>) {
    const t = useTranslation();

    switch (blockKey) {
        case 'value': {
            const value = data as DashboardValueData;
            return (
                <dl className="flex flex-col gap-1.5 text-sm">
                    <Row
                        label={t('dashboard.level1.value_acquisition_label')}
                        value={formatRupiah(value.acquisition_value)}
                    />
                    <Row
                        label={t('dashboard.level1.value_book_label')}
                        value={formatRupiah(value.book_value)}
                    />
                </dl>
            );
        }

        case 'depreciation': {
            const depreciation = data as DashboardDepreciationData;
            return (
                <dl className="flex flex-col gap-1.5 text-sm">
                    <Row
                        label={t('dashboard.blocks.depreciation.book_label')}
                        value={formatRupiah(depreciation.book.amount)}
                    />
                    <Row
                        label={t('dashboard.blocks.depreciation.tax_label')}
                        value={formatRupiah(depreciation.tax.amount)}
                    />
                </dl>
            );
        }

        case 'maintenance_expense': {
            const expense = data as DashboardMaintenanceExpenseData;
            return (
                <p className="text-foreground text-sm">
                    {expense.period} —{' '}
                    <span className="font-semibold">
                        {formatRupiah(expense.total)}
                    </span>
                </p>
            );
        }

        case 'report_shortcuts': {
            const shortcuts = data as DashboardReportShortcutsData;
            return (
                <ul className="flex flex-col gap-1.5">
                    {shortcuts.map((shortcut) => (
                        <li key={shortcut.key} className="text-sm">
                            <OptionalLink
                                href={shortcut.href}
                                className="text-accent-700"
                            >
                                {shortcut.label}
                            </OptionalLink>
                        </li>
                    ))}
                </ul>
            );
        }

        case 'procurement_status': {
            const statuses = data as DashboardProcurementStatusData;
            const entries = Object.entries(statuses);

            if (entries.length === 0) {
                return (
                    <p className="text-foreground/65 text-xs">
                        {t('dashboard.blocks.procurement_status.empty')}
                    </p>
                );
            }

            return (
                <dl className="flex flex-col gap-1.5 text-sm">
                    {entries.map(([status, count]) => (
                        <Row
                            key={status}
                            label={status}
                            value={String(count)}
                        />
                    ))}
                </dl>
            );
        }

        case 'stock_opname_progress': {
            const progress = data as DashboardStockOpnameProgressData;
            return (
                <div className="flex flex-col gap-2">
                    <p className="text-foreground text-sm font-semibold">
                        {progress.rooms_audited} / {progress.rooms_total}
                    </p>
                    {progress.rooms_not_started.length > 0 && (
                        <div className="flex flex-col gap-1">
                            <p className="text-foreground/65 text-xs">
                                {t(
                                    'dashboard.blocks.stock_opname_progress.rooms_not_started_label',
                                )}
                            </p>
                            <ul className="flex flex-col gap-1">
                                {progress.rooms_not_started.map((room) => (
                                    <li key={room.id} className="text-sm">
                                        {room.name}
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}
                </div>
            );
        }

        case 'child_item_due_dates': {
            const dueDates = data as DashboardChildItemDueDatesData;
            const items = [...dueDates.overdue, ...dueDates.approaching];
            return (
                <QueueList
                    items={items}
                    emptyLabel={t(
                        'dashboard.blocks.child_item_due_dates.empty',
                    )}
                />
            );
        }

        case 'active_loans': {
            const loans = data as DashboardActiveLoansData;
            return (
                <QueueList
                    items={loans.items}
                    emptyLabel={t('dashboard.blocks.active_loans.empty')}
                />
            );
        }

        case 'asset_statistics': {
            const statistics = data as DashboardAssetStatisticsData;
            return (
                <dl className="flex flex-col gap-1.5 text-sm">
                    <Row
                        label={t(
                            'dashboard.blocks.asset_statistics.new_this_month_label',
                        )}
                        value={String(statistics.new_this_month)}
                    />
                    <Row
                        label={t(
                            'dashboard.blocks.asset_statistics.zero_book_value_label',
                        )}
                        value={String(statistics.zero_book_value_count)}
                    />
                </dl>
            );
        }

        case 'asset_counts': {
            const counts = data as DashboardAssetCountsData;
            return (
                <dl className="flex flex-col gap-1.5 text-sm">
                    <Row
                        label={t('dashboard.blocks.asset_counts.sets_label')}
                        value={String(counts.sets)}
                    />
                    <Row
                        label={t('dashboard.blocks.asset_counts.units_label')}
                        value={String(counts.units)}
                    />
                </dl>
            );
        }

        case 'room_characteristics': {
            const rooms = data as DashboardRoomCharacteristicsData;

            if (rooms.length === 0) {
                return (
                    <p className="text-foreground/65 text-xs">
                        {t('dashboard.blocks.room_characteristics.empty')}
                    </p>
                );
            }

            return (
                <ul className="flex flex-col gap-2">
                    {rooms.map((room) => (
                        <li key={room.id} className="text-sm">
                            <span className="text-foreground font-semibold">
                                {room.room_name}
                            </span>
                            <span className="text-foreground/65">
                                {' '}
                                — {room.note}
                            </span>
                        </li>
                    ))}
                </ul>
            );
        }

        case 'maintenance_queue': {
            const queue = data as DashboardMaintenanceQueueData;
            const items = [
                ...queue.overdue,
                ...queue.due_this_month,
                ...queue.recommended_routine_po,
            ];
            return (
                <QueueList
                    items={items}
                    emptyLabel={t('dashboard.blocks.maintenance_queue.empty')}
                />
            );
        }

        default:
            return null;
    }
}

export function Row({ label, value }: { label: string; value: string }) {
    return (
        <div className="flex items-baseline justify-between gap-3">
            <dt className="text-foreground/65">{label}</dt>
            <dd className="text-foreground font-semibold">{value}</dd>
        </div>
    );
}
