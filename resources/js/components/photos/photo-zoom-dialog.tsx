import * as DialogPrimitive from '@radix-ui/react-dialog';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { KeyboardEvent, MouseEvent } from 'react';
import {
    Dialog,
    DialogClose,
    DialogDescription,
    DialogOverlay,
    DialogPortal,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';

export type ZoomPhoto = { url: string; isPrimary?: boolean };

/** Jenis subjek foto: menentukan teks judul ("Foto Aset" / "Foto Ruangan"). */
export type ZoomKind = 'asset' | 'room';

/*
 * Lapisan zoom SELALU gelap di kedua tema, dengan token yang ditukar per tema
 * (bukan warna baru): tema terang memakai `foreground` (gelap) sebagai lapisan
 * dan `background` (terang) sebagai teks; tema gelap memakai `background`
 * (gelap) sebagai lapisan dan `foreground` (terang) sebagai teks. Fokus
 * keyboard tetap tampak: di tema terang lapisan sedikit tembus latar terang,
 * sehingga cincin aksen hanya ≈2,9:1; garis fokus diganti `background`
 * (terang, ≥11:1). Di tema gelap cincin aksen global (≈5,3:1) sudah cukup.
 */
const lightButton =
    'text-background dark:text-foreground border-background/60 dark:border-foreground/60 not-aria-disabled:hover:bg-background/15 dark:not-aria-disabled:hover:bg-foreground/15 focus-visible:outline-background dark:focus-visible:outline-ring inline-flex min-h-[44px] cursor-pointer items-center justify-center gap-1 border bg-transparent px-4 text-sm font-semibold aria-disabled:cursor-default aria-disabled:opacity-40';

/**
 * Isi dialog zoom foto layar penuh (issue #134). Harus berada di dalam
 * `<Dialog>`. Navigasi berhenti di ujung (tidak berputar): tombol di ujung
 * `aria-disabled` (bukan `disabled`, supaya fokus tidak hilang ke body dan
 * panah keyboard tetap bekerja), dan klik padanya tidak berbuat apa-apa.
 */
function PhotoZoomContent({
    photos,
    index,
    onIndexChange,
    onClose,
    title,
    kind,
}: {
    photos: ZoomPhoto[];
    index: number;
    onIndexChange: (index: number) => void;
    onClose: () => void;
    title?: string;
    kind: ZoomKind;
}) {
    const t = useTranslation();
    const total = photos.length;
    const photo = photos[index];
    const multiple = total > 1;

    // Foto aktif hilang saat dialog terbuka: tutup, jangan muncul lagi nanti.
    useEffect(() => {
        if (!photo) {
            onClose();
        }
    }, [photo, onClose]);

    if (!photo) {
        return null;
    }

    const go = (target: number) => {
        if (target >= 0 && target < total) {
            onIndexChange(target);
        }
    };

    const heading = title
        ? t(kind === 'room' ? 'photo_zoom.title_room' : 'photo_zoom.title', {
              code: title,
          })
        : t(
              kind === 'room'
                  ? 'photo_zoom.title_room_plain'
                  : 'photo_zoom.title_plain',
          );

    const onKeyDown = (event: KeyboardEvent) => {
        if (event.key === 'ArrowLeft') {
            event.preventDefault();
            go(index - 1);
        } else if (event.key === 'ArrowRight') {
            event.preventDefault();
            go(index + 1);
        }
    };

    // Klik di area kosong mana pun (bukan foto dan bukan tombol) menutup.
    const closeOnEmptyArea = (event: MouseEvent) => {
        if (!(event.target as HTMLElement).closest('img, button')) {
            onClose();
        }
    };

    const atStart = index === 0;
    const atEnd = index === total - 1;

    const previous = (
        <button
            type="button"
            className={cn(lightButton, 'max-sm:flex-1')}
            aria-disabled={atStart ? 'true' : undefined}
            onClick={() => go(index - 1)}
        >
            <ChevronLeft aria-hidden="true" className="size-4" />
            {t('photo_zoom.previous')}
        </button>
    );
    const next = (
        <button
            type="button"
            className={cn(lightButton, 'max-sm:flex-1')}
            aria-disabled={atEnd ? 'true' : undefined}
            onClick={() => go(index + 1)}
        >
            {t('photo_zoom.next')}
            <ChevronRight aria-hidden="true" className="size-4" />
        </button>
    );

    return (
        <DialogPortal>
            <DialogOverlay className="bg-foreground/90 dark:bg-background/90" />
            <DialogPrimitive.Content
                data-slot="photo-zoom"
                onKeyDown={onKeyDown}
                onClick={closeOnEmptyArea}
                className="text-background dark:text-foreground fixed inset-0 z-50 flex flex-col outline-none"
            >
                <div className="flex items-start justify-between gap-4 p-4">
                    <div className="grid gap-1">
                        <DialogTitle className="text-base font-extrabold">
                            {heading}
                        </DialogTitle>
                        {multiple && (
                            <p className="text-sm" aria-live="polite">
                                {t('photo_zoom.counter', {
                                    n: index + 1,
                                    total,
                                })}
                            </p>
                        )}
                    </div>
                    <DialogClose className={lightButton}>
                        {t('photo_zoom.close')}
                    </DialogClose>
                </div>

                <div className="flex min-h-0 flex-1 items-center justify-center gap-3 px-4">
                    {multiple && (
                        <div className="max-sm:hidden">{previous}</div>
                    )}
                    <img
                        src={photo.url}
                        alt={t('photo_zoom.alt', { n: index + 1 })}
                        className="block max-h-full max-w-full min-w-0 object-contain sm:max-w-[calc(100%-14rem)]"
                    />
                    {multiple && <div className="max-sm:hidden">{next}</div>}
                </div>

                {multiple && (
                    <div className="flex gap-3 px-4 pt-3 sm:hidden">
                        {previous}
                        {next}
                    </div>
                )}

                <div className="grid gap-1 p-4 text-center text-xs">
                    {photo.isPrimary && (
                        <p className="font-bold">{t('photo_zoom.primary')}</p>
                    )}
                    <DialogDescription className="sr-only">
                        {t('photo_zoom.description')}
                    </DialogDescription>
                    <p className="max-sm:hidden">
                        {t('photo_zoom.hint_desktop')}
                    </p>
                    <p className="sm:hidden">{t('photo_zoom.hint_mobile')}</p>
                </div>
            </DialogPrimitive.Content>
        </DialogPortal>
    );
}

/**
 * Dialog zoom terkendali tanpa pemicu bawaan (indeks aktif dan buka/tutup
 * dikendalikan dari luar). Halaman biasa cukup memakai `ZoomablePhoto`.
 */
export function PhotoZoomDialog({
    photos,
    index,
    onIndexChange,
    open,
    onOpenChange,
    title,
    kind = 'asset',
}: {
    photos: ZoomPhoto[];
    index: number;
    onIndexChange: (index: number) => void;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** Kode aset/ruangan untuk judul; kosong memakai judul tanpa kode. */
    title?: string;
    kind?: ZoomKind;
}) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <PhotoZoomContent
                photos={photos}
                index={index}
                onIndexChange={onIndexChange}
                onClose={() => onOpenChange(false)}
                title={title}
                kind={kind}
            />
        </Dialog>
    );
}

