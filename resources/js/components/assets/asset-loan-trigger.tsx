import { useId, useState } from 'react';
import type { ReactNode } from 'react';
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
};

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
}: Props) {
    const t = useTranslation();
    const [lendOpen, setLendOpen] = useState(false);
    const [returnOpen, setReturnOpen] = useState(false);
    const blockedId = useId();

    if (currentLoan !== null) {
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
                        <Item
                            label={t('asset_loan.current.planned_return_date')}
                        >
                            {formatCalendarDate(
                                currentLoan.planned_return_date,
                            )}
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

    if (!allowed) {
        return null;
    }

    const blocked = blockedReason !== null;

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
                className="aria-disabled:hover:bg-primary min-h-11 aria-disabled:opacity-45"
            >
                {t('asset_loan.trigger')}
            </Button>
            {blocked && (
                <p id={blockedId} className="text-foreground text-xs">
                    {blockedReason}
                </p>
            )}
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
