import { Head, Link } from '@inertiajs/react';
import PurchaseOrderScreenController from '@/actions/App/Http/Controllers/PurchaseOrders/PurchaseOrderScreenController';
import { PoPrintPortal, PoSheet } from '@/components/purchase-orders/po-sheet';
import type { PoPrintProps } from '@/components/purchase-orders/types';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/lib/translations';

/**
 * SCR-G07 Cetak PO (`purchase-orders.print`, checkpoint 6.6b, Q1 = A): layar pratinjau di dalam kerangka aplikasi
 * (indikator tenant tetap terlihat, K-03) dengan tombol Cetak (`window.print`) dan petunjuk "Simpan sebagai PDF"
 * (tanpa dependensi PDF). Hanya HASIL CETAK yang tanpa kerangka: salinan lembar di portal luar `#app`
 * (`PoPrintPortal`). Panel peringatan "identitas penerbit belum lengkap" (6.6c; keputusan pemilik: alamat, telepon, ATAU logo kosong) hanya di pratinjau dan tidak
 * ikut tercetak. Terbuka di semua status bagi pemegang `maintenance.view`; mencetak ulang tidak diblokir.
 */
export default function PurchaseOrdersPrint({ id, sheet }: PoPrintProps) {
    const t = useTranslation();

    // Tunggu semua gambar lembar (logo) terdekode sebelum dialog cetak dibuka; galat decode ditelan (cetak tetap jalan,
    // logo bisa saja belum tampil). Ctrl+P biasa tidak lewat jalur ini (risiko diterima, G-292).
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
                title={t('purchase_order.print.title', {
                    number: sheet.po_number,
                })}
            />

            <div className="flex h-full max-w-[860px] flex-1 flex-col gap-5 p-4">
                <div className="grid gap-1">
                    <h1 className="text-h5 text-foreground font-extrabold">
                        {t('purchase_order.print.title', {
                            number: sheet.po_number,
                        })}
                    </h1>
                    <p className="text-foreground text-[13px]">
                        {t('purchase_order.print.hint')}
                    </p>
                    <p className="text-foreground/70 text-xs">
                        {t('purchase_order.print.pdf_hint')}
                    </p>
                </div>

                {(sheet.issuer.address === null ||
                    sheet.issuer.phone === null ||
                    sheet.issuer.logo_url === null) && (
                    <p
                        role="note"
                        className="bg-surface text-foreground px-3 py-2.5 text-[13px]"
                    >
                        {t('purchase_order.print.identity_missing')}
                    </p>
                )}

                <div className="flex flex-wrap gap-2">
                    <Button
                        type="button"
                        onClick={() => void print()}
                        className="min-h-11"
                    >
                        {t('purchase_order.print.now')}
                    </Button>
                    <Button asChild variant="outline" className="min-h-11">
                        <Link href={PurchaseOrderScreenController.show(id)}>
                            {t('purchase_order.print.back')}
                        </Link>
                    </Button>
                </div>

                <div className="overflow-x-auto">
                    <div className="border-divider w-[21cm] max-w-none border">
                        <PoSheet sheet={sheet} />
                    </div>
                </div>
            </div>

            <PoPrintPortal sheet={sheet} />
        </>
    );
}

PurchaseOrdersPrint.layout = (props: PoPrintProps) => ({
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
            titleKey: 'purchase_order.print.breadcrumb',
            href: PurchaseOrderScreenController.print(props.id),
        },
    ],
});
