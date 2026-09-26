<?php

/*
|--------------------------------------------------------------------------
| Pembaca Invoice Gemini (ADR-0011, checkpoint 4.2b)
|--------------------------------------------------------------------------
|
| Semua nilai dibaca dari `.env`. Kunci API tidak pernah ditulis di kode atau
| di-commit; tanpa kunci, pembacaan berperilaku seperti layanan gagal dan
| petugas mengisi manual (ADR-0011 butir 6).
|
| Nama model dan tingkat berpikir sengaja tidak dikunci di kode (ADR-0011:
| pindah versi model tidak butuh ADR baru).
|
*/

return [

    'api_key' => env('GEMINI_API_KEY'),

    'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),

    'model' => env('GEMINI_MODEL', 'gemini-3.8-flash'),

    /*
    | Model cadangan bila model utama terus ditolak Google (503/500/504/429).
    | Kosong = tidak ada cadangan. Isi nama modelnya di `.env`.
    */
    'fallback_model' => env('GEMINI_FALLBACK_MODEL'),

    /*
    | Percobaan per model saat Google menjawab 500/503/504, dengan jeda
    | bertambah (jeda x nomor percobaan), dalam milidetik.
    */
    'retry_attempts' => (int) env('GEMINI_RETRY_ATTEMPTS', 3),

    'retry_delay_ms' => (int) env('GEMINI_RETRY_DELAY_MS', 2000),

    /*
    | minimal | low | medium | high -- bawaan model ini "medium".
    */
    'thinking_level' => env('GEMINI_THINKING_LEVEL', 'medium'),

    'timeout_seconds' => (int) env('GEMINI_TIMEOUT_SECONDS', 45),

    /*
    | Batas pembacaan per petugas per menit, supaya kuota tier gratis tidak
    | habis oleh satu orang.
    */
    'reads_per_minute' => (int) env('GEMINI_READS_PER_MINUTE', 6),

    /*
    | Berkas invoice yang boleh diunggah, dalam KB.
    */
    'max_upload_kb' => (int) env('GEMINI_MAX_UPLOAD_KB', 10240),

];
