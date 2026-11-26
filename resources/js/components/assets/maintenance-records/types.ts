/**
 * Satu catatan pemeliharaan internal, persis daftar putih `MaintenanceRecordPayload`
 * (6.3a): tanpa tenant, aset, id Jenis Pekerjaan, jalur berkas, maupun id pencatat.
 * `cost` string desimal ('1250000.50'), tidak pernah angka. Sejak 6.3b `cost` dan
 * `created_by_name` terisi bagi semua pemegang `asset.view` (G-211); `null` hanya
 * berarti tidak diisi (biaya opsional). Foto berupa tautan ke controller, bukan jalur berkas.
 */
export type MaintenanceRecord = {
    /** Penanda sumber pada riwayat gabungan (6.11d); catatan internal membawa 'internal'. Tanpa penanda = internal. */
    source?: 'internal';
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

/**
 * Satu pekerjaan vendor yang selesai pada riwayat gabungan (6.11d, Q-G5 = A): persis daftar putih `VendorMaintenancePayload`
 * (tanpa foto, id, dan catatan URGENT di luar penanda `is_unrepairable`). `finished_on` = tanggal WIB 'YYYY-MM-DD'. `cost` string
 * desimal dari server (total harga baris PO) dan null pada PO dibatalkan (`po_cancelled`, Q-H4b). `po_number`/`po_url` hanya terisi
 * bagi pemegang `maintenance.view`. Baris hanya dibaca: tanpa tombol.
 */
export type MaintenanceVendorRecord = {
    source: 'vendor';
    finished_on: string;
    started_at: string;
    finished_at: string;
    cost: string | null;
    po_cancelled: boolean;
    po_number: string | null;
    po_url: string | null;
    is_unrepairable: boolean;
    work_note: string | null;
};

/** Satu entri riwayat gabungan: urutan dari server (tanggal menurun); klien tidak mengurutkan. */
export type MaintenanceHistoryEntry =
    | MaintenanceRecord
    | MaintenanceVendorRecord;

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
