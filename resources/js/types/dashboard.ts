/**
 * SCR-B01 — Dashboard Tenant Aktif (checkpoint 2.11). Bentuk mengikuti props
 * yang dikirim `App\Http\Controllers\DashboardController`, disusun per role
 * oleh `App\Support\Dashboard\DashboardComposer` (lihat PHPDoc kelas itu untuk
 * penjelasan tiga bentuk Level 1).
 */

export type DashboardQueueItem = {
    id: string;
    label: string;
    due_at: string | null;
};

/** Level 1 -- antrian gabungan (Inventaris, Admin, Sarpras, Romo). */
export type DashboardLevel1Queue = {
    kind: 'queue';
    items: DashboardQueueItem[];
    total: number;
    detailHref?: string | null;
};

/** Level 1 -- nilai aset (Bendahara). */
export type DashboardLevel1Value = {
    kind: 'value';
    data: {
        acquisition_value: number;
        book_value: number;
    };
};

/** Level 1 -- notifikasi terbaru (Sekretariat). */
export type DashboardLevel1Notifications = {
    kind: 'notifications';
    items: { id: string; message: string; created_at: string }[];
};

/** Level 1 -- satu baris (sesi audit tertunda, Auditor). */
export type DashboardLevel1SingleRow = {
    kind: 'single_row';
    items: DashboardQueueItem[];
};

/** Level 1 -- tidak ada peran, atau peran tidak dikenal. */
export type DashboardLevel1Empty = {
    kind: 'empty';
};

export type DashboardLevel1 =
    | DashboardLevel1Queue
    | DashboardLevel1Value
    | DashboardLevel1Notifications
    | DashboardLevel1SingleRow
    | DashboardLevel1Empty;

/** Isi satu blok Level 2/3 setelah deferred prop-nya selesai dimuat. */
export type DashboardDeferredBlock<T> = {
    data: T;
    detailHref: string | null;
};

export type DashboardValueData = {
    acquisition_value: number;
    book_value: number;
};
export type DashboardDepreciationData = {
    book: { year: number; amount: number };
    tax: { year: number; amount: number };
};
export type DashboardMaintenanceExpenseData = { period: string; total: number };
export type DashboardReportShortcutsData = {
    key: string;
    label: string;
    href: string | null;
}[];
export type DashboardProcurementStatusData = Record<string, number>;
export type DashboardStockOpnameProgressData = {
    rooms_audited: number;
    rooms_total: number;
    rooms_not_started: { id: string; name: string }[];
};
export type DashboardChildItemDueDatesData = {
    approaching: DashboardQueueItem[];
    overdue: DashboardQueueItem[];
};
export type DashboardActiveLoansData = {
    items: DashboardQueueItem[];
    overdue: DashboardQueueItem[];
};
export type DashboardAssetStatisticsData = {
    by_category: Record<string, number>;
    by_item_type: Record<string, number>;
    by_room: Record<string, number>;
    by_status: Record<string, number>;
    zero_book_value_count: number;
    new_this_month: number;
};
export type DashboardAssetCountsData = { sets: number; units: number };
export type DashboardRoomCharacteristicsData = {
    id: string;
    room_name: string;
    note: string;
}[];
export type DashboardMaintenanceQueueData = {
    due_this_month: DashboardQueueItem[];
    recommended_routine_po: DashboardQueueItem[];
    overdue: DashboardQueueItem[];
};

/**
 * Peta kunci blok -> bentuk data-nya. `dashboard.blocks[key]` di halaman ada
 * di antara kunci-kunci ini saja -- persis yang dikembalikan
 * `DashboardComposer::level2Blocks()` / `level3Blocks()` untuk role aktif.
 */
export type DashboardBlockDataByKey = {
    value: DashboardValueData;
    depreciation: DashboardDepreciationData;
    maintenance_expense: DashboardMaintenanceExpenseData;
    report_shortcuts: DashboardReportShortcutsData;
    procurement_status: DashboardProcurementStatusData;
    stock_opname_progress: DashboardStockOpnameProgressData;
    child_item_due_dates: DashboardChildItemDueDatesData;
    active_loans: DashboardActiveLoansData;
    asset_statistics: DashboardAssetStatisticsData;
    asset_counts: DashboardAssetCountsData;
    room_characteristics: DashboardRoomCharacteristicsData;
    maintenance_queue: DashboardMaintenanceQueueData;
};

export type DashboardBlockKey = keyof DashboardBlockDataByKey;

export type DashboardBanners = {
    auditPeriod: { roomsAudited: number; roomsTotal: number } | null;
    pendingTenantTransfers: { count: number; href: string | null } | null;
};

export type DashboardData = {
    role: string | null;
    usingFixtureData: boolean;
    level1: DashboardLevel1;
    level2Blocks: DashboardBlockKey[];
    level3Blocks: DashboardBlockKey[];
    banners: DashboardBanners;
    /**
     * Kosong pada payload awal -- tiap kunci di `level2Blocks`/`level3Blocks`
     * datang lewat `<Deferred>` sendiri-sendiri (ST-P1), bukan di sini.
     */
    blocks: Record<string, never>;
};
