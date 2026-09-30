import type { MouseEvent, Ref } from 'react';

/** Tujuan tautan galat: id elemen, dan langkah wizard bila field ada di langkah lain. */
export type ErrorTarget = { id: string; step?: number };

/** Satu butir ringkasan galat; `target` kosong = tampil sebagai teks biasa (bukan tautan). */
export type ErrorLink = { message: string; target: ErrorTarget | null };

/**
 * Menyusun butir ringkasan dari galat server. Pesan yang sama ditulis sekali
 * (butir pertama menang), jadi jumlah butir = jumlah baris yang tampil, bukan
 * jumlah kunci galat (FOUNDATION §9, ST-P2).
 */
export function buildErrorLinks(
    errors: Record<string, string | undefined>,
    resolve: (key: string) => ErrorTarget | null,
): ErrorLink[] {
    const links = new Map<string, ErrorLink>();

    Object.entries(errors).forEach(([key, message]) => {
        if (message && !links.has(message)) {
            links.set(message, { message, target: resolve(key) });
        }
    });

    return [...links.values()];
}

/** Memindahkan fokus ke field tujuan; tidak berbuat apa-apa bila elemennya tidak ada. */
export function focusField(id: string): void {
    document.getElementById(id)?.focus();
}

/**
 * Ringkasan galat di atas form (FOUNDATION §9, ST-P2): daftar tautan ke
 * field bermasalah. Tautan `href="#id"` dicegat supaya hash URL Inertia tidak
 * berubah; fokus dipindah lewat `focusField` (atau `onFollow` milik wizard
 * yang perlu berpindah langkah dulu). Kotak ini satu-satunya pengumuman
 * assertive (`role="alert"`): pesan per field tidak diumumkan lagi.
 */
export function AssetErrorSummary({
    ref,
    title,
    links,
    onFollow,
}: {
    ref?: Ref<HTMLDivElement>;
    title: string;
    links: ErrorLink[];
    onFollow?: (target: ErrorTarget) => void;
}) {
    const follow = (event: MouseEvent, target: ErrorTarget) => {
        event.preventDefault();

        if (onFollow) {
            onFollow(target);
        } else {
            focusField(target.id);
        }
    };

    return (
        <div
            ref={ref}
            tabIndex={-1}
            role="alert"
            data-slot="asset-error-summary"
            className="border-destructive bg-destructive/10 text-foreground grid gap-1 border-2 px-3 py-2.5 text-[13px]"
        >
            <p className="text-destructive font-bold">{title}</p>
            <ul className="list-disc pl-5">
                {links.map((link) => (
                    <li key={link.message}>
                        {link.target ? (
                            <a
                                href={`#${link.target.id}`}
                                onClick={(event) =>
                                    follow(event, link.target as ErrorTarget)
                                }
                                className="underline underline-offset-2 hover:decoration-2"
                            >
                                {link.message}
                            </a>
                        ) : (
                            link.message
                        )}
                    </li>
                ))}
            </ul>
        </div>
    );
}
