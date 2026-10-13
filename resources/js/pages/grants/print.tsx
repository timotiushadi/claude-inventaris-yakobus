import { Head, Link } from '@inertiajs/react';
import GrantController from '@/actions/App/Http/Controllers/Movements/GrantController';
import TransferLedgerController from '@/actions/App/Http/Controllers/Movements/TransferLedgerController';
import { GrantSheet } from '@/components/grants/grant-sheet';
import type { GrantPageProps } from '@/components/grants/types';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/lib/translations';

/**
 * Halaman cetak BA Hibah (SCR-F12 `print`, checkpoint 5.6a): hanya lembar BA dan tiga kolom tanda
 * tangan; saat mencetak hanya lembar yang tampil (CSS cetak di `GrantSheet`, tanpa dependensi baru).
 * Tombol Cetak membuka jendela cetak peramban; mencetak ulang tidak diblokir.
 */
export default function GrantPrint({ transfer, signers }: GrantPageProps) {
    const t = useTranslation();

    return (
        <>
            <Head
                title={t('grant_document.print.title', {
                    number: transfer.transfer_number,
                })}
            />

            <div className="flex h-full max-w-[860px] flex-1 flex-col gap-5 p-4">
                <div className="grid gap-1">
                    <h1 className="text-h5 text-foreground font-extrabold">
                        {t('grant_document.print.title', {
                            number: transfer.transfer_number,
                        })}
                    </h1>
                    <p className="text-foreground text-[13px]">
                        {t('grant_document.print.hint')}
                    </p>
                </div>

                <div className="flex flex-wrap gap-2">
                    <Button
                        type="button"
                        onClick={() => window.print()}
                        className="min-h-11"
                    >
                        {t('grant_document.print.now')}
                    </Button>
                    <Button asChild variant="outline" className="min-h-11">
                        <Link href={GrantController.show(transfer.id)}>
                            {t('grant_document.print.back')}
                        </Link>
                    </Button>
                </div>

                <GrantSheet transfer={transfer} signers={signers} />
            </div>
        </>
    );
}

GrantPrint.layout = (props: GrantPageProps) => ({
    breadcrumbs: [
        {
            titleKey: 'transfer_ledger.title',
            href: TransferLedgerController.index(),
        },
        {
            titleKey: 'grant_document.breadcrumb',
            href: GrantController.show(props.transfer.id),
        },
        {
            titleKey: 'grant_document.print.open',
            href: GrantController.print(props.transfer.id),
        },
    ],
});
