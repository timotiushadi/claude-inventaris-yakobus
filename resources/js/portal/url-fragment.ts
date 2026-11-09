/**
 * Pembaca dan pembuang fragmen URL Portal Vendor (ADR-0013 butir 8).
 *
 * Tautan vendor berbentuk `/portal/masuk#TOKEN`: rahasia ada di fragmen supaya tidak terkirim ke
 * server, log, atau Referer. Fragmen harus dibuang dari `location` dan `history.state` SEBELUM
 * kode lain (khususnya `createInertiaApp`, yang menyalin `location.hash` ke `history.state`)
 * sempat membacanya. Hanya modul ini yang menyentuh fragmen.
 */

/**
 * Buang fragmen dari alamat dan riwayat saat ini (`history.state` menjadi null) dan kembalikan
 * isinya tanpa tanda `#` ('' bila tidak ada). Dengan `keepQuery` false, query ikut dibuang.
 */
export function takeUrlFragment(keepQuery: boolean): string {
    const fragment = window.location.hash.replace(/^#/, '');

    if (window.location.hash !== '') {
        const query = keepQuery ? window.location.search : '';

        window.history.replaceState(
            null,
            '',
            `${window.location.pathname}${query}`,
        );
    }

    return fragment;
}
