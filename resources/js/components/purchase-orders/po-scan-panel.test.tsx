import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
    waitFor,
} from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { PoScanPanel } from './po-scan-panel';
import type { PoCandidate } from './types';

// QrCamera ditiru: tes memicu pembacaan lewat `camera.props.onDetected`, dan memasang/melepasnya dihitung.
const camera = vi.hoisted(() => ({
    props: null as null | {
        onDetected: (code: string) => void;
        paused?: boolean;
        rejectedCode?: string | null;
    },
    mounts: 0,
    unmounts: 0,
}));

vi.mock('@/components/scan/qr-camera', async () => {
    const React = await import('react');

    return {
        QrCamera: (props: NonNullable<typeof camera.props>) => {
            camera.props = props;
            React.useEffect(() => {
                camera.mounts += 1;

                return () => {
                    camera.unmounts += 1;
                };
            }, []);

            return <div data-testid="qr-camera" />;
        },
    };
});

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

const candidate = (overrides: Partial<PoCandidate> = {}): PoCandidate => ({
    asset_id: 'a9',
    asset_number: 'SY-070-000009-2026',
    name: 'Genset',
    room: '010-01 · Sakristi',
    blocked_reason: null,
    ...overrides,
});

type Deferred = {
    init: RequestInit;
    url: string;
    resolve: (response: { ok: boolean; status: number; body: unknown }) => void;
    reject: (error: Error) => void;
};

let pending: Deferred[] = [];

const fetchMock = vi.fn((url: string, init: RequestInit) => {
    return new Promise((resolve, reject) => {
        pending.push({
            url,
            init,
            resolve: ({ ok, status, body }) =>
                resolve({ ok, status, json: async () => body }),
            reject,
        });
    });
});

const props = (overrides: Partial<Parameters<typeof PoScanPanel>[0]> = {}) => ({
    existingIds: new Set<string>(),
    atLimit: false,
    maxItems: 100,
    onAdd: vi.fn(),
    ...overrides,
});

const open = () =>
    fireEvent.click(
        screen.getByRole('button', { name: 'purchase_order.scan.open' }),
    );

// Meniru QrCamera asli: kode yang sama dengan `rejectedCode` tidak diteruskan ke `onDetected`.
const detect = async (code: string) => {
    await act(async () => {
        if (code !== camera.props?.rejectedCode) {
            camera.props?.onDetected(code);
        }
    });
};

const respond = async (
    index: number,
    response: { ok: boolean; status: number; body: unknown },
) => {
    await act(async () => {
        pending[index].resolve(response);
    });
};

