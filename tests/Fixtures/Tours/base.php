<?php

/**
 * Tur fixture yang SAH (skema versi 1), dasar semua fixture di folder ini.
 * Fixture cacat di `invalid/` memuat berkas ini lalu merusak SATU hal.
 * Memakai nama rute dan kapabilitas sungguhan supaya validator tidak
 * menolaknya karena hal lain.
 *
 * @return array{structure: array<string, mixed>, texts: array<string, mixed>}
 */
return [
    'structure' => [
        'schema' => 1,
        'kind' => 'intro',
        'id' => 'probe-tour',
        'status' => 'active',
        'routes' => ['dashboard'],
        'capability' => 'asset.view',
        'steps' => [
            [
                'id' => 's1',
                'capability' => 'asset.view',
                'target' => 'probe.screen.first',
            ],
            [
                'id' => 's2',
                'capability' => null,
                'target' => ['desktop' => 'probe.screen.second', 'mobile' => 'probe.screen.third'],
            ],
        ],
    ],
    'texts' => [
        'title' => 'Tur uji coba',
        'steps' => [
            's1' => ['title' => 'Langkah satu', 'body' => 'Isi langkah satu.'],
            's2' => ['title' => 'Langkah dua', 'body' => 'Isi langkah dua.'],
        ],
    ],
];
