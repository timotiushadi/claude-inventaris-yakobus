import PurchaseOrderDocumentController from '@/actions/App/Http/Controllers/PurchaseOrders/PurchaseOrderDocumentController';
import type {
    PoConfirmation,
    PoDetailOrder,
} from '@/components/purchase-orders/types';
import { formatDateTimeWib } from '@/lib/format';
import { useTranslation } from '@/lib/translations';

const linkClass =
    'text-foreground inline-flex min-h-11 items-center text-[13px] font-bold underline underline-offset-2';

/**
 * Isi tab Dokumen Detail PO (SCR-G06, checkpoint 6.6b, ST-P5): berkas penawaran final dan scan bertanda tangan.
 * Server tidak mengirim jalur berkas, hanya `has_offer`/`has_signed_scan`; URL unduh dari Wayfinder
 * (`purchase-orders.offer.file` / `.signed.file`) dan dipakai HANYA bila berkasnya ada. Unduh memakai `<a href>`
 * biasa, BUKAN `Link` Inertia (Link meminta berkas lewat XHR; server menjawab lampiran). Berkas bertanda tangan tidak
 * dapat diganti, jadi tidak ada tombol Ganti. Draft tanpa berkas menampilkan langkah berikutnya (Empty ST-P5).
 */
export function PoDocumentsPanel({
    order,
    canViewDocuments,
    confirmation = null,
}: {
    order: PoDetailOrder;
    canViewDocuments: boolean;
    /** Draft Konfirmasi yang sudah terbit (6.11b); null sebelum terbit. */
    confirmation?: PoConfirmation | null;
}) {
    const t = useTranslation();

    return (
        <section
            aria-labelledby="po-documents-heading"
            className="text-foreground grid gap-4 text-[13px]"
        >
            <h2 id="po-documents-heading" className="text-sm font-extrabold">
                {t('purchase_order.detail.documents.heading')}
            </h2>

            <div className="grid gap-1">
                <p className="text-foreground/70 text-xs">
                    {t('purchase_order.detail.documents.offer_label')}
                </p>
                {order.has_offer && canViewDocuments ? (
                    <a
                        href={
                            PurchaseOrderDocumentController.offer(order.id).url
                        }
                        className={linkClass}
                    >
                        {t('purchase_order.detail.documents.offer_download')}
                    </a>
                ) : (
                    <p>{t('purchase_order.detail.documents.offer_none')}</p>
                )}
            </div>

            <div className="grid gap-1">
                <p className="text-foreground/70 text-xs">
                    {t('purchase_order.detail.documents.signed_label')}
                </p>
                {order.has_signed_scan && canViewDocuments ? (
                    <>
                        <a
                            href={
                                PurchaseOrderDocumentController.signed(order.id)
                                    .url
                            }
                            className={linkClass}
                        >
                            {t(
                                'purchase_order.detail.documents.signed_download',
                            )}
                        </a>
                        {order.issued_at !== null && (
                            <p className="text-foreground/70 text-xs">
                                {t(
                                    'purchase_order.detail.documents.issued_at',
                                    {
                                        at: formatDateTimeWib(order.issued_at),
                                    },
                                )}
                            </p>
                        )}
                    </>
                ) : order.status === 'draft' ? (
                    <p className="bg-surface px-3 py-2.5">
                        {t('purchase_order.detail.documents.signed_none_draft')}
                    </p>
                ) : (
                    <p>{t('purchase_order.detail.documents.signed_none')}</p>
                )}
            </div>
            <div className="grid gap-1">
                <p className="text-foreground/70 text-xs">
                    {t('purchase_order.detail.documents.confirmation_label')}
                </p>
                {order.has_confirmation_scan && canViewDocuments ? (
                    <a
                        href={
                            PurchaseOrderDocumentController.confirmation(
                                order.id,
                            ).url
                        }
                        className={linkClass}
                    >
                        {t(
                            'purchase_order.detail.documents.confirmation_download',
                        )}
                    </a>
                ) : (
                    <p>
                        {t('purchase_order.detail.documents.confirmation_none')}
                    </p>
                )}
                {confirmation !== null && (
                    <p className="text-foreground/70 text-xs">
                        {t(
                            'purchase_order.detail.documents.confirmation_issued',
                            {
                                at: formatDateTimeWib(confirmation.issued_at),
                                name: confirmation.me_name ?? '—',
                            },
                        )}
                    </p>
                )}
            </div>
        </section>
    );
}
