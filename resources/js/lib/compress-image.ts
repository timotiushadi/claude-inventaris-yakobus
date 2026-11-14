/** Sisi terpanjang foto sesudah dikecilkan, dalam piksel. */
const MAX_EDGE = 1600;

/** Mutu JPEG hasil kompresi (0-1). */
const QUALITY = 0.8;

/**
 * Decode dengan orientasi dari gambar. Peramban lama (Chrome < 112, Firefox < 111, iOS < 16) melempar TypeError
 * untuk opsi ini: ulangi tanpa opsi (bawaan lama sudah mengikuti EXIF) sebelum menyerah.
 */
async function decodeBitmap(file: File): Promise<ImageBitmap> {
    try {
        return await createImageBitmap(file, {
            imageOrientation: 'from-image',
        });
    } catch (error) {
        if (error instanceof TypeError) {
            return await createImageBitmap(file);
        }

        throw error;
    }
}

/**
 * Kecilkan foto di peramban sebelum diunggah (NFR-03: "resolusi terbaca,
 * ukuran kecil"). Dipilih di sisi klien supaya server tidak butuh pustaka
 * gambar baru. Bila peramban gagal membaca gambarnya, berkas asli yang
 * dikirim -- server tetap memeriksa jenis dan ukurannya.
 *
 * `alwaysReencode` (Portal Vendor, 6.8c): decode dicoba walau `type` kosong, hasil JPEG SELALU dipakai (tanpa
 * aturan "kembalikan asli bila tidak lebih kecil"), dan decode yang gagal mengirim berkas asli (server yang
 * memutuskan). Sesudah encode ulang EXIF hilang, jadi orientasi dibaca dari gambar saat decode
 * (`imageOrientation: 'from-image'`, dipakai pada semua pemanggil).
 */
export async function compressImage(
    file: File,
    options: { alwaysReencode?: boolean } = {},
): Promise<File> {
    const always = options.alwaysReencode === true;

    if (
        (!always && !file.type.startsWith('image/')) ||
        typeof createImageBitmap !== 'function'
    ) {
        return file;
    }

    try {
        const bitmap = await decodeBitmap(file);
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

        if (!blob || (!always && blob.size >= file.size)) {
            return file;
        }

        const name = file.name.replace(/\.[^.]+$/, '') + '.jpg';

        return new File([blob], name, { type: 'image/jpeg' });
    } catch {
        return file;
    }
}
