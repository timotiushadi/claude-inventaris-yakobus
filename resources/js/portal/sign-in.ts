import { takeUrlFragment } from './url-fragment';

/**
 * Halaman masuk Portal Vendor (ADR-0013 butir 8, DA-6.7b-4, DA-6.7b-16): BUKAN halaman Inertia.
 *
 * 1. Fragmen (`#TOKEN`) dibaca dan langsung dibuang dari alamat dan riwayat (query ikut dibuang).
 * 2. Fragmen kosong: kembali ke `/portal`; server yang memutuskan (cookie sah berarti SCR-H01,
 *    selain itu halaman netral).
 * 3. Ada isi: token masuk ke input tersembunyi, formulir dikirim lewat POST, lalu input SEGERA
 *    dikosongkan (data formulir dibangun sinkron saat `submit()`, jadi aman) agar riwayat
 *    formulir peramban tidak menyimpan token.
 *
 * Klien tidak memeriksa bentuk token; satu-satunya aturan ada di server.
 */
const token = takeUrlFragment(false);
const form = document.getElementById('portal-sign-in-form');
const input =
    form instanceof HTMLFormElement ? form.elements.namedItem('token') : null;

if (
    token === '' ||
    !(form instanceof HTMLFormElement) ||
    !(input instanceof HTMLInputElement)
) {
    window.location.replace('/portal');
} else {
    input.value = token;
    form.submit();
    input.value = '';
}
