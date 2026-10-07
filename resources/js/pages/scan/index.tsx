import { Head } from '@inertiajs/react';
import { useTranslation } from '@/lib/translations';

/**
 * SCR-D01 Pemindai QR Aset -- stub sementara checkpoint 4.6 tahap 1 (backend).
 * Layar sungguhan (kamera, input manual, kartu ringkas) dikerjakan di tahap 2.
 */
export default function ScanIndex() {
    const t = useTranslation();

    return (
        <>
            <Head title={t('asset_scan.title')} />
            <div className="p-4">
                <h1 className="text-h5 text-foreground font-extrabold">
                    {t('asset_scan.title')}
                </h1>
            </div>
        </>
    );
}
