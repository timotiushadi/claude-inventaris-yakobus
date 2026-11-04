import { describe, expect, it } from 'vitest';
import {
    formatCalendarDate,
    formatDateTimeWib,
    formatDisplayDate,
    formatFileSize,
    formatRupiah,
    formatRupiahExact,
    isIsoDate,
    parseDisplayDate,
    todayInWib,
} from './format';

describe('formatCalendarDate', () => {
    it('memformat tanggal murni ke tanggal Indonesia panjang', () => {
        expect(formatCalendarDate('2026-03-17')).toBe('17 Maret 2026');
        expect(formatCalendarDate('2027-10-05')).toBe('5 Oktober 2027');
    });

    it('tidak bergeser pada batas tahun dan bulan', () => {
        expect(formatCalendarDate('2026-01-01')).toBe('1 Januari 2026');
        expect(formatCalendarDate('2026-12-31')).toBe('31 Desember 2026');
        expect(formatCalendarDate('2028-02-29')).toBe('29 Februari 2028');
    });

    it('tidak terpengaruh zona waktu proses', () => {
        const original = process.env.TZ;

        try {
            for (const tz of ['Pacific/Kiritimati', 'Pacific/Honolulu']) {
                process.env.TZ = tz;
                expect(formatCalendarDate('2026-01-01')).toBe('1 Januari 2026');
                expect(formatCalendarDate('2026-12-31')).toBe(
                    '31 Desember 2026',
                );
            }
        } finally {
            process.env.TZ = original;
        }
    });

    it('mengembalikan tanda strip untuk kosong atau tidak sah', () => {
        expect(formatCalendarDate(null)).toBe('—');
        expect(formatCalendarDate(undefined)).toBe('—');
        expect(formatCalendarDate('')).toBe('—');
        expect(formatCalendarDate('bukan tanggal')).toBe('—');
        expect(formatCalendarDate('2026-02-30')).toBe('—');
    });
});

describe('parseDisplayDate / formatDisplayDate / isIsoDate (F14)', () => {
    it('mengubah dd/mm/yyyy sah ke ISO dan menolak yang tidak sah', () => {
        expect(parseDisplayDate('29/02/2024')).toBe('2024-02-29');
        expect(parseDisplayDate('29/02/2026')).toBeNull();
        expect(parseDisplayDate('00/01/2026')).toBeNull();
        expect(parseDisplayDate('1/2/2026')).toBeNull();
        expect(parseDisplayDate('17/03')).toBeNull();
        expect(parseDisplayDate('')).toBeNull();
    });

    it('memformat ISO ke dd/mm/yyyy dan mengosongkan selain ISO', () => {
        expect(formatDisplayDate('2026-03-01')).toBe('01/03/2026');
        expect(formatDisplayDate('2026-02-30')).toBe('');
        expect(formatDisplayDate('17/03/2026')).toBe('');
        expect(formatDisplayDate(null)).toBe('');
    });

    it('isIsoDate hanya menerima YYYY-MM-DD sah', () => {
        expect(isIsoDate('2026-03-17')).toBe(true);
        expect(isIsoDate('2026-03-17T00:00:00Z')).toBe(false);
        expect(isIsoDate('2026-02-30')).toBe(false);
        expect(isIsoDate('17/03')).toBe(false);
        expect(isIsoDate(undefined)).toBe(false);
    });
});

describe('todayInWib', () => {
    it('berbentuk YYYY-MM-DD', () => {
        expect(todayInWib()).toMatch(/^\d{4}-\d{2}-\d{2}$/);
    });

    it('jam 17:00 UTC sudah hari berikutnya di WIB', () => {
        expect(todayInWib(new Date('2026-12-31T17:00:00Z'))).toBe('2027-01-01');
        expect(todayInWib(new Date('2026-03-17T16:59:59Z'))).toBe('2026-03-17');
        expect(todayInWib(new Date('2026-03-17T17:00:00Z'))).toBe('2026-03-18');
    });

    it('tidak bergantung pada zona waktu proses', () => {
        expect(todayInWib(new Date('2026-01-01T00:00:00Z'))).toBe('2026-01-01');
        expect(todayInWib(new Date('2025-12-31T23:59:59Z'))).toBe('2026-01-01');
    });
});

