import { Head, router, usePage } from '@inertiajs/react';
import { useCallback, useState } from 'react';
import ScanController from '@/actions/App/Http/Controllers/Scan/ScanController';
import { ManualCodeForm } from '@/components/scan/manual-code-form';
import { QrCamera } from '@/components/scan/qr-camera';
import { ScanResultCard } from '@/components/scan/scan-result-card';
import type { ScanResult } from '@/components/scan/scan-result-card';
import { useTranslation } from '@/lib/translations';

type Props = {
    result: ScanResult | null;
};

/**
 * SCR-D01 Pemindai QR Aset (checkpoint 4.6). Tanpa `result`: kamera dan input
 * manual (input manual selalu ada). Dengan `result`: kartu ringkas aset.
 * Kode dari kamera dikirim ke `scan.resolve`; galat `code` kembali sebagai
 * props errors dan ditampilkan sekali di bawah input, layar tetap di pemindai;
 * kode yang ditolak itu tidak dikirim ulang selama galatnya masih tampil.
 */
export default function ScanIndex({ result }: Props) {
    const t = useTranslation();
    const { errors } = usePage().props as { errors?: { code?: string } };
    const [busy, setBusy] = useState(false);
    const [sentCode, setSentCode] = useState<string | null>(null);

    const onDetected = useCallback((code: string) => {
        setSentCode(code);
        router.post(
            ScanController.resolve().url,
            { code },
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
            },
        );
    }, []);

    return (
        <>
            <Head title={t('asset_scan.title')} />

            <div className="mx-auto flex h-full w-full max-w-md flex-1 flex-col gap-4 p-4">
                <h1 className="text-h5 text-foreground font-extrabold">
                    {t('asset_scan.title')}
                </h1>

                {result ? (
                    <ScanResultCard result={result} />
                ) : (
                    <>
                        <p className="text-foreground text-[13px]">
                            {t('asset_scan.instruction')}
                        </p>
                        <QrCamera
                            onDetected={onDetected}
                            paused={busy}
                            rejectedCode={errors?.code ? sentCode : null}
                        />
                        <ManualCodeForm error={errors?.code} />
                    </>
                )}
            </div>
        </>
    );
}

ScanIndex.layout = {
    breadcrumbs: [
        { titleKey: 'asset_scan.title', href: ScanController.index() },
    ],
};
