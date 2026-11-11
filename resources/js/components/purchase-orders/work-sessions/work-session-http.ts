/**
 * Permintaan tulis Sesi Kerja Vendor (checkpoint 6.7c, ADR-0013, G-322): `fetch` + `Accept: application/json` +
 * `X-XSRF-TOKEN`, BUKAN `router.post`/`useForm` Inertia. Jawaban sukses rute 6.7a adalah JSON polos (dengan token pada
 * Buka dan Terbitkan Ulang); kunjungan Inertia akan merusaknya, dan tanpa `Accept` validasi menjawab redirect.
 *
 * Token TIDAK PERNAH disimpan di sini: jawaban hanya dikembalikan ke pemanggil (state lokal dialog).
 */

/** Alasan penolakan yang dikenal server (`WorkSessionException`) ditambah `concurrency_retry` dari controller. */
export type WorkSessionRefusal =
    | 'po_status_not_allowed'
    | 'session_already_open'
    | 'session_closed'
    | 'mitra_unavailable'
    | 'concurrency_retry';

export type WorkSessionFailure =
    /** Penolakan penulis/konflik dengan alasan dikenal (409; 422 `mitra_unavailable`). */
    | { kind: 'refusal'; reason: WorkSessionRefusal; status: number }
    /** Galat validasi 422 per bidang (pesan pertama tiap bidang). */
    | { kind: 'validation'; errors: Record<string, string> }
    /** Jaringan putus / permintaan tak sampai. */
    | { kind: 'network' }
    /** 419: token CSRF atau sesi login kedaluwarsa. */
    | { kind: 'session_expired' }
    | { kind: 'forbidden' }
    | { kind: 'unknown'; status: number }
    /** Dibatalkan oleh pemanggil (dialog ditutup); tidak boleh menampilkan apa pun. */
    | { kind: 'aborted' };

export type WorkSessionResult<T> =
    | { ok: true; data: T }
    | ({ ok: false } & WorkSessionFailure);

const REFUSALS: readonly string[] = [
    'po_status_not_allowed',
    'session_already_open',
    'session_closed',
    'mitra_unavailable',
    'concurrency_retry',
];

/** Nilai cookie `XSRF-TOKEN` (di-URL-encode Laravel); null bila tidak ada. */
export function readXsrfToken(): string | null {
    const entry = document.cookie
        .split('; ')
        .find((cookie) => cookie.startsWith('XSRF-TOKEN='));

    return entry === undefined
        ? null
        : decodeURIComponent(entry.slice('XSRF-TOKEN='.length));
}

export async function postWorkSession<T>(
    url: string,
    body: Record<string, unknown>,
    signal?: AbortSignal,
): Promise<WorkSessionResult<T>> {
    const headers: Record<string, string> = {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };
    const xsrf = readXsrfToken();

    if (xsrf !== null) {
        headers['X-XSRF-TOKEN'] = xsrf;
    }

    let response: Response;

    try {
        response = await fetch(url, {
            method: 'POST',
            headers,
            body: JSON.stringify(body),
            credentials: 'same-origin',
            signal,
        });
    } catch (error) {
        if (error instanceof DOMException && error.name === 'AbortError') {
            return { ok: false, kind: 'aborted' };
        }

        return { ok: false, kind: 'network' };
    }

    if (response.ok) {
        try {
            return { ok: true, data: (await response.json()) as T };
        } catch {
            return { ok: false, kind: 'unknown', status: response.status };
        }
    }

    let json: {
        reason?: unknown;
        errors?: Record<string, unknown>;
    } | null = null;

    try {
        json = await response.json();
    } catch {
        json = null;
    }

    if (response.status === 419) {
        return { ok: false, kind: 'session_expired' };
    }

    if (response.status === 403) {
        return { ok: false, kind: 'forbidden' };
    }

    if (
        response.status === 409 &&
        typeof json?.reason === 'string' &&
        REFUSALS.includes(json.reason)
    ) {
        return {
            ok: false,
            kind: 'refusal',
            reason: json.reason as WorkSessionRefusal,
            status: 409,
        };
    }

    if (response.status === 422 && json?.errors) {
        // Satu-satunya larangan 422 penulis (kunci `work_session`) adalah Mitra tidak layak (Q9).
        if ('work_session' in json.errors) {
            return {
                ok: false,
                kind: 'refusal',
                reason: 'mitra_unavailable',
                status: 422,
            };
        }

        const errors: Record<string, string> = {};

        for (const [key, value] of Object.entries(json.errors)) {
            const first = Array.isArray(value) ? value[0] : value;

            if (typeof first === 'string') {
                errors[key] = first;
            }
        }

        return { ok: false, kind: 'validation', errors };
    }

    return { ok: false, kind: 'unknown', status: response.status };
}
