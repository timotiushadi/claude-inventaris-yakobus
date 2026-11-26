import { Head, Link } from '@inertiajs/react';
import { ImageOff } from 'lucide-react';
import { useId, useRef, useState } from 'react';
import type { KeyboardEvent, ReactNode } from 'react';
import { createPortal } from 'react-dom';
import AssetController from '@/actions/App/Http/Controllers/Assets/AssetController';
import AssetEditController from '@/actions/App/Http/Controllers/Assets/AssetEditController';
import AssetGrantController from '@/actions/App/Http/Controllers/Assets/AssetGrantController';
import AssetStickerController from '@/actions/App/Http/Controllers/Assets/AssetStickerController';
import PurchaseOrderScreenController from '@/actions/App/Http/Controllers/PurchaseOrders/PurchaseOrderScreenController';
import { AssetLoanHistory } from '@/components/assets/asset-loan-history';
import { AssetActionsMenu } from '@/components/assets/asset-actions-menu';
import {
    desktopActionClass,
    headerControlClass,
} from '@/components/assets/asset-menu';
import {
    AssetLoanTrigger,
    CurrentLoanPanel,
} from '@/components/assets/asset-loan-trigger';
import { AssetStatusTimeline } from '@/components/assets/asset-status-timeline';
import type { StatusHistoryEntry } from '@/components/assets/asset-status-timeline';
import { AssetStatusChangeTrigger } from '@/components/assets/asset-status-change-trigger';
import type { ChangeableStatus } from '@/components/assets/asset-status-change-dialog';
import type { TransferOptions } from '@/components/assets/asset-transfer-dialog';
import { AssetTransferTimeline } from '@/components/assets/asset-transfer-timeline';
import type { TransferEntry } from '@/components/assets/asset-transfer-timeline';
import { AssetTransferTrigger } from '@/components/assets/asset-transfer-trigger';
import { ChildItemsATab } from '@/components/assets/child-items/child-items-a-tab';
import { ChildItemsBTab } from '@/components/assets/child-items/child-items-b-tab';
import type {
    ChildItemA,
    ChildItemB,
    ChildItemBOptions,
    ChildItemSettlement,
    ComponentStatusHistoryEntry,
    PieceCount,
} from '@/components/assets/child-items/types';
import { ConditionChip } from '@/components/assets/condition-chip';
import { MaintenanceHistoryTab } from '@/components/assets/maintenance-records/maintenance-history-tab';
import type {
    MaintenanceHistoryEntry,
    MaintenanceRecord,
    MaintenanceRecordSchedule,
    WorkTypeOption,
} from '@/components/assets/maintenance-records/types';
import { MaintenanceScheduleTab } from '@/components/assets/maintenance-schedule/maintenance-schedule-tab';
import type {
    MaintenanceSchedule,
    MaintenanceScheduleHint,
} from '@/components/assets/maintenance-schedule/types';
import type { GrantBlock, GrantConditions } from '@/components/grants/types';
import { StatusBadge } from '@/components/assets/status-badge';
import type { AssetStatus } from '@/components/assets/status-badge';
import type {
    CurrentLoan,
    LoanHistoryEntry,
    LoanOptions,
} from '@/components/loans/types';
import { ZoomablePhoto } from '@/components/photos/photo-zoom-dialog';
import { TabStrip } from '@/components/tab-strip';
import { Button } from '@/components/ui/button';
import { useIsMobileShell } from '@/hooks/use-mobile-shell';
import { formatRupiah } from '@/lib/format';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';

type Asset = {
    id: string;
    asset_number: string;
    name: string;
    name_note: string | null;
    location_id: string;
    brand: string | null;
    model_type: string | null;
    serial_number: string | null;
    category: string;
    main_location: string | null;
    room: string;
    division: string;
    unit_type: string;
    status: AssetStatus;
    is_on_loan: boolean;
    /** Aset dalam PO aktif (6.5b, BR-170); dari server lewat kontrak kondisi. */
    in_active_purchase_order?: boolean;
    imported_without_photo: boolean;
    photo_url: string | null;
    photos: { id: string; url: string; is_primary: boolean }[];
    acquired: string | null;
    acquisition_source: string;
    origin_asset_number?: string | null;
    invoice_number: string | null;
    has_invoice: boolean;
    purchase_date: string | null;
    purchase_price: string | null;
    other_costs: string | null;
    acquisition_value: string | null;
    book_value_accounting: string | null;
    book_value_tax: string | null;
    useful_life_years: number | null;
    tax_group: string | null;
    custom_fields: { name: string; value: string }[];
    created_at: string | null;
};

