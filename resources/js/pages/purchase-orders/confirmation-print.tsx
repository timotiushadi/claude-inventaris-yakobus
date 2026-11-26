import { Head, Link } from '@inertiajs/react';
import PurchaseOrderScreenController from '@/actions/App/Http/Controllers/PurchaseOrders/PurchaseOrderScreenController';
import {
    ConfirmationPrintPortal,
    ConfirmationSheet,
} from '@/components/purchase-orders/confirmation-sheet';
import type { ConfirmationPrintProps } from '@/components/purchase-orders/types';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/lib/translations';

/**
 * SCR-G12 Cetak Draft Konfirmasi (`purchase-orders.confirmation.print`, checkpoint 6.11b): pratinjau di dalam kerangka aplikasi
 * dengan tombol Cetak (`window.print`) dan petunjuk "Simpan sebagai PDF"; hanya HASIL CETAK yang tanpa kerangka (salinan lembar
 * di portal luar `#app`). Hanya ada bila Draft Konfirmasi sudah terbit (server 404 selainnya). Cetak menunggu semua gambar lembar
 * (logo) terdekode; galat decode ditelan.
 */
export default function PurchaseOrdersConfirmationPrint({
    id,
    sheet,
}: ConfirmationPrintProps) {
    const t = useTranslation();

    const print = async () => {
        const images = Array.from(
            document.querySelectorAll<HTMLImageElement>(
                '[data-po-print-root] img',
            ),
        );

        await Promise.all(
            images.map(async (image) => {
                try {
                    await image.decode?.();
                } catch {
                    // diabaikan
                }
            }),
        );

        window.print();
    };

    return (
        <>
            <Head
                title={t('purchase_order.confirmation.print.title', {
                    number: sheet.po_number,
                })}
            />

            <div className="flex h-full max-w-[860px] flex-1 flex-col gap-5 p-4">
                <div className="grid gap-1">
                    <h1 className="text-h5 text-foreground font-extrabold">
                        {t('purchase_order.confirmation.print.title', {
                            number: sheet.po_number,
                        })}
                    </h1>
                    <p className="text-foreground text-[13px]">
                        {t('purchase_order.confirmation.print.hint')}
                    </p>
                    <p className="text-foreground/70 text-xs">
                        {t('purchase_order.confirmation.print.pdf_hint')}
                    </p>
                </div>

                {(sheet.issuer.address === null ||
                    sheet.issuer.phone === null ||
                    sheet.issuer.logo_url === null) && (
                    <p
                        role="note"
                        className="bg-surface text-foreground px-3 py-2.5 text-[13px]"
                    >
                        {t(
                            'purchase_order.confirmation.print.identity_missing',
                        )}
                    </p>
                )}

                <div className="flex flex-wrap gap-2">
                    <Button
                        type="button"
                        onClick={() => void print()}
                        className="min-h-11"
                    >
                        {t('purchase_order.confirmation.print.now')}
                    </Button>
                    <Button asChild variant="outline" className="min-h-11">
                        <Link href={PurchaseOrderScreenController.show(id)}>
                            {t('purchase_order.confirmation.print.back')}
                        </Link>
                    </Button>
                </div>

                <div className="overflow-x-auto">
                    <div className="border-divider w-[21cm] max-w-none border">
                        <ConfirmationSheet sheet={sheet} />
                    </div>
                </div>
            </div>

            <ConfirmationPrintPortal sheet={sheet} />
        </>
    );
}

PurchaseOrdersConfirmationPrint.layout = (props: ConfirmationPrintProps) => ({
    breadcrumbs: [
        {
            titleKey: 'purchase_order.list.title',
            href: PurchaseOrderScreenController.index(),
        },
        {
            titleKey: 'purchase_order.detail.breadcrumb',
            href: PurchaseOrderScreenController.show(props.id),
        },
        {
            titleKey: 'purchase_order.confirmation.print.breadcrumb',
            href: PurchaseOrderScreenController.confirmationPrint(props.id),
        },
    ],
});
