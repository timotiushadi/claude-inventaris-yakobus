import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import LoanController from '@/actions/App/Http/Controllers/Movements/LoanController';
import MovementController from '@/actions/App/Http/Controllers/Movements/MovementController';
import TransferLedgerController from '@/actions/App/Http/Controllers/Movements/TransferLedgerController';
import { WarningBanner } from '@/components/dashboard/warning-banner';
import {
    DeferredList,
    OutOfRangeNotice,
    useRememberListRows,
} from '@/components/deferred-list';
import { LoanTable } from '@/components/loans/loan-table';
import type { LoanListRow } from '@/components/loans/loan-table';
import { PaginationBar } from '@/components/pagination-bar';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/lib/translations';

type Filters = { state?: string };

const selectClass =
    'bg-surface border-divider text-foreground focus-visible:border-primary h-11 w-full border px-2.5 text-sm md:h-9';

type LoansProp = {
    data: LoanListRow[];
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
    prev_url: string | null;
    next_url: string | null;
};

type Props = {
    /** Tertunda (G-191): undefined sampai permintaan kedua selesai; dibungkus `<Deferred>`. */
    loans?: LoansProp;
    filters: Filters;
    /** Ada peminjaman terbuka sama sekali (ST-P1: beda dengan hasil filter kosong). */
    has_any: boolean;
    /** Jumlah peminjaman terbuka yang terlambat di seluruh tenant, tanpa filter. */
    overdue_count: number;
    can: { return: boolean; view_asset: boolean };
};

/**
 * SCR-F05 Daftar Peminjaman Aktif (`loans.index`), checkpoint 5.4b. Pola ST-P1,
 * mengikuti Riwayat Pemindahan: penyaringan dan paginasi dijalankan server
 * (`LoanListQuery`); halaman hanya mengirim filter keadaan lewat query string.
 * Hanya peminjaman terbuka (default arsitek, belum dikonfirmasi pemilik). Pita
 * amber bila ada yang terlambat adalah peringatan yang tidak memblokir. Layar
 * baca: tanpa tombol ubah atau hapus (BR-20, S-04); satu-satunya tombol per baris
 * adalah Catat Pengembalian (`can.return`).
 */