type Props = {
    asset: Asset;
    status_history: StatusHistoryEntry[];
    tabs: string[];
    changeable_statuses: ChangeableStatus[];
    change_status_blocked_reason: string | null;
    child_items_a: ChildItemA[];
    child_item_settlements: ChildItemSettlement[];
    child_items_locked_reason: string | null;
    child_items_b: ChildItemB[];
    child_item_status_history: ComponentStatusHistoryEntry[];
    piece_count: PieceCount;
    child_item_b_options: ChildItemBOptions | null;
    move_blocked_reason: string | null;
    transfer_options: TransferOptions | null;
    transfers: TransferEntry[];
    current_loan: CurrentLoan | null;
    lend_blocked_reason: string | null;
    loan_options: LoanOptions | null;
    loans: LoanHistoryEntry[];
    /**
     * Jadwal Pemeliharaan (6.2a/6.2b); opsional di tipe, selalu dikirim server.
     * Ketiganya null bagi yang tanpa `maintenance.view`; `schedule` null juga
     * berarti belum ada jadwal.
     */
    maintenance_schedule?: MaintenanceSchedule | null;
    maintenance_schedule_hint?: MaintenanceScheduleHint | null;
    maintenance_schedule_locked_reason?: string | null;
    /**
     * Riwayat Pemeliharaan (6.3a/6.3b); opsional di tipe, selalu dikirim server. `maintenance_records` terlihat
     * bagi pemegang `asset.view` (biaya dan pencatat ikut, G-211); tiga lainnya hanya bagi yang berwenang mencatat.
     */
    maintenance_records?: MaintenanceRecord[] | null;
    /** Riwayat gabungan internal + vendor (6.11d), urutan dari server; dipakai tab bila ada. */
    maintenance_history?: MaintenanceHistoryEntry[] | null;
    maintenance_record_locked_reason?: string | null;
    maintenance_record_options?: WorkTypeOption[] | null;
    maintenance_record_schedule?: MaintenanceRecordSchedule | null;
    /** Kondisi Hibah dari server (5.6a); opsional di tipe, selalu dikirim server. */
    conditions?: GrantConditions;
    /** Hibah berjalan (status, tenant tujuan); tautan BA hanya bagi pemegang kapabilitas. */
    grant?: GrantBlock | null;
    /** PO aktif aset ini (6.5b, Q8): hanya bagi pemegang `maintenance.view`; chip tetap lewat `asset.in_active_purchase_order`. */
    active_purchase_order?: { id: string; po_number: string } | null;
    /** Alasan Hibahkan nonaktif (6.5b, Q6); null bila tak terhalang atau tak berwenang. */
    grant_blocked_reason?: string | null;
    can: {
        change_status: boolean;
        manage_child_items: boolean;
        /** `maintenance.view` DAN `asset.manage` (G-225); opsional di tipe, selalu dikirim server. */
        manage_maintenance_schedule?: boolean;
        /** `maintenance.record-without-vendor` DAN `maintenance.view` (6.3a); opsional di tipe, selalu dikirim server. */
        record_maintenance?: boolean;
        print_sticker: boolean;
        edit: boolean;
        move: boolean;
        lend: boolean;
        return_loan: boolean;
        /** Boleh mengajukan hibah (`asset.grant.inter-tenant`); tautan ke SCR-F08. */
        grant?: boolean;
    };
};

/**
 * Tab awal dari `?tab=`: hanya bila nilainya ada di `tabs` dari server. Bukan daftar tab tetap di klien:
 * tab yang tidak berwenang tidak ada di `tabs`, jadi tidak pernah terbuka lewat URL.
 */
function initialTab(tabs: string[]): string {
    const requested =
        typeof window === 'undefined'
            ? null
            : new URLSearchParams(window.location.search).get('tab');

    return requested !== null && tabs.includes(requested)
        ? requested
        : (tabs[0] ?? 'summary');
}

const PLACEHOLDER_TABS = ['depreciation_history'];

function Field({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="grid gap-0.5">
            <dt className="text-foreground/70 text-xs">{label}</dt>
            <dd className="text-foreground text-sm">{children}</dd>
        </div>
    );
}

function Section({ title, children }: { title: string; children: ReactNode }) {
    return (
        <section className="grid gap-3">
            <h2 className="text-foreground text-sm font-extrabold">{title}</h2>
            <dl className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                {children}
            </dl>
        </section>
    );
}