/**
 * Foto yang dapat diperbesar: tombol berisi `<img>`, state dialog dikelola
 * sendiri. Satu komponen ini dipakai semua halaman yang menampilkan foto.
 *
 * Tombol dibungkus `DialogTrigger asChild` (bukan ref manual) agar Radix
 * sendiri mengembalikan fokus ke tombol ini saat zoom ditutup, juga di dalam
 * dialog induk (FOUNDATION §9).
 */
export function ZoomablePhoto({
    photos,
    index = 0,
    title,
    kind = 'asset',
    className,
    imgClassName,
    alt = '',
    label,
    loading,
}: {
    photos: ZoomPhoto[];
    index?: number;
    title?: string;
    kind?: ZoomKind;
    className?: string;
    imgClassName?: string;
    alt?: string;
    /** Nama tombol pemicu bila perlu menggantikan label bawaan (mis. memuat nama aset). */
    label?: string;
    /**
     * Pemuatan gambar kecil (6.9c): kosong = atribut tidak dipasang (perilaku lama). Dipakai daftar foto yang banyak
     * (`lazy`). Gambar yang gagal dimuat tidak ditangani komponen ini: tombol pemicu tetap ada dengan gambar rusak.
     */
    loading?: 'lazy' | 'eager';
}) {
    const t = useTranslation();
    const [open, setOpen] = useState(false);
    const [active, setActive] = useState(index);
    const photo = photos[index];

    // Foto pemicu hilang saat zoom terbuka: reset supaya tidak terbuka lagi.
    useEffect(() => {
        if (!photo) {
            setOpen(false);
        }
    }, [photo]);

    if (!photo) {
        return null;
    }

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                if (next) {
                    setActive(index);
                }

                setOpen(next);
            }}
        >
            <DialogTrigger asChild>
                <button
                    type="button"
                    aria-label={
                        label ??
                        (photos.length > 1
                            ? t('photo_zoom.open_n', { n: index + 1 })
                            : t('photo_zoom.open'))
                    }
                    className={cn(
                        'block cursor-pointer p-0 hover:opacity-80',
                        className,
                    )}
                >
                    <img
                        src={photo.url}
                        alt={alt}
                        loading={loading}
                        className={cn('block', imgClassName)}
                    />
                </button>
            </DialogTrigger>
            <PhotoZoomContent
                photos={photos}
                index={active}
                onIndexChange={setActive}
                onClose={() => setOpen(false)}
                title={title}
                kind={kind}
            />
        </Dialog>
    );
}
