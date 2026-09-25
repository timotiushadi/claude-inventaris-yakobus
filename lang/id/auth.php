<?php

/*
|--------------------------------------------------------------------------
| Pesan Autentikasi
|--------------------------------------------------------------------------
|
| Kunci `failed`, `password`, dan `throttle` menimpa bawaan framework.
| Kunci `inactive` milik aplikasi ini sendiri — dipakai FortifyServiceProvider
| saat menolak akun nonaktif, dan EnsureAccountIsActive saat memutus sesi yang
| akunnya dinonaktifkan di tengah jalan (PRD-10 FR-21 §Pencabutan). Kunci
| `must_change_password` dipakai EnsurePasswordChanged (checkpoint 3.8, K-4).
|
*/

return [

    'failed' => 'Email atau kata sandi tidak cocok.',
    'password' => 'Kata sandi yang dimasukkan salah.',
    'throttle' => 'Terlalu banyak percobaan masuk. Coba lagi dalam :seconds detik.',

    'inactive' => 'Akun ini dinonaktifkan. Hubungi Admin paroki untuk mengaktifkannya kembali.',

    'must_change_password' => 'Ganti kata sandi sementara Anda dulu sebelum melanjutkan.',

];
