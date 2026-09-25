<?php

/*
 * Fixture visibilitas donatur tenant JP (Kapel John Paul II) -- BR-151,
 * checkpoint 3.5, pola ADR-0004. Dibaca
 * {@see \App\Support\MasterData\FixtureDonorVisibilityProvider} selama
 * DONOR_VISIBILITY_DATA_SOURCE=fixture.
 *
 * Daftar nama donatur yang tercatat pernah menyumbang aset ke tenant ini.
 * Donatur di luar daftar tetap ada di database (SY tetap melihatnya) tapi
 * tidak tampil di Master Donatur tenant ini.
 */

return [
    'Keluarga Santoso',
];
