<?php

/**
 * Fixture Dashboard tenant AG (Stasi St. Agustinus) -- ADR-0004, checkpoint
 * 2.10. Tenant terkecil, sengaja dibuat serba kosong/nol untuk melatih
 * keadaan "empty positif" (UI Blueprint §9.1, ST-P1) di 2.11.
 */
return [
    'asset_value_summary' => [
        'acquisition_value' => 42_000_000,
        'book_value' => 31_600_000,
    ],
    'annual_book_depreciation' => [
        'year' => 2026,
        'amount' => 3_400_000,
    ],
    'undepreciated_asset_count' => 0,
    'asset_counts' => [
        'sets' => 18,
        'units' => 60,
    ],
    'maintenance_queue' => [
        'due_this_month' => [],
        'recommended_routine_po' => [],
        'overdue' => [],
    ],
    'child_item_due_dates' => [
        'approaching' => [],
        'overdue' => [],
    ],
    'procurement_queue' => [
        'active_by_status' => [],
        'pending_vendor_proposals' => [],
        'unhandled_follow_ups' => [],
    ],
    'stock_opname_progress' => [
        'rooms_audited' => 3,
        'rooms_total' => 3,
        'rooms_not_started' => [],
    ],
    'open_audit_findings' => [],
    'suspended_audit_session' => [],
    'active_loans' => [
        'items' => [],
        'overdue' => [],
    ],
    'asset_statistics' => [
        'by_category' => ['Elektronik' => 10, 'Furnitur' => 48],
        'by_item_type' => ['Kursi' => 40, 'Meja' => 6],
        'by_room' => ['Ruang Utama' => 30],
        'by_status' => ['Baik' => 58, 'Perlu Perbaikan' => 2],
        'zero_book_value_count' => 5,
        'new_this_month' => 0,
    ],
    'pending_tenant_transfers' => [],
    'pending_signatures' => [],
    'recent_notifications' => [],
    'pending_asset_drafts' => [],
    'maintenance_expense_summary' => [
        'period' => '2026-09',
        'total' => 0,
    ],
    'tax_depreciation_track' => [
        'year' => 2026,
        'amount' => 2_900_000,
    ],
    'report_shortcuts' => [
        ['key' => 'maintenance-schedule', 'label' => 'Jadwal Pemeliharaan Bulanan'],
        ['key' => 'asset-register', 'label' => 'List Data Aset Lengkap'],
        ['key' => 'zero-book-value', 'label' => 'Aset Nilai Buku 0'],
    ],
    'room_characteristics_needing_attention' => [],
];
