import { describe, expect, it } from 'vitest';
import { applyReplacements } from '@/lib/translations';

describe('applyReplacements', () => {
    it('tidak menimpa awal :total saat kunci :to ada (issue #192)', () => {
        expect(
            applyReplacements(':from–:to dari :total aset', {
                from: 1,
                to: 25,
                total: 68,
            }),
        ).toBe('1–25 dari 68 aset');
    });

    it('tahan terhadap urutan kunci sebaliknya', () => {
        expect(
            applyReplacements(':from–:to dari :total aset', {
                total: 68,
                to: 25,
                from: 1,
            }),
        ).toBe('1–25 dari 68 aset');
    });

    it('membedakan kunci berawalan sama (:t, :to, :total)', () => {
        expect(
            applyReplacements(':t/:to/:total', { t: 'a', to: 'b', total: 'c' }),
        ).toBe('a/b/c');
    });

    it('membiarkan placeholder tanpa pasangan apa adanya', () => {
        expect(applyReplacements('Halaman :page dari :last', { page: 2 })).toBe(
            'Halaman 2 dari :last',
        );
    });

    it('tidak mengganti ulang isi nilai yang memuat titik dua', () => {
        expect(applyReplacements(':a dan :b', { a: ':b', b: 'X' })).toBe(
            ':b dan X',
        );
    });

    it('tidak menyentuh teks biasa yang memuat titik dua', () => {
        expect(applyReplacements('Pukul 10:30, catatan: :n', { n: 3 })).toBe(
            'Pukul 10:30, catatan: 3',
        );
    });
});
