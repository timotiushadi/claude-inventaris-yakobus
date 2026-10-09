import { Link } from '@inertiajs/react';
import { ImageOff } from 'lucide-react';
import { useEffect, useRef } from 'react';
import AssetController from '@/actions/App/Http/Controllers/Assets/AssetController';
import type { ChangeableStatus } from '@/components/assets/asset-status-change-dialog';
import { AssetStatusChangeTrigger } from '@/components/assets/asset-status-change-trigger';
import type { TransferOptions } from '@/components/assets/asset-transfer-dialog';
import { AssetTransferTrigger } from '@/components/assets/asset-transfer-trigger';
import { ConditionChip } from '@/components/assets/condition-chip';
import { StatusBadge } from '@/components/assets/status-badge';
import type { AssetStatus } from '@/components/assets/status-badge';
import { ZoomablePhoto } from '@/components/photos/photo-zoom-dialog';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/lib/translations';
import { index as scanIndex } from '@/routes/scan';

export type ScanResult = {
    id: string;
    location_id: string;
    asset_number: string;
    name: string;
    category: string;
    room: string;
    main_location: string | null;
    status: AssetStatus;
    is_on_loan: boolean;
    photo_url: string | null;
    can: { view_detail: boolean; change_status: boolean; move: boolean };
    changeable_statuses: ChangeableStatus[];
    change_status_blocked_reason: string | null;
    move_blocked_reason: string | null;
    transfer_options: TransferOptions | null;
};

/**
 * Kartu ringkas hasil baca aset (SCR-D01, checkpoint 4.6, G-50). Aksi yang
 * dirender Lihat Detail, Ubah Status, dan Pindahkan (SCR-F02, 5.1b: dialog
 * yang sama dengan Detail Aset; setelah pindah pengguna mendarat di Detail Aset);
 * Pinjamkan, Sesi Audit, dan Keranjang Pemindahan Massal belum dirender karena
 * modulnya belum ada. Wewenang dan keadaan terkunci datang dari server.
 */
export function ScanResultCard({ result }: { result: ScanResult }) {
    const t = useTranslation();
    const headingRef = useRef<HTMLHeadingElement>(null);

    // Fokus pindah ke judul kartu agar pembaca layar mengumumkan hasil baca.
    useEffect(() => {
        headingRef.current?.focus();
    }, []);

    return (
        <section
            aria-label={t('asset_scan.card.title')}
            className="border-divider grid gap-4 border p-4"
        >
            <div className="flex items-start gap-4">
                {result.photo_url ? (
                    <ZoomablePhoto
                        photos={[{ url: result.photo_url, isPrimary: true }]}
                        title={result.asset_number}
                        label={t('photo_zoom.open_asset', {
                            name: result.name,
                        })}
                        className="size-24 shrink-0"
                        imgClassName="size-24 object-cover"
                    />
                ) : (
                    <div className="bg-surface text-foreground/70 flex size-24 shrink-0 flex-col items-center justify-center gap-1 text-center text-[11px]">
                        <ImageOff aria-hidden="true" className="size-5" />
                        {t('asset_scan.card.no_photo')}
                    </div>
                )}

                <div className="grid min-w-0 flex-1 gap-2">
                    <p className="font-mono text-xs">{result.asset_number}</p>
                    <h2
                        ref={headingRef}
                        tabIndex={-1}
                        className="text-h5 text-foreground font-extrabold outline-none"
                    >
                        {result.name}
                    </h2>
                    <div className="grid justify-items-start gap-1.5">
                        <StatusBadge status={result.status} />
                        {result.is_on_loan && <ConditionChip kind="on_loan" />}
                    </div>
                </div>
            </div>

            <dl className="text-foreground grid gap-1 text-[13px]">
                <div className="flex gap-2">
                    <dt className="font-semibold">
                        {t('asset_scan.card.category')}
                    </dt>
                    <dd>{result.category}</dd>
                </div>
                <div className="flex gap-2">
                    <dt className="font-semibold">
                        {t('asset_scan.card.location')}
                    </dt>
                    <dd>
                        {result.main_location
                            ? `${result.main_location} › ${result.room}`
                            : result.room}
                    </dd>
                </div>
            </dl>

            <div className="flex flex-wrap items-start gap-2">
                {result.can.view_detail && (
                    <Button asChild className="min-h-11">
                        <Link href={AssetController.show(result.id)}>
                            {t('asset_scan.view_detail')}
                        </Link>
                    </Button>
                )}

                <AssetStatusChangeTrigger
                    allowed={result.can.change_status}
                    blockedReason={result.change_status_blocked_reason}
                    asset={{
                        id: result.id,
                        asset_number: result.asset_number,
                        status: result.status,
                    }}
                    statuses={result.changeable_statuses}
                />

                <AssetTransferTrigger
                    allowed={result.can.move}
                    blockedReason={result.move_blocked_reason}
                    asset={{
                        id: result.id,
                        asset_number: result.asset_number,
                        location_id: result.location_id,
                        room: result.room,
                        main_location: result.main_location,
                    }}
                    options={result.transfer_options}
                />

                <Button variant="outline" asChild className="min-h-11">
                    <Link href={scanIndex()}>{t('asset_scan.scan_again')}</Link>
                </Button>
            </div>
        </section>
    );
}
