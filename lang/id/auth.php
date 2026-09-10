<?php

/*
|--------------------------------------------------------------------------
| Pesan Autentikasi
|--------------------------------------------------------------------------
|
| Kunci `failed`, `password`, dan `throttle` menimpa bawaan framework.
| Kunci `inactive` milik aplikasi ini sendiri — dipakai FortifyServiceProvider
| saat menolak akun nonaktif, dan EnsureAccountIsActive saat memutus sesi yang
| akunnya dinonaktifkan di tengah jalan (PRD-10 FR-21 §Pencabutan).
|
*/

return [

    'failed' => 'Email atau kata sandi tidak cocok.',
    'password' => 'Kata sandi yang dimasukkan salah.',
    'throttle' => 'Terlalu banyak percobaan masuk. Coba lagi dalam :seconds detik.',

    'inactive' => 'Akun ini dinonaktifkan. Hubungi Admin paroki untuk mengaktifkannya kembali.',

];
