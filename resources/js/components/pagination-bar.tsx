import { Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, Info } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';

type Props = {
    /** Teks rentang yang sudah diterjemahkan, mis. "1–25 dari 68 aset". */
    rangeText: string;
    /** "Halaman 1 dari 3"; hanya tampil di md ke atas (ponsel cukup rentang). */
    pageText?: string;
    prevHref: string | null;
    nextHref: string | null;
    prevLabel: string;
    nextLabel: string;
    /**
     * Nama landmark `<nav>` untuk pembaca layar. Bila kosong dipakai nama
     * bawaan `pagination.label`; halaman dengan lebih dari satu bilah wajib
     * memberi nama yang berbeda di tiap bilah.
     */
    navLabel?: string;
    /** Catatan tambahan: ikon info yang membuka popover (tidak memakan baris). */
    note?: string;
    /** Nama pendek tombol catatan; bila kosong, nama tombol = isi catatan. */
    noteLabel?: string;
    preserveScroll?: boolean;
    className?: string;
};

/**
 * Paginasi satu baris (issue #192, amandemen FOUNDATION §5 20 Oktober 2026):
 * kiri rentang ("1–25 dari 68 aset"), kanan tombol sebelumnya/berikutnya.
 * Di ponsel tombol hanya ikon (44px); di md ke atas ikon + label teks. Baris
 * tidak pernah membungkus (`flex-nowrap`), rentang dipotong (`truncate`) bila
 * sempit. Di ujung daftar tombol menjadi nonaktif (`aria-disabled`), bukan
 * hilang, supaya letak tombol tidak bergeser. Tautan tetap Inertia `Link`
 * dari `prev_url`/`next_url` server; query string tidak diubah di klien.
 */
export function PaginationBar({
    rangeText,
    pageText,
    prevHref,
    nextHref,
    prevLabel,
    nextLabel,
    navLabel,
    note,
    noteLabel,
    preserveScroll = false,
    className,
}: Props) {
    const t = useTranslation();

    return (
        <nav
            aria-label={navLabel ?? t('pagination.label')}
            data-pagination-bar="true"
            className={cn(
                'text-foreground flex min-w-0 flex-nowrap items-center justify-between gap-2 text-[13px]',
                className,
            )}
        >
            <div className="flex min-w-0 flex-1 items-center gap-1">
                <span className="min-w-0 truncate">{rangeText}</span>
                {note !== undefined && (
                    <NotePopover text={note} label={noteLabel ?? note} />
                )}
            </div>
            {pageText !== undefined && (
                <span className="text-foreground/70 hidden shrink-0 md:inline">
                    {pageText}
                </span>
            )}
            <div className="flex shrink-0 items-center gap-1 md:gap-2">
                <PageButton
                    href={prevHref}
                    label={prevLabel}
                    preserveScroll={preserveScroll}
                    icon={<ChevronLeft aria-hidden="true" />}
                    labelFirst={false}
                />
                <PageButton
                    href={nextHref}
                    label={nextLabel}
                    preserveScroll={preserveScroll}
                    icon={<ChevronRight aria-hidden="true" />}
                    labelFirst
                />
            </div>
        </nav>
    );
}

/** Tombol ikon 44px (ponsel) yang memperlihatkan label teks mulai md. */
function PageButton({
    href,
    label,
    preserveScroll,
    icon,
    labelFirst,
}: {
    href: string | null;
    label: string;
    preserveScroll: boolean;
    icon: ReactNode;
    labelFirst: boolean;
}) {
    const size = 'size-11 shrink-0 gap-1 md:size-auto md:h-9 md:px-3';
    const text = <span className="sr-only md:not-sr-only">{label}</span>;
    const content = labelFirst ? (
        <>
            {text}
            {icon}
        </>
    ) : (
        <>
            {icon}
            {text}
        </>
    );

    if (href === null) {
        return (
            <Button
                type="button"
                variant="outline"
                aria-disabled="true"
                aria-label={label}
                className={cn(size, 'aria-disabled:opacity-45')}
                onClick={(event) => event.preventDefault()}
            >
                {content}
            </Button>
        );
    }

    return (
        <Button asChild variant="outline" className={size}>
            <Link
                href={href}
                preserveScroll={preserveScroll}
                aria-label={label}
            >
                {content}
            </Link>
        </Button>
    );
}

/** Ikon info 44px yang membuka catatan; ketuk (ponsel) atau Enter membukanya. */
function NotePopover({ text, label }: { text: string; label: string }) {
    return (
        <Popover>
            <PopoverTrigger asChild>
                <button
                    type="button"
                    aria-label={label}
                    className="text-foreground/70 hover:bg-ink/[0.07] inline-flex size-11 shrink-0 items-center justify-center md:size-8"
                >
                    <Info aria-hidden="true" className="size-4" />
                </button>
            </PopoverTrigger>
            <PopoverContent
                aria-label={text}
                collisionPadding={8}
                className="text-foreground w-64 text-[13px]"
            >
                {text}
            </PopoverContent>
        </Popover>
    );
}
