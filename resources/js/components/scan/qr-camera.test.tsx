import { act, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { QrCamera } from './qr-camera';

const detector = vi.hoisted(() => ({
    supported: true,
    detect: vi.fn(),
}));

vi.mock('@/lib/qr-detector', () => ({
    isQrDetectionSupported: () => detector.supported,
    createQrDetector: () =>
        detector.supported ? { detect: detector.detect } : null,
}));

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string) => key,
}));

const stopTrack = vi.fn();

function fakeStream() {
    return {
        getTracks: () => [{ stop: stopTrack }],
        getVideoTracks: () => [
            {
                stop: stopTrack,
                getCapabilities: () => ({}),
                getSettings: () => ({ deviceId: 'cam-1' }),
                applyConstraints: vi.fn().mockResolvedValue(undefined),
            },
        ],
    };
}

function setMediaDevices(getUserMedia: unknown) {
    Object.defineProperty(navigator, 'mediaDevices', {
        configurable: true,
        value: {
            getUserMedia,
            enumerateDevices: vi.fn().mockResolvedValue([]),
        },
    });
}

async function flush() {
    await act(async () => {
        await vi.advanceTimersByTimeAsync(0);
    });
}

beforeEach(() => {
    vi.useFakeTimers();
    detector.supported = true;
    detector.detect.mockReset();
    stopTrack.mockReset();
    HTMLMediaElement.prototype.play = vi.fn().mockResolvedValue(undefined);
});

afterEach(() => {
    vi.useRealTimers();
});

