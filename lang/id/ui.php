<?php

/*
|--------------------------------------------------------------------------
| Teks Antarmuka
|--------------------------------------------------------------------------
|
| Teks statis yang dibaca pengguna. Berkas ini satu-satunya sumbernya; komponen
| React membacanya lewat prop Inertia `translations` dan helper useTranslation()
| (ADR-0010). Jangan menulis teks Indonesia langsung di dalam komponen.
|
| Disusun per layar mengikuti kode SCR di UI Blueprint, supaya mudah dicari
| balik ke requirement-nya.
|
*/

return [

    // SCR-A01 Login
    'login' => [
        'title' => 'Masuk ke akun Anda',
        'description' => 'Masukkan email dan kata sandi Anda untuk masuk',
        'email_label' => 'Alamat email',
        'email_placeholder' => 'nama@paroki.or.id',
        'password_label' => 'Kata sandi',
        'password_placeholder' => 'Kata sandi',
        'forgot_password' => 'Lupa kata sandi?',
        'remember' => 'Ingat saya di perangkat ini',
        'submit' => 'Masuk',
    ],

    // SCR-A02 Pemilihan Tenant
    'tenant_select' => [
        'title' => 'Pilih Tenant',
        'description' => 'Pilih tenant yang ingin Anda masuki',
        'role_prefix' => 'Peran',
        'enter' => 'Masuk',
        'logout' => 'Keluar',
        'empty_title' => 'Belum ada akses tenant',
        'empty_message' => 'Akun Anda belum memiliki akses ke tenant mana pun. Hubungi Admin untuk mendapatkan akses.',
    ],

    // SCR-A03 Tenant Switcher
    'tenant_switcher' => [
        'title' => 'Pindah Tenant',
        'active_label' => 'Aktif Sekarang',
        'empty_title' => 'Tidak ada tenant lain',
        'empty_message' => 'Akun Anda hanya berwenang atas tenant yang sedang aktif ini.',
        'warning' => 'Anda akan dibawa ke Dashboard tenant baru. Isian yang belum disimpan akan ditinggalkan; draft aset tetap tersimpan.',
        'cancel' => 'Batal',
        'confirm' => 'Pindah',
    ],

];
