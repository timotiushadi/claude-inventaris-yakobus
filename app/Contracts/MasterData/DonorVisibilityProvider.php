<?php

namespace App\Contracts\MasterData;

use App\Support\MasterData\FixtureDonorVisibilityProvider;

/**
 * Visibilitas baris Master Donatur per tenant (BR-151, checkpoint 3.5, pola
 * ADR-0004 "Fixture Provider Boundary"). SY melihat seluruh donatur;
 * Stasi/Kapel hanya donatur yang pernah menyumbang aset ke tenant itu.
 *
 * Tabel donasi aset sungguhan baru lahir di Fase 4, padahal Master Donatur
 * Fase 3 sudah harus menyaring barisnya. Selama itu jawabannya datang dari
 * {@see FixtureDonorVisibilityProvider}; di Fase 4 implementasi domain
 * membaca tabel donasi aset sungguhan tanpa kontrak ini berubah.
 *
 * Kunci alami sama seperti {@see AssetUsageProvider}: nama donatur yang
 * stabil, bukan UUID yang berbeda di tiap database.
 */
interface DonorVisibilityProvider
{
    /**
     * Apakah baris donatur ini boleh dilihat di tenant aktif. Tenant yang
     * tidak dibatasi (SY, BR-151) selalu mengembalikan true tanpa membaca
     * fixture.
     */
    public function isVisibleInActiveTenant(string $naturalKey): bool;
}
