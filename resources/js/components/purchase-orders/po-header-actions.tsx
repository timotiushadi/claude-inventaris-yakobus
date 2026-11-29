import { Link } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import type { RefObject } from 'react';
import PurchaseOrderScreenController from '@/actions/App/Http/Controllers/PurchaseOrders/PurchaseOrderScreenController';
import {
    desktopActionClass,
    headerControlClass,
    menuContentClass,
    menuItemClass,
    useDeferredMenuAction,
} from '@/components/assets/asset-menu';
import { PoCancelDialog } from '@/components/purchase-orders/po-cancel-dialog';
import { PoCompleteDialog } from '@/components/purchase-orders/po-complete-dialog';
import { PoConfirmationCloseDialog } from '@/components/purchase-orders/po-confirmation-close-dialog';
import { PoConfirmationIssueDialog } from '@/components/purchase-orders/po-confirmation-issue-dialog';
import { PoIssueDialog } from '@/components/purchase-orders/po-issue-dialog';
import type {
    OpenWorkSession,
    PoClosingSchedules,
    PoDetailCan,
    PoDetailOrder,
    PoIssueLimits,
} from '@/components/purchase-orders/types';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useIsMobileShell } from '@/hooks/use-mobile-shell';
import { useTranslation } from '@/lib/translations';

type Props = {
    order: PoDetailOrder;
    /** Jumlah baris aset (`items.length`), untuk ringkasan dialog Batalkan. */
    assetCount: number;
    can: PoDetailCan;
    /** Alasan Ubah Draft nonaktif (PO bukan Draft); null bila tidak berlaku. */
    updateDraftBlockedReason: string | null;
    /** Alasan Unggah nonaktif (penghalang Terbit, menyebut nomor aset); null bila boleh. */
    issueBlockedReason: string | null;
    issueLimits: PoIssueLimits | null;
    /** Sesi kerja vendor yang berjalan (6.7c) untuk kotak dialog Batalkan; null bila tidak ada atau bukan pemegang. */
    openWorkSession: OpenWorkSession | null;
    /** Usulan status vendor menunggu (6.9c): angka server untuk pemberitahuan di dialog Batalkan; null bila tidak berlaku. */
    pendingProposalCount: number | null;
    /** Jumlah terbayar PO (string desimal server, 6.11d); hanya bagi pemegang `viewPayments`, null selainnya. Dibekukan di dialog Batalkan (Q-H3 = A). */
    paidTotal?: string | null;
    /** Teks alasan Nyatakan Selesai nonaktif (6.11b); null bila boleh. */
    completeBlockedReason: string | null;
    /** Batas unggah scan Draft Konfirmasi; hanya bagi `can.upload_confirmation` (6.11b). */
    confirmationLimits: PoIssueLimits | null;
    /** Jadwal aset PO untuk kotak "Perbarui jadwal" di dialog Unggah Konfirmasi (6.11e); hanya bagi `can.upload_confirmation`. */
    closingSchedules?: PoClosingSchedules | null;
};

type ActionState = {
    edit: 'active' | 'blocked' | 'hidden';
    print: boolean;
    issue: 'active' | 'blocked' | 'hidden';
    cancel: boolean;
    /** Nyatakan Selesai (6.11b): hanya bagi `can.complete`; nonaktif beralasan bila crosscheck belum lolos/ada sesi terbuka. */
    complete: 'active' | 'blocked' | 'hidden';
    issueConfirmation: boolean;
    printConfirmation: boolean;
    uploadConfirmation: boolean;
};

/**
 * Keadaan tiap aksi, satu tempat untuk desktop dan ponsel (isinya sama, plan 6.6b §4). Ubah Draft: aktif bagi yang
 * berwenang pada Draft, nonaktif beralasan pada PO bukan Draft (warisan 6.5b), tidak dirender bagi yang tak
 * berwenang. Cetak: semua status bagi `can.print` (Q9). Unggah: hanya Draft dan hanya bagi pemegang `issue`
 * (`can.issue`, diturunkan server dari Policy + peta status); nonaktif beralasan bila ada penghalang (Q8). Batalkan:
 * `can.cancel` (Policy + peta status; tidak dirender pada Selesai, Ditutup, Dibatalkan). Tanpa tombol Ganti berkas.
 */