/**
 * SCR-C03 Detail Aset (`asset_detail`) beserta SCR-C14 Riwayat Status,
 * checkpoint 4.4a. Pola ST-P4. Layar baca: tidak ada sel yang dapat diubah
 * langsung; nilai buku hanya berubah lewat transaksi resmi (BR-19).
 *
 * Tab yang dikirim server mengikuti kapabilitas lihat modulnya; tab fitur
 * fase lain tampil kosong berketerangan. Tombol yang belum punya fiturnya
 * (Ganti, Hapus) tidak dirender; Pindahkan (SCR-F02, 5.1b) membuka
 * `AssetTransferDialog` dan tab Riwayat Pemindahan memuat semua baris dari
 * server; Edit (SCR-C11, 4.4b) hanya dirender bila `can.edit`. Tombol Ubah
 * Status (SCR-C16, issue #125) membuka `AssetStatusChangeDialog`: tidak ada
 * tanpa `can.change_status`, nonaktif beralasan bila aset dipegang proses.
 * Pinjamkan/Catat Pengembalian (SCR-F04/F06, 5.4b) lewat `AssetLoanTrigger`, dibaca dari
 * `current_loan` (bukan `is_on_loan`); Riwayat Peminjaman adalah bagian di tab Riwayat
 * Pemindahan, bukan tab baru.
 */
