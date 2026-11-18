/**
 * Tab awal Detail PO dari `?tab=` di alamat halaman (6.10b, DA-6.10-15): SATU-SATUNYA pembaca parameter itu. Hanya untuk MASUK:
 * nilai dipakai bila ada di daftar tab yang dikirim server (daftar putih; tab yang tidak boleh dilihat pengguna tidak ada di
 * daftar itu), selain itu tab pertama (atau `assets` bila daftar kosong). Tanpa `new URL` dan tanpa `window.location`: `url`
 * berasal dari `usePage().url` (jalur + query, tanpa asal).
 */
export function initialTab(url: string, tabs: string[]): string {
    const query = url.split('?')[1] ?? '';
    const value = new URLSearchParams(query.split('#')[0]).get('tab');

    return value !== null && tabs.includes(value)
        ? value
        : (tabs[0] ?? 'assets');
}
