<?php

namespace App\Contracts\Task;

use App\Contracts\Dashboard\DashboardDataProvider;
use App\Support\Task\FixtureTaskProvider;
use App\Support\Task\TaskComposer;

/**
 * Kontrak sumber data Tugas Saya (SCR-B02, FR-05/FR-13/FR-15/FR-16) --
 * ADR-0004 "Fixture Provider Boundary" diperluas ke concern kedua
 * (`TASK_DATA_SOURCE`), checkpoint 2.12.
 *
 * Sama seperti {@see DashboardDataProvider} (2.10):
 * batas eksplisit antara komponen React dan sumber data sesungguhnya. React
 * (2.12) hanya pernah bicara dengan kontrak ini, tidak pernah tahu apakah
 * jawabannya berasal dari {@see FixtureTaskProvider} (sekarang) atau
 * `DomainTaskProvider` (ditulis saat Group C berdiri).
 *
 * Lima butir persis mengikuti UI Blueprint Grup B baris SCR-B02: draft aset
 * menggantung >1 bulan (BR-122); sesi audit tergantung; temuan audit belum
 * ditutup; tindak lanjut belum ditangani; PO menunggu tanda tangan dan
 * unggah. Peran mana melihat kategori mana adalah keputusan
 * {@see TaskComposer}, bukan kontrak ini -- pola sama pemisahan
 * `DashboardDataProvider`/`DashboardComposer`.
 *
 * Setiap method di sini **tenant-scoped** lewat konteks tenant aktif yang
 * dipegang implementasinya sendiri -- tidak menerima parameter tenant maupun
 * user/role.
 *
 * @phpstan-type TaskQueueItem array{id: string, label: string, due_at: string|null}
 */
interface TaskProvider
{
    /**
     * Draft aset menggantung >1 bulan (BR-122) -- belum bernomor, belum
     * ber-QR, tidak masuk statistik maupun audit selama masih draft.
     *
     * @return list<TaskQueueItem>
     */
    public function pendingAssetDrafts(): array;

    /**
     * Sesi audit ruangan yang digantung (suspended) milik pengguna -- boleh
     * dilanjutkan dari sini (SCR-I04).
     *
     * @return list<TaskQueueItem>
     */
    public function suspendedAuditSession(): array;

    /**
     * Daftar Temuan Audit yang belum ditutup (SCR-I11).
     *
     * @return list<TaskQueueItem>
     */
    public function openAuditFindings(): array;

    /**
     * Daftar Tindak Lanjut belum ditangani (SCR-G11).
     *
     * @return list<TaskQueueItem>
     */
    public function unhandledFollowUps(): array;

    /**
     * PO fisik yang menunggu tanda tangan dan unggah dokumen yang sudah
     * ditandatangani (SCR-G07) -- bukan seluruh Antrian Perlu Tanda Tangan
     * Dashboard (yang juga mencakup BA Hibah/Rekap Audit/Penghapusan), hanya
     * PO.
     *
     * @return list<TaskQueueItem>
     */
    public function pendingPoSignatures(): array;
}
