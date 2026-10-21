import { Deferred, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    getSkeletonRows,
    rememberSkeletonRows,
} from '@/lib/list-skeleton-rows';
import { useTranslation } from '@/lib/translations';

type Props = {
    /** Nama prop tertunda baris (`assets`, `movements`, `transfers`, `loans`), juga kunci kerangka. */
    data: string;
    children: ReactNode;
};

/**
 * Pembungkus daftar yang barisnya dimuat tertunda (`Inertia::defer(..., rescue: true)`,
 * issue #192, G-191; FOUNDATION §5 "Kerangka dan galat daftar tertunda"). Selama prop belum
 * tiba tampil kerangka berdenyut; bila server gagal memuatnya (`rescuedProps`) tampil panel
 * galat netral dengan Coba Lagi yang memuat ulang HANYA prop itu, jadi filter yang tersimpan
 * di URL tidak hilang. Semua yang membaca baris (tabel, paginasi, status kosong, kotak pilih
 * semua) wajib berada di dalam `children`.
 */
export function DeferredList({ data, children }: Props) {
    return (
        <Deferred
            data={data}
            fallback={<ListSkeleton listKey={data} />}
            rescue={({ reloading }) => (
                <ListFailed data={data} reloading={reloading} />
            )}
        >
            {children}
        </Deferred>
    );
}

/**
 * Kerangka daftar: `rows` blok berdenyut setinggi baris, `aria-busy`, dan teks khusus pembaca
 * layar. Animasi dimatikan bagi pengguna yang meminta gerak berkurang.
 */
export function ListSkeleton({ listKey }: { listKey: string }) {
    const t = useTranslation();
    // Dibaca SEKALI saat kerangka dipasang (state awal malas), bukan dari argumen yang bisa
    // di-memo kompiler: kerangka dipasang ulang tiap prop baris dicabut, jadi bacaannya segar.
    const [rows] = useState(() => getSkeletonRows(listKey));

    return (
        <div
            aria-busy="true"
            role="status"
            data-testid="list-skeleton"
            className="grid gap-px"
        >
            {Array.from({ length: rows }, (_, index) => (
                <div
                    key={index}
                    data-skeleton-row="true"
                    className="border-divider flex min-h-11 flex-col justify-center gap-1.5 border-b py-2"
                >
                    <div className="bg-divider/40 h-3 w-2/5 animate-pulse motion-reduce:animate-none" />
                    <div className="bg-divider/25 h-3 w-4/5 animate-pulse motion-reduce:animate-none" />
                </div>
            ))}
            <span className="sr-only">{t('deferred_list.loading')}</span>
        </div>
    );
}

/** Panel netral (`bg-surface`, bukan merah penuh) dengan pilihan memuat ulang prop baris saja. */
export function ListFailed({
    data,
    reloading = false,
}: {
    data: string;
    /** Memuat ulang sedang berjalan: tombol nonaktif (aria-disabled) dan klik ganda dicegah. */
    reloading?: boolean;
}) {
    const t = useTranslation();

    return (
        <div
            role="alert"
            className="bg-surface text-foreground grid justify-items-start gap-3 px-3 py-4 text-sm"
        >
            <p>{t('deferred_list.failed')}</p>
            <Button
                type="button"
                variant="outline"
                className="min-h-11 aria-disabled:opacity-45"
                aria-disabled={reloading}
                onClick={() => {
                    if (!reloading) {
                        router.reload({ only: [data] });
                    }
                }}
            >
                {reloading
                    ? t('deferred_list.loading')
                    : t('deferred_list.retry')}
            </Button>
        </div>
    );
}

/**
 * Ingat jumlah baris yang tampil untuk kerangka berikutnya. Ditulis dari efek, bukan saat
 * render (React Compiler).
 */
export function useRememberListRows(listKey: string, count: number): void {
    useEffect(() => {
        rememberSkeletonRows(listKey, count);
    }, [listKey, count]);
}

/**
 * Halaman tanpa baris padahal total > 0 (halaman di luar jangkauan, atau penghitung total
 * mendahului baris): BUKAN "belum ada" dan BUKAN "tidak ada hasil", jadi tidak menuduh filter
 * atau data kosong. Paginasi tetap ditampilkan oleh pemanggil.
 */
export function OutOfRangeNotice() {
    const t = useTranslation();

    return (
        <p className="bg-surface text-foreground px-3 py-2.5 text-[13px]">
            {t('deferred_list.out_of_range')}
        </p>
    );
}
