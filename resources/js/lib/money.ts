/**
 * Uang dalam sen (bilangan bulat) supaya penjumlahan tidak memakai pecahan
 * biner (DD-18). Dipakai layar invoice (SCR-C07/C08) untuk mencocokkan jumlah
 * pilihan dengan nilai invoice. Server tetap menghitung ulang.
 */

/** Teks Rupiah ("1500000" atau "1500000.50") menjadi sen; null bila bukan angka sah. */
export function toCents(value: string): number | null {
    const text = value.trim();

    if (!/^\d+(\.\d{1,2})?$/.test(text)) {
        return null;
    }

    const [whole, fraction = ''] = text.split('.');

    return Number(whole) * 100 + Number(fraction.padEnd(2, '0'));
}

/** Sen menjadi teks Rupiah tanpa pecahan bila bulat ("1500000" atau "1500000.50"). */
export function fromCents(cents: number): string {
    const whole = Math.trunc(cents / 100);
    const fraction = cents % 100;

    return fraction === 0
        ? String(whole)
        : `${whole}.${String(fraction).padStart(2, '0')}`;
}

/**
 * Teks yang diketik di kolom uang menjadi nilai mentah ("1500000" atau
 * "1500000.5"). Titik dianggap pemisah ribuan dan dibuang; koma adalah
 * pemisah desimal (maksimal dua angka). Huruf dan simbol lain dibuang.
 */
export function parseMoneyInput(text: string): string {
    const cleaned = text.replace(/[^\d,]/g, '');
    const commaAt = cleaned.indexOf(',');
    const wholeRaw = commaAt === -1 ? cleaned : cleaned.slice(0, commaAt);
    const fraction =
        commaAt === -1
            ? null
            : cleaned
                  .slice(commaAt + 1)
                  .replace(/,/g, '')
                  .slice(0, 2);
    const whole = wholeRaw.replace(/^0+(?=\d)/, '');

    if (fraction === null) {
        return whole;
    }

    return `${whole === '' ? '0' : whole}.${fraction}`;
}

/** Nilai mentah ("1500000.5") menjadi tampilan Indonesia ("1.500.000,5"). */
export function formatMoneyInput(raw: string): string {
    if (raw === '') {
        return '';
    }

    const [whole, fraction] = raw.split('.');
    const grouped = whole.replace(/\B(?=(\d{3})+(?!\d))/g, '.');

    return fraction === undefined ? grouped : `${grouped},${fraction}`;
}
