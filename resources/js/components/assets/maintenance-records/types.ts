/**
 * Satu catatan pemeliharaan internal, persis daftar putih `MaintenanceRecordPayload`
 * (6.3a): tanpa tenant, aset, id Jenis Pekerjaan, jalur berkas, maupun id pencatat.
 * `cost` string desimal ('1250000.50'), tidak pernah angka. Sejak 6.3b `cost` dan
 * `created_by_name` terisi bagi semua pemegang `asset.view` (G-211); `null` hanya
 * berarti tidak diisi (biaya opsional). Foto berupa tautan ke controller, bukan jalur berkas.
 */
export type MaintenanceRecord = {
    id: string;
    /** 'YYYY-MM-DD' murni; format lewat `formatCalendarDate`. */
    maintenance_date: string;
    work_type_name: string;
    cost: string | null;
    condition_note: string | null;
    photo_before_url: string | null;
    photo_after_url: string | null;
    created_by_name: string | null;
    /** Datetime ISO; format lewat `formatDateTimeWib`. */
    created_at: string;
};

/** Jenis Pekerjaan aktif untuk pilihan di dialog (urut dari server). */
export type WorkTypeOption = { id: string; name: string };

/** Jadwal AKTIF aset untuk kotak "Perbarui jadwal"; `null` bila tidak ada jadwal aktif. */
export type MaintenanceRecordSchedule = {
    next_due_at: string | null;
    is_active: boolean;
};

/** Aset induk yang dibutuhkan tab dan dialog. */
export type MaintenanceRecordAsset = { id: string; asset_number: string };

/** Batas catatan yang dikirim server (`MaintenanceRecordPayload::LIMIT`); hanya untuk catatan "terbaru". */
export const MAINTENANCE_RECORD_LIMIT = 50;
