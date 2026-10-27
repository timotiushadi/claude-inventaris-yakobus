import type { MaintenanceDueStateValue } from '@/components/maintenance/schedule-due-marker';
import type {
    IntervalBasis,
    IntervalType,
} from '@/components/assets/child-items/types';

/**
 * Jadwal Pemeliharaan aset, persis daftar putih `MaintenanceSchedulePayload`
 * (6.2a): tanpa id, tenant, jangkar, pelaku, maupun keadaan jatuh tempo.
 * Semua tanggal berupa 'YYYY-MM-DD' murni; format lewat `formatCalendarDate`.
 */
export type MaintenanceSchedule = {
    is_active: boolean;
    interval_type: IntervalType;
    interval_value: number | null;
    interval_basis: IntervalBasis | null;
    last_maintained_at: string | null;
    next_due_at: string | null;
    /**
     * Keadaan jatuh tempo dari server (6.4a, `MaintenanceDueTiming`); opsional di tipe supaya fixture lama tidak
     * berubah, selalu dikirim server. Klien hanya menampilkan lewat `ScheduleDueMarker`, tidak menghitung.
     */
    due_state?: MaintenanceDueStateValue;
    days_remaining?: number | null;
    days_overdue?: number | null;
};

/** Petunjuk dari Sub-kategori aset (BR-174); `null` bila tanpa `maintenance.view`. */
export type MaintenanceScheduleHint = { category_needs_schedule: boolean };

/** Aset induk yang dibutuhkan dialog (judul memakai kode aset). */
export type MaintenanceScheduleAsset = { id: string; asset_number: string };