describe('QrCamera', () => {
    it('menampilkan pesan bila API tidak didukung, tanpa galat', async () => {
        detector.supported = false;
        setMediaDevices(vi.fn());

        render(<QrCamera onDetected={vi.fn()} />);
        await flush();

        expect(screen.getByText('asset_scan.camera.unsupported')).toBeTruthy();
    });

    it('menampilkan pesan izin ditolak tanpa crash', async () => {
        setMediaDevices(
            vi
                .fn()
                .mockRejectedValue(
                    new DOMException('ditolak', 'NotAllowedError'),
                ),
        );

        render(<QrCamera onDetected={vi.fn()} />);
        await flush();

        expect(
            screen.getByText('asset_scan.camera.permission_denied'),
        ).toBeTruthy();
    });

    it('memanggil onDetected sekali meski kode yang sama terbaca berulang kurang dari 2 detik', async () => {
        const onDetected = vi.fn();
        setMediaDevices(vi.fn().mockResolvedValue(fakeStream()));
        detector.detect.mockResolvedValue('SY-070-000015-2026');

        render(<QrCamera onDetected={onDetected} />);
        await flush();

        await act(async () => {
            await vi.advanceTimersByTimeAsync(1000);
        });

        expect(detector.detect.mock.calls.length).toBeGreaterThan(2);
        expect(onDetected).toHaveBeenCalledTimes(1);
        expect(onDetected).toHaveBeenCalledWith('SY-070-000015-2026');
    });

    it('tidak membaca selama paused', async () => {
        const onDetected = vi.fn();
        setMediaDevices(vi.fn().mockResolvedValue(fakeStream()));
        detector.detect.mockResolvedValue('SY-070-000015-2026');

        render(<QrCamera onDetected={onDetected} paused />);
        await flush();
        await act(async () => {
            await vi.advanceTimersByTimeAsync(600);
        });

        expect(onDetected).not.toHaveBeenCalled();
    });

    it('memanggil lagi kode yang sama setelah lebih dari 2 detik bila belum ditolak', async () => {
        const onDetected = vi.fn();
        setMediaDevices(vi.fn().mockResolvedValue(fakeStream()));
        detector.detect.mockResolvedValue('SY-070-000015-2026');

        render(<QrCamera onDetected={onDetected} />);
        await flush();
        await act(async () => {
            await vi.advanceTimersByTimeAsync(2500);
        });

        expect(onDetected).toHaveBeenCalledTimes(2);
    });

    it('tidak mengirim ulang kode yang ditolak, tetapi mengirim kode yang berbeda', async () => {
        const onDetected = vi.fn();
        setMediaDevices(vi.fn().mockResolvedValue(fakeStream()));
        detector.detect.mockResolvedValue('NGAWUR');

        render(<QrCamera onDetected={onDetected} rejectedCode="NGAWUR" />);
        await flush();
        await act(async () => {
            await vi.advanceTimersByTimeAsync(5000);
        });

        expect(detector.detect.mock.calls.length).toBeGreaterThan(5);
        expect(onDetected).not.toHaveBeenCalled();

        detector.detect.mockResolvedValue('SY-070-000015-2026');
        await act(async () => {
            await vi.advanceTimersByTimeAsync(500);
        });

        expect(onDetected).toHaveBeenCalledTimes(1);
        expect(onDetected).toHaveBeenCalledWith('SY-070-000015-2026');
    });

    it('melanjutkan pembacaan saat paused berubah dari true ke false', async () => {
        const onDetected = vi.fn();
        setMediaDevices(vi.fn().mockResolvedValue(fakeStream()));
        detector.detect.mockResolvedValue('SY-070-000015-2026');

        const { rerender } = render(
            <QrCamera onDetected={onDetected} paused />,
        );
        await flush();
        await act(async () => {
            await vi.advanceTimersByTimeAsync(600);
        });
        expect(onDetected).not.toHaveBeenCalled();

        rerender(<QrCamera onDetected={onDetected} paused={false} />);
        await act(async () => {
            await vi.advanceTimersByTimeAsync(600);
        });

        expect(onDetected).toHaveBeenCalledTimes(1);
    });

    it('menampilkan pesan tidak tersedia bila kamera tidak ditemukan', async () => {
        setMediaDevices(
            vi
                .fn()
                .mockRejectedValue(
                    new DOMException('tidak ada', 'NotFoundError'),
                ),
        );

        render(<QrCamera onDetected={vi.fn()} />);
        await flush();

        expect(screen.getByText('asset_scan.camera.unavailable')).toBeTruthy();
    });

    it('menghentikan stream saat tab menjadi tersembunyi', async () => {
        setMediaDevices(vi.fn().mockResolvedValue(fakeStream()));
        detector.detect.mockResolvedValue(null);

        render(<QrCamera onDetected={vi.fn()} />);
        await flush();
        expect(stopTrack).not.toHaveBeenCalled();

        const original = Object.getOwnPropertyDescriptor(
            Document.prototype,
            'visibilityState',
        );
        Object.defineProperty(document, 'visibilityState', {
            configurable: true,
            get: () => 'hidden',
        });

        await act(async () => {
            document.dispatchEvent(new Event('visibilitychange'));
        });

        expect(stopTrack).toHaveBeenCalled();

        delete (document as unknown as Record<string, unknown>).visibilityState;

        if (original) {
            Object.defineProperty(
                Document.prototype,
                'visibilityState',
                original,
            );
        }
    });

    it('menghentikan track bila izin kamera baru selesai setelah unmount', async () => {
        let resolveStream: (stream: unknown) => void = () => undefined;
        setMediaDevices(
            vi.fn().mockReturnValue(
                new Promise((resolve) => {
                    resolveStream = resolve;
                }),
            ),
        );

        const { unmount } = render(<QrCamera onDetected={vi.fn()} />);
        await flush();
        unmount();
        expect(stopTrack).not.toHaveBeenCalled();

        await act(async () => {
            resolveStream(fakeStream());
            await vi.advanceTimersByTimeAsync(0);
        });

        expect(stopTrack).toHaveBeenCalled();
    });

    it('tidak memanggil onDetected setelah unmount', async () => {
        const onDetected = vi.fn();
        setMediaDevices(vi.fn().mockResolvedValue(fakeStream()));
        detector.detect.mockResolvedValue(null);

        const { unmount } = render(<QrCamera onDetected={onDetected} />);
        await flush();
        unmount();

        detector.detect.mockResolvedValue('SY-070-000015-2026');
        await act(async () => {
            await vi.advanceTimersByTimeAsync(1000);
        });

        expect(onDetected).not.toHaveBeenCalled();
    });

    it('menghentikan stream saat unmount', async () => {
        setMediaDevices(vi.fn().mockResolvedValue(fakeStream()));
        detector.detect.mockResolvedValue(null);

        const { unmount } = render(<QrCamera onDetected={vi.fn()} />);
        await flush();
        unmount();

        expect(stopTrack).toHaveBeenCalled();
    });
});
