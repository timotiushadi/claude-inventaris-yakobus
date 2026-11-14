import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { compressImage } from './compress-image';

/**
 * C8 (6.8c): `compressImage` aplikasi tetap berperilaku lama; `alwaysReencode` (Portal Vendor) memakai hasil
 * encode ulang apa pun ukurannya, mencoba decode walau `type` kosong, dan orientasi dibaca dari gambar.
 * jsdom tidak punya `createImageBitmap` maupun kanvas sungguhan: keduanya ditiru, jadi piksel tidak diuji
 * (masuk uji asap U6.8).
 */
function stubDecode(encodedBytes: number) {
    const decode = vi.fn().mockResolvedValue({
        width: 4000,
        height: 3000,
        close: vi.fn(),
    });
    vi.stubGlobal('createImageBitmap', decode);
    vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue({
        drawImage: vi.fn(),
    } as unknown as CanvasRenderingContext2D);
    vi.spyOn(HTMLCanvasElement.prototype, 'toBlob').mockImplementation(
        (callback) => callback(new Blob([new Uint8Array(encodedBytes)])),
    );

    return decode;
}

function photo(bytes: number, name = 'foto.png', type = 'image/png'): File {
    return new File([new Uint8Array(bytes)], name, { type });
}

beforeEach(() => {
    vi.unstubAllGlobals();
});

afterEach(() => {
    vi.unstubAllGlobals();
});

describe('compressImage', () => {
    it('C8a: tanpa opsi, hasil yang tidak lebih kecil membuat berkas asli dikembalikan', async () => {
        stubDecode(5000);
        const file = photo(1000);

        expect(await compressImage(file)).toBe(file);
    });

    it('C8a: tanpa opsi, hasil yang lebih kecil dikembalikan sebagai JPEG', async () => {
        stubDecode(300);
        const result = await compressImage(photo(1000));

        expect(result.type).toBe('image/jpeg');
        expect(result.name).toBe('foto.jpg');
        expect(result.size).toBe(300);
    });

    it('C8b: alwaysReencode memakai JPEG baru walau lebih besar dari berkas asli', async () => {
        stubDecode(5000);
        const file = photo(1000);
        const result = await compressImage(file, { alwaysReencode: true });

        expect(result).not.toBe(file);
        expect(result.type).toBe('image/jpeg');
        expect(result.size).toBe(5000);
    });

    it('C8c: orientasi dibaca dari gambar, juga tanpa opsi', async () => {
        const decode = stubDecode(300);
        const file = photo(1000);
        await compressImage(file);
        await compressImage(file, { alwaysReencode: true });

        expect(decode).toHaveBeenNthCalledWith(1, file, {
            imageOrientation: 'from-image',
        });
        expect(decode).toHaveBeenNthCalledWith(2, file, {
            imageOrientation: 'from-image',
        });
    });

    it('C8e: peramban lama melempar TypeError untuk opsi orientasi: diulang tanpa opsi (juga melindungi form Aset)', async () => {
        vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue({
            drawImage: vi.fn(),
        } as unknown as CanvasRenderingContext2D);
        vi.spyOn(HTMLCanvasElement.prototype, 'toBlob').mockImplementation(
            (callback) => callback(new Blob([new Uint8Array(300)])),
        );
        const decode = vi
            .fn()
            .mockRejectedValueOnce(new TypeError('opsi tidak dikenal'))
            .mockResolvedValueOnce({
                width: 4000,
                height: 3000,
                close: vi.fn(),
            });
        vi.stubGlobal('createImageBitmap', decode);
        const file = photo(1000);

        const result = await compressImage(file);

        expect(decode).toHaveBeenCalledTimes(2);
        expect(decode).toHaveBeenNthCalledWith(1, file, {
            imageOrientation: 'from-image',
        });
        expect(decode).toHaveBeenNthCalledWith(2, file);
        expect(result.type).toBe('image/jpeg');
    });

    it('C8d: type kosong: tanpa opsi tidak didecode; dengan alwaysReencode didecode', async () => {
        const decode = stubDecode(300);
        const file = photo(1000, 'foto', '');

        expect(await compressImage(file)).toBe(file);
        expect(decode).not.toHaveBeenCalled();

        const result = await compressImage(file, { alwaysReencode: true });

        expect(decode).toHaveBeenCalledTimes(1);
        expect(result.type).toBe('image/jpeg');
    });

    it('C8d: decode yang gagal mengirim berkas asli (server yang memutuskan)', async () => {
        const decode = vi.fn().mockRejectedValue(new Error('tidak terbaca'));
        vi.stubGlobal('createImageBitmap', decode);
        const file = photo(1000, 'foto.heic', 'image/heic');

        expect(await compressImage(file, { alwaysReencode: true })).toBe(file);
        expect(decode).toHaveBeenCalledTimes(1);
    });
});
