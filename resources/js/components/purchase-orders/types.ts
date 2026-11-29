/**
 * Kandidat aset form PO: persis daftar putih `PurchaseOrderCandidatePayload` (SATU bentuk untuk baris `?ids[]=`,
 * kotak cari, dan hasil scan QR).
 */
export type PoCandidate = {
    asset_id: string;
    asset_number: string;
    name: string;
    room: string;
    /** Petunjuk dari server (aset terhalang); null bila boleh masuk. Penentu tetap penulis saat simpan. */
    blocked_reason: string | null;
};

/**
 * Baris isian form PO. Harga SELALU string (aturan uang): tidak pernah diubah ke angka di klien. Jumlah juga string
 * mentah isian; server memeriksa bilangan bulatnya.
 */
export type PoFormRow = PoCandidate & {
    unit_price: string;
    quantity: string | number;
    note: string;
};

export type MitraOption = {
    id: string;
    name: string;
    work_category: string | null;
    is_eligible: boolean;
};

/** Satu baris lembar cetak PO: persis daftar putih `PurchaseOrderPrintPayload` (tanpa id aset). */
export type PoSheetItem = {
    asset_number: string;
    name: string;
    room: string;
    note: string | null;
    /** String desimal dari server; tidak pernah diubah ke angka di klien. */
    unit_price: string;
    quantity: number;
    total_price: string;
};

/** Identitas Penerbit lembar (`TenantLetterhead`): `logo_url` hanya terisi bila jalur sah dan berkasnya ada. */
export type PoIssuer = {
    name: string;
    address: string | null;
    phone: string | null;
    logo_url: string | null;
};

/**
 * Lembar cetak PO (SCR-G07; header 6.6c). `revision` = revisi ISI (Q-A), dihitung server. Tanggal `YYYY-MM-DD`.
 * Tanpa rekening bank, jalur berkas mentah, dan pelaku.
 */
export type PoSheetData = {
    document_date: string | null;
    issued_by: string;
    issuer: PoIssuer;
    items: PoSheetItem[];
    mitra: {
        name: string;
        address: string;
        contact_pic: string;
        phone: string | null;
    };
    note: string | null;
    planned_end_date: string | null;
    planned_start_date: string | null;
    po_number: string;
    po_type: string;
    problem_description: string | null;
    revision: number;
    status: string;
    subject: string | null;
    /** String desimal dari server; tidak pernah diubah ke angka di klien. */
    total_value: string;
};

export type PoPrintProps = { id: string; sheet: PoSheetData };

/** Status pembayaran dari server (rumus tunggal `PurchaseOrderPaymentState`); null = tidak berlaku (Draft, atau Dibatalkan tanpa pembayaran). */
export type PoPaymentStatus = 'belum_dibayar' | 'dibayar_sebagian' | 'lunas';

/**
 * Satu baris tab Pembayaran (6.11d): persis daftar putih `PurchaseOrderPaymentPayload` (tanpa jalur berkas, id pelaku, dan nominal
 * pada baris pembatalan). Urutan dari server (terbaru dulu). `amount` string desimal, tidak pernah angka.
 */
export type PoPaymentEntry = {
    id: string;
    kind: 'payment' | 'void';
    /** 'YYYY-MM-DD' murni; null pada baris pembatalan. */
    paid_on: string | null;
    amount: string | null;
    note: string | null;
    has_invoice: boolean;
    invoice_url: string | null;
    /** Baris pembayaran yang sudah dibatalkan (ada baris pembatalannya). */
    voided: boolean;
    /** Alasan dari baris pembatalan, untuk baris asal yang dibatalkan. */
    voided_note: string | null;
    /** Pada baris pembatalan: id baris asal. */
    voids_entry_id: string | null;
    created_by_name: string | null;
    created_at: string;
    can_void: boolean;
};

export type PoPaymentLimits = {
    note_max: number;
    invoice_max_kb: number;
    invoice_extensions: string[];
};

/** Blok `payments` Detail PO; null bagi yang bukan pemegang `viewPayments`. Semua uang string dari server. */
export type PoPayments = {
    status: PoPaymentStatus | null;
    total_value: string;
    paid_total: string;
    remaining: string;
    entries: PoPaymentEntry[];
    /** Jumlah SEMUA baris (pembayaran + pembatalan): dibekukan dialog dan dikirim kembali (DA-6.11c-2). */
    expected_entry_count: number;
    can: { record: boolean; void: boolean };
    /** Teks alasan Catat nonaktif; null bila boleh atau bukan pemegang. */
    record_blocked_reason: string | null;
    /** Hanya bagi `can.record`. */
    limits: PoPaymentLimits | null;
};

