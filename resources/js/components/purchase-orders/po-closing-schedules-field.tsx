import type {
    PoClosingScheduleItem,
    PoClosingSchedules,
} from '@/components/purchase-orders/types';
import { formatCalendarDate } from '@/lib/format';
import { useTranslation } from '@/lib/translations';

/**
 * Kotak "Perbarui jadwal aset PO ini" di dialog Unggah Draft Konfirmasi (checkpoint 6.11e, Q-I7 = A: tidak dicentang bawaan),
 * dengan ringkasan jumlah, tenggat SEKARANG aset yang akan dimajukan, dan alasan aset yang dilewati. Semuanya dari server:
 * klien tidak menghitung tanggal dan tidak menampilkan tenggat baru.
 */
export function PoClosingSchedulesField({
    schedules,
    checked,
    disabled,
    onChange,
}: {
    schedules: PoClosingSchedules;
    checked: boolean;
    disabled: boolean;
    onChange: (checked: boolean) => void;
}) {
    const t = useTranslation();
    const reason = (item: PoClosingScheduleItem): string => {
        switch (item.skip_reason) {
            case 'unrepairable':
                return t(
                    'purchase_order.confirmation.upload.schedules.skip_unrepairable',
                );
            case 'older_than_last':
                return t(
                    'purchase_order.confirmation.upload.schedules.skip_older_than_last',
                );
            case 'schedule_unreachable':
                return t(
                    'purchase_order.confirmation.upload.schedules.skip_schedule_unreachable',
                );
            case 'asset_locked':
                return t(
                    'purchase_order.confirmation.upload.schedules.skip_asset_locked',
                );
            default:
                return t(
                    'purchase_order.confirmation.upload.schedules.skip_no_active_schedule',
                );
        }
    };

    return (
        <fieldset className="bg-surface text-foreground grid gap-2 px-3 py-2.5 text-[13px]">
            <label className="flex items-start gap-2 font-bold">
                <input
                    type="checkbox"
                    checked={checked}
                    disabled={disabled}
                    onChange={(event) => onChange(event.target.checked)}
                    className="accent-primary mt-0.5 size-5 shrink-0"
                />
                <span>
                    {t('purchase_order.confirmation.upload.schedules.update')}
                </span>
            </label>

            <p>
                {t('purchase_order.confirmation.upload.schedules.summary', {
                    advance: schedules.advance_count,
                    skip: schedules.items.length - schedules.advance_count,
                })}
            </p>

            <ul className="grid max-h-40 gap-1.5 overflow-y-auto">
                {schedules.items.map((item) => (
                    <li key={item.asset_id} className="grid">
                        <span className="break-words">
                            <span className="font-mono">
                                {item.asset_number}
                            </span>{' '}
                            {item.name}
                        </span>
                        <span className="text-foreground/70 text-xs">
                            {item.outcome === 'advance'
                                ? t(
                                      'purchase_order.confirmation.upload.schedules.current_due',
                                      {
                                          date: formatCalendarDate(
                                              item.next_due_at,
                                          ),
                                      },
                                  )
                                : reason(item)}
                        </span>
                    </li>
                ))}
            </ul>
        </fieldset>
    );
}
