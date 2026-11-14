import { Flashlight, SwitchCamera } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { createQrDetector, isQrDetectionSupported } from '@/lib/qr-detector';

type CameraState =
    | 'requesting'
    | 'scanning'
    | 'denied'
    | 'unsupported'
    | 'unavailable';

/** Selang baca frame (ms) dan masa kode yang sama diabaikan (ms), keputusan 4.6. */
export const SCAN_INTERVAL_MS = 200;
export const SAME_CODE_IGNORE_MS = 2000;

/** Teks tampilan; komponen ini TIDAK memuat teks sendiri (dipakai aplikasi dan Portal Vendor, grup teks berbeda). */
export type QrCameraLabels = {
    requesting: string;
    scanning: string;
    previewLabel: string;
    permissionDenied: string;
    unavailable: string;
    unsupported: string;
    changeCamera: string;
    torch: string;
};

type Props = {
    labels: QrCameraLabels;
    /** Kelas tombol Ganti Kamera / Senter (tombol polos: portal tidak memakai komponen shadcn). */
    buttonClassName?: string;
    /** Dipanggil sekali per kode terbaca; isi QR apa adanya, tanpa diurai. */
    onDetected: (code: string) => void;
    /** true selama permintaan ke server berjalan: pembacaan ditahan. */
    paused?: boolean;
    /**
     * Kode yang baru ditolak server dan galatnya masih tampil: selama kamera
     * tetap membaca kode yang sama, tidak dikirim ulang, tanpa bip maupun getar.
     */
    rejectedCode?: string | null;
};

type TorchCapabilities = MediaTrackCapabilities & { torch?: boolean };

/** Umpan balik singkat saat kode terbaca: getar dan bip WebAudio (G-59), tanpa berkas suara. */
function giveFeedback(audio: { current: AudioContext | null }): void {
    try {
        navigator.vibrate?.(80);
    } catch {
        // Getar tidak wajib.
    }

    try {
        const Ctx = window.AudioContext;

        if (!Ctx) {
            return;
        }

        audio.current ??= new Ctx();
        const ctx = audio.current;

        if (ctx.state === 'suspended') {
            void ctx.resume();
        }

        const oscillator = ctx.createOscillator();
        const gain = ctx.createGain();
        oscillator.frequency.value = 880;
        gain.gain.value = 0.1;
        oscillator.connect(gain);
        gain.connect(ctx.destination);
        oscillator.start();
        oscillator.stop(ctx.currentTime + 0.12);
    } catch {
        // Bip tidak wajib.
    }
}

/**
 * Pemindai kamera SCR-D01 (checkpoint 4.6). Stream dihentikan saat unmount
 * dan saat tab tersembunyi, lalu dibuka lagi saat tab kembali terlihat.
 * Komponen ini hanya melaporkan teks QR; tidak ada keputusan tentang apa
 * artinya (itu di server, `ScanCodeResolver`). Status gagal tidak pernah
 * menutup input manual, yang dirender halaman di luar komponen ini.
 */