/** Detail PO untuk layar G06 dan dialog (payload `PurchaseOrderDetailPayload`). */
export type PoDetailOrder = {
    id: string;
    po_number: string;
    po_type: string;
    status: string;
    revision: number;
    mitra: { name: string };
    /** Perihal dan Rencana Pengerjaan (6.6c); null untuk PO lama. Tanggal `YYYY-MM-DD`. */
    subject: string | null;
    planned_start_date: string | null;
    planned_end_date: string | null;
    problem_description: string | null;
    note: string | null;
    has_offer: boolean;
    has_signed_scan: boolean;
    /** Scan Draft Konfirmasi ber-TTD sudah ada (PO Ditutup, 6.11b); jalur berkas tidak dikirim. */
    has_confirmation_scan: boolean;
    /** ISO dari event Terbit; null sebelum terbit. */
    issued_at: string | null;
    /** String desimal dari server; tidak pernah diubah ke angka di klien. */
    total_value: string;
    created_at: string | null;
    /** Status pembayaran (6.11d): kunci HANYA ada bagi pemegang `viewPayments`; null = tidak berlaku. */
    payment_status?: PoPaymentStatus | null;
};

export type PoDetailItem = {
    asset: { id: string; asset_number: string; name: string; room: string };
    unit_price: string;
    quantity: number;
    total_price: string;
    note: string | null;
};

export type PoDetailCan = {
    update_draft: boolean;
    view_asset: boolean;
    issue: boolean;
    cancel: boolean;
    print: boolean;
    view_documents: boolean;
    /** Pemegang kapabilitas sesi kerja vendor (Policy `openWorkSession`); Admin tidak (6.7c). */
    manage_work_sessions: boolean;
    /** Pemegang tab Usulan Status (Policy `viewStatusProposals`, 6.9b-2). */
    view_status_proposals: boolean;
    /** Pemegang tab Crosscheck (Policy `viewCrosscheck`, 6.11b). */
    view_crosscheck: boolean;
    /** Policy `complete` DAN PO Dalam Pengerjaan (tombol cadangan Nyatakan Selesai). */
    complete: boolean;
    /** Policy `issueConfirmation` DAN PO Selesai yang Draft Konfirmasinya belum terbit. */
    issue_confirmation: boolean;
    /** Policy `uploadConfirmation` DAN PO Selesai yang Draft Konfirmasinya sudah terbit. */
    upload_confirmation: boolean;
    /** Policy `print` DAN sudah terbit (halaman cetak Draft Konfirmasi). */
    print_confirmation: boolean;
};

export type CrosscheckAssetState = 'finished' | 'in_progress' | 'not_started';

/** Satu baris tab Crosscheck: persis daftar putih `CrosscheckScreenPayload` (tanpa foto dan id internal). */
export type CrosscheckAssetRow = {
    asset_number: string;
    name: string;
    state: CrosscheckAssetState;
    started_at: string | null;
    finished_at: string | null;
    photos_before: number;
    photos_after: number;
    work_note: string | null;
    is_unrepairable: boolean;
    urgent_note: string | null;
};

export type CrosscheckData = {
    summary: {
        items_total: number;
        finished_total: number;
        in_progress: number;
        not_started: number;
        unrepairable_count: number;
        /** Nomor aset yang foto sebelum/sesudahnya belum lengkap. */
        incomplete: string[];
        /** Hasil `VendorWorkCrosscheck::passes()` dari server; klien tidak menilai ulang. */
        passes: boolean;
    };
    has_open_session: boolean;
    assets: CrosscheckAssetRow[];
};

/** Draft Konfirmasi yang sudah terbit; TANPA jalur berkas. */
export type PoConfirmation = {
    issued_at: string;
    me_name: string | null;
    has_scan: boolean;
};

/** Lembar cetak Draft Konfirmasi (SCR-G12): persis daftar putih `ConfirmationPrintPayload`. */
export type ConfirmationSheetData = {
    /** Tanggal terbit `YYYY-MM-DD` (WIB). */
    issued_on: string | null;
    issuer: PoIssuer;
    items: { asset_number: string; name: string; room: string }[];
    me_name: string | null;
    mitra_name: string;
    po_number: string;
    subject: string | null;
};

export type ConfirmationPrintProps = {
    id: string;
    sheet: ConfirmationSheetData;
};

/** Keadaan sesi kerja dari server (`WorkSessionTiming`); klien tidak menghitungnya. */
export type WorkSessionState = 'open' | 'expiring' | 'expired' | 'closed';

export type WorkSessionCloseReason =
    | 'petugas'
    | 'otomatis'
    | 'po_dibatalkan'
    | 'dikirim';

/**
 * Satu baris sesi kerja: persis daftar putih `WorkSessionPayload` (tanpa token, sidik token, tenant, id PO, dan id
 * pengguna). `deadline_date` 'YYYY-MM-DD'; waktu lain ISO.
 */
export type WorkSessionRow = {
    id: string;
    spk_number: string;
    session_date: string | null;
    state: WorkSessionState;
    deadline_date: string;
    days_remaining: number | null;
    opened_at: string;
    first_work_at: string | null;
    closed_at: string | null;
    closed_reason: WorkSessionCloseReason | null;
};

/** Badge status aset (sama dengan `AssetStatus` di `status-badge.tsx`). */
export type ProposalStatus = {
    name: string;
    dihitung_aset_aktif: boolean;
    wajib_diaudit: boolean;
    mengunci_transaksi: boolean;
};