export default function LoansIndex({
    loans,
    filters,
    has_any: hasAny,
    overdue_count: overdueCount,
    can,
}: Props) {
    const t = useTranslation();
    const [state, setState] = useState(filters.state ?? '');
    const hasFilter = Boolean(filters.state);

    const visit = (next: Filters) => {
        const params = Object.fromEntries(
            Object.entries(next).filter(([, value]) => value),
        );

        router.get(LoanController.index().url, params, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const apply = (event: FormEvent) => {
        event.preventDefault();
        visit({ state });
    };

    const reset = () => {
        setState('');
        visit({});
    };

    const showOverdue = () => {
        setState('overdue');
        visit({ state: 'overdue' });
    };

    return (
        <>
            <Head title={t('loan_active.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="grid gap-1">
                        <h1 className="text-h5 text-foreground font-extrabold">
                            {t('loan_active.title')}
                        </h1>
                        <p className="text-foreground text-[13px]">
                            {t('loan_active.subtitle')}
                        </p>
                    </div>
                    <div className="flex flex-wrap items-start gap-2">
                        <Button asChild variant="outline" className="min-h-11">
                            <Link href={MovementController.index()}>
                                {t('loan_active.history_link')}
                            </Link>
                        </Button>
                        <Button asChild variant="outline" className="min-h-11">
                            <Link href={TransferLedgerController.index()}>
                                {t('loan_active.ledger_link')}
                            </Link>
                        </Button>
                    </div>
                </div>

                {overdueCount > 0 && (
                    <WarningBanner>
                        <span>
                            {t('loan_active.overdue_banner', {
                                count: overdueCount,
                            })}
                        </span>
                        {filters.state !== 'overdue' && (
                            <button
                                type="button"
                                onClick={showOverdue}
                                className="min-h-11 shrink-0 font-bold underline underline-offset-2"
                            >
                                {t('loan_active.overdue_banner_action')}
                            </button>
                        )}
                    </WarningBanner>
                )}

                {hasAny && (
                    <form
                        onSubmit={apply}
                        className="flex flex-wrap items-end gap-2"
                        role="search"
                    >
                        <div className="grid gap-1.5">
                            <Label htmlFor="loan-state">
                                {t('loan_active.filters.state')}
                            </Label>
                            <select
                                id="loan-state"
                                value={state}
                                onChange={(event) =>
                                    setState(event.target.value)
                                }
                                className={selectClass}
                            >
                                <option value="">
                                    {t('loan_active.filters.all')}
                                </option>
                                <option value="overdue">
                                    {t('loan_active.filters.overdue')}
                                </option>
                            </select>
                        </div>
                        <Button type="submit" className="h-11 md:h-9">
                            {t('loan_active.filters.apply')}
                        </Button>
                        {hasFilter && (
                            <Button
                                type="button"
                                className="h-11 md:h-9"
                                variant="outline"
                                onClick={reset}
                            >
                                {t('loan_active.filters.reset')}
                            </Button>
                        )}
                    </form>
                )}

                {/* Baris dimuat tertunda (G-191): semua yang membaca `loans` ada di dalam. */}
                <DeferredList data="loans">
                    <LoansList
                        loans={loans}
                        hasAny={hasAny}
                        hasFilter={hasFilter}
                        canViewAsset={can.view_asset}
                        canReturn={can.return}
                        onReset={reset}
                    />
                </DeferredList>
            </div>
        </>
    );
}

/** Tabel, paginasi, dan dua status kosong (ST-P1); hanya dirender setelah `loans` tiba. */
function LoansList({
    loans,
    hasAny,
    hasFilter,
    canViewAsset,
    canReturn,
    onReset,
}: {
    loans: LoansProp | undefined;
    hasAny: boolean;
    hasFilter: boolean;
    canViewAsset: boolean;
    canReturn: boolean;
    onReset: () => void;
}) {
    const t = useTranslation();
    useRememberListRows('loans', loans?.data.length ?? 0);

    if (loans === undefined) {
        return null;
    }

    const pagination = (
        <PaginationBar
            rangeText={t('loan_active.range', {
                from: loans.from ?? 0,
                to: loans.to ?? 0,
                total: loans.total,
            })}
            pageText={t('loan_active.page', {
                page: loans.current_page,
                last: loans.last_page,
            })}
            prevHref={loans.prev_url}
            nextHref={loans.next_url}
            prevLabel={t('loan_active.previous')}
            nextLabel={t('loan_active.next')}
        />
    );

    if (loans.data.length === 0 && loans.total > 0) {
        return (
            <>
                <OutOfRangeNotice />
                {pagination}
            </>
        );
    }

    if (loans.data.length === 0) {
        return (
            <div className="grid justify-items-center gap-3 py-8 text-center">
                <h2 className="text-foreground text-sm font-bold">
                    {hasAny
                        ? t('loan_active.empty.filtered_title')
                        : t('loan_active.empty.none_title')}
                </h2>
                <p className="text-foreground max-w-prose text-sm">
                    {hasAny
                        ? t('loan_active.empty.filtered_body')
                        : t('loan_active.empty.none_body')}
                </p>
                {hasAny && hasFilter && (
                    <Button
                        type="button"
                        className="h-11 md:h-9"
                        variant="outline"
                        onClick={onReset}
                    >
                        {t('loan_active.filters.reset')}
                    </Button>
                )}
            </div>
        );
    }

    return (
        <>
            <LoanTable
                rows={loans.data}
                canViewAsset={canViewAsset}
                canReturn={canReturn}
            />
            {pagination}
        </>
    );
}

LoansIndex.layout = {
    breadcrumbs: [
        {
            titleKey: 'loan_active.title',
            href: LoanController.index(),
        },
    ],
};