export function QrCameraView({
    labels,
    buttonClassName = 'min-h-11 border border-divider px-3 text-[13px]',
    onDetected,
    paused = false,
    rejectedCode = null,
}: Props) {
    const [state, setState] = useState<CameraState>('requesting');
    const [deviceId, setDeviceId] = useState<string | undefined>(undefined);
    const [cameras, setCameras] = useState<string[]>([]);
    const [torchAvailable, setTorchAvailable] = useState(false);
    const [torchOn, setTorchOn] = useState(false);
    const [tabVisible, setTabVisible] = useState(
        () =>
            typeof document === 'undefined' ||
            document.visibilityState !== 'hidden',
    );

    const videoRef = useRef<HTMLVideoElement>(null);
    const streamRef = useRef<MediaStream | null>(null);
    const audioRef = useRef<AudioContext | null>(null);
    const pausedRef = useRef(paused);
    const onDetectedRef = useRef(onDetected);
    const rejectedRef = useRef(rejectedCode);
    const lastRef = useRef<{ code: string; at: number } | null>(null);

    useEffect(() => {
        pausedRef.current = paused;
        onDetectedRef.current = onDetected;
        rejectedRef.current = rejectedCode;
    });

    useEffect(() => {
        const onVisibility = () =>
            setTabVisible(document.visibilityState !== 'hidden');

        document.addEventListener('visibilitychange', onVisibility);

        return () =>
            document.removeEventListener('visibilitychange', onVisibility);
    }, []);

    useEffect(() => {
        return () => {
            void audioRef.current?.close().catch(() => undefined);
        };
    }, []);

    useEffect(() => {
        if (!tabVisible) {
            return;
        }

        if (
            !isQrDetectionSupported() ||
            !navigator.mediaDevices?.getUserMedia
        ) {
            setState('unsupported');

            return;
        }

        const detector = createQrDetector();

        if (detector === null) {
            setState('unsupported');

            return;
        }

        let cancelled = false;
        let timer: ReturnType<typeof setInterval> | null = null;
        let reading = false;

        const stop = () => {
            if (timer !== null) {
                clearInterval(timer);
            }

            streamRef.current?.getTracks().forEach((track) => track.stop());
            streamRef.current = null;
        };

        setState('requesting');
        setTorchOn(false);

        navigator.mediaDevices
            .getUserMedia({
                video:
                    deviceId === undefined
                        ? { facingMode: 'environment' }
                        : { deviceId: { exact: deviceId } },
            })
            .then(async (stream) => {
                if (cancelled) {
                    stream.getTracks().forEach((track) => track.stop());

                    return;
                }

                streamRef.current = stream;
                const video = videoRef.current;

                if (video) {
                    video.srcObject = stream;
                    await video.play().catch(() => undefined);
                }

                const track = stream.getVideoTracks()[0];
                const capabilities = track?.getCapabilities?.() as
                    | TorchCapabilities
                    | undefined;
                setTorchAvailable(capabilities?.torch === true);

                try {
                    const devices =
                        (await navigator.mediaDevices.enumerateDevices?.()) ??
                        [];
                    setCameras(
                        devices
                            .filter((device) => device.kind === 'videoinput')
                            .map((device) => device.deviceId),
                    );
                } catch {
                    setCameras([]);
                }

                if (cancelled) {
                    return;
                }

                setState('scanning');

                timer = setInterval(() => {
                    const target = videoRef.current;

                    if (reading || pausedRef.current || !target) {
                        return;
                    }

                    reading = true;
                    void detector
                        .detect(target)
                        .then((code) => {
                            if (cancelled || code === null || code === '') {
                                return;
                            }

                            if (code === rejectedRef.current) {
                                return;
                            }

                            const now = Date.now();
                            const last = lastRef.current;

                            if (
                                last !== null &&
                                last.code === code &&
                                now - last.at < SAME_CODE_IGNORE_MS
                            ) {
                                return;
                            }

                            lastRef.current = { code, at: now };
                            giveFeedback(audioRef);
                            onDetectedRef.current(code);
                        })
                        .finally(() => {
                            reading = false;
                        });
                }, SCAN_INTERVAL_MS);
            })
            .catch((error: unknown) => {
                if (cancelled) {
                    return;
                }

                const name = error instanceof DOMException ? error.name : '';
                setState(
                    name === 'NotAllowedError' || name === 'SecurityError'
                        ? 'denied'
                        : 'unavailable',
                );
            });

        return () => {
            cancelled = true;
            stop();
        };
    }, [deviceId, tabVisible]);

    const switchCamera = useCallback(() => {
        if (cameras.length < 2) {
            return;
        }

        const current = streamRef.current
            ?.getVideoTracks()[0]
            ?.getSettings().deviceId;
        const index = current === undefined ? -1 : cameras.indexOf(current);
        setDeviceId(cameras[(index + 1) % cameras.length]);
    }, [cameras]);

    const toggleTorch = useCallback(() => {
        const track = streamRef.current?.getVideoTracks()[0];

        if (!track) {
            return;
        }

        const next = !torchOn;
        void track
            .applyConstraints({
                advanced: [{ torch: next } as MediaTrackConstraintSet],
            })
            .then(() => setTorchOn(next))
            .catch(() => setTorchAvailable(false));
    }, [torchOn]);

    if (
        state === 'unsupported' ||
        state === 'denied' ||
        state === 'unavailable'
    ) {
        return (
            <p
                role="status"
                className="bg-surface text-foreground px-3 py-2.5 text-[13px]"
            >
                {state === 'denied'
                    ? labels.permissionDenied
                    : state === 'unavailable'
                      ? labels.unavailable
                      : labels.unsupported}
            </p>
        );
    }

    return (
        <div className="grid gap-2">
            <div className="relative mx-auto aspect-square w-full max-w-md overflow-hidden bg-neutral-900">
                <video
                    ref={videoRef}
                    playsInline
                    muted
                    aria-label={labels.previewLabel}
                    className="size-full object-cover"
                />
                <div
                    aria-hidden="true"
                    className="border-primary pointer-events-none absolute inset-[18%] border-2"
                />
            </div>

            <p
                role="status"
                className="text-foreground text-center text-[13px]"
            >
                {state === 'requesting' ? labels.requesting : labels.scanning}
            </p>

            {(cameras.length > 1 || torchAvailable) && (
                <div className="flex flex-wrap justify-center gap-2">
                    {cameras.length > 1 && (
                        <button
                            type="button"
                            className={buttonClassName}
                            onClick={switchCamera}
                        >
                            <SwitchCamera aria-hidden="true" />
                            {labels.changeCamera}
                        </button>
                    )}
                    {torchAvailable && (
                        <button
                            type="button"
                            className={buttonClassName}
                            aria-pressed={torchOn}
                            onClick={toggleTorch}
                        >
                            <Flashlight aria-hidden="true" />
                            {labels.torch}
                        </button>
                    )}
                </div>
            )}
        </div>
    );
}
