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

const calendarDate = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
    timeZone: 'UTC',
});

/**
 * Format tanggal kalender murni 'YYYY-MM-DD' (mis. tenggat Item Anak) ke
 * tanggal Indonesia panjang, mis. "17 Maret 2026". Tanggal dipecah dari
 * string dan diformat di UTC, jadi tidak pernah bergeser sehari karena zona
 * waktu peramban. Kosong atau tidak sah dikembalikan sebagai "—".
 */
export function formatCalendarDate(value: string | null | undefined): string {
    const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(value ?? '');

    if (!match) {
        return '—';
    }

    const [, year, month, day] = match.map(Number);
    const date = new Date(Date.UTC(year, month - 1, day));

    if (
        date.getUTCFullYear() !== year ||
        date.getUTCMonth() !== month - 1 ||
        date.getUTCDate() !== day
    ) {
        return '—';
    }

    return calendarDate.format(date);
}

/**
 * Tanggal kalender sah dalam bentuk 'YYYY-MM-DD' persis (bukan datetime).
 * Satu-satunya aturan "ISO sah" untuk isian tanggal (polesan #192, G-191):
 * perbandingan string tanggal wajib didahului ini, supaya teks mentah seperti
 * '17/03' tidak ikut terbanding.
 */
export function isIsoDate(value: unknown): value is string {
    const match =
        typeof value === 'string'
            ? /^(\d{4})-(\d{2})-(\d{2})$/.exec(value)
            : null;

    if (!match) {
        return false;
    }

    const [, year, month, day] = match.map(Number);
    const date = new Date(Date.UTC(year, month - 1, day));

    return (
        date.getUTCFullYear() === year &&
        date.getUTCMonth() === month - 1 &&
        date.getUTCDate() === day
    );
}

/**
 * 'YYYY-MM-DD' sah menjadi 'dd/mm/yyyy' untuk isian tanggal; selain itu
 * string kosong. Dipecah dari string, tanpa `new Date(string)`.
 */
export function formatDisplayDate(iso: string | null | undefined): string {
    if (!isIsoDate(iso)) {
        return '';
    }

    const [year, month, day] = iso.split('-');

    return `${day}/${month}/${year}`;
}

/**
 * 'dd/mm/yyyy' lengkap dan sah (dicek bolak-balik lewat Date.UTC, jadi
 * 29/02/2026 ditolak) menjadi 'YYYY-MM-DD'; selain itu null. Dua digit hari
 * dan bulan wajib ('1/2/2026' ditolak).
 */
export function parseDisplayDate(text: string): string | null {
    const match = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(text);

    if (!match) {
        return null;
    }

    const iso = `${match[3]}-${match[2]}-${match[1]}`;

    return isIsoDate(iso) ? iso : null;
}

const dateTimeWib = new Intl.DateTimeFormat('id-ID', {
    dateStyle: 'long',
    timeStyle: 'short',
    timeZone: 'Asia/Jakarta',
});

/**
 * Tanggal dan jam dari datetime ISO bernas zona (mis. `created_at` dari
 * server) menurut WIB, mis. "3 Oktober 2026 pukul 10.00". Untuk tanggal
 * kalender murni 'YYYY-MM-DD' pakai {@link formatCalendarDate}, bukan ini.
 */
export function formatDateTimeWib(value: string): string {
    return dateTimeWib.format(new Date(value));
}

const wibParts = new Intl.DateTimeFormat('en-US', {
    timeZone: 'Asia/Jakarta',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
});

/**
 * Hari ini menurut kalender WIB ('YYYY-MM-DD'), sama dengan "hari ini" di
 * server (FiscalCalendar). Dirangkai dari `formatToParts`, tidak bergantung
 * pada pola keluaran suatu locale. `now` hanya untuk pengujian.
 */
export function todayInWib(now: Date = new Date()): string {
    const parts = Object.fromEntries(
        wibParts.formatToParts(now).map((part) => [part.type, part.value]),
    );

    return `${parts.year}-${parts.month}-${parts.day}`;
}

/**
 * Rupiah dengan pecahan bila ada (biaya Item Anak, FR-07): "Rp 125.000,50",
 * "Rp 500.000" bila pecahannya nol. Format string desimal secara manual,
 * jadi nilai besar (di atas 2^53) tidak kehilangan presisi seperti lewat
 * `Number`. Pecahan bukan nol selalu dua digit ("0,5" menjadi "0,50").
 * Spasi pemisah sama dengan {@link formatRupiah}.
 */
export function formatRupiahExact(
    value: string | number | null | undefined,
): string {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    const text = typeof value === 'number' ? value.toFixed(2) : value.trim();
    const match = /^(\d+)(?:\.(\d+))?$/.exec(text);

    if (!match) {
        return '—';
    }

    const whole = match[1].replace(/^0+(?=\d)/, '');
    const fraction = (match[2] ?? '').slice(0, 2).padEnd(2, '0');
    const grouped = whole.replace(/\B(?=(\d{3})+(?!\d))/g, '.');

    return fraction === '00' ? `Rp ${grouped}` : `Rp ${grouped},${fraction}`;
}

const fileSizeNumber = new Intl.NumberFormat('id-ID', {
    maximumFractionDigits: 1,
});

/**
 * Ukuran berkas yang dipilih pengguna (pratinjau dialog Unggah PO, 6.6b):
 * "1023 B", "1,5 KB", "10 MB" (satu desimal, koma Indonesia). Satu tempat:
 * jangan menulis pembulatan ukuran di komponen. Hanya tampilan; batas ukuran
 * ditegakkan server.
 */
export function formatFileSize(bytes: number): string {
    if (!Number.isFinite(bytes) || bytes < 0) {
        return '—';
    }

    if (bytes < 1024) {
        return `${bytes} B`;
    }

    const units = ['KB', 'MB', 'GB'];
    let value = bytes / 1024;
    let unit = 0;

    // Pembulatan satu desimal yang mencapai 1024 naik ke satuan berikutnya
    // (1048575 B menjadi "1 MB", bukan "1.024 KB").
    while (Math.round(value * 10) / 10 >= 1024 && unit < units.length - 1) {
        value /= 1024;
        unit++;
    }

    return `${fileSizeNumber.format(Math.round(value * 10) / 10)} ${units[unit]}`;
}
