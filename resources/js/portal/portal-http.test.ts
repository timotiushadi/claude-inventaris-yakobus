import { afterEach, describe, expect, it, vi } from 'vitest';
import { jsonResponse, stubFetch } from '@/tests/portal';
import { portalPost, readPortalXsrf } from './portal-http';

function setXsrf(value: string): void {
    document.cookie = `portal_xsrf=${value}; path=/`;
}

afterEach(() => {
    document.cookie =
        'portal_xsrf=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/';
    vi.unstubAllGlobals();
});

function headersOf(fetchMock: ReturnType<typeof vi.fn>, index = 0) {
    const init = fetchMock.mock.calls[index][1] as RequestInit;

    return new Headers(init.headers);
}

describe('portalPost: permintaan', () => {
    it('C1a: header X-Portal-Xsrf dari cookie (didekode), Accept JSON, tanpa X-Inertia; JSON ber-Content-Type; FormData tanpa Content-Type', async () => {
        setXsrf('ab%3D');
        const fetchMock = stubFetch(jsonResponse(200, { result: 'ok' }));

        await portalPost('/portal/pindai', { code: 'X' });
        const form = new FormData();
        form.append('kind', 'before');
        await portalPost('/portal/aset/A/foto', form);

        const json = headersOf(fetchMock, 0);
        expect(json.get('X-Portal-Xsrf')).toBe('ab=');
        expect(json.get('Accept')).toBe('application/json');
        expect(json.get('X-Inertia')).toBeNull();
        expect(json.get('Content-Type')).toBe('application/json');
        expect((fetchMock.mock.calls[0][1] as RequestInit).body).toBe(
            '{"code":"X"}',
        );
        expect((fetchMock.mock.calls[0][1] as RequestInit).method).toBe('POST');
        expect((fetchMock.mock.calls[0][1] as RequestInit).credentials).toBe(
            'same-origin',
        );

        const multipart = headersOf(fetchMock, 1);
        expect(multipart.get('Content-Type')).toBeNull();
        expect(multipart.get('X-Portal-Xsrf')).toBe('ab=');
        expect((fetchMock.mock.calls[1][1] as RequestInit).body).toBe(form);
    });

    it('C1b: cookie dibaca ulang di setiap panggilan', async () => {
        const fetchMock = stubFetch(jsonResponse(200, {}));

        setXsrf('satu');
        await portalPost('/x', {});
        setXsrf('dua');
        await portalPost('/x', {});

        expect(headersOf(fetchMock, 0).get('X-Portal-Xsrf')).toBe('satu');
        expect(headersOf(fetchMock, 1).get('X-Portal-Xsrf')).toBe('dua');
        expect(readPortalXsrf()).toBe('dua');
    });

    it('cookie rusak (urutan % tak sah) tidak melempar: permintaan jalan tanpa header', async () => {
        const fetchMock = stubFetch(jsonResponse(200, {}));
        document.cookie = 'portal_xsrf=%E0%A4%A; path=/';

        expect(readPortalXsrf()).toBeNull();
        expect(await portalPost('/x', {})).toMatchObject({ ok: true });
        expect(headersOf(fetchMock).get('X-Portal-Xsrf')).toBeNull();
    });

    it('galat tak dikenal saat fetch (bukan jaringan, bukan pembatalan) menjadi unknown', async () => {
        vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new Error('aneh')));

        expect(await portalPost('/x', {})).toEqual({
            ok: false,
            kind: 'unknown',
            status: 0,
        });
    });

    it('tanpa cookie: tidak ada header CSRF (server yang menolak dengan 419)', async () => {
        const fetchMock = stubFetch(jsonResponse(200, {}));

        await portalPost('/x', {});

        expect(headersOf(fetchMock).get('X-Portal-Xsrf')).toBeNull();
        expect(readPortalXsrf()).toBeNull();
    });
});

