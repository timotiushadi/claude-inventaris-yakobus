import { Link } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import { useId, useRef, useState } from 'react';
import AssetEditController from '@/actions/App/Http/Controllers/Assets/AssetEditController';
import AssetGrantController from '@/actions/App/Http/Controllers/Assets/AssetGrantController';
import AssetStickerController from '@/actions/App/Http/Controllers/Assets/AssetStickerController';
import { AssetLoanDialog } from '@/components/assets/asset-loan-dialog';
import { AssetStatusChangeDialog } from '@/components/assets/asset-status-change-dialog';
import type { ChangeableStatus } from '@/components/assets/asset-status-change-dialog';
import { loanActionState } from '@/components/assets/asset-loan-trigger';
import {
    menuContentClass,
    menuItemClass,
    headerControlClass,
    useDeferredMenuAction,
} from '@/components/assets/asset-menu';
import type { AssetStatus } from '@/components/assets/status-badge';
import type {
    CurrentLoan,
    LoanAsset,
    LoanOptions,
} from '@/components/loans/types';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useTranslation } from '@/lib/translations';

type Props = {
    asset: LoanAsset;
    /**
     * Ubah Status (SCR-C16): butir PERTAMA menu, membuka dialog lama. Tanpa
     * `allowed` butir tidak dirender; `blockedReason` terisi = nonaktif
     * beralasan; daftar kosong tanpa halangan = nonaktif dengan keterangan.
     */
    statusChange: {
        allowed: boolean;
        blockedReason: string | null;
        asset: { id: string; asset_number: string; status: AssetStatus };
        /** `changeable_statuses` APA ADANYA: satu-satunya filter ada di server. */
        statuses: ChangeableStatus[];
    };
    /** Pinjamkan: predikatnya `loanActionState` (G-143), sama dengan kartu scan. */
    loan: {
        allowed: boolean;
        blockedReason: string | null;
        currentLoan: CurrentLoan | null;
        canReturn: boolean;
        options: LoanOptions | null;
    };
    /** `can.grant === true && grant === null`: tautan ke SCR-F08. */
    canGrant: boolean;
    /** Alasan Hibahkan terhalang (6.5b, Q6): terisi = butir nonaktif beralasan, tanpa tautan. */
    grantBlockedReason?: string | null;
    canEdit: boolean;
    canPrintSticker: boolean;
};

/**
 * Menu "Aksi" Detail Aset di tata letak ponsel (SCR-C03, issue #192,
 * keputusan pemilik 20 Oktober 2026): Ubah Status (pertama; menggantikan
 * dropdown status, revisi 20 Oktober 2026), Pinjamkan, Hibahkan, Edit, Cetak
 * Stiker. Pindahkan tetap tombol terlihat, Kembalikan tetap di panel
 * peminjaman (G-143), keduanya bukan bagian menu ini. Tanpa satu pun butir,
 * tombol Aksi tidak dirender. Butir nonaktif memakai `aria-disabled`, bukan
 * `disabled` Radix (yang membuat butir dilewati keyboard): alasan dari
 * server tampil di bawah label dan menjadi deskripsi aksesibelnya. Dialog
 * Pinjamkan dan Ubah Status dirender di luar isi menu (saudara) dan dibuka
 * setelah menu menutup; fokus kembali ke tombol Aksi.
 */