export default function AssetsShow({
    asset,
    status_history: statusHistory,
    tabs,
    changeable_statuses: changeableStatuses,
    change_status_blocked_reason: blockedReason,
    child_items_a: childItemsA,
    child_item_settlements: childItemSettlements,
    child_items_locked_reason: childItemsLockedReason,
    child_items_b: childItemsB,
    child_item_status_history: childItemStatusHistory,
    piece_count: pieceCount,
    child_item_b_options: childItemBOptions,
    move_blocked_reason: moveBlockedReason,
    transfer_options: transferOptions,
    transfers,
    current_loan: currentLoan,
    lend_blocked_reason: lendBlockedReason,
    loan_options: loanOptions,
    loans,
    maintenance_schedule: maintenanceSchedule = null,
    maintenance_schedule_hint: maintenanceScheduleHint = null,
    maintenance_schedule_locked_reason: maintenanceScheduleLockedReason = null,
    maintenance_records: maintenanceRecords = null,
    maintenance_history: maintenanceHistory = null,
    maintenance_record_locked_reason: maintenanceRecordLockedReason = null,
    maintenance_record_options: maintenanceRecordOptions = null,
    maintenance_record_schedule: maintenanceRecordSchedule = null,
    conditions,
    grant = null,
    active_purchase_order: activePurchaseOrder = null,
    grant_blocked_reason: grantBlockedReason = null,
    can,
}: Props) {
    const t = useTranslation();
    // Satu cabang saja yang dirender (bukan dua set disembunyikan CSS): ponsel = menu, desktop = tombol lebar tetap.
    const isMobileShell = useIsMobileShell();
    const showChips =
        asset.is_on_loan ||
        currentLoan !== null ||
        conditions?.grant_in_process === true ||
        asset.in_active_purchase_order === true ||
        asset.imported_without_photo;
    const loanAsset = {
        id: asset.id,
        asset_number: asset.asset_number,
        room: asset.room,
        main_location: asset.main_location,
    };
    const galleryPhotos = asset.photos.map((photo) => ({
        url: photo.url,
        isPrimary: photo.is_primary,
    }));
    const heroIndex = asset.photos.findIndex(
        (photo) => photo.url === asset.photo_url,
    );
    // `?tab=` (K-7, 6.4b): tab awal HANYA dari nilai yang ada di `tabs` kiriman server (sah dan berwenang);
    // selain itu tab pertama. Dibaca sekali saat dipasang; tanpa Inertia `usePage` supaya tetap murni klien.
    const [tab, setTab] = useState(() => initialTab(tabs));
    // Wadah alasan terhalang di desktop (#196): alasan tiap pemicu di-portal ke sini, di luar kluster aksi.
    const [reasonSlot, setReasonSlot] = useState<HTMLElement | null>(null);
    const tabRefs = useRef<Record<string, HTMLButtonElement | null>>({});
    const grantBlockedId = useId();

    // Pola tab WAI-ARIA: panah kiri/kanan, Home, dan End memindahkan tab aktif.
    const onTabKeyDown = (event: KeyboardEvent, index: number) => {
        const last = tabs.length - 1;
        const target =
            event.key === 'ArrowRight'
                ? (index + 1) % tabs.length
                : event.key === 'ArrowLeft'
                  ? (index - 1 + tabs.length) % tabs.length
                  : event.key === 'Home'
                    ? 0
                    : event.key === 'End'
                      ? last
                      : null;

        if (target === null) {
            return;
        }

        event.preventDefault();
        setTab(tabs[target]);
        tabRefs.current[tabs[target]]?.focus();
    };

    // Tombol Pindahkan dipakai di dua susunan (ponsel: di samping nomor aset; desktop: baris tombol).
    const transferTrigger = (
        classes: {
            className?: string;
            buttonClassName?: string;
            reasonClassName?: string;
            reasonContainer?: HTMLElement | null;
        } = {},
    ) => (
        <AssetTransferTrigger
            allowed={can.move}
            blockedReason={moveBlockedReason}
            asset={{
                id: asset.id,
                asset_number: asset.asset_number,
                location_id: asset.location_id,
                room: asset.room,
                main_location: asset.main_location,
            }}
            options={transferOptions}
            {...classes}
        />
    );

    const money = (amount: string | null) =>
        amount === null
            ? t('asset_detail.empty_value')
            : formatRupiah(Number(amount));

    const text = (value: string | null) =>
        value === null || value === '' ? t('asset_detail.empty_value') : value;

    return (
        <>
            <Head
                title={`${asset.asset_number} · ${t('asset_detail.title')}`}
            />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <Link
                    href={AssetController.index()}
                    className="text-foreground text-[13px] underline-offset-2 hover:underline"
                >
                    {t('asset_detail.back')}
                </Link>

                {showChips && (
                    <div className="flex flex-wrap gap-1.5">
                        {(asset.is_on_loan || currentLoan !== null) && (
                            <ConditionChip
                                kind="on_loan"
                                variant={
                                    currentLoan?.state === 'overdue'
                                        ? 'overdue'
                                        : undefined
                                }
                            />
                        )}
                        {conditions?.grant_in_process && (
                            <ConditionChip
                                kind="grant_in_process"
                                variant={conditions.held ? 'held' : undefined}
                            />
                        )}
                        {asset.in_active_purchase_order && (
                            <ConditionChip kind="in_active_purchase_order" />
                        )}
                        {asset.imported_without_photo && (
                            <ConditionChip kind="imported_without_photo" />
                        )}
                    </div>
                )}

                {/* Desktop (revisi #196, G-191 butir 6): kiri foto + identitas, kanan SATU kluster aksi rata kanan. Pembungkus kiri `contents` di ponsel supaya susunan ponsel tidak berubah. */}
                <div
                    className={
                        isMobileShell
                            ? 'flex items-start gap-4'
                            : 'flex flex-wrap items-start gap-x-4 gap-y-2'
                    }
                >
                    <div
                        className={
                            isMobileShell
                                ? 'contents'
                                : 'flex min-w-0 flex-1 basis-80 items-start gap-4'
                        }
                    >
                        {asset.photo_url ? (
                            <ZoomablePhoto
                                photos={
                                    heroIndex >= 0
                                        ? galleryPhotos
                                        : [
                                              {
                                                  url: asset.photo_url,
                                                  isPrimary: true,
                                              },
                                          ]
                                }
                                index={Math.max(0, heroIndex)}
                                title={asset.asset_number}
                                className="size-24 shrink-0"
                                imgClassName="size-24 object-cover"
                            />
                        ) : (
                            <div className="bg-surface text-foreground/70 flex size-24 shrink-0 flex-col items-center justify-center gap-1 text-center text-[11px]">
                                <ImageOff
                                    aria-hidden="true"
                                    className="size-5"
                                />
                                {t('asset_detail.no_photo')}
                            </div>
                        )}

                        {isMobileShell ? (
                            /* Grid dua kolom (G-191): kolom kiri `minmax(0,1fr)`, kolom kanan `auto`. Baris 1 nomor aset (elipsis, teks penuh di DOM dan `title`) + Pindahkan; alasan terhalang selebar grid; nama selebar grid; badge kiri + Aksi kanan, sama tinggi. Pada tablet (`md`) ada kolom ketiga: Aksi pindah ke baris 1 di sebelah Pindahkan. Pembungkus Pindahkan `contents` supaya tombol dan alasannya menjadi item grid. */
                            <div className="grid min-w-0 flex-1 grid-cols-[minmax(0,1fr)_auto] items-center gap-x-2 gap-y-2 md:grid-cols-[minmax(0,1fr)_auto_auto]">
                                <p
                                    className="min-w-0 truncate font-mono text-xs"
                                    title={asset.asset_number}
                                >
                                    {asset.asset_number}
                                </p>
                                {transferTrigger({
                                    className: 'contents max-w-none',
                                    buttonClassName: headerControlClass,
                                    reasonClassName: 'col-span-full',
                                })}
                                <h1 className="text-h5 text-foreground col-span-full font-extrabold">
                                    {asset.name}
                                </h1>
                                <div className="flex min-w-0 items-center">
                                    <StatusBadge
                                        status={asset.status}
                                        className={cn(
                                            headerControlClass,
                                            'whitespace-normal',
                                        )}
                                    />
                                </div>
                                <div className="justify-self-end md:col-start-3 md:row-start-1">
                                    <AssetActionsMenu
                                        asset={loanAsset}
                                        statusChange={{
                                            allowed: can.change_status,
                                            blockedReason,
                                            asset,
                                            statuses: changeableStatuses,
                                        }}
                                        loan={{
                                            allowed: can.lend,
                                            blockedReason: lendBlockedReason,
                                            currentLoan,
                                            canReturn: can.return_loan,
                                            options: loanOptions,
                                        }}
                                        canGrant={
                                            can.grant === true && grant === null
                                        }
                                        grantBlockedReason={grantBlockedReason}
                                        canEdit={can.edit}
                                        canPrintSticker={can.print_sticker}
                                    />
                                </div>
                            </div>
                        ) : (
                            /* Identitas: nomor, nama, badge status. Tombol aksi sengaja bukan saudara blok ini, supaya nomor panjang tidak terpotong atau tertimpa. */
                            <div className="grid min-w-0 flex-1 gap-2">
                                <p className="font-mono text-xs break-all">
                                    {asset.asset_number}
                                </p>
                                <h1 className="text-h5 text-foreground font-extrabold">
                                    {asset.name}
                                </h1>
                                <div className="flex">
                                    <StatusBadge status={asset.status} />
                                </div>
                            </div>
                        )}
                    </div>

                    {!isMobileShell && (
                        <>
                            {/* SATU kluster aksi, rata kanan, satu tinggi (`desktopActionClass`); alasan terhalang di baris penuh sendiri di bawahnya. */}
                            <div
                                data-testid="asset-action-cluster"
                                data-tour="asset.detail.actions"
                                className="ml-auto flex max-w-full flex-wrap items-start justify-end gap-2"
                            >
                                <AssetStatusChangeTrigger
                                    allowed={can.change_status}
                                    blockedReason={blockedReason}
                                    asset={asset}
                                    statuses={changeableStatuses}
                                    buttonClassName={desktopActionClass}
                                    reasonContainer={reasonSlot}
                                />

                                {transferTrigger({
                                    buttonClassName: desktopActionClass,
                                    reasonContainer: reasonSlot,
                                })}

                                <AssetLoanTrigger
                                    allowed={can.lend}
                                    blockedReason={lendBlockedReason}
                                    currentLoan={currentLoan}
                                    canReturn={can.return_loan}
                                    asset={loanAsset}
                                    options={loanOptions}
                                    buttonClassName={desktopActionClass}
                                    reasonContainer={reasonSlot}
                                />

                                {can.grant === true &&
                                    grant === null &&
                                    (grantBlockedReason !== null ? (
                                        // Terhalang (6.5b, Q6): nonaktif beralasan, tetap dapat difokus (`aria-disabled`, bukan `disabled`); alasan di wadah alasan di bawah kluster.
                                        <>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                aria-disabled="true"
                                                aria-describedby={
                                                    grantBlockedId
                                                }
                                                onClick={(event) =>
                                                    event.preventDefault()
                                                }
                                                className={`${desktopActionClass} aria-disabled:opacity-45`}
                                            >
                                                {t(
                                                    'asset_detail.grant.trigger',
                                                )}
                                            </Button>
                                            {reasonSlot !== null &&
                                                createPortal(
                                                    <p
                                                        id={grantBlockedId}
                                                        className="text-foreground text-xs"
                                                    >
                                                        {grantBlockedReason}
                                                    </p>,
                                                    reasonSlot,
                                                )}
                                        </>
                                    ) : (
                                        <Button
                                            variant="outline"
                                            asChild
                                            className={desktopActionClass}
                                        >
                                            <Link
                                                href={AssetGrantController.create(
                                                    asset.id,
                                                )}
                                            >
                                                {t(
                                                    'asset_detail.grant.trigger',
                                                )}
                                            </Link>
                                        </Button>
                                    ))}

                                {can.edit && (
                                    <Button
                                        variant="outline"
                                        asChild
                                        className={desktopActionClass}
                                    >
                                        <Link
                                            href={AssetEditController.edit(
                                                asset.id,
                                            )}
                                        >
                                            {t('asset_detail.edit')}
                                        </Link>
                                    </Button>
                                )}

                                {can.print_sticker && (
                                    <Button
                                        variant="outline"
                                        asChild
                                        className={desktopActionClass}
                                    >
                                        <Link
                                            href={`${AssetStickerController.index().url}?ids[]=${encodeURIComponent(asset.id)}`}
                                        >
                                            {t('asset_detail.print_sticker')}
                                        </Link>
                                    </Button>
                                )}
                            </div>

                            <div
                                ref={setReasonSlot}
                                data-testid="asset-action-reasons"
                                className="flex w-full flex-col items-end gap-1 text-right empty:hidden"
                            />
                        </>
                    )}
                </div>

                {activePurchaseOrder !== null && (
                    <section
                        aria-label={t('purchase_order.asset_panel.title')}
                        className="bg-surface text-foreground grid max-w-prose gap-1.5 px-3 py-2.5 text-[13px]"
                    >
                        <h2 className="text-[13px] font-bold">
                            {t('purchase_order.asset_panel.title')}
                        </h2>
                        <p>
                            {t('purchase_order.asset_panel.body', {
                                number: activePurchaseOrder.po_number,
                            })}
                        </p>
                        <Link
                            href={PurchaseOrderScreenController.show(
                                activePurchaseOrder.id,
                            )}
                            className="inline-flex min-h-11 items-center font-bold underline underline-offset-2"
                        >
                            {t('purchase_order.asset_panel.open')}
                        </Link>
                    </section>
                )}

                {((isMobileShell && currentLoan !== null) ||
                    grant !== null) && (
                    <div className="flex flex-wrap items-start gap-4">
                        {isMobileShell && currentLoan !== null && (
                            <CurrentLoanPanel
                                currentLoan={currentLoan}
                                canReturn={can.return_loan}
                                asset={loanAsset}
                            />
                        )}

                        {grant !== null && (
                            <section
                                aria-label={t('asset_detail.grant.panel.title')}
                                className="bg-surface text-foreground grid w-full max-w-72 gap-1.5 px-3 py-2.5 text-[13px]"
                            >
                                <h2 className="text-[13px] font-bold">
                                    {t('asset_detail.grant.panel.title')}
                                </h2>
                                <dl className="grid gap-1">
                                    <div className="flex flex-wrap gap-x-1.5">
                                        <dt className="text-foreground/70">
                                            {t(
                                                'asset_detail.grant.panel.status',
                                            )}
                                            :
                                        </dt>
                                        <dd>
                                            {t(
                                                `transfer_ledger.status.${grant.status}`,
                                            )}
                                        </dd>
                                    </div>
                                    {grant.to_tenant_code !== null && (
                                        <div className="flex flex-wrap gap-x-1.5">
                                            <dt className="text-foreground/70">
                                                {t(
                                                    'asset_detail.grant.panel.target',
                                                )}
                                                :
                                            </dt>
                                            <dd>{grant.to_tenant_code}</dd>
                                        </div>
                                    )}
                                    {grant.ba_status !== null && (
                                        <div className="flex flex-wrap gap-x-1.5">
                                            <dt className="text-foreground/70">
                                                {t(
                                                    'asset_detail.grant.panel.ba',
                                                )}
                                                :
                                            </dt>
                                            <dd>
                                                {t(
                                                    `grant_document.preview.ba_status_value.${grant.ba_status}`,
                                                )}
                                            </dd>
                                        </div>
                                    )}
                                </dl>
                                {grant.href !== null && (
                                    <Link
                                        href={grant.href}
                                        className="inline-flex min-h-11 items-center font-bold underline underline-offset-2"
                                    >
                                        {t('asset_detail.grant.panel.open')}
                                    </Link>
                                )}
                            </section>
                        )}
                    </div>
                )}

                <TabStrip
                    activeValue={tab}
                    data-tour="asset.detail.tabs"
                    aria-label={t('asset_detail.tabs_label')}
                    className="gap-1"
                >
                    {tabs.map((value, index) => (
                        <button
                            key={value}
                            ref={(element) => {
                                tabRefs.current[value] = element;
                            }}
                            id={`asset-tab-${value}`}
                            type="button"
                            role="tab"
                            aria-selected={tab === value}
                            aria-controls="asset-tabpanel"
                            tabIndex={tab === value ? 0 : -1}
                            onClick={() => setTab(value)}
                            onKeyDown={(event) => onTabKeyDown(event, index)}
                            className={
                                tab === value
                                    ? 'text-foreground border-foreground min-h-11 shrink-0 border-b-2 px-3 py-2 text-[13px] font-bold whitespace-nowrap focus-visible:-outline-offset-2'
                                    : 'text-foreground/70 min-h-11 shrink-0 px-3 py-2 text-[13px] whitespace-nowrap focus-visible:-outline-offset-2'
                            }
                        >
                            {t(`asset_detail.tabs.${value}`)}
                        </button>
                    ))}
                </TabStrip>

                <div
                    id="asset-tabpanel"
                    role="tabpanel"
                    aria-labelledby={`asset-tab-${tab}`}
                    tabIndex={0}
                    className="grid gap-4"
                >
                    {tab === 'summary' && (
                        <div className="grid gap-6">
                            <Section
                                title={t('asset_detail.sections.identity')}
                            >
                                <Field label={t('asset_detail.fields.name')}>
                                    {asset.name}
                                </Field>
                                <Field
                                    label={t('asset_detail.fields.name_note')}
                                >
                                    {text(asset.name_note)}
                                </Field>
                                <Field
                                    label={t('asset_detail.fields.category')}
                                >
                                    {asset.category}
                                </Field>
                                <Field label={t('asset_detail.fields.brand')}>
                                    {text(asset.brand)}
                                </Field>
                                <Field
                                    label={t('asset_detail.fields.model_type')}
                                >
                                    {text(asset.model_type)}
                                </Field>
                                <Field
                                    label={t(
                                        'asset_detail.fields.serial_number',
                                    )}
                                >
                                    {text(asset.serial_number)}
                                </Field>
                                <Field label={t('asset_detail.fields.unit')}>
                                    {t(`asset_list.unit.${asset.unit_type}`)}
                                </Field>
                            </Section>

                            <Section
                                title={t('asset_detail.sections.location')}
                            >
                                <Field
                                    label={t(
                                        'asset_detail.fields.main_location',
                                    )}
                                >
                                    {text(asset.main_location)}
                                </Field>
                                <Field label={t('asset_detail.fields.room')}>
                                    {asset.room}
                                </Field>
                                <Field
                                    label={t('asset_detail.fields.division')}
                                >
                                    {asset.division}
                                </Field>
                            </Section>

                            <Section
                                title={t('asset_detail.sections.acquisition')}
                            >
                                <Field
                                    label={t('asset_detail.fields.acquired')}
                                >
                                    {text(asset.acquired)}
                                </Field>
                                <Field label={t('asset_detail.fields.source')}>
                                    {t(
                                        `asset_list.source.${asset.acquisition_source}`,
                                    )}
                                </Field>
                                {asset.origin_asset_number && (
                                    <Field
                                        label={t(
                                            'asset_detail.fields.origin_asset_number',
                                        )}
                                    >
                                        <span className="font-mono">
                                            {asset.origin_asset_number}
                                        </span>
                                    </Field>
                                )}
                                <Field
                                    label={t(
                                        'asset_detail.fields.invoice_number',
                                    )}
                                >
                                    {text(asset.invoice_number)}
                                </Field>
                                <Field
                                    label={t(
                                        'asset_detail.fields.purchase_date',
                                    )}
                                >
                                    {text(asset.purchase_date)}
                                </Field>
                                <Field
                                    label={t('asset_detail.fields.recorded_at')}
                                >
                                    {asset.created_at
                                        ? new Intl.DateTimeFormat('id-ID', {
                                              dateStyle: 'long',
                                              timeZone: 'Asia/Jakarta',
                                          }).format(new Date(asset.created_at))
                                        : t('asset_detail.empty_value')}
                                </Field>
                            </Section>

                            <Section title={t('asset_detail.sections.values')}>
                                <Field
                                    label={t(
                                        'asset_detail.fields.purchase_price',
                                    )}
                                >
                                    {money(asset.purchase_price)}
                                </Field>
                                <Field
                                    label={t('asset_detail.fields.other_costs')}
                                >
                                    {money(asset.other_costs)}
                                </Field>
                                <Field
                                    label={t(
                                        'asset_detail.fields.acquisition_value',
                                    )}
                                >
                                    {money(asset.acquisition_value)}
                                </Field>
                                <Field
                                    label={t(
                                        'asset_detail.fields.book_value_accounting',
                                    )}
                                >
                                    {money(asset.book_value_accounting)}
                                </Field>
                                <Field
                                    label={t(
                                        'asset_detail.fields.book_value_tax',
                                    )}
                                >
                                    {money(asset.book_value_tax)}
                                </Field>
                                <Field
                                    label={t(
                                        'asset_detail.fields.useful_life_years',
                                    )}
                                >
                                    {asset.useful_life_years === null
                                        ? t('asset_detail.empty_value')
                                        : t('asset_detail.years', {
                                              count: asset.useful_life_years,
                                          })}
                                </Field>
                                <Field
                                    label={t('asset_detail.fields.tax_group')}
                                >
                                    {text(asset.tax_group)}
                                </Field>
                            </Section>

                            <section className="grid gap-3">
                                <h2 className="text-foreground text-sm font-extrabold">
                                    {t('asset_detail.sections.custom_fields')}
                                </h2>
                                {asset.custom_fields.length === 0 ? (
                                    <p className="text-foreground text-sm">
                                        {t('asset_detail.no_custom_fields')}
                                    </p>
                                ) : (
                                    <dl className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                        {asset.custom_fields.map((field) => (
                                            <Field
                                                key={field.name}
                                                label={field.name}
                                            >
                                                {field.value}
                                            </Field>
                                        ))}
                                    </dl>
                                )}
                            </section>
                        </div>
                    )}

                    {tab === 'child_a' && (
                        <ChildItemsATab
                            asset={asset}
                            statusName={asset.status.name}
                            items={childItemsA}
                            settlements={childItemSettlements}
                            canManage={can.manage_child_items}
                            lockedReason={childItemsLockedReason}
                        />
                    )}

                    {tab === 'child_b' && (
                        <ChildItemsBTab
                            asset={asset}
                            statusName={asset.status.name}
                            items={childItemsB}
                            history={childItemStatusHistory}
                            pieceCount={pieceCount}
                            options={childItemBOptions}
                            canManage={can.manage_child_items}
                            lockedReason={childItemsLockedReason}
                        />
                    )}

                    {tab === 'schedule' && (
                        <MaintenanceScheduleTab
                            asset={asset}
                            schedule={maintenanceSchedule}
                            hint={maintenanceScheduleHint}
                            canManage={can.manage_maintenance_schedule ?? false}
                            lockedReason={maintenanceScheduleLockedReason}
                        />
                    )}

                    {tab === 'maintenance_history' && (
                        <MaintenanceHistoryTab
                            asset={asset}
                            records={
                                maintenanceHistory ?? maintenanceRecords ?? []
                            }
                            canRecord={can.record_maintenance ?? false}
                            lockedReason={maintenanceRecordLockedReason}
                            options={maintenanceRecordOptions}
                            schedule={maintenanceRecordSchedule}
                        />
                    )}

                    {tab === 'status_history' && (
                        <AssetStatusTimeline
                            history={statusHistory}
                            recordedAt={asset.created_at}
                        />
                    )}

                    {tab === 'movement_history' && (
                        <div className="grid gap-6">
                            <AssetTransferTimeline
                                transfers={transfers}
                                canMove={can.move}
                            />
                            <AssetLoanHistory loans={loans} />
                        </div>
                    )}

                    {tab === 'files' && (
                        <div className="grid gap-6">
                            <section className="grid gap-3">
                                <h2 className="text-foreground text-sm font-extrabold">
                                    {t('asset_detail.files.photos')}
                                </h2>
                                {asset.photos.length === 0 ? (
                                    <p className="text-foreground text-sm">
                                        {t('asset_detail.files.no_photos')}
                                    </p>
                                ) : (
                                    <ul className="flex flex-wrap gap-3">
                                        {asset.photos.map((photo, index) => (
                                            <li key={photo.id}>
                                                <ZoomablePhoto
                                                    photos={galleryPhotos}
                                                    index={index}
                                                    title={asset.asset_number}
                                                    imgClassName="size-32 object-cover"
                                                />
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </section>
                            <section className="grid gap-2">
                                <h2 className="text-foreground text-sm font-extrabold">
                                    {t('asset_detail.files.invoice')}
                                </h2>
                                <p className="text-foreground text-sm">
                                    {asset.has_invoice
                                        ? t('asset_detail.files.invoice_saved')
                                        : t('asset_detail.files.invoice_none')}
                                </p>
                            </section>
                        </div>
                    )}

                    {PLACEHOLDER_TABS.includes(tab) && (
                        <p className="bg-surface text-foreground px-3 py-2.5 text-[13px]">
                            {t(`asset_detail.placeholder.${tab}`)}
                        </p>
                    )}
                </div>
            </div>
        </>
    );
}

// Fungsi (bukan objek) supaya butir terakhir menunjuk Detail Aset yang sedang
// dibuka (butir terakhir kini tautan ke halamannya sendiri, issue #192 R4);
// Inertia memanggilnya dengan props halaman.
AssetsShow.layout = (props: { asset: { id: string } }) => ({
    breadcrumbs: [
        { titleKey: 'asset_breadcrumb.asset', href: AssetController.index() },
        {
            titleKey: 'asset_breadcrumb.detail',
            href: AssetController.show(props.asset.id),
        },
    ],
});
