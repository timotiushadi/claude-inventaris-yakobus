/**
 * Format angka rupiah tanpa desimal — dipakai blok nilai/penyusutan/
 * pengeluaran di SCR-B01 (checkpoint 2.11) dan layar lain yang menampilkan
 * nominal rupiah.
 */
const rupiah = new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
});

export function formatRupiah(amount: number): string {
    return rupiah.format(amount);
}
