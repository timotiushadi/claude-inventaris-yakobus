import { ConditionChip } from '@/components/assets/condition-chip';
import type { LoanStateValue } from '@/components/loans/types';
import { useTranslation } from '@/lib/translations';

type Props = {
    state: LoanStateValue;
    /** Angka dari server (`LoanTiming`); tidak pernah dihitung ulang di klien. */
    daysOverdue: number | null;
    daysRemaining: number | null;
};

/**
 * Teks sisa/terlambat satu peminjaman terbuka dari angka server. Terlambat
 * memakai chip kondisi varian terlambat (checkpoint 5.4b) ditambah teks hari;
 * berjalan hanya teks (0 hari = jatuh tempo hari ini). Angka yang tidak
 * dikirim (null) jatuh ke teks keadaan saja, tidak ditebak.
 */
export function LoanDue({ state, daysOverdue, daysRemaining }: Props) {
    const t = useTranslation();

    if (state === 'overdue') {
        return (
            <span className="inline-flex flex-wrap items-center gap-1.5">
                <ConditionChip kind="on_loan" variant="overdue" />
                <span className="text-foreground text-[13px] font-bold">
                    {daysOverdue === null
                        ? t('asset_loan.state.overdue')
                        : t('asset_loan.state.overdue_days', {
                              days: daysOverdue,
                          })}
                </span>
            </span>
        );
    }

    if (state === 'returned') {
        return (
            <span className="text-foreground text-[13px]">
                {t('asset_loan.state.returned')}
            </span>
        );
    }

    return (
        <span className="text-foreground text-[13px]">
            {daysRemaining === null
                ? t('asset_loan.state.running')
                : daysRemaining === 0
                  ? t('asset_loan.state.due_today')
                  : t('asset_loan.state.remaining', { days: daysRemaining })}
        </span>
    );
}