describe('portalPost: klasifikasi jawaban', () => {
    it('C1c: 403 JSON, 403 HTML, dan 419 semuanya "ended"', async () => {
        stubFetch(jsonResponse(403, { reason: 'session_ended' }));
        expect(await portalPost('/x', {})).toEqual({
            ok: false,
            kind: 'ended',
        });

        stubFetch(
            new Response('<html>Akses ditolak</html>', {
                status: 403,
                headers: { 'Content-Type': 'text/html' },
            }),
        );
        expect(await portalPost('/x', {})).toEqual({
            ok: false,
            kind: 'ended',
        });

        stubFetch(jsonResponse(419, { reason: 'csrf_mismatch' }));
        expect(await portalPost('/x', {})).toEqual({
            ok: false,
            kind: 'ended',
        });
    });

    it('C1d: pemetaan alasan, galat isian, 413, 429, 500, jaringan, badan bukan JSON; teks server tidak dibawa', async () => {
        stubFetch(
            jsonResponse(409, {
                reason: 'concurrency_retry',
                message: 'TEKS SERVER',
            }),
        );
        const retry = await portalPost('/x', {});
        expect(retry).toMatchObject({
            ok: false,
            kind: 'reason',
            reason: 'concurrency_retry',
            status: 409,
        });
        expect(JSON.stringify(retry)).not.toContain('TEKS SERVER');

        stubFetch(jsonResponse(409, { reason: 'po_changed' }));
        expect(await portalPost('/x', {})).toMatchObject({
            reason: 'po_changed',
            status: 409,
        });

        stubFetch(jsonResponse(422, { errors: { photo: ['photo_heic'] } }));
        expect(await portalPost('/x', {})).toMatchObject({
            kind: 'reason',
            reason: 'invalid',
            errors: { photo: ['photo_heic'] },
            status: 422,
        });

        stubFetch(
            new Response('<html>Request Entity Too Large</html>', {
                status: 413,
                headers: { 'Content-Type': 'text/html' },
            }),
        );
        expect(await portalPost('/x', {})).toMatchObject({
            kind: 'reason',
            reason: 'photo_too_large',
            status: 413,
        });

        stubFetch(
            jsonResponse(
                429,
                { reason: 'rate_limited' },
                { 'Retry-After': '7' },
            ),
        );
        expect(await portalPost('/x', {})).toMatchObject({
            reason: 'rate_limited',
            retryAfter: 7,
            status: 429,
        });

        stubFetch(jsonResponse(500, { reason: 'server_error' }));
        expect(await portalPost('/x', {})).toMatchObject({
            reason: 'server_error',
            status: 500,
        });

        stubFetch(new Response('bukan json', { status: 500 }));
        expect(await portalPost('/x', {})).toEqual({
            ok: false,
            kind: 'unknown',
            status: 500,
        });

        vi.stubGlobal(
            'fetch',
            vi.fn().mockRejectedValue(new TypeError('Failed to fetch')),
        );
        expect(await portalPost('/x', {})).toEqual({
            ok: false,
            kind: 'network',
        });
    });

    it('sukses: status dan badan JSON dikembalikan', async () => {
        stubFetch(jsonResponse(201, { result: 'stored', photo: { id: 'p' } }));

        expect(await portalPost('/x', {})).toEqual({
            ok: true,
            status: 201,
            data: { result: 'stored', photo: { id: 'p' } },
        });
    });

    it('C1e: pembatalan menghasilkan "aborted" tanpa teks', async () => {
        const controller = new AbortController();
        vi.stubGlobal(
            'fetch',
            vi.fn(
                (_url: unknown, init: RequestInit) =>
                    new Promise((_resolve, reject) => {
                        init.signal?.addEventListener('abort', () =>
                            reject(
                                new DOMException('dibatalkan', 'AbortError'),
                            ),
                        );
                    }),
            ),
        );

        const pending = portalPost('/x', {}, controller.signal);
        controller.abort();

        expect(await pending).toEqual({ ok: false, kind: 'aborted' });
    });
});
