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
    'between' => [
        'numeric' => ':attribute harus di antara :min dan :max.',
    ],
    'boolean' => ':attribute harus bernilai ya atau tidak.',
    'confirmed' => 'Konfirmasi :attribute tidak cocok.',
    'current_password' => 'Kata sandi yang dimasukkan salah.',
    'email' => ':attribute harus berupa alamat email yang sah.',
    'enum' => ':attribute yang dipilih tidak dikenal.',
    'exists' => ':attribute yang dipilih tidak tersedia.',
    'integer' => ':attribute harus berupa bilangan bulat.',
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

    'custom' => [
        'category_code' => [
            'format' => 'Kode kategori harus tiga digit kelipatan sepuluh, 010 sampai 990.',
            'locked' => 'Kode kategori sudah dipakai pada nomor aset dan tidak dapat diubah.',
        ],
    ],

    'attributes' => [
        'code' => 'Kode',
        'default_tax_group' => 'Kelompok Pajak',
        'default_useful_life_years' => 'Umur ekonomis',
        'dihitung_aset_aktif' => 'Penanda dihitung aset aktif',
        'email' => 'Alamat email',
        'ids' => 'Pilihan',
        'ids.*' => 'Pilihan',
        'is_active' => 'Status aktif',
        'keyword' => 'Kata kunci',
        'master_unit_id' => 'Satuan Hitung',
        'mengunci_transaksi' => 'Penanda mengunci transaksi',
        'name' => 'Nama',
        'needs_maintenance_schedule' => 'Perlu Jadwal Maintenance',
        'password' => 'Kata sandi',
        'password_confirmation' => 'Kata sandi',
        'requires_photo' => 'Wajib Foto',
        'tax_group_reviewed' => 'Penanda Review Kelompok Pajak',
        'wajib_diaudit' => 'Penanda wajib diaudit',
    ],

];
