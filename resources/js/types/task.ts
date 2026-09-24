/**
 * SCR-B02 — Tugas Saya (checkpoint 2.12). Bentuk mengikuti props yang
 * dikirim `App\Http\Controllers\TasksController`, disusun oleh
 * `App\Support\Task\TaskComposer` (lihat PHPDoc kelas itu).
 */

export type TaskCategory =
    | 'asset_draft'
    | 'audit_session'
    | 'audit_finding'
    | 'follow_up'
    | 'po_signature';

export type TaskItem = {
    id: string;
    label: string;
    due_at: string | null;
    category: TaskCategory;
    href: string | null;
};

export type TaskData = {
    role: string | null;
    usingFixtureData: boolean;
    items: TaskItem[];
    total: number;
};
