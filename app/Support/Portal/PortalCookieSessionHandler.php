<?php

namespace App\Support\Portal;

use Illuminate\Session\CookieSessionHandler;

/**
 * Penyimpan sesi portal di cookie (checkpoint 6.7b, DA-6.7b-1, ADR-0013 butir 9). Beda dari
 * `CookieSessionHandler` bawaan dalam dua hal:
 *
 * 1. Muatan disimpan di cookie bernama TETAP (`portal_session_data`), bukan cookie bernama id sesi,
 *    supaya daftar cookie yang diizinkan portal bisa ditulis dengan nama tetap.
 * 2. Muatan diikat ke id sesi (`{id, data, expires}`) dan `read()` menolak bila id beda, sehingga
 *    muatan sesi lain yang dipasangkan ke cookie id berbeda terbaca kosong.
 *
 * Tidak ada baris di tabel `sessions` sama sekali: tidak ada IP/user-agent mentah di server dan
 * tidak ada gc yang bisa menghapus sesi lebih awal dari 12 jam. Cookie dienkripsi oleh
 * `PortalEncryptCookies`. Masa berlaku diperpanjang tiap permintaan (`write` selalu menulis ulang).
 */
class PortalCookieSessionHandler extends CookieSessionHandler
{
    /**
     * {@inheritdoc}
     */
    public function read($sessionId): string|false
    {
        $value = $this->request->cookies->get(PortalConfig::DATA_COOKIE);

        if (! is_string($value) || $value === '') {
            return '';
        }

        $decoded = json_decode($value, true);

        if (! is_array($decoded)
            || ! isset($decoded['id'], $decoded['data'], $decoded['expires'])
            || ! is_string($decoded['id'])
            || ! is_string($decoded['data'])
            || ! is_int($decoded['expires'])
            || ! hash_equals($decoded['id'], (string) $sessionId)
            || $this->currentTime() > $decoded['expires']) {
            return '';
        }

        return $decoded['data'];
    }

    /**
     * {@inheritdoc}
     */
    public function write($sessionId, $data): bool
    {
        $this->cookie->queue(PortalConfig::DATA_COOKIE, json_encode([
            'id' => (string) $sessionId,
            'data' => $data,
            'expires' => $this->availableAt($this->minutes * 60),
        ], JSON_THROW_ON_ERROR), $this->minutes);

        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function destroy($sessionId): bool
    {
        $this->cookie->queue($this->cookie->forget(PortalConfig::DATA_COOKIE));

        return true;
    }
}
