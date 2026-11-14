import { act, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { PortalQrCamera } from './portal-qr-camera';

const detector = vi.hoisted(() => ({
    supported: true,
    detect: vi.fn(),
}));

vi.mock('@/lib/qr-detector', () => ({
    isQrDetectionSupported: () => detector.supported,
    createQrDetector: () =>
        detector.supported ? { detect: detector.detect } : null,
}));

vi.mock('@inertiajs/react', async () =>
    (await import('@/tests/portal')).inertiaMock(),
);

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

async function advance(ms: number) {
    await act(async () => {
        await vi.advanceTimersByTimeAsync(ms);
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

describe('PortalQrCamera', () => {
    it('C11: memakai teks grup portal (scan.camera.*), bukan grup ui', async () => {
        setMediaDevices(vi.fn().mockResolvedValue(fakeStream()));
        detector.detect.mockResolvedValue(null);

        render(<PortalQrCamera onDetected={vi.fn()} />);
        await flush();

        expect(screen.getByText('«scan.camera.scanning»')).toBeInTheDocument();
        expect(
            screen.getByLabelText('«scan.camera.preview_label»'),
        ).toBeTruthy();
    });

    it('C2e: tanpa BarcodeDetector atau izin ditolak: teks alasan portal, tanpa galat', async () => {
        detector.supported = false;
        setMediaDevices(vi.fn());
        const { unmount } = render(<PortalQrCamera onDetected={vi.fn()} />);
        await flush();
        expect(
            screen.getByText('«scan.camera.unsupported»'),
        ).toBeInTheDocument();
        unmount();

        detector.supported = true;
        setMediaDevices(
            vi
                .fn()
                .mockRejectedValue(
                    new DOMException('ditolak', 'NotAllowedError'),
                ),
        );
        render(<PortalQrCamera onDetected={vi.fn()} />);
        await flush();
        expect(
            screen.getByText('«scan.camera.permission_denied»'),
        ).toBeInTheDocument();
    });

    it('C2f: kode yang sama tidak diteruskan lagi dalam 3 detik meski kamera membacanya terus', async () => {
        const onDetected = vi.fn();
        setMediaDevices(vi.fn().mockResolvedValue(fakeStream()));
        detector.detect.mockResolvedValue('SY-ELK-000001-2026');

        render(<PortalQrCamera onDetected={onDetected} />);
        await flush();
        await advance(2900);

        // Kamera membaca ±14 kali dalam 2,9 detik, dan pembungkus kamera aplikasi sendiri
        // sudah mengulang kode sama setelah 2 detik: hanya pembungkus portal yang menahannya.
        expect(detector.detect.mock.calls.length).toBeGreaterThan(10);
        expect(onDetected).toHaveBeenCalledTimes(1);
        expect(onDetected).toHaveBeenCalledWith('SY-ELK-000001-2026');

        await advance(1700);

        expect(onDetected).toHaveBeenCalledTimes(2);
    });

    it('C2f: kode yang sudah dijawab final (rejectedCode) tidak dibunyikan, digetarkan, atau diteruskan lagi meski dibiarkan 10 detik', async () => {
        const vibrate = vi.fn();
        Object.defineProperty(navigator, 'vibrate', {
            configurable: true,
            value: vibrate,
        });
        const onDetected = vi.fn();
        setMediaDevices(vi.fn().mockResolvedValue(fakeStream()));
        detector.detect.mockResolvedValue('SY-ELK-000001-2026');

        const { rerender } = render(<PortalQrCamera onDetected={onDetected} />);
        await flush();
        await advance(500);
        expect(onDetected).toHaveBeenCalledTimes(1);

        rerender(
            <PortalQrCamera
                onDetected={onDetected}
                rejectedCode="SY-ELK-000001-2026"
            />,
        );
        await advance(10000);

        expect(onDetected).toHaveBeenCalledTimes(1);
        expect(vibrate).toHaveBeenCalledTimes(1);
    });

    it('kode berbeda diteruskan segera', async () => {
        const onDetected = vi.fn();
        setMediaDevices(vi.fn().mockResolvedValue(fakeStream()));
        detector.detect.mockResolvedValue('A');

        render(<PortalQrCamera onDetected={onDetected} />);
        await flush();
        await advance(500);
        detector.detect.mockResolvedValue('B');
        await advance(500);

        expect(onDetected.mock.calls.map((call) => call[0])).toEqual([
            'A',
            'B',
        ]);
    });
});
