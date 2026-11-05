/**
 * driver.js memasang `title`/`description` lewat `innerHTML`; teks apa pun
 * dari server wajib di-escape dulu supaya tampil sebagai teks biasa
 * (ADR-0014). Berkas tur sudah dilarang memuat HTML, ini lapis kedua.
 */
export function escapeHtml(text: string): string {
    return text
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#39;');
}
