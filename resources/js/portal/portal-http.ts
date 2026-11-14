/**
 * SATU-SATUNYA tempat `fetch(` di klien portal (checkpoint 6.8c, ADR-0013 butir 12, DA-6.8c-6; dijaga
 * `portal-static.test.ts`). Semua tulisan portal memakai `fetch` + `Accept: application/json` + header
 * `X-Portal-Xsrf`, BUKAN `router.post`/`useForm`/`useHttp` Inertia (server menjawab 406 pada kunjungan Inertia
 * dan pada permintaan tanpa `Accept` JSON). Berlaku juga untuk unggahan multipart.
 *
 * Klien tidak pernah memakai teks dari server: hanya `reason` dan kode galat per isian yang dibaca.
 */

export type PortalFieldErrors = Record<string, string[]>;

export type PortalFailure =
    /** Penolakan server dengan alasan (`reason`); `status` HTTP asli. */
    | {
          ok: false;
          kind: 'reason';
          reason: string;
          errors?: PortalFieldErrors;
          status: number;
          /** Detik dari header `Retry-After` (429). */
          retryAfter?: number;
      }
    /** 403 apa pun atau 419: sesi tidak lagi sah; muat ulang halaman. */
    | { ok: false; kind: 'ended' }
    /** Jaringan putus / permintaan tak sampai. */
    | { ok: false; kind: 'network' }
    /** Dibatalkan oleh pemanggil (komponen dilepas); tidak boleh menampilkan apa pun. */
    | { ok: false; kind: 'aborted' }
    | { ok: false; kind: 'unknown'; status: number };

export type PortalResult<T> =
    | { ok: true; status: number; data: T }
    | PortalFailure;

/** Dapat diganti di test: memuat ulang halaman agar server menampilkan SCR-H07 yang tepat. */
export const pageReloader = {
    reload(): void {
        window.location.reload();
    },
};

/** Nilai cookie `portal_xsrf` (di-URL-encode); dibaca ulang di SETIAP permintaan, tidak disimpan. */
export function readPortalXsrf(): string | null {
    const entry = document.cookie
        .split('; ')
        .find((cookie) => cookie.startsWith('portal_xsrf='));

    if (entry === undefined) {
        return null;
    }

    try {
        return decodeURIComponent(entry.slice('portal_xsrf='.length));
    } catch {
        // Cookie rusak (urutan % tak sah): tanpa header; server menjawab 419 dan halaman dimuat ulang.
        return null;
    }
}

function parseErrors(value: unknown): PortalFieldErrors | undefined {
    if (typeof value !== 'object' || value === null || Array.isArray(value)) {
        return undefined;
    }

    const errors: PortalFieldErrors = {};

    for (const [field, codes] of Object.entries(value)) {
        if (Array.isArray(codes)) {
            errors[field] = codes.filter(
                (code): code is string => typeof code === 'string',
            );
        }
    }

    return errors;
}

function statusReason(status: number, hasErrors: boolean): string | null {
    if (status === 422 && hasErrors) {
        return 'invalid';
    }

    if (status === 413) {
        return 'photo_too_large';
    }

    if (status === 429) {
        return 'rate_limited';
    }

    return null;
}

export async function portalPost<T>(
    url: string,
    body: object | FormData,
    signal?: AbortSignal,
): Promise<PortalResult<T>> {
    const headers: Record<string, string> = { Accept: 'application/json' };
    const xsrf = readPortalXsrf();

    if (xsrf !== null) {
        headers['X-Portal-Xsrf'] = xsrf;
    }

    let payload: BodyInit;

    if (body instanceof FormData) {
        payload = body;
    } else {
        headers['Content-Type'] = 'application/json';
        payload = JSON.stringify(body);
    }

    let response: Response;

    try {
        response = await fetch(url, {
            method: 'POST',
            headers,
            body: payload,
            credentials: 'same-origin',
            signal,
        });
    } catch (error) {
        if (error instanceof DOMException && error.name === 'AbortError') {
            return { ok: false, kind: 'aborted' };
        }

        // Jaringan putus = TypeError; selain itu galat tak dikenal.
        return error instanceof TypeError
            ? { ok: false, kind: 'network' }
            : { ok: false, kind: 'unknown', status: 0 };
    }

    if (response.status === 403 || response.status === 419) {
        return { ok: false, kind: 'ended' };
    }

    let json: unknown = null;

    try {
        json = await response.json();
    } catch {
        json = null;
    }

    const record =
        typeof json === 'object' && json !== null
            ? (json as Record<string, unknown>)
            : null;

    if (response.ok) {
        return {
            ok: true,
            status: response.status,
            data: (record ?? {}) as T,
        };
    }

    const errors = parseErrors(record?.errors);
    const reason =
        typeof record?.reason === 'string'
            ? record.reason
            : statusReason(response.status, errors !== undefined);

    if (reason === null) {
        return { ok: false, kind: 'unknown', status: response.status };
    }

    const retry = Number.parseInt(
        response.headers.get('Retry-After') ?? '',
        10,
    );

    return {
        ok: false,
        kind: 'reason',
        reason,
        errors,
        status: response.status,
        retryAfter: Number.isFinite(retry) && retry > 0 ? retry : undefined,
    };
}
