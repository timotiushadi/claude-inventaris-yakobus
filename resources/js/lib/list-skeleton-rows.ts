/**
 * Jumlah baris kerangka daftar tertunda (FOUNDATION §5 "Kerangka dan galat daftar tertunda",
 * issue #192, G-191): sebanyak baris terakhir yang pernah tampil di layar itu, dan 5 baris
 * pada muat pertama. Disimpan di modul (bukan state komponen) supaya bertahan antar kunjungan
 * filter/halaman selama tab terbuka; tidak ditulis saat render (React Compiler), hanya dari efek.
 */
export const DEFAULT_SKELETON_ROWS = 5;

/** Batas atas = per_page server (25). */
const MAX_SKELETON_ROWS = 25;

const lastRows = new Map<string, number>();

export function getSkeletonRows(listKey: string): number {
    return lastRows.get(listKey) ?? DEFAULT_SKELETON_ROWS;
}

/** Hanya hitungan positif yang diingat: halaman kosong tidak mengecilkan kerangka berikutnya. */
export function rememberSkeletonRows(listKey: string, count: number): void {
    if (count > 0) {
        lastRows.set(listKey, Math.min(count, MAX_SKELETON_ROWS));
    }
}

/** Untuk test: kembali ke keadaan muat pertama. */
export function resetSkeletonRows(): void {
    lastRows.clear();
}