export function AssetActionsMenu({
    asset,
    statusChange,
    loan,
    canGrant,
    grantBlockedReason = null,
    canEdit,
    canPrintSticker,
}: Props) {
    const t = useTranslation();
    const labelId = useId();
    const reasonId = useId();
    const statusLabelId = useId();
    const statusReasonId = useId();
    const grantLabelId = useId();
    const grantReasonId = useId();
    const [lendOpen, setLendOpen] = useState(false);
    const [statusOpen, setStatusOpen] = useState(false);
    const triggerRef = useRef<HTMLButtonElement>(null);
    const deferred = useDeferredMenuAction();
    const state = loanActionState(loan);
    const showLend = state === 'lend' || state === 'lend_blocked';
    const lendBlocked = state === 'lend_blocked';

    const showStatus = statusChange.allowed;
    const statusBlocked = statusChange.blockedReason !== null;
    const statusNone = !statusBlocked && statusChange.statuses.length === 0;
    const statusDisabled = statusBlocked || statusNone;
    const statusReason = statusBlocked
        ? statusChange.blockedReason
        : t('asset_status_change.none_available');

    if (!showStatus && !showLend && !canGrant && !canEdit && !canPrintSticker) {
        return null;
    }

    return (
        <>
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button
                        ref={triggerRef}
                        type="button"
                        variant="outline"
                        data-tour="asset.detail.actions-menu"
                        className={headerControlClass}
                    >
                        {t('asset_detail.actions.trigger')}
                        <ChevronDown aria-hidden="true" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent
                    align="end"
                    collisionPadding={8}
                    className={menuContentClass}
                    onCloseAutoFocus={deferred.run}
                >
                    {showStatus &&
                        (statusDisabled ? (
                            <DropdownMenuItem
                                aria-disabled="true"
                                aria-labelledby={statusLabelId}
                                aria-describedby={statusReasonId}
                                onSelect={(event) => event.preventDefault()}
                                className={`${menuItemClass} flex-col items-start gap-0.5`}
                            >
                                <span id={statusLabelId} className="opacity-45">
                                    {t('asset_status_change.trigger')}
                                </span>
                                <span
                                    id={statusReasonId}
                                    className="text-foreground text-xs whitespace-normal"
                                >
                                    {statusReason}
                                </span>
                            </DropdownMenuItem>
                        ) : (
                            <DropdownMenuItem
                                className={menuItemClass}
                                onSelect={() =>
                                    deferred.defer(() => setStatusOpen(true))
                                }
                            >
                                {t('asset_status_change.trigger')}
                            </DropdownMenuItem>
                        ))}

                    {showLend &&
                        (lendBlocked ? (
                            <DropdownMenuItem
                                aria-disabled="true"
                                aria-labelledby={labelId}
                                aria-describedby={reasonId}
                                onSelect={(event) => event.preventDefault()}
                                className={`${menuItemClass} flex-col items-start gap-0.5`}
                            >
                                <span id={labelId} className="opacity-45">
                                    {t('asset_loan.trigger')}
                                </span>
                                <span
                                    id={reasonId}
                                    className="text-foreground text-xs whitespace-normal"
                                >
                                    {loan.blockedReason}
                                </span>
                            </DropdownMenuItem>
                        ) : (
                            <DropdownMenuItem
                                className={menuItemClass}
                                onSelect={() =>
                                    deferred.defer(() => setLendOpen(true))
                                }
                            >
                                {t('asset_loan.trigger')}
                            </DropdownMenuItem>
                        ))}

                    {canGrant &&
                        (grantBlockedReason !== null ? (
                            <DropdownMenuItem
                                aria-disabled="true"
                                aria-labelledby={grantLabelId}
                                aria-describedby={grantReasonId}
                                onSelect={(event) => event.preventDefault()}
                                className={`${menuItemClass} flex-col items-start gap-0.5`}
                            >
                                <span id={grantLabelId} className="opacity-45">
                                    {t('asset_detail.grant.trigger')}
                                </span>
                                <span
                                    id={grantReasonId}
                                    className="text-foreground text-xs whitespace-normal"
                                >
                                    {grantBlockedReason}
                                </span>
                            </DropdownMenuItem>
                        ) : (
                            <DropdownMenuItem asChild className={menuItemClass}>
                                <Link
                                    href={AssetGrantController.create(asset.id)}
                                >
                                    {t('asset_detail.grant.trigger')}
                                </Link>
                            </DropdownMenuItem>
                        ))}

                    {canEdit && (
                        <DropdownMenuItem asChild className={menuItemClass}>
                            <Link href={AssetEditController.edit(asset.id)}>
                                {t('asset_detail.edit')}
                            </Link>
                        </DropdownMenuItem>
                    )}

                    {canPrintSticker && (
                        <DropdownMenuItem asChild className={menuItemClass}>
                            <Link
                                href={`${AssetStickerController.index().url}?ids[]=${encodeURIComponent(asset.id)}`}
                            >
                                {t('asset_detail.print_sticker')}
                            </Link>
                        </DropdownMenuItem>
                    )}
                </DropdownMenuContent>
            </DropdownMenu>

            {showStatus && !statusDisabled && (
                <AssetStatusChangeDialog
                    open={statusOpen}
                    onOpenChange={setStatusOpen}
                    asset={statusChange.asset}
                    statuses={statusChange.statuses}
                    restoreFocusTo={triggerRef}
                />
            )}

            {state === 'lend' && loan.options !== null && (
                <AssetLoanDialog
                    open={lendOpen}
                    onOpenChange={setLendOpen}
                    asset={asset}
                    options={loan.options}
                    restoreFocusTo={triggerRef}
                />
            )}
        </>
    );
}
