import { useId, useState } from 'react';
import { AssetStatusChangeDialog } from '@/components/assets/asset-status-change-dialog';
import type { ChangeableStatus } from '@/components/assets/asset-status-change-dialog';
import type { AssetStatus } from '@/components/assets/status-badge';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/lib/translations';

type Props = {
    /** `can.change_status` dari server; false = tombol tidak dirender sama sekali. */
    allowed: boolean;
    /** Alasan terkunci dari server (S-01, ST-P4); terisi = tombol tampil nonaktif. */
    blockedReason: string | null;
    asset: { id: string; asset_number: string; status: AssetStatus };
    statuses: ChangeableStatus[];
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
}: Props) {
    const t = useTranslation();
    const [open, setOpen] = useState(false);
    const blockedId = useId();

    if (!allowed) {
        return null;
    }

    const blocked = blockedReason !== null;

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
                className="aria-disabled:hover:bg-primary min-h-11 aria-disabled:opacity-45"
            >
                {t('asset_status_change.trigger')}
            </Button>
            {blocked && (
                <p id={blockedId} className="text-foreground text-xs">
                    {blockedReason}
                </p>
            )}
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