export type ProposalPhoto = { id: string; url: string };

export type ProposalDecision = 'menunggu' | 'disetujui' | 'ditolak';

/**
 * Satu baris tab Usulan Status (6.9c): persis daftar putih `StatusProposalScreenPayload`. Urutan baris dari server
 * (menunggu dulu); `approve_blocked_reason` adalah TEKS ui jadi dari server, bukan kode. Foto: `url` dari server apa adanya.
 */
export type StatusProposalRow = {
    id: string;
    asset: { id: string; asset_number: string; name: string };
    status_at_proposal: ProposalStatus;
    current_status: ProposalStatus;
    proposed_status: ProposalStatus;
    vendor_note: string | null;
    work: {
        work_note: string | null;
        is_unrepairable: boolean;
        urgent_note: string | null;
    };
    photos: { before: ProposalPhoto[]; after: ProposalPhoto[] };
    session_label: string;
    created_at: string;
    decision: ProposalDecision;
    auto_rejection: 'po_dibatalkan' | 'po_ditutup' | null;
    decided_by_name: string | null;
    decided_at: string | null;
    decision_note: string | null;
    approve_blocked_reason: string | null;
    can: { approve: boolean; reject: boolean };
};

/** Sesi yang sedang berjalan (terbuka atau menjelang batas) untuk kotak SCR-G15. */
export type OpenWorkSession = {
    spk_number: string;
    state: WorkSessionState;
    deadline_date: string;
};

/** Batas unggah scan ber-TTD dari konfigurasi server; hanya petunjuk, server menegakkan. */
export type PoIssueLimits = { max_kb: number; extensions: string[] };

/** Keadaan jadwal satu aset PO bila Ditutup dengan "Perbarui jadwal" (6.11e); tanpa tenggat baru. */
export type PoClosingScheduleItem = {
    asset_id: string;
    asset_number: string;
    name: string;
    /** Tenggat SEKARANG ('YYYY-MM-DD'); null bila tanpa jadwal. */
    next_due_at: string | null;
    outcome: 'advance' | 'skip';
    skip_reason:
        | 'no_active_schedule'
        | 'unrepairable'
        | 'older_than_last'
        | 'schedule_unreachable'
        | 'asset_locked'
        | null;
};

export type PoClosingSchedules = {
    items: PoClosingScheduleItem[];
    advance_count: number;
};

/** Info pembatalan tanpa pelaku (Q10). */
export type PoCancellation = { reason: string | null; cancelled_at: string };

export type PoDetailProps = {
    purchase_order: PoDetailOrder;
    items: PoDetailItem[];
    /** Tab yang boleh dilihat (DA-2); Pembayaran hanya bagi pemegang `po.payment.view`. */
    tabs: string[];
    can: PoDetailCan;
    /** Alasan "Ubah Draft" nonaktif (PO bukan Draft); null bila tidak berlaku. */
    update_draft_blocked_reason: string | null;
    /** Alasan Unggah nonaktif (penghalang Terbit, menyebut nomor aset); null bila boleh atau bukan pemegang. */
    issue_blocked_reason: string | null;
    issue_limits: PoIssueLimits | null;
    cancellation: PoCancellation | null;
    /** Daftar sesi (terbaru dulu); null bila bukan pemegang kapabilitas sesi. */
    work_sessions: WorkSessionRow[] | null;
    /** Sesi berjalan; dikirim bagi pemegang kapabilitas sesi ATAU pembatalan, selain itu null. */
    open_work_session: OpenWorkSession | null;
    /** Alasan Buka Sesi nonaktif (status PO atau sesi berjalan); null bila boleh atau bukan pemegang. */
    open_blocked_reason: string | null;
    /** Baris tab Usulan Status; null bila bukan pemegang `viewStatusProposals` (6.9c). Urutan dari server. */
    status_proposals: StatusProposalRow[] | null;
    /** Usulan menunggu: satu-satunya sumber angka (tab, dialog Batalkan); null bila bukan pemegang tab atau pembatal. */
    pending_proposal_count: number | null;
    /** Tab Crosscheck; null bila bukan pemegang `viewCrosscheck` (6.11b). */
    crosscheck: CrosscheckData | null;
    /** Teks alasan Nyatakan Selesai nonaktif; null bila boleh atau bukan pemegang `complete`. */
    complete_blocked_reason: string | null;
    /** Tab Pembayaran; null bila bukan pemegang `viewPayments` (6.11d). */
    payments: PoPayments | null;
    /** Draft Konfirmasi yang sudah terbit; null sebelum terbit. */
    confirmation: PoConfirmation | null;
    /** Batas unggah scan Konfirmasi; hanya bagi `can.upload_confirmation`. */
    confirmation_limits: PoIssueLimits | null;
    /** Jadwal aset PO untuk kotak "Perbarui jadwal" (6.11e); hanya bagi `can.upload_confirmation`. */
    closing_schedules?: PoClosingSchedules | null;
};