function actionState(props: Props): ActionState {
    return {
        edit: props.can.update_draft
            ? 'active'
            : props.updateDraftBlockedReason !== null
              ? 'blocked'
              : 'hidden',
        print: props.can.print,
        issue:
            props.can.issue && props.issueLimits !== null
                ? props.issueBlockedReason !== null
                    ? 'blocked'
                    : 'active'
                : 'hidden',
        cancel: props.can.cancel,
        complete: props.can.complete
            ? props.completeBlockedReason !== null
                ? 'blocked'
                : 'active'
            : 'hidden',
        issueConfirmation: props.can.issue_confirmation,
        printConfirmation: props.can.print_confirmation,
        uploadConfirmation:
            props.can.upload_confirmation && props.confirmationLimits !== null,
    };
}

/**
 * Aksi di header Detail PO (SCR-G06, checkpoint 6.6b): Ubah Draft, Cetak, Unggah ber-TTD, Batalkan. Dirender SATU
 * cabang lewat `useIsMobileShell()` (issue #192, G-190): kluster tombol `h-11` di desktop, menu "Aksi" di ponsel.
 * Dialog hidup di dalam cabangnya masing-masing, sehingga melintasi `lg` saat dialog terbuka menutup dialog (sama
 * Detail Aset).
 */
export function PoHeaderActions(props: Props) {
    const mobile = useIsMobileShell();

    return mobile ? (
        <MobileActions {...props} />
    ) : (
        <DesktopActions {...props} />
    );
}

