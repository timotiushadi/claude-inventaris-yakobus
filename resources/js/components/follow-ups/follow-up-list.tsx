import { Link } from '@inertiajs/react';
import FollowUpController from '@/actions/App/Http/Controllers/Maintenance/FollowUpController';
import {
    OutOfRangeNotice,
    useRememberListRows,
} from '@/components/deferred-list';
import { FollowUpCards } from '@/components/follow-ups/follow-up-cards';
import { FollowUpTable } from '@/components/follow-ups/follow-up-table';
import type {
    FollowUpCan,
    FollowUpRow,
    Paginated,
} from '@/components/follow-ups/types';
import { PaginationBar } from '@/components/pagination-bar';
import { Button } from '@/components/ui/button';
import { useIsMobileShell } from '@/hooks/use-mobile-shell';
import { useTranslation } from '@/lib/translations';

type Props = {
    followUps: Paginated<FollowUpRow> | undefined;
    hasAny: boolean;
    hasFilter: boolean;
    can: FollowUpCan;
    onReset: () => void;
    onClose: (row: FollowUpRow) => void;
};

/**
 * Isi daftar Tindak Lanjut; HANYA dirender sesudah `follow_ups` tiba (anak `DeferredList`, G-191). SATU cabang tata letak
 * lewat `useIsMobileShell()` (G-190): tabel di desktop, kartu di ponsel. Empat keadaan kosong tidak boleh tertukar:
 * belum ada sama sekali, semua sudah ditangani, tersaring kosong, dan halaman di luar jangkauan.
 */
export function FollowUpList({
    followUps,
    hasAny,
    hasFilter,
    can,
    onReset,
    onClose,
}: Props) {
    const t = useTranslation();
    const mobile = useIsMobileShell();
    useRememberListRows('follow_ups', followUps?.data.length ?? 0);

    if (followUps === undefined) {
        return null;
    }

    const pagination = (
        <PaginationBar
            rangeText={t('follow_up.list.range', {
                from: followUps.from ?? 0,
                to: followUps.to ?? 0,
                total: followUps.total,
            })}
            pageText={t('follow_up.list.page', {
                page: followUps.current_page,
                last: followUps.last_page,
            })}
            prevHref={followUps.prev_url}
            nextHref={followUps.next_url}
            prevLabel={t('follow_up.list.previous')}
            nextLabel={t('follow_up.list.next')}
        />
    );

    if (followUps.data.length === 0 && followUps.total > 0) {
        return (
            <>
                <OutOfRangeNotice />
                {pagination}
            </>
        );
    }

    if (followUps.data.length === 0) {
        if (!hasAny) {
            return (
                <p className="text-foreground py-8 text-center text-sm">
                    {t('follow_up.empty.none')}
                </p>
            );
        }

        if (hasFilter) {
            return (
                <div className="grid justify-items-center gap-3 py-8 text-center">
                    <p className="text-foreground text-sm">
                        {t('follow_up.empty.filtered')}
                    </p>
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-11"
                        onClick={onReset}
                    >
                        {t('follow_up.filters.reset')}
                    </Button>
                </div>
            );
        }

        return (
            <div className="grid justify-items-center gap-2 py-8 text-center">
                <p className="text-foreground text-sm">
                    {t('follow_up.empty.all_done')}
                </p>
                <Link
                    href={FollowUpController.index({
                        query: { status: 'ditutup' },
                    })}
                    className="text-foreground text-[13px] underline underline-offset-2"
                >
                    {t('follow_up.empty.see_closed')}
                </Link>
            </div>
        );
    }

    return (
        <>
            {mobile ? (
                <FollowUpCards
                    rows={followUps.data}
                    can={can}
                    onClose={onClose}
                />
            ) : (
                <FollowUpTable
                    rows={followUps.data}
                    can={can}
                    onClose={onClose}
                />
            )}
            {pagination}
        </>
    );
}
