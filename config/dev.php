<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Akun Admin Pengembangan
    |--------------------------------------------------------------------------
    |
    | Dipakai DevUserSeeder untuk membuat satu akun yang bisa masuk di mesin
    | pengembang. Sistem ini tidak punya pendaftaran publik (FR-21), jadi tanpa
    | seeder itu database yang baru di-seed tidak punya siapa pun yang bisa
    | login.
    |
    | Nilainya dibaca di sini, bukan lewat env() di dalam seeder: env() di luar
    | direktori config mengembalikan null begitu `config:cache` dijalankan, dan
    | akibatnya nilai dari .env tidak pernah sampai — seeder diam-diam memakai
    | fallback tanpa memberi tanda.
    |
    */

    'admin_email' => env('DEV_ADMIN_EMAIL', 'admin@paroki.test'),

    'admin_password' => env('DEV_ADMIN_PASSWORD', 'password'),

];
