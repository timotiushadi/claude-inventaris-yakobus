import { describe, expect, it } from 'vitest';
import { formatMoneyInput, fromCents, parseMoneyInput, toCents } from './money';

describe('money', () => {
    it('mengubah teks Rupiah menjadi sen tanpa pecahan biner', () => {
        expect(toCents('1500000')).toBe(150000000);
        expect(toCents('25000.5')).toBe(2500050);
        expect(toCents('0.07')).toBe(7);
    });

    it('menolak teks yang bukan angka sah', () => {
        expect(toCents('')).toBeNull();
        expect(toCents('1.234')).toBeNull();
        expect(toCents('1,5')).toBeNull();
        expect(toCents('-5')).toBeNull();
    });

    it('mengubah sen kembali ke teks', () => {
        expect(fromCents(150000000)).toBe('1500000');
        expect(fromCents(2500050)).toBe('25000.50');
        expect(fromCents(7)).toBe('0.07');
    });

    it('memberi titik ribuan dan koma desimal pada tampilan', () => {
        expect(formatMoneyInput('')).toBe('');
        expect(formatMoneyInput('999')).toBe('999');
        expect(formatMoneyInput('1500000')).toBe('1.500.000');
        expect(formatMoneyInput('7119000')).toBe('7.119.000');
        expect(formatMoneyInput('25000.5')).toBe('25.000,5');
        expect(formatMoneyInput('0.07')).toBe('0,07');
    });

    it('mengubah ketikan menjadi nilai mentah', () => {
        expect(parseMoneyInput('1.500.000')).toBe('1500000');
        expect(parseMoneyInput('25.000,50')).toBe('25000.50');
        expect(parseMoneyInput('Rp 7.119.000')).toBe('7119000');
        expect(parseMoneyInput('007')).toBe('7');
        expect(parseMoneyInput(',5')).toBe('0.5');
        expect(parseMoneyInput('1,234,5')).toBe('1.23');
        expect(parseMoneyInput('abc')).toBe('');
    });

    it('nilai mentah dari ketikan selalu terbaca oleh toCents', () => {
        expect(toCents(parseMoneyInput('7.119.000'))).toBe(711900000);
        expect(toCents(parseMoneyInput('12,5'))).toBe(1250);
    });
});