describe('todayInWib: pergantian hari', () => {
    it('jam 17:00 UTC pada pergantian tahun = 1 Januari di WIB', () => {
        expect(todayInWib(new Date('2026-12-31T16:59:59Z'))).toBe('2026-12-31');
        expect(todayInWib(new Date('2026-12-31T17:00:00Z'))).toBe('2027-01-01');
    });
});

describe('formatRupiahExact', () => {
    it('menampilkan pecahan bila ada, memakai spasi yang sama dengan formatRupiah', () => {
        expect(formatRupiahExact('125000.50')).toBe('Rp\u00a0125.000,50');
        expect(formatRupiahExact('125000.50').slice(0, 3)).toBe(
            formatRupiah(1).slice(0, 3),
        );
        expect(formatRupiahExact('0.5')).toBe('Rp\u00a00,50');
        expect(formatRupiahExact('10.05')).toBe('Rp\u00a010,05');
        expect(formatRupiahExact(1500.5)).toBe('Rp\u00a01.500,50');
    });

    it('membuang pecahan nol', () => {
        expect(formatRupiahExact('500000.00')).toBe('Rp\u00a0500.000');
        expect(formatRupiahExact('0.00')).toBe('Rp\u00a00');
        expect(formatRupiahExact('1000')).toBe('Rp\u00a01.000');
    });

    it('kosong atau tidak sah menjadi strip', () => {
        expect(formatRupiahExact(null)).toBe('—');
        expect(formatRupiahExact(undefined)).toBe('—');
        expect(formatRupiahExact('')).toBe('—');
        expect(formatRupiahExact('abc')).toBe('—');
    });

    it('tidak kehilangan presisi pada 16 digit', () => {
        expect(formatRupiahExact('1234567890123456.99')).toBe(
            'Rp\u00a01.234.567.890.123.456,99',
        );
        expect(formatRupiahExact('9007199254740993.00')).toBe(
            'Rp\u00a09.007.199.254.740.993',
        );
    });
});

describe('formatDateTimeWib', () => {
    it('menampilkan datetime ISO menurut WIB', () => {
        // 03:00 UTC = 10.00 WIB.
        expect(formatDateTimeWib('2026-10-03T03:00:00+00:00')).toMatch(
            /3 Oktober 2026.*10\.00/,
        );
    });

    it('melewati batas hari menurut WIB, bukan UTC', () => {
        // 18:00 UTC tanggal 3 = 01.00 WIB tanggal 4.
        expect(formatDateTimeWib('2026-10-03T18:00:00+00:00')).toMatch(
            /4 Oktober 2026.*01\.00/,
        );
    });
});

describe('formatFileSize (V19, 6.6b)', () => {
    it('byte, KB, dan MB dengan satu desimal berkoma', () => {
        expect(formatFileSize(0)).toBe('0 B');
        expect(formatFileSize(1023)).toBe('1023 B');
        expect(formatFileSize(1024)).toBe('1 KB');
        expect(formatFileSize(1536)).toBe('1,5 KB');
        expect(formatFileSize(10 * 1024 * 1024)).toBe('10 MB');
    });

    it('membulatkan ke satu desimal dan naik satuan saat pembulatan mencapai 1024', () => {
        expect(formatFileSize(1100)).toBe('1,1 KB');
        expect(formatFileSize(1048575)).toBe('1 MB');
        expect(formatFileSize(1572864)).toBe('1,5 MB');
    });

    it('nilai tidak sah menjadi tanda strip', () => {
        expect(formatFileSize(-1)).toBe('—');
        expect(formatFileSize(Number.NaN)).toBe('—');
    });
});
