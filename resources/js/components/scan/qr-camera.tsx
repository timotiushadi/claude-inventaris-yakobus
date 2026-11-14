import { buttonVariants } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { useTranslation } from '@/lib/translations';
import { QrCameraView } from './qr-camera-view';

export { SAME_CODE_IGNORE_MS, SCAN_INTERVAL_MS } from './qr-camera-view';

type Props = {
    /** Dipanggil sekali per kode terbaca; isi QR apa adanya, tanpa diurai. */
    onDetected: (code: string) => void;
    /** true selama permintaan ke server berjalan: pembacaan ditahan. */
    paused?: boolean;
    /**
     * Kode yang baru ditolak server dan galatnya masih tampil: selama kamera
     * tetap membaca kode yang sama, tidak dikirim ulang, tanpa bip maupun getar.
     */
    rejectedCode?: string | null;
};

/**
 * Pemindai kamera SCR-D01 (checkpoint 4.6). Pembungkus tipis atas `QrCameraView` (6.8c, Q1 = B): logika
 * kamera ada di sana tanpa teks; di sini hanya teks `ui.asset_scan.*` dan gaya tombol aplikasi. Komponen ini
 * hanya melaporkan teks QR; tidak ada keputusan tentang apa artinya (itu di server, `ScanCodeResolver`).
 */
export function QrCamera(props: Props) {
    const t = useTranslation();

    return (
        <QrCameraView
            {...props}
            buttonClassName={cn(
                buttonVariants({ variant: 'outline' }),
                'min-h-11',
            )}
            labels={{
                requesting: t('asset_scan.camera.requesting'),
                scanning: t('asset_scan.camera.scanning'),
                previewLabel: t('asset_scan.camera.preview_label'),
                permissionDenied: t('asset_scan.camera.permission_denied'),
                unavailable: t('asset_scan.camera.unavailable'),
                unsupported: t('asset_scan.camera.unsupported'),
                changeCamera: t('asset_scan.change_camera'),
                torch: t('asset_scan.torch'),
            }}
        />
    );
}