beforeEach(() => {
    camera.props = null;
    camera.mounts = 0;
    camera.unmounts = 0;
    pending = [];
    fetchMock.mockClear();
    vi.stubGlobal('fetch', fetchMock);
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

describe('Panel pindai QR form PO (6.5b, V13-V19)', () => {
    it('V13: kamera belum terpasang sebelum dibuka, terpasang saat dibuka, terlepas saat ditutup', () => {
        render(<PoScanPanel {...props()} />);

        const toggle = screen.getByRole('button', {
            name: 'purchase_order.scan.open',
        });
        expect(toggle).toHaveAttribute('aria-expanded', 'false');
        expect(screen.queryByTestId('qr-camera')).not.toBeInTheDocument();
        expect(camera.mounts).toBe(0);

        fireEvent.click(toggle);
        expect(screen.getByTestId('qr-camera')).toBeInTheDocument();
        expect(
            screen.getByRole('button', { name: 'purchase_order.scan.close' }),
        ).toHaveAttribute('aria-expanded', 'true');

        fireEvent.click(
            screen.getByRole('button', { name: 'purchase_order.scan.close' }),
        );
        expect(screen.queryByTestId('qr-camera')).not.toBeInTheDocument();
        expect(camera.unmounts).toBe(1);
    });

    it('V14: GET dengan kode terenkode dan header JSON; kamera ditahan selama menunggu; baris dari server', async () => {
        const onAdd = vi.fn();
        render(<PoScanPanel {...props({ onAdd })} />);
        open();

        await detect('RAW CODE/1');

        expect(fetchMock).toHaveBeenCalledTimes(1);
        const url = new URL(pending[0].url, 'http://localhost');
        expect(url.pathname).toBe('/purchase-orders/scan-candidate');
        expect(url.searchParams.get('code')).toBe('RAW CODE/1');
        expect(pending[0].init.headers).toMatchObject({
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        });
        expect(camera.props?.paused).toBe(true);

        await respond(0, { ok: true, status: 200, body: candidate() });

        await waitFor(() => expect(onAdd).toHaveBeenCalledWith(candidate()));
        expect(camera.props?.paused).toBe(false);
        expect(
            screen.getByText(
                'purchase_order.scan.added {"number":"SY-070-000009-2026"}',
            ),
        ).toBeInTheDocument();
    });

    it('V15: id dari server yang sudah ada tidak menambah baris; catatan duplikat di wilayah aria-live', async () => {
        const onAdd = vi.fn();
        render(
            <PoScanPanel {...props({ onAdd, existingIds: new Set(['a9']) })} />,
        );
        open();

        // Teks kode sengaja berbeda dari nomor aset: duplikat ditentukan oleh id jawaban server.
        await detect('teks-yang-berbeda');
        await respond(0, { ok: true, status: 200, body: candidate() });

        const note = await screen.findByText(
            'purchase_order.scan.duplicate {"number":"SY-070-000009-2026"}',
        );
        expect(onAdd).not.toHaveBeenCalled();
        expect(note.closest('[aria-live="polite"]')).not.toBeNull();
    });

    it('V16: daftar penuh menahan kamera dan tidak memanggil server', async () => {
        render(<PoScanPanel {...props({ atLimit: true, maxItems: 100 })} />);
        open();

        expect(camera.props?.paused).toBe(true);
        expect(
            screen.getByText('purchase_order.scan.limit {"max":100}'),
        ).toBeInTheDocument();

        await detect('SY-070-000001-2026');

        expect(fetchMock).not.toHaveBeenCalled();
    });

    it('V17: 422 menampilkan pesan server, meneruskan rejectedCode, dan tidak menambah baris', async () => {
        const onAdd = vi.fn();
        render(<PoScanPanel {...props({ onAdd })} />);
        open();

        await detect('SY-070-999999-2026');
        await respond(0, {
            ok: false,
            status: 422,
            body: {
                message: 'Aset dengan kode itu tidak ditemukan.',
                reason: 'not_found',
            },
        });

        expect(
            await screen.findByText('Aset dengan kode itu tidak ditemukan.'),
        ).toBeInTheDocument();
        expect(camera.props?.rejectedCode).toBe('SY-070-999999-2026');
        expect(onAdd).not.toHaveBeenCalled();
    });

    it('kegagalan jaringan menampilkan pesan umum dan kamera dibuka kembali', async () => {
        render(<PoScanPanel {...props()} />);
        open();

        await detect('SY-070-000001-2026');
        await act(async () => {
            pending[0].reject(new Error('putus'));
        });

        expect(
            await screen.findByText('purchase_order.scan.network_error'),
        ).toBeInTheDocument();
        expect(camera.props?.paused).toBe(false);
    });

    it('V19: melepas komponen saat permintaan berjalan membatalkannya dan membuang hasil terlambat', async () => {
        const onAdd = vi.fn();
        const { unmount } = render(<PoScanPanel {...props({ onAdd })} />);
        open();

        await detect('SY-070-000009-2026');
        const signal = pending[0].init.signal as AbortSignal;
        expect(signal.aborted).toBe(false);

        unmount();
        expect(signal.aborted).toBe(true);

        await respond(0, { ok: true, status: 200, body: candidate() });
        expect(onAdd).not.toHaveBeenCalled();
    });

    it('menutup panel saat permintaan berjalan juga membatalkannya', async () => {
        const onAdd = vi.fn();
        render(<PoScanPanel {...props({ onAdd })} />);
        open();

        await detect('SY-070-000009-2026');
        const signal = pending[0].init.signal as AbortSignal;

        fireEvent.click(
            screen.getByRole('button', { name: 'purchase_order.scan.close' }),
        );
        expect(signal.aborted).toBe(true);

        await respond(0, { ok: true, status: 200, body: candidate() });
        expect(onAdd).not.toHaveBeenCalled();
    });
    it('kode yang berhasil ditambahkan tidak dikirim ulang selama barisnya ada; setelah barisnya dihapus dapat dipindai ulang', async () => {
        const onAdd = vi.fn();
        const { rerender } = render(<PoScanPanel {...props({ onAdd })} />);
        open();

        await detect('SY-070-000009-2026');
        await respond(0, { ok: true, status: 200, body: candidate() });
        await waitFor(() => expect(onAdd).toHaveBeenCalledTimes(1));

        // Induk menambahkan baris: kode yang sama masih terbaca kamera, tetapi tidak dikirim ulang.
        rerender(
            <PoScanPanel {...props({ onAdd, existingIds: new Set(['a9']) })} />,
        );
        await detect('SY-070-000009-2026');
        expect(fetchMock).toHaveBeenCalledTimes(1);

        // Baris aset itu dihapus: pengabaian gugur dan QR yang sama dapat dipindai lagi.
        rerender(<PoScanPanel {...props({ onAdd })} />);
        await detect('SY-070-000009-2026');
        expect(fetchMock).toHaveBeenCalledTimes(2);
    });
});
