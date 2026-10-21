import { Head, Link } from '@inertiajs/react';
import QRCode from 'qrcode';
import { useEffect, useState } from 'react';
import AssetController from '@/actions/App/Http/Controllers/Assets/AssetController';
import AssetDraftController from '@/actions/App/Http/Controllers/Assets/AssetDraftController';
import AssetFinalizationController from '@/actions/App/Http/Controllers/Assets/AssetFinalizationController';
import AssetStickerController from '@/actions/App/Http/Controllers/Assets/AssetStickerController';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/lib/translations';

type Props = {
    asset: {
        id: string;
        asset_number: string;
        item_name: string;
        category: string;
        room: string;
        division: string;
        status: string;
        photo_url: string | null;
    };
};

/**
 * Hasil SCR-C09 (checkpoint 4.2a): nomor aset terbit, QR tampil, status awal
 * Baik (BR-109). QR aset berisi nomor aset polos (K-05, FR-06), dibuat di
 * peramban -- tidak butuh internet untuk dibaca (NFR-04). Tombol Cetak
 * Stiker QR membuka SCR-C10 (checkpoint 4.2c).
 */
export default function AssetFinalized({ asset }: Props) {
    const t = useTranslation();
    const [qr, setQr] = useState<string | null>(null);
    const [qrFailed, setQrFailed] = useState(false);

    useEffect(() => {
        QRCode.toDataURL(asset.asset_number, { width: 240, margin: 1 })
            .then(setQr)
            .catch(() => setQrFailed(true));
    }, [asset.asset_number]);

    return (
        <>
            <Head title={t('asset_finalize.result.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <h1 className="text-h5 text-foreground font-extrabold">
                    {t('asset_finalize.result.title')}
                </h1>
                <p className="bg-surface text-foreground max-w-2xl px-3 py-2.5 text-[13px]">
                    {t('asset_finalize.result.lead', { status: asset.status })}
                </p>

                <div className="flex max-w-2xl flex-col gap-4 sm:flex-row">
                    <div className="flex flex-col items-center gap-2">
                        {qr ? (
                            <img
                                src={qr}
                                alt={t('asset_finalize.result.qr')}
                                className="size-48"
                            />
                        ) : (
                            qrFailed && (
                                <p className="text-destructive text-sm">
                                    {t('asset_finalize.result.qr_failed')}
                                </p>
                            )
                        )}
                    </div>
                    <dl className="grid flex-1 grid-cols-1 gap-x-4 gap-y-2 text-sm sm:grid-cols-[10rem_1fr]">
                        <dt className="text-foreground/70">
                            {t('asset_finalize.result.number')}
                        </dt>
                        <dd className="text-foreground font-mono text-lg font-extrabold">
                            {asset.asset_number}
                        </dd>
                        <dt className="text-foreground/70">
                            {t('asset_finalize.fields.item')}
                        </dt>
                        <dd className="text-foreground font-bold">
                            {asset.item_name}
                        </dd>
                        <dt className="text-foreground/70">
                            {t('asset_finalize.fields.category')}
                        </dt>
                        <dd className="text-foreground">{asset.category}</dd>
                        <dt className="text-foreground/70">
                            {t('asset_finalize.fields.room')}
                        </dt>
                        <dd className="text-foreground">{asset.room}</dd>
                        <dt className="text-foreground/70">
                            {t('asset_finalize.fields.division')}
                        </dt>
                        <dd className="text-foreground">{asset.division}</dd>
                        <dt className="text-foreground/70">
                            {t('asset_finalize.result.status')}
                        </dt>
                        <dd className="text-foreground">{asset.status}</dd>
                    </dl>
                </div>

                <p className="text-foreground/70 text-xs">
                    {t('asset_finalize.result.sticker_pending')}
                </p>

                <div className="flex flex-wrap gap-2">
                    <Button asChild>
                        <Link
                            href={`${AssetStickerController.index().url}?ids[]=${encodeURIComponent(asset.id)}`}
                        >
                            {t('asset_finalize.result.print_sticker')}
                        </Link>
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href={AssetController.show(asset.id)}>
                            {t('asset_finalize.result.open_detail')}
                        </Link>
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href={AssetDraftController.create()}>
                            {t('asset_finalize.result.another')}
                        </Link>
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href={AssetDraftController.index()}>
                            {t('asset_finalize.result.drafts')}
                        </Link>
                    </Button>
                </div>
            </div>
        </>
    );
}

/** Butir terakhir = URL halaman ini sendiri (issue #192); "Aset" menuju Daftar Aset. */
AssetFinalized.layout = (props: { asset: { id: string } }) => ({
    breadcrumbs: [
        {
            titleKey: 'asset_breadcrumb.asset',
            href: AssetController.index(),
        },
        {
            titleKey: 'asset_breadcrumb.finalized',
            href: AssetFinalizationController.finalized(props.asset.id),
        },
    ],
});