function DesktopActions(props: Props) {
    const t = useTranslation();
    const state = actionState(props);
    const { order } = props;
    const editReasonId = useId();
    const issueReasonId = useId();
    const [issueOpen, setIssueOpen] = useState(false);
    const [cancelOpen, setCancelOpen] = useState(false);
    const issueRef = useRef<HTMLButtonElement>(null);
    const cancelRef = useRef<HTMLButtonElement>(null);
    const completeReasonId = useId();
    const [completeOpen, setCompleteOpen] = useState(false);
    const [confirmIssueOpen, setConfirmIssueOpen] = useState(false);
    const [confirmCloseOpen, setConfirmCloseOpen] = useState(false);
    const completeRef = useRef<HTMLButtonElement>(null);
    const confirmIssueRef = useRef<HTMLButtonElement>(null);
    const confirmCloseRef = useRef<HTMLButtonElement>(null);

    return (
        <>
            <div className="flex flex-wrap items-start gap-2">
                {state.edit === 'active' && (
                    <Button asChild className={desktopActionClass}>
                        <Link
                            href={PurchaseOrderScreenController.edit(order.id)}
                        >
                            {t('purchase_order.detail.edit_draft')}
                        </Link>
                    </Button>
                )}

                {state.edit === 'blocked' && (
                    <div className="grid max-w-64 justify-items-start gap-1">
                        <Button
                            type="button"
                            variant="outline"
                            aria-disabled="true"
                            aria-describedby={editReasonId}
                            onClick={(event) => event.preventDefault()}
                            className={`${desktopActionClass} aria-disabled:opacity-45`}
                        >
                            {t('purchase_order.detail.edit_draft')}
                        </Button>
                        <p
                            id={editReasonId}
                            className="text-foreground text-xs"
                        >
                            {props.updateDraftBlockedReason}
                        </p>
                    </div>
                )}

                {state.print && (
                    <Button
                        asChild
                        variant="outline"
                        className={desktopActionClass}
                    >
                        <Link
                            href={PurchaseOrderScreenController.print(order.id)}
                        >
                            {t('purchase_order.detail.actions.print')}
                        </Link>
                    </Button>
                )}

                {state.issue === 'active' && (
                    <Button
                        ref={issueRef}
                        type="button"
                        onClick={() => setIssueOpen(true)}
                        className={desktopActionClass}
                    >
                        {t('purchase_order.issue.trigger')}
                    </Button>
                )}

                {state.issue === 'blocked' && (
                    <div className="grid max-w-64 justify-items-start gap-1">
                        <Button
                            type="button"
                            variant="outline"
                            aria-disabled="true"
                            aria-describedby={issueReasonId}
                            onClick={(event) => event.preventDefault()}
                            className={`${desktopActionClass} aria-disabled:opacity-45`}
                        >
                            {t('purchase_order.issue.trigger')}
                        </Button>
                        <p
                            id={issueReasonId}
                            className="text-foreground text-xs"
                        >
                            {props.issueBlockedReason}
                        </p>
                    </div>
                )}

                {state.complete === 'active' && (
                    <Button
                        ref={completeRef}
                        type="button"
                        onClick={() => setCompleteOpen(true)}
                        className={desktopActionClass}
                    >
                        {t('purchase_order.complete.trigger')}
                    </Button>
                )}

                {state.complete === 'blocked' && (
                    <div className="grid max-w-64 justify-items-start gap-1">
                        <Button
                            type="button"
                            variant="outline"
                            aria-disabled="true"
                            aria-describedby={completeReasonId}
                            onClick={(event) => event.preventDefault()}
                            className={`${desktopActionClass} aria-disabled:opacity-45`}
                        >
                            {t('purchase_order.complete.trigger')}
                        </Button>
                        <p
                            id={completeReasonId}
                            className="text-foreground text-xs"
                        >
                            {props.completeBlockedReason}
                        </p>
                    </div>
                )}

                {state.issueConfirmation && (
                    <Button
                        ref={confirmIssueRef}
                        type="button"
                        onClick={() => setConfirmIssueOpen(true)}
                        className={desktopActionClass}
                    >
                        {t('purchase_order.confirmation.issue.trigger')}
                    </Button>
                )}

                {state.printConfirmation && (
                    <Button
                        asChild
                        variant="outline"
                        className={desktopActionClass}
                    >
                        <Link
                            href={PurchaseOrderScreenController.confirmationPrint(
                                order.id,
                            )}
                        >
                            {t('purchase_order.confirmation.print_trigger')}
                        </Link>
                    </Button>
                )}

                {state.uploadConfirmation && (
                    <Button
                        ref={confirmCloseRef}
                        type="button"
                        onClick={() => setConfirmCloseOpen(true)}
                        className={desktopActionClass}
                    >
                        {t('purchase_order.confirmation.upload.trigger')}
                    </Button>
                )}

                {state.cancel && (
                    <Button
                        ref={cancelRef}
                        type="button"
                        variant="outline"
                        onClick={() => setCancelOpen(true)}
                        className={desktopActionClass}
                    >
                        {t('purchase_order.cancel.trigger')}
                    </Button>
                )}
            </div>

            <ActionDialogs
                {...props}
                state={state}
                issueOpen={issueOpen}
                setIssueOpen={setIssueOpen}
                cancelOpen={cancelOpen}
                setCancelOpen={setCancelOpen}
                issueFocusRef={issueRef}
                cancelFocusRef={cancelRef}
            />

            <CompletionDialogs
                {...props}
                state={state}
                completeOpen={completeOpen}
                setCompleteOpen={setCompleteOpen}
                confirmIssueOpen={confirmIssueOpen}
                setConfirmIssueOpen={setConfirmIssueOpen}
                confirmCloseOpen={confirmCloseOpen}
                setConfirmCloseOpen={setConfirmCloseOpen}
                completeFocusRef={completeRef}
                confirmIssueFocusRef={confirmIssueRef}
                confirmCloseFocusRef={confirmCloseRef}
            />
        </>
    );
}

