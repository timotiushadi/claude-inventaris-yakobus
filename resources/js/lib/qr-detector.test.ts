import { afterEach, describe, expect, it, vi } from 'vitest';
import { createQrDetector, isQrDetectionSupported } from './qr-detector';

afterEach(() => {
    vi.unstubAllGlobals();
    delete (window as unknown as Record<string, unknown>).BarcodeDetector;
});

describe('qr-detector', () => {
    it('melaporkan tidak didukung bila BarcodeDetector tidak ada', () => {
        expect(isQrDetectionSupported()).toBe(false);
        expect(createQrDetector()).toBeNull();
    });

    it('membaca teks QR pertama lewat BarcodeDetector dengan format qr_code', async () => {
        const detect = vi
            .fn()
            .mockResolvedValue([{ rawValue: 'SY-070-000015-2026' }]);
        const ctor = vi.fn(function () {
            return { detect };
        });
        (window as unknown as Record<string, unknown>).BarcodeDetector = ctor;

        expect(isQrDetectionSupported()).toBe(true);
        const detector = createQrDetector();

        expect(ctor).toHaveBeenCalledWith({ formats: ['qr_code'] });
        await expect(
            detector!.detect(document.createElement('video')),
        ).resolves.toBe('SY-070-000015-2026');
    });

    it('mengembalikan null saat tidak ada kode atau pembacaan galat', async () => {
        const detect = vi
            .fn()
            .mockResolvedValueOnce([])
            .mockRejectedValueOnce(new Error('video belum siap'));
        (window as unknown as Record<string, unknown>).BarcodeDetector =
            function () {
                return { detect };
            };
        const detector = createQrDetector()!;
        const video = document.createElement('video');

        await expect(detector.detect(video)).resolves.toBeNull();
        await expect(detector.detect(video)).resolves.toBeNull();
    });
});
