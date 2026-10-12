import { InternalBorrowerTag } from '@/components/loans/internal-borrower-tag';
import { LoanDue } from '@/components/loans/loan-due';
import type { LoanHistoryEntry } from '@/components/loans/types';
import { formatCalendarDate } from '@/lib/format';
import { useTranslation } from '@/lib/translations';

/**
 * Bagian Riwayat Peminjaman di tab Riwayat Pemindahan Detail Aset (SCR-C03,
 * checkpoint 5.4b), hanya-tambah (BR-20, S-04): tanpa tombol ubah atau hapus.
 * Server mengirim SEMUA peminjaman aset ini, terbaru di atas, hanya bagi
 * pemegang `movement.view`. Keadaan (berjalan, terlambat, dikembalikan) dari
 * server dan ditulis sebagai teks, bukan hanya warna. Hanya nama dan instansi
 * Peminjam; telepon dan alamat tidak pernah dikirim.
 */
export function AssetLoanHistory({ loans }: { loans: LoanHistoryEntry[] }) {
    const t = useTranslation();

    return (
        <section className="grid gap-3">
            <h2 className="text-foreground text-sm font-extrabold">
                {t('asset_detail.loans_title')}
            </h2>

            {loans.length === 0 ? (
                <p className="text-foreground py-2 text-sm">
                    {t('asset_detail.loans_empty')}
                </p>
            ) : (
                <ol className="border-divider ml-2 border-l">
                    {loans.map((loan) => (
                        <li key={loan.id} className="relative pb-5 pl-5">
                            <span
                                aria-hidden="true"
                                className="bg-foreground absolute top-1.5 -left-[5px] size-2.5"
                            />
                            <p className="text-foreground text-sm font-bold">
                                {t('movement_history.loan.borrower', {
                                    name: loan.borrower.name,
                                    institution: loan.borrower.institution,
                                })}
                            </p>
                            <InternalBorrowerTag
                                internalTenant={loan.borrower.internal_tenant}
                                className="block"
                            />
                            <p className="text-foreground text-[13px]">
                                {t('movement_history.loan.loan_date', {
                                    date: formatCalendarDate(loan.loan_date),
                                })}
                                {' · '}
                                {t('movement_history.loan.planned', {
                                    date: formatCalendarDate(
                                        loan.planned_return_date,
                                    ),
                                })}
                                {' · '}
                                {loan.actual_return_date
                                    ? t('movement_history.loan.returned_on', {
                                          date: formatCalendarDate(
                                              loan.actual_return_date,
                                          ),
                                      })
                                    : t('movement_history.loan.not_returned')}
                            </p>
                            <p className="mt-0.5">
                                <LoanDue
                                    state={loan.state}
                                    daysOverdue={loan.days_overdue}
                                    daysRemaining={null}
                                />
                            </p>
                            {loan.note && (
                                <p className="text-foreground/70 text-xs">
                                    {loan.note}
                                </p>
                            )}
                            <p className="text-foreground/70 text-xs">
                                {t('movement_history.by', {
                                    name: loan.creator,
                                })}
                            </p>
                        </li>
                    ))}
                </ol>
            )}
        </section>
    );
}
