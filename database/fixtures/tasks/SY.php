<?php

/**
 * Fixture Tugas Saya tenant SY (Paroki St. Yakobus) -- ADR-0004, checkpoint
 * 2.12. Angka sengaja beda dari JP/AG supaya test isolasi tenant bermakna.
 * Bentuk mengikuti App\Contracts\Task\TaskProvider.
 */
return [
    'pending_asset_drafts' => [
        ['id' => 'drf-sy-1', 'label' => 'Draft 3 kursi kayu — belum bernomor', 'due_at' => null],
        ['id' => 'drf-sy-2', 'label' => 'Draft proyektor sumbangan OMK', 'due_at' => '2026-08-15'],
    ],
    'suspended_audit_session' => [
        ['id' => 'ses-sy-1', 'label' => 'Sesi audit Ruang Koor — tertunda', 'due_at' => null],
    ],
    'open_audit_findings' => [
        ['id' => 'aud-sy-1', 'label' => 'Kursi lipat aula tidak ditemukan', 'due_at' => null],
        ['id' => 'aud-sy-2', 'label' => 'Kondisi proyektor tidak sesuai catatan', 'due_at' => '2026-09-25'],
    ],
    'unhandled_follow_ups' => [
        ['id' => 'tl-sy-1', 'label' => 'Tindak lanjut temuan kabel listrik', 'due_at' => '2026-10-01'],
    ],
    'pending_po_signatures' => [
        ['id' => 'po-sy-1', 'label' => 'PO renovasi atap — TTD Sarpras', 'due_at' => '2026-09-29'],
    ],
];