function MobileActions(props: Props) {
    const t = useTranslation();
    const state = actionState(props);
    const { order } = props;
    const editLabelId = useId();
    const editReasonId = useId();
    const issueLabelId = useId();
    const issueReasonId = useId();
    const [issueOpen, setIssueOpen] = useState(false);
    const [cancelOpen, setCancelOpen] = useState(false);
    const completeLabelId = useId();
    const completeReasonId = useId();
    const [completeOpen, setCompleteOpen] = useState(false);
    const [confirmIssueOpen, setConfirmIssueOpen] = useState(false);
    const [confirmCloseOpen, setConfirmCloseOpen] = useState(false);
    const triggerRef = useRef<HTMLButtonElement>(null);
    const deferred = useDeferredMenuAction();

    if (
        state.edit === 'hidden' &&
        !state.print &&
        state.issue === 'hidden' &&
        !state.cancel &&
        state.complete === 'hidden' &&
        !state.issueConfirmation &&
        !state.printConfirmation &&
        !state.uploadConfirmation
    ) {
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
                        className={headerControlClass}
                    >
                        {t('purchase_order.detail.actions.trigger')}
                        <ChevronDown aria-hidden="true" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent
                    align="end"
                    collisionPadding={8}
                    className={menuContentClass}
                    onCloseAutoFocus={deferred.run}
                >
                    {state.edit === 'active' && (
                        <DropdownMenuItem asChild className={menuItemClass}>
                            <Link
                                href={PurchaseOrderScreenController.edit(
                                    order.id,
                                )}
                            >
                                {t('purchase_order.detail.edit_draft')}
                            </Link>
                        </DropdownMenuItem>
                    )}

                    {state.edit === 'blocked' && (
                        <DropdownMenuItem
                            aria-disabled="true"
                            aria-labelledby={editLabelId}
                            aria-describedby={editReasonId}
                            onSelect={(event) => event.preventDefault()}
                            className={`${menuItemClass} flex-col items-start gap-0.5`}
                        >
                            <span id={editLabelId} className="opacity-45">
                                {t('purchase_order.detail.edit_draft')}
                            </span>
                            <span
                                id={editReasonId}
                                className="text-foreground text-xs whitespace-normal"
                            >
                                {props.updateDraftBlockedReason}
                            </span>
                        </DropdownMenuItem>
                    )}

                    {state.print && (
                        <DropdownMenuItem asChild className={menuItemClass}>
                            <Link
                                href={PurchaseOrderScreenController.print(
                                    order.id,
                                )}
                            >
                                {t('purchase_order.detail.actions.print')}
                            </Link>
                        </DropdownMenuItem>
                    )}

                    {state.issue === 'active' && (
                        <DropdownMenuItem
                            className={menuItemClass}
                            onSelect={() =>
                                deferred.defer(() => setIssueOpen(true))
                            }
                        >
                            {t('purchase_order.issue.trigger')}
                        </DropdownMenuItem>
                    )}

                    {state.issue === 'blocked' && (
                        <DropdownMenuItem
                            aria-disabled="true"
                            aria-labelledby={issueLabelId}
                            aria-describedby={issueReasonId}
                            onSelect={(event) => event.preventDefault()}
                            className={`${menuItemClass} flex-col items-start gap-0.5`}
                        >
                            <span id={issueLabelId} className="opacity-45">
                                {t('purchase_order.issue.trigger')}
                            </span>
                            <span
                                id={issueReasonId}
                                className="text-foreground text-xs whitespace-normal"
                            >
                                {props.issueBlockedReason}
                            </span>
                        </DropdownMenuItem>
                    )}

                    {state.complete === 'active' && (
                        <DropdownMenuItem
                            className={menuItemClass}
                            onSelect={() =>
                                deferred.defer(() => setCompleteOpen(true))
                            }
                        >
                            {t('purchase_order.complete.trigger')}
                        </DropdownMenuItem>
                    )}

                    {state.complete === 'blocked' && (
                        <DropdownMenuItem
                            aria-disabled="true"
                            aria-labelledby={completeLabelId}
                            aria-describedby={completeReasonId}
                            onSelect={(event) => event.preventDefault()}
                            className={`${menuItemClass} flex-col items-start gap-0.5`}
                        >
                            <span id={completeLabelId} className="opacity-45">
                                {t('purchase_order.complete.trigger')}
                            </span>
                            <span
                                id={completeReasonId}
                                className="text-foreground text-xs whitespace-normal"
                            >
                                {props.completeBlockedReason}
                            </span>
                        </DropdownMenuItem>
                    )}

                    {state.issueConfirmation && (
                        <DropdownMenuItem
                            className={menuItemClass}
                            onSelect={() =>
                                deferred.defer(() => setConfirmIssueOpen(true))
                            }
                        >
                            {t('purchase_order.confirmation.issue.trigger')}
                        </DropdownMenuItem>
                    )}

                    {state.printConfirmation && (
                        <DropdownMenuItem asChild className={menuItemClass}>
                            <Link
                                href={PurchaseOrderScreenController.confirmationPrint(
                                    order.id,
                                )}
                            >
                                {t('purchase_order.confirmation.print_trigger')}
                            </Link>
                        </DropdownMenuItem>
                    )}

                    {state.uploadConfirmation && (
                        <DropdownMenuItem
                            className={menuItemClass}
                            onSelect={() =>
                                deferred.defer(() => setConfirmCloseOpen(true))
                            }
                        >
                            {t('purchase_order.confirmation.upload.trigger')}
                        </DropdownMenuItem>
                    )}

                    {state.cancel && (
                        <DropdownMenuItem
                            className={menuItemClass}
                            onSelect={() =>
                                deferred.defer(() => setCancelOpen(true))
                            }
                        >
                            {t('purchase_order.cancel.trigger')}
                        </DropdownMenuItem>
                    )}
                </DropdownMenuContent>
            </DropdownMenu>

            <ActionDialogs
                {...props}
                state={state}
                issueOpen={issueOpen}
                setIssueOpen={setIssueOpen}
                cancelOpen={cancelOpen}
                setCancelOpen={setCancelOpen}
                issueFocusRef={triggerRef}
                cancelFocusRef={triggerRef}
            />

            <CompletionDialogs
                {...props}
                state={state}
                completeOpen={completeOpen}
                setCompleteOpen={setCompleteOpen}
                confirmIssueOpen={confirmIssueOpen}
                setConfirmIssueOpen={setConfirmIssueOpen}
                confirmCloseOpen={confirmCloseOpen}
                setConfirmCloseOpen={setConfirmCloseOpen}
                completeFocusRef={triggerRef}
                confirmIssueFocusRef={triggerRef}
                confirmCloseFocusRef={triggerRef}
            />
        </>
    );
}

