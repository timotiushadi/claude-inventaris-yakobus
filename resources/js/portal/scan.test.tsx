import { act, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { jsonResponse, routerMock, sentJson, stubFetch } from '@/tests/portal';
import PortalScan from './pages/portal/scan';

vi.mock('@inertiajs/react', async () =>
    (await import('@/tests/portal')).inertiaMock(),
);

const camera = vi.hoisted(() => ({
    props: {
        onDetected: (_code: string) => {},
        paused: false,
        rejectedCode: null as string | null,
    },
}));

vi.mock('./portal-qr-camera', () => ({
    PortalQrCamera: (props: {
        onDetected: (code: string) => void;
        paused?: boolean;
        rejectedCode?: string | null;
    }) => {
        camera.props = {
            onDetected: props.onDetected,
            paused: props.paused ?? false,
            rejectedCode: props.rejectedCode ?? null,
        };

        return <div data-testid="camera" />;
    },
}));

beforeEach(() => {
    routerMock.visit.mockClear();
    routerMock.reload.mockClear();
});

afterEach(() => {
    vi.unstubAllGlobals();
});

function type(value: string) {
    fireEvent.change(screen.getByLabelText('«scan.manual_label»'), {
        target: { value },
    });
}

async function submit() {
    await act(async () => {
        fireEvent.click(
            screen.getByRole('button', { name: '«scan.manual_submit»' }),
        );
    });
}

describe('SCR-H03 pindai', () => {
    it('C2a: kode manual dikirim MENTAH (tanpa pangkas, huruf besar, atau normalisasi)', async () => {
        const fetchMock = stubFetch(jsonResponse(200, { result: 'not_in_po' }));
        render(<PortalScan po_number="SY/PO/R/0001/2026" />);

        const typed = 'sy‑elk‑000001‑2026 ';
        type(typed);
        await submit();

        expect(fetchMock).toHaveBeenCalledTimes(1);
        expect(fetchMock.mock.calls[0][0]).toBe('/portal/pindai');
        expect(sentJson(fetchMock)).toEqual({ code: typed });
    });

    it('C2b: in_po belum dimulai: navigasi memakai asset_number DARI JAWABAN, di-encode', async () => {
        stubFetch(
            jsonResponse(200, {
                result: 'in_po',
                asset_number: 'X#1',
                state: 'not_started',
            }),
        );
        render(<PortalScan po_number="P" />);

        type('x-1-ketikan');
        await submit();

        expect(routerMock.visit).toHaveBeenCalledTimes(1);
        expect(routerMock.visit).toHaveBeenCalledWith('/portal/aset/X%231');
    });

    it('C2c: not_in_po dan not_asset_code menghasilkan dua teks berbeda dan tidak berpindah halaman', async () => {
        stubFetch(jsonResponse(200, { result: 'not_in_po' }));
        const { unmount } = render(<PortalScan po_number="P" />);
        type('SY-ELK-000009-2026');
        await submit();

        const notInPo = screen.getByText('«scan.not_in_po»');
        expect(screen.queryByText('«scan.not_asset_code»')).toBeNull();
        expect(notInPo.closest('[aria-live="polite"]')).not.toBeNull();
        unmount();

        stubFetch(jsonResponse(200, { result: 'not_asset_code' }));
        render(<PortalScan po_number="P" />);
        type('halo');
        await submit();

        expect(screen.getByText('«scan.not_asset_code»')).toBeInTheDocument();
        expect(screen.queryByText('«scan.not_in_po»')).toBeNull();
        expect(routerMock.visit).not.toHaveBeenCalled();
    });

    it('C2d (Q3-B): aset yang sudah berjalan tetap di halaman dengan pemberitahuan dan tombol Buka', async () => {
        stubFetch(
            jsonResponse(200, {
                result: 'in_po',
                asset_number: 'SY-ELK-000001-2026',
                state: 'in_progress',
            }),
        );
        render(<PortalScan po_number="P" />);
        type('SY-ELK-000001-2026');
        await submit();

        expect(
            screen.getByText('«scan.already_in_progress»'),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('link', { name: '«scan.open»' }),
        ).toHaveAttribute('href', '/portal/aset/SY-ELK-000001-2026');
        expect(routerMock.visit).not.toHaveBeenCalled();
    });

    it('aset selesai: pemberitahuan selesai', async () => {
        stubFetch(
            jsonResponse(200, {
                result: 'in_po',
                asset_number: 'A',
                state: 'finished',
            }),
        );
        render(<PortalScan po_number="P" />);
        type('A');
        await submit();

        expect(screen.getByText('«scan.already_finished»')).toBeInTheDocument();
    });

    it('C2e: isian manual selalu ada; kosong membuat tombol aria-disabled beralasan dan tidak mengirim', async () => {
        const fetchMock = stubFetch(jsonResponse(200, { result: 'not_in_po' }));
        render(<PortalScan po_number="P" />);

        const button = screen.getByRole('button', {
            name: '«scan.manual_submit»',
        });
        expect(button).toHaveAttribute('aria-disabled', 'true');
        expect(button).not.toBeDisabled();
        expect(button).toHaveAccessibleDescription('«scan.manual_empty»');

        const input = screen.getByLabelText('«scan.manual_label»');
        expect(input).toHaveAttribute('autocapitalize', 'characters');
        expect(input).toHaveAttribute('autocorrect', 'off');
        expect(input).toHaveAttribute('spellcheck', 'false');
        expect(input).toHaveAttribute('enterkeyhint', 'go');

        await submit();

        expect(fetchMock).not.toHaveBeenCalled();
    });

    it('kode dari kamera dikirim mentah; kamera berhenti membaca selama menunggu jawaban', async () => {
        let resolve: (response: Response) => void = () => undefined;
        const fetchMock = stubFetch(
            () =>
                new Promise<Response>((done) => {
                    resolve = done;
                }),
        );
        render(<PortalScan po_number="P" />);
        expect(camera.props.paused).toBe(false);

        await act(async () => {
            camera.props.onDetected('  QR-Mentah  ');
        });

        expect(fetchMock).toHaveBeenCalledTimes(1);
        expect(sentJson(fetchMock)).toEqual({ code: '  QR-Mentah  ' });
        expect(camera.props.paused).toBe(true);

        // Pembacaan lain saat menunggu tidak membuat permintaan kedua.
        await act(async () => {
            camera.props.onDetected('QR-Lain');
        });
        expect(fetchMock).toHaveBeenCalledTimes(1);

        await act(async () => {
            resolve(jsonResponse(200, { result: 'not_in_po' }));
        });

        expect(camera.props.paused).toBe(false);
    });

    it('kode kamera yang sudah dijawab final diteruskan sebagai rejectedCode ke kamera', async () => {
        stubFetch(jsonResponse(200, { result: 'not_in_po' }));
        render(<PortalScan po_number="P" />);
        expect(camera.props.rejectedCode).toBeNull();

        await act(async () => {
            camera.props.onDetected('QR-Final');
        });

        expect(camera.props.rejectedCode).toBe('QR-Final');
    });

    it('429: teks portal dengan hitung mundur, bukan teks server', async () => {
        stubFetch(
            jsonResponse(
                429,
                { reason: 'rate_limited', message: 'TEKS SERVER' },
                { 'Retry-After': '9' },
            ),
        );
        const { container } = render(<PortalScan po_number="P" />);
        type('SY-ELK-000001-2026');
        await submit();

        expect(screen.getByText('«reason.rate_limited»')).toBeInTheDocument();
        expect(screen.getByText('TUNGGU 9')).toBeInTheDocument();
        expect(container.textContent).not.toContain('TEKS SERVER');
        expect(
            screen.getByRole('button', { name: '«common.retry»' }),
        ).toHaveAttribute('aria-disabled', 'true');
        // Aksi utama ikut nonaktif beralasan selama hitung mundur.
        const main = screen.getByRole('button', {
            name: '«scan.manual_submit»',
        });
        expect(main).toHaveAttribute('aria-disabled', 'true');
        expect(main).toHaveAccessibleDescription('TUNGGU 9');
    });
});
