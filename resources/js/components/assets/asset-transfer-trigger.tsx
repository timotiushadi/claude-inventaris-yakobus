import { useId, useState } from 'react';
import { createPortal } from 'react-dom';
import { AssetTransferDialog } from '@/components/assets/asset-transfer-dialog';
import type {
    TransferAsset,
    TransferOptions,
} from '@/components/assets/asset-transfer-dialog';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';

type Props = {
    /** `can.move` dari server; false = tombol tidak dirender sama sekali. */
    allowed: boolean;
    /** Alasan terhalang dari server (S-01, ST-P4); terisi = tombol tampil nonaktif. */
    blockedReason: string | null;
    asset: TransferAsset;
    /** `transfer_options`; null bila terhalang atau tanpa wewenang. */
    options: TransferOptions | null;
    /** Hanya tata letak pembungkus (mis. batas lebar di kolom sempit ponsel); tanpa pengaruh pada logika. */
    className?: string;
    /** Kelas tambahan tombol (mis. `headerControlClass` di header ponsel, G-191); tanpa ini tampilan lama. */
    buttonClassName?: string;
    /** Kelas tambahan paragraf alasan terhalang (mis. `col-span-full` bila pembungkus `contents`). */
    reasonClassName?: string;
    /** Bila ada (termasuk null), alasan terhalang dirender di wadah ini lewat portal, bukan di bawah tombol (header desktop, #196). */
    reasonContainer?: HTMLElement | null;
};

/**
 * Tombol pemicu dialog Pindahkan Aset (SCR-F02, checkpoint 5.1b). Pola
 * `AssetStatusChangeTrigger`: tanpa wewenang tidak ada di DOM; terhalang
 * aturan bisnis (status mengunci, sedang dipinjam, PO aktif) tampil nonaktif
 * dengan alasan dari server. Tombol memakai `aria-disabled`, bukan `disabled`,
 * supaya tetap dapat difokus dan alasannya terbaca lewat `aria-describedby`.
 * Alasan hanya petunjuk; penolakan sebenarnya tetap dari server saat simpan.
 */
export function AssetTransferTrigger({
    allowed,
    blockedReason,
    asset,
    options,
    className,
    buttonClassName,
    reasonClassName,
    reasonContainer,
}: Props) {
    const t = useTranslation();
    const [open, setOpen] = useState(false);
    const blockedId = useId();

    if (!allowed) {
        return null;
    }

    const blocked = blockedReason !== null;
    const reasonNode = (
        <p
            id={blockedId}
            className={cn('text-foreground text-xs', reasonClassName)}
        >
            {blockedReason}
        </p>
    );
    const reason =
        reasonContainer === undefined
            ? reasonNode
            : reasonContainer && createPortal(reasonNode, reasonContainer);

    return (
        <div
            className={cn('grid max-w-64 justify-items-start gap-1', className)}
        >
            <Button
                type="button"
                data-tour="asset.detail.move"
                aria-disabled={blocked}
                aria-describedby={blocked ? blockedId : undefined}
                onClick={() => {
                    if (!blocked) {
                        setOpen(true);
                    }
                }}
                className={cn(
                    'aria-disabled:hover:bg-primary min-h-11 aria-disabled:opacity-45',
                    buttonClassName,
                )}
            >
                {t('asset_transfer.trigger')}
            </Button>
            {blocked && reason}
            {!blocked && options !== null && (
                <AssetTransferDialog
                    open={open}
                    onOpenChange={setOpen}
                    asset={asset}
                    options={options}
                />
            )}
        </div>
    );
}
