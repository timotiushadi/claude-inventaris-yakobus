import { useId, useState } from 'react';
import type { ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { AssetLoanDialog } from '@/components/assets/asset-loan-dialog';
import { InternalBorrowerTag } from '@/components/loans/internal-borrower-tag';
import { LoanDue } from '@/components/loans/loan-due';
import { LoanReturnDialog } from '@/components/loans/loan-return-dialog';
import type {
    CurrentLoan,
    LoanAsset,
    LoanOptions,
} from '@/components/loans/types';
import { Button } from '@/components/ui/button';
import { formatCalendarDate } from '@/lib/format';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';

type Props = {
    /** `can.lend` dari server; false tanpa peminjaman berjalan = tidak dirender sama sekali. */
    allowed: boolean;
    /** Alasan terhalang dari server (S-01); terisi = Pinjamkan tampil nonaktif. */
    blockedReason: string | null;
    /** Peminjaman terbuka (`current_loan`); dibaca dari barisnya, bukan dari `is_on_loan`. */
    currentLoan: CurrentLoan | null;
    /** `can.return_loan` dari server. */
    canReturn: boolean;
    asset: LoanAsset;
    /** `loan_options`; null bila terhalang, sudah dipinjam, atau tanpa wewenang. */
    options: LoanOptions | null;
    /** Kelas tambahan tombol Pinjamkan (tinggi seragam header desktop, #196); tanpa ini tampilan lama. */
    buttonClassName?: string;
    /** Bila ada (termasuk null), alasan terhalang dirender di wadah ini lewat portal (header desktop, #196). */
    reasonContainer?: HTMLElement | null;
};

/** Keadaan aksi peminjaman yang ditampilkan (satu predikat, G-143). */
export type LoanActionState =
    | 'none'
    | 'lend'
    | 'lend_blocked'
    | 'return'
    | 'panel_only';

/**
 * Satu-satunya predikat aksi peminjaman di Detail Aset dan kartu scan (G-143):
 * dibaca dari `currentLoan`, BUKAN dari `is_on_loan`. Ada peminjaman berjalan =
 * panel (`return` bila berwenang mengembalikan, selain itu `panel_only`);
 * Pinjamkan tidak pernah ada bersamanya. Tanpa wewenang = `none`; terhalang =
 * `lend_blocked` (nonaktif beralasan, tanpa Kembalikan).
 */
export function loanActionState({
    allowed,
    blockedReason,
    currentLoan,
    canReturn,
}: {
    allowed: boolean;
    blockedReason: string | null;
    currentLoan: CurrentLoan | null;
    canReturn: boolean;
}): LoanActionState {
    if (currentLoan !== null) {
        return canReturn ? 'return' : 'panel_only';
    }

    if (!allowed) {
        return 'none';
    }

    return blockedReason !== null ? 'lend_blocked' : 'lend';
}

/**
 * Panel peminjaman berjalan beserta tombol Catat Pengembalian bagi yang
 * berwenang (SCR-F06). Dipakai `AssetLoanTrigger` dan header Detail Aset
 * (tata letak ponsel); tombol Kembalikan dibaca dari `currentLoan`.
 */
export function CurrentLoanPanel({
    currentLoan,
    canReturn,
    asset,
}: {
    currentLoan: CurrentLoan;
    canReturn: boolean;
    asset: LoanAsset;
}) {
    const t = useTranslation();
    const [returnOpen, setReturnOpen] = useState(false);

    return (
        <div className="grid max-w-72 justify-items-start gap-2">
            <section
                aria-label={t('asset_loan.current.title')}
                className="bg-surface text-foreground grid w-full gap-1.5 px-3 py-2.5 text-[13px]"
            >
                <h2 className="text-[13px] font-bold">
                    {t('asset_loan.current.title')}
                </h2>
                <dl className="grid gap-1">
                    <Item label={t('asset_loan.current.borrower')}>
                        {currentLoan.borrower.name}
                        <InternalBorrowerTag
                            internalTenant={
                                currentLoan.borrower.internal_tenant
                            }
                            className="ml-1.5"
                        />
                    </Item>
                    <Item label={t('asset_loan.current.institution')}>
                        {currentLoan.borrower.institution}
                    </Item>
                    <Item label={t('asset_loan.current.loan_date')}>
                        {formatCalendarDate(currentLoan.loan_date)}
                    </Item>
                    <Item label={t('asset_loan.current.planned_return_date')}>
                        {formatCalendarDate(currentLoan.planned_return_date)}
                    </Item>
                    {currentLoan.note && (
                        <Item label={t('asset_loan.current.note')}>
                            {currentLoan.note}
                        </Item>
                    )}
                </dl>
                <LoanDue
                    state={currentLoan.state}
                    daysOverdue={currentLoan.days_overdue}
                    daysRemaining={currentLoan.days_remaining}
                />
            </section>

            {canReturn && (
                <>
                    <Button
                        type="button"
                        onClick={() => setReturnOpen(true)}
                        className="min-h-11"
                    >
                        {t('asset_loan.return_trigger')}
                    </Button>
                    <LoanReturnDialog
                        open={returnOpen}
                        onOpenChange={setReturnOpen}
                        assetId={asset.id}
                        assetNumber={asset.asset_number}
                        loan={currentLoan}
                    />
                </>
            )}
        </div>
    );
}

/**
 * Aksi peminjaman di Detail Aset dan kartu scan (SCR-F04/F06, checkpoint 5.4b).
 * Pola `AssetTransferTrigger`: tanpa wewenang dan tanpa peminjaman berjalan tidak
 * ada di DOM. Ada peminjaman berjalan = panel ringkas (tanpa tombol Pinjamkan)
 * plus Catat Pengembalian bagi yang berwenang; tombol Kembalikan dibaca dari
 * `currentLoan`, BUKAN dari `is_on_loan`. Terhalang aturan bisnis (status mengunci,
 * PO aktif, penanda dipinjam tanpa baris terbuka) tampil nonaktif dengan alasan dari
 * server dan TANPA jalan pemulihan; tombol memakai `aria-disabled` supaya tetap
 * dapat difokus dan alasannya terbaca lewat `aria-describedby`. Alasan hanya
 * petunjuk; penolakan sebenarnya tetap dari server saat simpan.
 */
export function AssetLoanTrigger({
    allowed,
    blockedReason,
    currentLoan,
    canReturn,
    asset,
    options,
    buttonClassName,
    reasonContainer,
}: Props) {
    const t = useTranslation();
    const [lendOpen, setLendOpen] = useState(false);
    const blockedId = useId();
    const state = loanActionState({
        allowed,
        blockedReason,
        currentLoan,
        canReturn,
    });

    if (
        currentLoan !== null &&
        (state === 'return' || state === 'panel_only')
    ) {
        return (
            <CurrentLoanPanel
                currentLoan={currentLoan}
                canReturn={canReturn}
                asset={asset}
            />
        );
    }

    if (state === 'none') {
        return null;
    }

    const blocked = state === 'lend_blocked';
    const reasonNode = (
        <p id={blockedId} className="text-foreground text-xs">
            {blockedReason}
        </p>
    );
    const reason =
        reasonContainer === undefined
            ? reasonNode
            : reasonContainer && createPortal(reasonNode, reasonContainer);

    return (
        <div className="grid max-w-64 justify-items-start gap-1">
            <Button
                type="button"
                aria-disabled={blocked}
                aria-describedby={blocked ? blockedId : undefined}
                onClick={() => {
                    if (!blocked) {
                        setLendOpen(true);
                    }
                }}
                className={cn(
                    'aria-disabled:hover:bg-primary min-h-11 aria-disabled:opacity-45',
                    buttonClassName,
                )}
            >
                {t('asset_loan.trigger')}
            </Button>
            {blocked && reason}
            {!blocked && options !== null && (
                <AssetLoanDialog
                    open={lendOpen}
                    onOpenChange={setLendOpen}
                    asset={asset}
                    options={options}
                />
            )}
        </div>
    );
}

function Item({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="flex flex-wrap gap-x-1.5">
            <dt className="text-foreground/70">{label}:</dt>
            <dd>{children}</dd>
        </div>
    );
}
