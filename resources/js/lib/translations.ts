import { usePage } from '@inertiajs/react';
import type { Translations } from '@/types';

type Replacements = Record<string, string | number>;

/**
 * Telusuri kantong teks memakai jalur bertitik, misalnya `login.submit`.
 * Mengembalikan undefined bila jalurnya buntu atau berhenti di sebuah grup,
 * bukan di sebuah baris teks.
 */
function resolve(bag: Translations, key: string): string | undefined {
    let current: string | Translations | undefined = bag;

    for (const segment of key.split('.')) {
        if (typeof current !== 'object') {
            return undefined;
        }

        current = current[segment];
    }

    return typeof current === 'string' ? current : undefined;
}

/**
 * Ganti placeholder gaya Laravel (`:seconds`) dengan nilainya, satu kali jalan
 * atas token utuh. Mengganti per kunci berurutan salah: `:to` ikut menimpa
 * awal `:total` ("25tal", issue #192). Kunci tak dikenal dibiarkan apa adanya,
 * dan nilai pengganti tidak diperiksa ulang (tidak rekursif).
 */
export function applyReplacements(
    line: string,
    replacements: Replacements,
): string {
    return line.replace(/:([A-Za-z_]\w*)/g, (token, key: string) =>
        Object.hasOwn(replacements, key) ? String(replacements[key]) : token,
    );
}

/**
 * Baca teks antarmuka dari lang/id/ui.php (ADR-0010).
 *
 * Kunci yang tidak ditemukan dikembalikan apa adanya, bukan sebagai teks
 * kosong: kunci yang bocor ke layar langsung terlihat saat ditinjau, sedangkan
 * ruang kosong menyamar sebagai desain yang memang begitu.
 */
export function useTranslation() {
    const { translations } = usePage().props;

    return (key: string, replacements: Replacements = {}): string => {
        const line = resolve(translations, key);

        return line === undefined ? key : applyReplacements(line, replacements);
    };
}
