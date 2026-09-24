<?php

/*
|--------------------------------------------------------------------------
| Pesan Validasi
|--------------------------------------------------------------------------
|
| Sengaja TIDAK lengkap. Hanya aturan yang benar-benar dipakai sampai
| checkpoint 2.5 yang diterjemahkan; kunci lain jatuh ke berkas bawaan framework
| lewat APP_FALLBACK_LOCALE=en. Menerjemahkan seluruh berkas sekarang berarti
| merawat ratusan baris untuk aturan yang belum satu pun dipanggil.
|
| Tambahkan terjemahan saat aturannya mulai dipakai, bukan sebelumnya.
|
*/

return [

    'array' => ':attribute harus berupa daftar.',
    'boolean' => ':attribute harus bernilai ya atau tidak.',
    'confirmed' => 'Konfirmasi :attribute tidak cocok.',
    'current_password' => 'Kata sandi yang dimasukkan salah.',
    'email' => ':attribute harus berupa alamat email yang sah.',
    'max' => [
        'string' => ':attribute tidak boleh lebih dari :max karakter.',
    ],
    'min' => [
        'array' => ':attribute minimal berisi :min.',
        'string' => ':attribute minimal :min karakter.',
    ],
    'prohibited' => ':attribute tidak boleh diubah.',
    'required' => ':attribute wajib diisi.',
    'string' => ':attribute harus berupa teks.',
    'unique' => ':attribute sudah dipakai.',
    'uuid' => ':attribute tidak dikenal.',

    'attributes' => [
        'dihitung_aset_aktif' => 'Penanda dihitung aset aktif',
        'email' => 'Alamat email',
        'ids' => 'Pilihan',
        'ids.*' => 'Pilihan',
        'is_active' => 'Status aktif',
        'keyword' => 'Kata kunci',
        'mengunci_transaksi' => 'Penanda mengunci transaksi',
        'name' => 'Nama',
        'password' => 'Kata sandi',
        'password_confirmation' => 'Kata sandi',
        'wajib_diaudit' => 'Penanda wajib diaudit',
    ],

];
