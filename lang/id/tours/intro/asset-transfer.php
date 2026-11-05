<?php

/**
 * Teks tur pengenalan "Pindahkan aset" (jalur H, ADR-0014). Strukturnya ada di
 * `resources/tours/intro/asset-transfer.php`. Teks polos tanpa HTML; judul
 * paling banyak 80 karakter, isi paling banyak 400. Berkas ini sengaja bukan
 * bagian grup `ui`: grup itu dikirim ke semua peran di setiap request, teks
 * tur hanya dikirim lewat rute `help.tours.show` setelah disaring kapabilitas.
 */
return [
    'title' => 'Memindahkan aset ke ruangan lain',
    'steps' => [
        's1' => [
            'title' => 'Tombol Pindahkan',
            'body' => 'Tekan tombol ini bila aset sudah berpindah ke ruangan lain. Di jendela yang terbuka, pilih ruangan tujuan dan alasan pemindahan, lalu simpan. Lokasi aset berubah dan perpindahan tercatat.',
        ],
        's2' => [
            'title' => 'Aksi lain untuk aset ini',
            'body' => 'Tindakan lain untuk aset ini, seperti mengubah status, meminjamkan, atau mengedit data, ada di sini. Pemindahan sendiri selalu lewat tombol Pindahkan.',
        ],
        's3' => [
            'title' => 'Memeriksa hasil pemindahan',
            'body' => 'Setelah memindahkan, buka tab Riwayat Pemindahan di baris tab ini untuk melihat asal, tujuan, dan alasan pemindahan.',
        ],
    ],
];
