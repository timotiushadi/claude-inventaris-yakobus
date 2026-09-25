<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Sumber Angka Pemakaian Aset pada Layar Master
    |--------------------------------------------------------------------------
    |
    | Keputusan K-2 Fase 3, pola ADR-0004 "Fixture Provider Boundary": env var
    | sendiri (ASSET_USAGE_DATA_SOURCE), terpisah dari DASHBOARD_DATA_SOURCE
    | dan TASK_DATA_SOURCE, dan sengaja BUKAN APP_ENV.
    |
    | Tanpa nilai bawaan -- kosong/tidak dikenal melempar
    | {@see \App\Exceptions\AssetUsageDataSourceException}.
    |
    */

    'asset_usage_data_source' => env('ASSET_USAGE_DATA_SOURCE'),

    /*
    | Lokasi berkas fixture per tenant. Test mengarahkannya ke
    | tests/Fixtures/asset-usage supaya master khusus test tidak ikut ke
    | fixture pengembangan.
    */

    'asset_usage_fixture_path' => database_path('fixtures/asset-usage'),

    /*
    |--------------------------------------------------------------------------
    | Sumber Visibilitas Donatur (BR-151) pada Layar Master Donatur
    |--------------------------------------------------------------------------
    |
    | Keputusan checkpoint 3.5, pola ADR-0004: env var sendiri
    | (DONOR_VISIBILITY_DATA_SOURCE), terpisah dari env var provider lain.
    |
    | Tanpa nilai bawaan -- kosong/tidak dikenal melempar
    | {@see \App\Exceptions\DonorVisibilityDataSourceException}.
    |
    */

    'donor_visibility_data_source' => env('DONOR_VISIBILITY_DATA_SOURCE'),

    /*
    | Lokasi berkas fixture per tenant yang dibatasi BR-151 (Stasi/Kapel).
    | Test mengarahkannya ke tests/Fixtures/donor-visibility.
    */

    'donor_visibility_fixture_path' => database_path('fixtures/donor-visibility'),

];
