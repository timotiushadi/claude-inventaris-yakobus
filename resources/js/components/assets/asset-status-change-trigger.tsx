import { useId, useState } from 'react';
import { createPortal } from 'react-dom';
import { AssetStatusChangeDialog } from '@/components/assets/asset-status-change-dialog';
import type { ChangeableStatus } from '@/components/assets/asset-status-change-dialog';
import type { AssetStatus } from '@/components/assets/status-badge';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';

type Props = {
    /** `can.change_status` dari server; false = tombol tidak dirender sama sekali. */
    allowed: boolean;
    /** Alasan terkunci dari server (S-01, ST-P4); terisi = tombol tampil nonaktif. */
    blockedReason: string | null;
    asset: { id: string; asset_number: string; status: AssetStatus };
    statuses: ChangeableStatus[];
    /** Kelas tambahan tombol (mis. tinggi seragam header desktop, #196); tanpa ini tampilan lama. */
    buttonClassName?: string;
    /** Bila ada (termasuk null), alasan terhalang dirender di wadah ini lewat portal, bukan di bawah tombol; null = wadah belum terpasang, alasan menunggu. */
    reasonContainer?: HTMLElement | null;
};

/**
 * Tombol pemicu dialog Ubah Status (SCR-C16). Tanpa wewenang: tidak ada di
 * DOM. Terkunci aturan: tampil nonaktif dengan alasan dari server di
 * sebelahnya. Tombol memakai `aria-disabled`, bukan atribut `disabled`, agar
 * tetap dapat difokus dan alasannya terbaca pembaca layar lewat
 * `aria-describedby`.
 */
export function AssetStatusChangeTrigger({
    allowed,
    blockedReason,
    asset,
    statuses,
    buttonClassName,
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
        <p id={blockedId} className="text-foreground text-xs">
            {blockedReason}
        </p>
    );
    const reason =
        reasonContainer === undefined
            ? reasonNode
            : reasonContainer && createPortal(reasonNode, reasonContainer);

    return (
        <div className="grid max-w-64 justify-items-start gap-1">
            <Button
                type="button"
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
                {t('asset_status_change.trigger')}
            </Button>
            {blocked && reason}
            {!blocked && (
                <AssetStatusChangeDialog
                    open={open}
                    onOpenChange={setOpen}
                    asset={asset}
                    statuses={statuses}
                />
            )}
        </div>
    );
}
