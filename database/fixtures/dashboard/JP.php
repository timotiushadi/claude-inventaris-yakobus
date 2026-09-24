<?php

/**
 * Fixture Dashboard tenant JP (Kapel John Paul) -- ADR-0004, checkpoint 2.10.
 * Angka sengaja beda dari SY/AG supaya test isolasi tenant bermakna.
 */
return [
    'asset_value_summary' => [
        'acquisition_value' => 210_000_000,
        'book_value' => 148_900_000,
    ],
    'annual_book_depreciation' => [
        'year' => 2026,
        'amount' => 19_800_000,
    ],
    'undepreciated_asset_count' => 4,
    'asset_counts' => [
        'sets' => 95,
        'units' => 340,
    ],
    'maintenance_queue' => [
        'due_this_month' => [
            ['id' => 'mnt-jp-1', 'label' => 'Lampu sorot halaman kapel', 'due_at' => '2026-09-29'],
        ],
        'recommended_routine_po' => [],
        'overdue' => [],
    ],
    'child_item_due_dates' => [
        'approaching' => [],
        'overdue' => [
            ['id' => 'itm-jp-1', 'label' => 'Servis mic wireless', 'due_at' => '2026-09-15'],
        ],
    ],
    'procurement_queue' => [
        'active_by_status' => [
            'draft' => 1,
            'terbit' => 0,
            'dalam_pengerjaan' => 0,
        ],
        'pending_vendor_proposals' => [],
        'unhandled_follow_ups' => [
            ['id' => 'tl-jp-1', 'label' => 'Tindak lanjut atap bocor ruang doa', 'due_at' => '2026-09-25'],
        ],
    ],
    'stock_opname_progress' => [
        'rooms_audited' => 6,
        'rooms_total' => 10,
        'rooms_not_started' => [
            ['id' => 'rm-jp-1', 'name' => 'Ruang Doa Belakang'],
        ],
    ],
    'open_audit_findings' => [],
    'suspended_audit_session' => [],
    'active_loans' => [
        'items' => [
            ['id' => 'ln-jp-1', 'label' => 'Sound portable — dipinjam OMK Kapel', 'due_at' => '2026-09-12'],
        ],
        'overdue' => [
            ['id' => 'ln-jp-1', 'label' => 'Sound portable — dipinjam OMK Kapel', 'due_at' => '2026-09-12'],
        ],
    ],
    'asset_statistics' => [
        'by_category' => ['Elektronik' => 55, 'Furnitur' => 260, 'Kendaraan' => 1],
        'by_item_type' => ['Kursi' => 200, 'Meja' => 30, 'Laptop' => 8],
        'by_room' => ['Ruang Doa' => 40, 'Sekretariat' => 15],
        'by_status' => ['Baik' => 320, 'Perlu Perbaikan' => 18, 'Rusak' => 2],
        'zero_book_value_count' => 22,
        'new_this_month' => 1,
    ],
    'pending_tenant_transfers' => [
        ['id' => 'trf-jp-1', 'label' => 'Hibah kursi lipat dari Paroki SY', 'direction' => 'incoming', 'counterpart_tenant_code' => 'SY'],
    ],
    'pending_signatures' => [
        ['id' => 'sig-jp-1', 'label' => 'BA Hibah Antar Tenant kursi lipat', 'due_at' => '2026-09-26', 'document_type' => 'inter_tenant_grant'],
    ],
    'recent_notifications' => [
        ['id' => 'ntf-jp-1', 'message' => 'Hibah kursi lipat menunggu konfirmasi', 'created_at' => '2026-09-20T11:05:00+07:00'],
    ],
    'pending_asset_drafts' => [],
    'maintenance_expense_summary' => [
        'period' => '2026-09',
        'total' => 3_100_000,
    ],
    'tax_depreciation_track' => [
        'year' => 2026,
        'amount' => 16_500_000,
    ],
    'report_shortcuts' => [
        ['key' => 'maintenance-schedule', 'label' => 'Jadwal Pemeliharaan Bulanan'],
        ['key' => 'asset-register', 'label' => 'List Data Aset Lengkap'],
        ['key' => 'zero-book-value', 'label' => 'Aset Nilai Buku 0'],
    ],
    'room_characteristics_needing_attention' => [],
];
