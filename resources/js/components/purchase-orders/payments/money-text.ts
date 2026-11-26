/**
 * Apakah string uang KANONIK dari server ("x.yy", hanya string kanonik server; bukan masukan pengguna) bukan nol. HANYA pemeriksaan teks (ada digit selain 0): klien tidak mengubah uang ke
 * angka dan tidak berhitung (6.11d, aturan uang). Dipakai pemberitahuan pembayaran di dialog Batalkan PO (Q-H3 = A).
 */
export function hasMoneyAmount(value: string | null | undefined): boolean {
    return typeof value === 'string' && /[1-9]/.test(value);
}
