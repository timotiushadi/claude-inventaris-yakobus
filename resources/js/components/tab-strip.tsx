import type { HTMLAttributes, ReactNode } from 'react';
import { useCallback, useEffect, useRef, useState } from 'react';

type Props = Omit<HTMLAttributes<HTMLDivElement>, 'role' | 'children'> & {
    /** Nilai tab aktif; berubahnya nilai ini menggulir tab aktif ke dalam daftar. */
    activeValue: string;
    /** Tab (`role="tab"`, `aria-selected` sesuai `activeValue`). */
    children: ReactNode;
};

/**
 * Baris tab satu garis yang digulir menyamping (tidak pernah membungkus ke
 * baris kedua), dengan bayangan tepi sebagai petunjuk ada tab tersembunyi
 * (FOUNDATION: gradien token `from-background`, bukan warna baru). Garis
 * bawah ada di pembungkus (bukan di daftar), karena `overflow-x-auto`
 * memotong tab yang menjorok keluar. Tiap tab wajib `shrink-0 whitespace-nowrap min-h-11` (target sentuh 44px) dan
 * `focus-visible:-outline-offset-2` (garis fokus ke DALAM tombol: `overflow-x-auto`
 * memotong garis fokus global yang berada 2px di luar tombol).
 *
 * Tab aktif digulir dengan `scrollTo` pada daftar ini sendiri, BUKAN
 * `scrollIntoView`, supaya halaman/jendela tidak ikut tergulir.
 */
export function TabStrip({
    activeValue,
    children,
    className,
    ...props
}: Props) {
    const listRef = useRef<HTMLDivElement>(null);
    const [overflow, setOverflow] = useState({ start: false, end: false });

    const measure = useCallback(() => {
        const list = listRef.current;

        if (!list) {
            return;
        }

        const start = list.scrollLeft > 1;
        const end = list.scrollLeft + list.clientWidth < list.scrollWidth - 1;

        setOverflow((prev) =>
            prev.start === start && prev.end === end ? prev : { start, end },
        );
    }, []);

    useEffect(() => {
        measure();

        const list = listRef.current;

        if (!list || typeof ResizeObserver === 'undefined') {
            return;
        }

        const observer = new ResizeObserver(measure);
        observer.observe(list);

        return () => observer.disconnect();
    }, [measure]);

    useEffect(() => {
        const list = listRef.current;
        const tab = list?.querySelector<HTMLElement>(
            '[role="tab"][aria-selected="true"]',
        );

        // `scrollTo` tidak ada di jsdom; di peramban selalu ada.
        if (!list || !tab || typeof list.scrollTo !== 'function') {
            return;
        }

        const left = tab.offsetLeft - (list.clientWidth - tab.offsetWidth) / 2;

        list.scrollTo({ left: Math.max(0, left) });
    }, [activeValue]);

    return (
        <div
            className="group/strip border-divider relative border-b"
            data-overflow-start={overflow.start}
            data-overflow-end={overflow.end}
        >
            <div
                {...props}
                ref={listRef}
                role="tablist"
                onScroll={measure}
                className={`flex flex-nowrap overflow-x-auto ${className ?? ''}`.trim()}
            >
                {children}
            </div>
            <span
                aria-hidden="true"
                data-slot="tab-strip-shadow-start"
                className="from-background pointer-events-none absolute inset-y-0 left-0 w-6 bg-gradient-to-r to-transparent opacity-0 group-data-[overflow-start=true]/strip:opacity-100"
            />
            <span
                aria-hidden="true"
                data-slot="tab-strip-shadow-end"
                className="from-background pointer-events-none absolute inset-y-0 right-0 w-6 bg-gradient-to-l to-transparent opacity-0 group-data-[overflow-end=true]/strip:opacity-100"
            />
        </div>
    );
}
