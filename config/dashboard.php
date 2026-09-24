<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Sumber Data Dashboard & Tugas Saya
    |--------------------------------------------------------------------------
    |
    | ADR-0004 "Fixture Provider Boundary" -- pemilihan lewat env var sendiri
    | (DASHBOARD_DATA_SOURCE), sengaja BUKAN APP_ENV. Lingkungan (local/
    | staging/production) dan sumber data adalah dua concern terpisah;
    | produksi bisa saja perlu berjalan dengan fixture untuk demo, dan local
    | bisa saja perlu berjalan dengan domain provider untuk uji integrasi.
    |
    | Tidak diberi nilai bawaan di sini -- kosong/tidak dikenal harus melempar
    | {@see \App\Exceptions\DashboardDataSourceException}, tidak diam-diam
    | jatuh ke "fixture". Lihat App\Providers\AppServiceProvider yang membaca
    | nilai ini untuk membentuk binding DashboardDataProvider.
    |
    */

    'data_source' => env('DASHBOARD_DATA_SOURCE'),

    'task_data_source' => env('TASK_DATA_SOURCE'),

];
