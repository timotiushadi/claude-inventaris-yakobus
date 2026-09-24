<?php

/**
 * Fixture Dashboard tenant SY (Paroki St. Yakobus) -- ADR-0004, checkpoint
 * 2.10. Angka sengaja beda dari JP/AG supaya test isolasi tenant bermakna.
 * Bentuk mengikuti App\Contracts\Dashboard\DashboardDataProvider.
 */
return [
    'asset_value_summary' => [
        'acquisition_value' => 850_000_000,
        'book_value' => 612_400_000,
    ],
    'annual_book_depreciation' => [
        'year' => 2026,
        'amount' => 74_500_000,
    ],
    'undepreciated_asset_count' => 12,
    'asset_counts' => [
        'sets' => 340,
        'units' => 1_205,
    ],
    'maintenance_queue' => [
        'due_this_month' => [
            ['id' => 'mnt-sy-1', 'label' => 'AC ruang sekretariat', 'due_at' => '2026-09-30'],
            ['id' => 'mnt-sy-2', 'label' => 'Genset cadangan', 'due_at' => '2026-09-28'],
        ],
        'recommended_routine_po' => [
            ['id' => 'mnt-sy-3', 'label' => 'Sound system aula utama', 'due_at' => null],
        ],
        'overdue' => [
            ['id' => 'mnt-sy-4', 'label' => 'Pompa air sumur bor', 'due_at' => '2026-09-10'],
        ],
    ],
    'child_item_due_dates' => [
        'approaching' => [
            ['id' => 'itm-sy-1', 'label' => 'Kalibrasi proyektor aula', 'due_at' => '2026-10-05'],
        ],
        'overdue' => [],
    ],
    'procurement_queue' => [
        'active_by_status' => [
            'draft' => 2,
            'terbit' => 3,
            'dalam_pengerjaan' => 1,
        ],
        'pending_vendor_proposals' => [
            ['id' => 'po-sy-1', 'label' => 'Usulan vendor renovasi atap', 'due_at' => null],
        ],
        'unhandled_follow_ups' => [
            ['id' => 'tl-sy-1', 'label' => 'Tindak lanjut temuan kabel listrik', 'due_at' => '2026-10-01'],
        ],
    ],
    'stock_opname_progress' => [
        'rooms_audited' => 18,
        'rooms_total' => 24,
        'rooms_not_started' => [
            ['id' => 'rm-sy-2', 'name' => 'Gudang Belakang'],
            ['id' => 'rm-sy-3', 'name' => 'Ruang Katekese'],
        ],
    ],
    'open_audit_findings' => [
        ['id' => 'aud-sy-1', 'label' => 'Kursi lipat aula tidak ditemukan', 'due_at' => null],
    ],
    'suspended_audit_session' => [
        ['id' => 'ses-sy-1', 'label' => 'Sesi audit Ruang Koor — tertunda', 'due_at' => null],
    ],
    'active_loans' => [
        'items' => [
            ['id' => 'ln-sy-1', 'label' => 'Proyektor portabel — dipinjam OMK', 'due_at' => '2026-09-27'],
        ],
        'overdue' => [],
    ],
    'asset_statistics' => [
        'by_category' => ['Elektronik' => 210, 'Furnitur' => 480, 'Kendaraan' => 6],
        'by_item_type' => ['Kursi' => 320, 'Meja' => 95, 'Laptop' => 40],
        'by_room' => ['Aula Utama' => 150, 'Sekretariat' => 60, 'Ruang Koor' => 30],
        'by_status' => ['Baik' => 1_050, 'Perlu Perbaikan' => 40, 'Rusak' => 5],
        'zero_book_value_count' => 88,
        'new_this_month' => 6,
    ],
    'pending_tenant_transfers' => [
        ['id' => 'trf-sy-1', 'label' => 'Hibah kursi lipat ke Kapel JP', 'direction' => 'outgoing', 'counterpart_tenant_code' => 'JP'],
    ],
    'pending_signatures' => [
        ['id' => 'sig-sy-1', 'label' => 'PO renovasi atap — TTD Romo', 'due_at' => '2026-09-29', 'document_type' => 'po_physical'],
        ['id' => 'sig-sy-2', 'label' => 'BA Rekap Audit Q3 2026', 'due_at' => null, 'document_type' => 'audit_recap'],
    ],
    'recent_notifications' => [
        ['id' => 'ntf-sy-1', 'message' => 'PO-2026-014 sudah terbit', 'created_at' => '2026-09-22T09:15:00+07:00'],
        ['id' => 'ntf-sy-2', 'message' => 'Temuan audit baru di Ruang Koor', 'created_at' => '2026-09-21T16:40:00+07:00'],
    ],
    'pending_asset_drafts' => [
        ['id' => 'drf-sy-1', 'label' => 'Draft 3 kursi kayu — belum bernomor', 'due_at' => null],
    ],
    'maintenance_expense_summary' => [
        'period' => '2026-09',
        'total' => 18_750_000,
    ],
    'tax_depreciation_track' => [
        'year' => 2026,
        'amount' => 61_200_000,
    ],
    'report_shortcuts' => [
        ['key' => 'maintenance-schedule', 'label' => 'Jadwal Pemeliharaan Bulanan'],
        ['key' => 'asset-register', 'label' => 'List Data Aset Lengkap'],
        ['key' => 'zero-book-value', 'label' => 'Aset Nilai Buku 0'],
    ],
    'room_characteristics_needing_attention' => [
        ['id' => 'rm-sy-1', 'room_name' => 'Ruang Koor', 'note' => 'Kelembaban tinggi, belum ada dehumidifier'],
    ],
];
