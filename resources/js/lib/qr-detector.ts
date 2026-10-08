/**
 * Pembungkus pembaca QR (checkpoint 4.6, G-55). Halaman dan komponen kamera
 * hanya bergantung pada antarmuka kecil `QrDetector` di sini, jadi pustaka
 * pemindai lain (mis. polyfill WASM untuk iPhone) dapat dipasang kelak dengan
 * mengganti `createQrDetector` saja. Implementasi sekarang memakai
 * `BarcodeDetector` bawaan peramban; tanpa dukungannya layar jatuh ke input
 * manual.
 *
 * Isi QR dikembalikan apa adanya: pembeda nomor aset / URL ruangan hanya ada
 * di server (`ScanCodeResolver`), klien tidak mengurai apa pun.
 */
export interface QrDetector {
    /** Membaca satu frame; mengembalikan teks QR pertama, atau null bila tak ada. */
    detect(source: HTMLVideoElement): Promise<string | null>;
}

type NativeDetector = {
    detect(source: CanvasImageSource): Promise<Array<{ rawValue: string }>>;
};

type NativeDetectorConstructor = new (options?: {
    formats?: string[];
}) => NativeDetector;

function nativeConstructor(): NativeDetectorConstructor | null {
    if (typeof window === 'undefined' || !('BarcodeDetector' in window)) {
        return null;
    }

    return (window as unknown as { BarcodeDetector: NativeDetectorConstructor })
        .BarcodeDetector;
}

/** Apakah peramban ini dapat membaca QR dari kamera (BarcodeDetector tersedia). */
export function isQrDetectionSupported(): boolean {
    return nativeConstructor() !== null;
}

/**
 * Membuat detektor QR, atau null bila tidak didukung. Galat saat membaca satu
 * frame (mis. video belum siap) dianggap "tidak ada kode" dan tidak dicetak ke
 * konsol, karena dipanggil ±5 kali per detik.
 */
export function createQrDetector(): QrDetector | null {
    const Native = nativeConstructor();

    if (Native === null) {
        return null;
    }

    let native: NativeDetector;

    try {
        native = new Native({ formats: ['qr_code'] });
    } catch {
        return null;
    }

    return {
        async detect(source) {
            try {
                const found = await native.detect(source);

                return found[0]?.rawValue ?? null;
            } catch {
                return null;
            }
        },
    };
}