/** Dialog Unggah dan Batalkan, saudara pemicu/menu (bukan anak isi menu). */
function ActionDialogs({
    order,
    assetCount,
    issueLimits,
    openWorkSession,
    pendingProposalCount,
    paidTotal = null,
    state,
    issueOpen,
    setIssueOpen,
    cancelOpen,
    setCancelOpen,
    issueFocusRef,
    cancelFocusRef,
}: Props & {
    state: ActionState;
    issueOpen: boolean;
    setIssueOpen: (open: boolean) => void;
    cancelOpen: boolean;
    setCancelOpen: (open: boolean) => void;
    issueFocusRef: RefObject<HTMLElement | null>;
    cancelFocusRef: RefObject<HTMLElement | null>;
}) {
    // Penolakan server (mis. `errors.issue`) dapat membuat petunjuk penghalang terisi pada render ulang sementara dialog
    // terbuka: dialog tidak boleh dilepas di tengah keadaan terbuka (berkas hilang, galat tak tampil, fokus ke body).
    // Paksa tutup HANYA bila aksinya hilang (status berubah); `open` tidak boleh tertinggal true ("hantu").
    useEffect(() => {
        if (state.issue === 'hidden') {
            setIssueOpen(false);
        }
    }, [state.issue, setIssueOpen]);

    useEffect(() => {
        if (!state.cancel) {
            setCancelOpen(false);
        }
    }, [state.cancel, setCancelOpen]);

    return (
        <>
            {issueLimits !== null &&
                (state.issue === 'active' ||
                    (state.issue === 'blocked' && issueOpen)) && (
                    <PoIssueDialog
                        open={issueOpen}
                        onOpenChange={setIssueOpen}
                        order={{
                            id: order.id,
                            po_number: order.po_number,
                            revision: order.revision,
                            status: order.status,
                        }}
                        limits={issueLimits}
                        restoreFocusTo={issueFocusRef}
                    />
                )}

            {state.cancel && (
                <PoCancelDialog
                    open={cancelOpen}
                    onOpenChange={setCancelOpen}
                    order={{
                        id: order.id,
                        po_number: order.po_number,
                        revision: order.revision,
                        status: order.status,
                        mitra: order.mitra.name,
                        asset_count: assetCount,
                        open_work_session: openWorkSession,
                        pending_proposal_count: pendingProposalCount,
                        paid_total: paidTotal,
                    }}
                    restoreFocusTo={cancelFocusRef}
                />
            )}
        </>
    );
}

