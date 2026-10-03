import type { AssetStatus } from '@/components/assets/status-badge';
import type { DueMarkerState } from './due-marker';

/** Nilai enum `App\Enums\IntervalType`. */
export type IntervalType =
    | 'day'
    | 'week'
    | 'month'
    | 'year'
    | 'fixed_monthly'
    | 'fixed_yearly'
    | 'once';

export const INTERVAL_TYPES: IntervalType[] = [
    'day',
    'week',
    'month',
    'year',
    'fixed_monthly',
    'fixed_yearly',
    'once',
];

/** Nilai enum `App\Enums\IntervalBasis`: `due` = dari tenggat, `paid` = dari tanggal bayar. */
export type IntervalBasis = 'due' | 'paid';

/**
 * Satu kewajiban berjadwal, persis bentuk `AssetController::childItemsA()`
 * (4.5a). Semua tanggal berupa 'YYYY-MM-DD' murni; format lewat
 * `formatCalendarDate`, bukan `new Date()`.
 */
export type ChildItemA = {
    id: string;
    name: string;
    is_active: boolean;
    interval_type: IntervalType | null;
    interval_value: number | null;
    interval_basis: IntervalBasis | null;
    due_date: string | null;
    paid_date: string | null;
    next_due_date: string | null;
    active_due_date: string | null;
    due_state: DueMarkerState;
    due_days: number | null;
    can_edit_due_date: boolean;
    is_finished: boolean;
    /** Biaya penuntasan terbaru (string desimal 2 digit) atau null. */
    last_cost: string | null;
};

/** Satu baris riwayat penuntasan, bentuk `AssetController::childItemSettlements()`. */
export type ChildItemSettlement = {
    id: string;
    child_item_id: string;
    name: string;
    paid_date: string | null;
    period_due_date: string | null;
    next_due_date: string | null;
    cost: string | null;
    note: string | null;
    created_by: string;
    created_at: string;
};

/** Aset induk yang dibutuhkan dialog (judul memakai kode aset). */
export type ChildItemAsset = { id: string; asset_number: string };

/** Status komponen/pilihan status: payload badge ditambah id (`AssetController::statusPayload`). */
export type ComponentStatus = AssetStatus & { id: string };

/**
 * Satu komponen fisik, persis bentuk `AssetController::show()` -> `child_items_b`
 * (4.5b, BR-63). Tanpa nilai uang (BR-67). `unit`/`status` null hanya pada
 * data rusak; layar menampilkan strip.
 */
export type ChildItemB = {
    id: string;
    name: string;
    quantity: number | null;
    unit: { id: string; name: string } | null;
    status: ComponentStatus | null;
    is_status_owned_by_process: boolean;
};

/** Satu baris riwayat status komponen, bentuk `AssetController::componentStatusHistory()`. */
export type ComponentStatusHistoryEntry = {
    id: string;
    child_item_id: string;
    name: string;
    from_status: string | null;
    to_status: string | null;
    note: string | null;
    source: string | null;
    created_by: string;
    created_at: string;
};

/** `piece_count`: hitungan per biji aset ini, dihitung server (`PieceCounter::forAsset`). */
export type PieceCount = {
    unit_type: 'benda_sendiri' | 'wadah_set';
    counted_parent: boolean;
    pieces: number;
};

/** `child_item_b_options`: pilihan formulir; null bila tidak berwenang atau aset terkunci. */
export type ChildItemBOptions = {
    units: { id: string; name: string }[];
    statuses: ComponentStatus[];
    default_status_id: string | null;
};
