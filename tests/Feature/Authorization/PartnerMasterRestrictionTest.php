<?php

/**
 * BR-152 — "Kelola master Mitra (khusus Admin tenant SY)".
 *
 * Lubang yang sudah diketahui, bukan yang terlupa. `role_permissions` tidak
 * dapat menyatakan batas per tenant, jadi checkpoint 2.2 memberikan
 * `master.partner.manage` kepada role `admin` di seluruh tenant. Begitu Gate
 * menyala di 2.4, Admin Stasi dan Kapel ikut lulus pemeriksaan kapabilitas itu.
 *
 * Penegakannya menunggu Policy saat modul Mitra dikerjakan (Group G). Menulis
 * Policy sekarang berarti menebak bentuk modul yang requirement-nya belum
 * dibaca, dan tidak ada model maupun route untuk dilekati.
 *
 * Catatan untuk yang mengerjakannya nanti: Gate disambungkan lewat
 * `Gate::after` (lihat AppServiceProvider), sehingga Policy diputuskan lebih
 * dulu daripada kepemilikan kapabilitas. Policy Mitra karena itu wajib
 * memeriksa sendiri kepemilikan `master.partner.manage` — lewat AbilityResolver
 * — lalu menambahkan syarat tenant aktif = SY. Policy yang hanya memeriksa
 * tenant akan membuka akses bagi role yang sebenarnya tidak memegang
 * kapabilitas itu.
 */
it('only lets an admin of tenant SY manage the partner master', function () {
    //
})->todo();