/**
 * Dialog Nyatakan Selesai, Terbitkan Draft Konfirmasi, dan Unggah Draft Konfirmasi (6.11b), saudara pemicu/menu. Dialog dipaksa
 * tutup HANYA bila aksinya hilang (status/keadaan berubah); `open` tidak boleh tertinggal true ("hantu").
 */
function CompletionDialogs({
    order,
    assetCount,
    confirmationLimits,
    closingSchedules = null,
    pendingProposalCount,
    state,
    completeOpen,
    setCompleteOpen,
    confirmIssueOpen,
    setConfirmIssueOpen,
    confirmCloseOpen,
    setConfirmCloseOpen,
    completeFocusRef,
    confirmIssueFocusRef,
    confirmCloseFocusRef,
}: Props & {
    state: ActionState;
    completeOpen: boolean;
    setCompleteOpen: (open: boolean) => void;
    confirmIssueOpen: boolean;
    setConfirmIssueOpen: (open: boolean) => void;
    confirmCloseOpen: boolean;
    setConfirmCloseOpen: (open: boolean) => void;
    completeFocusRef: RefObject<HTMLElement | null>;
    confirmIssueFocusRef: RefObject<HTMLElement | null>;
    confirmCloseFocusRef: RefObject<HTMLElement | null>;
}) {
    useEffect(() => {
        if (state.complete === 'hidden') {
            setCompleteOpen(false);
        }
    }, [state.complete, setCompleteOpen]);

    useEffect(() => {
        if (!state.issueConfirmation) {
            setConfirmIssueOpen(false);
        }
    }, [state.issueConfirmation, setConfirmIssueOpen]);

    useEffect(() => {
        if (!state.uploadConfirmation) {
            setConfirmCloseOpen(false);
        }
    }, [state.uploadConfirmation, setConfirmCloseOpen]);

    return (
        <>
            {state.complete !== 'hidden' && (
                <PoCompleteDialog
                    open={completeOpen}
                    onOpenChange={setCompleteOpen}
                    order={{
                        id: order.id,
                        po_number: order.po_number,
                        revision: order.revision,
                        status: order.status,
                        mitra: order.mitra.name,
                        asset_count: assetCount,
                    }}
                    restoreFocusTo={completeFocusRef}
                />
            )}

            {state.issueConfirmation && (
                <PoConfirmationIssueDialog
                    open={confirmIssueOpen}
                    onOpenChange={setConfirmIssueOpen}
                    order={{
                        id: order.id,
                        po_number: order.po_number,
                        revision: order.revision,
                    }}
                    restoreFocusTo={confirmIssueFocusRef}
                />
            )}

            {state.uploadConfirmation && confirmationLimits !== null && (
                <PoConfirmationCloseDialog
                    open={confirmCloseOpen}
                    onOpenChange={setConfirmCloseOpen}
                    order={{
                        id: order.id,
                        po_number: order.po_number,
                        revision: order.revision,
                        status: order.status,
                        pending_proposal_count: pendingProposalCount,
                    }}
                    limits={confirmationLimits}
                    schedules={closingSchedules}
                    restoreFocusTo={confirmCloseFocusRef}
                />
            )}
        </>
    );
}
