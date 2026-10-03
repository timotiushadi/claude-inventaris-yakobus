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
