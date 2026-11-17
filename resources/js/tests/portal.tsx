import { vi } from 'vitest';
import type { AnchorHTMLAttributes, ReactNode } from 'react';

/**
 * Perlengkapan test layar Portal Vendor (6.8c). Kantong teks dibangun dari kunci `t('...')` literal yang
 * benar-benar ada di sumber portal; nilainya SENGAJA berbeda dari kuncinya (`«kunci»`) supaya test
 * membuktikan teks dibaca lewat grup `portal`, bukan kuncinya bocor ke layar. Kunci yang mengandung
 * placeholder punya templat sendiri agar angka yang dikirim server/klien dapat diperiksa.
 */
const sources = import.meta.glob<string>('/resources/js/portal/**/*.{ts,tsx}', {
    query: '?raw',
    import: 'default',
    eager: true,
});

const templates: Record<string, string> = {
    'reason.photos_incomplete': 'FOTOMIN :count',
    'reason.photo_limit': 'BATAS :max',
    'common.retry_in': 'TUNGGU :seconds',
    'work_list.progress': 'PROGRES :finished/:total',
    'work_item.started_at': 'MULAI :time',
    'work_item.finished_at': 'SELESAI :time',
    'photo.counter': 'JUMLAH :count/:max',
    'photo.open': 'BUKA :number',
    'photo.alt': 'FOTO :number',
    'submit.not_started_note': 'BELUMMULAI :count',
    'proposal.note_counter': 'HITUNG :count/:max',
    'proposal.confirm_body': 'USULKAN :status',
    'proposal.pending_sent_at': 'DIKIRIM :time',
};

function collectKeys(): string[] {
    const keys = new Set<string>(Object.keys(templates));

    for (const [path, source] of Object.entries(sources)) {
        if (/\.test\.tsx?$/.test(path)) {
            continue;
        }

        for (const match of source.matchAll(/\bt\(\s*'([a-z0-9_.]+)'/g)) {
            keys.add(match[1]);
        }
    }

    return [...keys];
}

type Bag = { [key: string]: string | Bag };

export function portalBag(): Bag {
    const bag: Bag = {};

    for (const key of collectKeys()) {
        const segments = key.split('.');
        let node = bag;

        segments.slice(0, -1).forEach((segment) => {
            node[segment] = (node[segment] as Bag | undefined) ?? {};
            node = node[segment] as Bag;
        });
        node[segments[segments.length - 1]] = templates[key] ?? `«${key}»`;
    }

    return bag;
}

export const routerMock = { reload: vi.fn(), visit: vi.fn() };

/** Isi `vi.mock('@inertiajs/react', ...)`: `usePage` dengan kantong teks, `Link` jangkar biasa, `router` tiruan. */
export function inertiaMock() {
    const bag = portalBag();

    return {
        usePage: () => ({ props: { translations: bag } }),
        router: routerMock,
        Link: ({
            href,
            children,
            ...rest
        }: AnchorHTMLAttributes<HTMLAnchorElement> & {
            href: string;
            children?: ReactNode;
        }) => (
            <a href={href} {...rest}>
                {children}
            </a>
        ),
    };
}

export function jsonResponse(
    status: number,
    body: unknown,
    headers: Record<string, string> = {},
): Response {
    return new Response(JSON.stringify(body), {
        status,
        headers: { 'Content-Type': 'application/json', ...headers },
    });
}

/** Memasang `fetch` tiruan yang menjawab berurutan; mengembalikan tiruan itu. */
export function stubFetch(
    ...responses: Array<Response | (() => Promise<Response>)>
) {
    const queue = [...responses];
    const fn = vi.fn(async (..._args: unknown[]) => {
        const next = queue.length > 1 ? queue.shift() : queue[0];

        return typeof next === 'function' ? next() : (next as Response).clone();
    });
    vi.stubGlobal('fetch', fn);

    return fn;
}

/** jsdom tidak punya `showModal`/`close`: ditiru dengan atribut `open`. */
export function stubDialog() {
    const showModal = vi.fn(function (this: HTMLDialogElement) {
        this.setAttribute('open', '');
    });
    const close = vi.fn(function (this: HTMLDialogElement) {
        this.removeAttribute('open');
    });
    HTMLDialogElement.prototype.showModal = showModal;
    HTMLDialogElement.prototype.close = close;

    return { showModal, close };
}

/** Badan JSON permintaan `fetch` ke-`index`. */
export function sentJson(
    fetchMock: ReturnType<typeof vi.fn>,
    index = 0,
): unknown {
    const init = fetchMock.mock.calls[index][1] as RequestInit;

    return JSON.parse(init.body as string);
}
