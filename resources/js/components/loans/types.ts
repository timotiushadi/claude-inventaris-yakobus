/** Keadaan peminjaman menurut server (`LoanState`); tidak pernah dihitung di klien. */
export type LoanStateValue = 'running' | 'overdue' | 'returned';

/** Tenant sasaran Peminjam Internal (`BorrowerSummary`); hanya kodenya yang dikirim. */
export type InternalTenantRef = { code: string };

/** Nama, instansi, dan penanda Internal; telepon dan alamat Peminjam tidak pernah dikirim. */
export type LoanBorrower = {
    name: string;
    institution: string;
    internal_tenant: InternalTenantRef | null;
};

/** Peminjaman terbuka (`current_loan` dari `AssetLoanPayload`). */
export type CurrentLoan = {
    id: string | number;
    borrower: LoanBorrower;
    loan_date: string;
    planned_return_date: string;
    note: string | null;
    state: LoanStateValue;
    days_overdue: number | null;
    days_remaining: number | null;
};

/** Satu baris Riwayat Peminjaman aset (`loans` dari `AssetLoanPayload::history`). */
export type LoanHistoryEntry = {
    id: string | number;
    borrower: LoanBorrower;
    loan_date: string;
    planned_return_date: string;
    actual_return_date: string | null;
    note: string | null;
    return_condition_note: string | null;
    returned_by_name: string | null;
    state: LoanStateValue;
    days_overdue: number | null;
    creator: string;
    returner: string | null;
};

/** `loan_options` dari server; null bila terhalang, sudah dipinjam, atau tanpa wewenang. */
export type LoanOptions = {
    borrowers: (LoanBorrower & { id: string })[];
};

/** Aset yang dipinjamkan, sebagaimana dilihat pengguna saat dialog dibuka. */
export type LoanAsset = {
    id: string;
    asset_number: string;
    room: string;
    main_location: string | null;
};

/** Ringkasan peminjaman yang dikembalikan; dibekukan dialog saat dibuka. */
export type LoanReturnTarget = {
    id: string | number;
    borrower: LoanBorrower;
    loan_date: string;
    planned_return_date: string;
    note: string | null;
};
