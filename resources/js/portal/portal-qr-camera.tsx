import { useRef } from 'react';
import { QrCameraView } from '@/components/scan/qr-camera-view';
import { useTranslation } from '@/lib/translations';

/**
 * Selang minimum sebelum kode YANG SAMA dikirim lagi (ms). Kamera membaca ±5 kali per detik dan permintaan
 * pindai ikut batas laju `portal-page` (120/menit): tanpa penahan, QR yang dibiarkan di depan kamera
 * menghabiskan jatah dan berujung 429 (checkpoint 6.8c, M-2, DA-6.8c-2).
 */
export const PORTAL_SAME_CODE_HOLD_MS = 3000;

type Props = {
    /** Dipanggil untuk kode terbaca (isi QR apa adanya); kode sama tidak diteruskan dalam 3 detik. */
    onDetected: (code: string) => void;
    /** true selama permintaan pindai berjalan: pembacaan berhenti. */
    paused?: boolean;
    /** Kode terakhir yang sudah dijawab final: selama masih di depan kamera tidak dibunyikan dan tidak dikirim ulang. */
    rejectedCode?: string | null;
};

/**
 * Pembaca kamera Portal Vendor: pembungkus tipis `QrCameraView` dengan teks grup `portal` (`scan.camera.*`)
 * dan penahan kode sama. Klien tidak mengurai isi QR.
 */
export function PortalQrCamera({
    onDetected,
    paused = false,
    rejectedCode = null,
}: Props) {
    const t = useTranslation();
    const last = useRef<{ code: string; at: number } | null>(null);

    const handleDetected = (code: string): void => {
        const now = Date.now();
        const previous = last.current;

        if (
            previous !== null &&
            previous.code === code &&
            now - previous.at < PORTAL_SAME_CODE_HOLD_MS
        ) {
            return;
        }

        last.current = { code, at: now };
        onDetected(code);
    };

    return (
        <QrCameraView
            onDetected={handleDetected}
            paused={paused}
            rejectedCode={rejectedCode}
            buttonClassName="border-divider text-foreground inline-flex min-h-11 items-center gap-2 border px-3 text-[13px]"
            labels={{
                requesting: t('scan.camera.requesting'),
                scanning: t('scan.camera.scanning'),
                previewLabel: t('scan.camera.preview_label'),
                permissionDenied: t('scan.camera.permission_denied'),
                unavailable: t('scan.camera.unavailable'),
                unsupported: t('scan.camera.unsupported'),
                changeCamera: t('scan.camera.change_camera'),
                torch: t('scan.camera.torch'),
            }}
        />
    );
}
