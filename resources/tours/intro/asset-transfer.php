<?php

/**
 * Tur pengenalan "Pindahkan aset" di Detail Aset (SCR-C03), jalur H, ADR-0014.
 *
 * STRUKTUR saja: rute, kapabilitas, id langkah, dan sasaran `data-tour`.
 * Judul dan isi ada di `lang/id/tours/intro/asset-transfer.php` lewat kunci
 * turunan id (`title`, `steps.{id}.title`, `steps.{id}.body`). Skema dan
 * aturannya dijaga `App\Support\Help\TourSchema`.
 *
 * Langkah menyorot pemicu yang selalu terlihat, bukan isi dialog atau menu
 * yang terbuka (DA-8). Kapabilitas langkah dihitung di server; tidak ada
 * pemeriksaan peran di klien.
 */
return [
    'schema' => 1,
    'kind' => 'intro',
    'id' => 'asset-transfer',
    'status' => 'active',
    'routes' => ['assets.show'],
    'capability' => 'asset.move',
    'steps' => [
        [
            'id' => 's1',
            'capability' => 'asset.move',
            'target' => 'asset.detail.move',
        ],
        [
            'id' => 's2',
            'capability' => null,
            'target' => [
                'desktop' => 'asset.detail.actions',
                'mobile' => 'asset.detail.actions-menu',
            ],
        ],
        [
            'id' => 's3',
            'capability' => 'movement.view',
            'target' => 'asset.detail.tabs',
        ],
    ],
];
