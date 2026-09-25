/** Sisi terpanjang foto sesudah dikecilkan, dalam piksel. */
const MAX_EDGE = 1600;

/** Mutu JPEG hasil kompresi (0-1). */
const QUALITY = 0.8;

/**
 * Kecilkan foto di peramban sebelum diunggah (NFR-03: "resolusi terbaca,
 * ukuran kecil"). Dipilih di sisi klien supaya server tidak butuh pustaka
 * gambar baru. Bila peramban gagal membaca gambarnya, berkas asli yang
 * dikirim -- server tetap memeriksa jenis dan ukurannya.
 */
export async function compressImage(file: File): Promise<File> {
    if (
        !file.type.startsWith('image/') ||
        typeof createImageBitmap !== 'function'
    ) {
        return file;
    }

    try {
        const bitmap = await createImageBitmap(file);
        const scale = Math.min(
            1,
            MAX_EDGE / Math.max(bitmap.width, bitmap.height),
        );
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(bitmap.width * scale);
        canvas.height = Math.round(bitmap.height * scale);

        const context = canvas.getContext('2d');

        if (!context) {
            return file;
        }

        context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        bitmap.close();

        const blob = await new Promise<Blob | null>((resolve) =>
            canvas.toBlob(resolve, 'image/jpeg', QUALITY),
        );

        if (!blob || blob.size >= file.size) {
            return file;
        }

        const name = file.name.replace(/\.[^.]+$/, '') + '.jpg';

        return new File([blob], name, { type: 'image/jpeg' });
    } catch {
        return file;
    }
}
