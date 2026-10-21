import { describe, expect, it } from 'vitest';

/**
 * Penjaga kelas pemanggil `DialogContent` (polesan #192, G-191): pemanggil
 * tidak boleh menimpa batas lebar/tinggi dasar. `max-w-full` mengalahkan
 * `max-w-[calc(100%-2rem)]` (dialog menempel ke tepi layar), `max-h-[90vh]`
 * salah di Chrome ponsel (pakai dvh dari dialog dasar), dan `overflow-y-auto`
 * ganda tidak perlu karena sudah ada di dasar.
 */
const sources = import.meta.glob<string>('/resources/js/**/*.tsx', {
    query: '?raw',
    import: 'default',
    eager: true,
});

describe('pemanggil DialogContent', () => {
    it('tidak menimpa batas ukuran dasar dengan max-w-full, max-h-[90vh], atau overflow-y-auto', () => {
        const offenders: string[] = [];
        let inspected = 0;

        for (const [path, source] of Object.entries(sources)) {
            if (path.endsWith('.test.tsx') || path.endsWith('/ui/dialog.tsx')) {
                continue;
            }

            let from = source.indexOf('<DialogContent');

            while (from !== -1) {
                inspected++;
                const end = source.indexOf('>', source.indexOf('className', from));
                const block = source.slice(from, end === -1 ? undefined : end);

                for (const banned of [
                    'max-w-full',
                    'max-h-[90vh]',
                    'overflow-y-auto',
                ]) {
                    if (block.includes(banned)) {
                        offenders.push(`${path}: ${banned}`);
                    }
                }

                from = source.indexOf('<DialogContent', from + 1);
            }
        }

        // Sekurang-kurangnya 13 pemanggil ada; 0 berarti glob tidak menemukan apa pun.
        expect(inspected).toBeGreaterThanOrEqual(13);
        expect(offenders).toEqual([]);
    });
});
