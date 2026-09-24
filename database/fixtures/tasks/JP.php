<?php

/**
 * Fixture Tugas Saya tenant JP (Kapel JP) -- ADR-0004, checkpoint 2.12.
 * Bentuk mengikuti App\Contracts\Task\TaskProvider.
 */
return [
    'pending_asset_drafts' => [
        ['id' => 'drf-jp-1', 'label' => 'Draft kipas angin gudang', 'due_at' => '2026-08-20'],
    ],
    'suspended_audit_session' => [],
    'open_audit_findings' => [
        ['id' => 'aud-jp-1', 'label' => 'Bangku kapel belum diverifikasi', 'due_at' => null],
    ],
    'unhandled_follow_ups' => [],
    'pending_po_signatures' => [
        ['id' => 'po-jp-1', 'label' => 'PO perbaikan atap kapel — TTD Sarpras', 'due_at' => '2026-10-05'],
        ['id' => 'po-jp-2', 'label' => 'PO cat ulang pagar — TTD Sarpras', 'due_at' => null],
    ],
];
