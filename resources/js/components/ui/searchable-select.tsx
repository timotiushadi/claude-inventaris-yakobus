import { Check, ChevronDown, Search } from 'lucide-react';
import { useEffect, useId, useMemo, useRef, useState } from 'react';
import type { KeyboardEvent } from 'react';

import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { cn } from '@/lib/utils';

export type SearchableSelectOption = {
    value: string;
    label: string;
    /** Teks tambahan yang ikut dicari (mis. kode); label selalu ikut dicari. */
    searchText?: string;
};

export type SearchableSelectTexts = {
    /** Placeholder dan label aksesibel kotak cari. */
    searchPlaceholder: string;
    /** Baris pertama yang mengosongkan pilihan. */
    allOption: string;
    /** Pesan bila pencarian tidak menemukan apa pun. */
    empty: string;
    /** Rincian di bawah pesan kosong, mis. "0 ruangan". */
    emptyDetail: string;
    /** Baris rincian bawah tanpa pencarian; menerima jumlah opsi. */
    hint: (count: number) => string;
    /** Baris rincian bawah saat mencari; menerima jumlah hasil. */
    results: (count: number) => string;
    /** Label tombol bila ada pilihan, mis. "Ruangan: 010-01"; menerima label opsi. */
    selected: (optionLabel: string) => string;
};

/** Huruf kecil dan tanpa tanda diakritik, supaya "é" dan "e" dianggap sama. */
function normalize(text: string): string {
    return text
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase();
}

type Props = {
    id?: string;
    /** Nama filter: teks tombol tanpa pilihan dan nama aksesibel panel. */
    label: string;
    /** Nilai terpilih; string kosong berarti tanpa pilihan. */
    value: string;
    options: SearchableSelectOption[];
    onChange: (value: string) => void;
    texts: SearchableSelectTexts;
    className?: string;
    /** Penanda galat isian (aria-invalid) dan garis tepi tebal pada tombol. */
    invalid?: boolean;
    /** Id elemen pesan galat; dihubungkan ke tombol lewat aria-describedby. */
    describedBy?: string;
};

/**
 * Pilihan tunggal dengan pencarian di dalam Popover (FOUNDATION §6: filter
 * berjumlah besar memakai pencarian). Pencarian disaring di klien menurut
 * label dan `searchText`, tak peka huruf besar/kecil maupun aksen; ketikan
 * dipecah per kata dan semua kata harus cocok. Pola combobox/listbox:
 * fokus tetap di kotak cari, sorotan dilaporkan lewat `aria-activedescendant`.
 * Semua teks datang dari pemanggil (ADR-0010); komponen ini tidak menulis
 * teks antarmuka sendiri.
 */
export function SearchableSelect({
    id,
    label,
    value,
    options,
    onChange,
    texts,
    className,
    invalid,
    describedBy,
}: Props) {
    const listId = useId();
    const optionId = (index: number) => `${listId}-option-${index}`;
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [active, setActive] = useState(0);
    const searchRef = useRef<HTMLInputElement>(null);
    const triggerRef = useRef<HTMLButtonElement>(null);
    // Gulir hanya untuk perpindahan lewat keyboard, bukan saat mouse melintas.
    const scrollToActive = useRef(false);

    const searching = query.trim() !== '';

    const filtered = useMemo(() => {
        const words = normalize(query).split(/\s+/).filter(Boolean);

        if (words.length === 0) {
            return options;
        }

        return options.filter((option) => {
            const haystack = normalize(
                `${option.label} ${option.searchText ?? ''}`,
            );

            return words.every((word) => haystack.includes(word));
        });
    }, [options, query]);

    // Baris "Semua ..." hanya ada tanpa pencarian.
    const rows = useMemo<SearchableSelectOption[]>(
        () =>
            searching
                ? filtered
                : [{ value: '', label: texts.allOption }, ...filtered],
        [searching, filtered, texts.allOption],
    );

    const selected = options.find((option) => option.value === value);

    const openPanel = () => {
        scrollToActive.current = true;
        setQuery('');
        setActive(
            Math.max(
                0,
                [{ value: '' }, ...options].findIndex(
                    (option) => option.value === value,
                ),
            ),
        );
        setOpen(true);
    };

    const onOpenChange = (next: boolean) => {
        if (next) {
            openPanel();
        } else {
            setOpen(false);
        }
    };

    useEffect(() => {
        if (open && scrollToActive.current) {
            scrollToActive.current = false;
            document
                .getElementById(optionId(active))
                ?.scrollIntoView?.({ block: 'nearest' });
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, active]);

    const choose = (next: string) => {
        setOpen(false);
        onChange(next);
        triggerRef.current?.focus();
    };

    const onTriggerKeyDown = (event: KeyboardEvent<HTMLButtonElement>) => {
        if (event.key === 'ArrowDown' && !open) {
            event.preventDefault();
            openPanel();
        }
    };

    // Panel ada di portal ujung body: tanpa ini Tab melompat ke ujung halaman.
    const onContentKeyDown = (event: KeyboardEvent<HTMLElement>) => {
        if (event.key === 'Tab') {
            event.preventDefault();
            setOpen(false);
            triggerRef.current?.focus();
        }
    };

    const onSearchKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
        const last = rows.length - 1;

        if (['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) {
            scrollToActive.current = true;
        }

        if (event.key === 'ArrowDown') {
            event.preventDefault();
            setActive((current) => Math.min(current + 1, last));
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            setActive((current) => Math.max(current - 1, 0));
        } else if (event.key === 'Home') {
            event.preventDefault();
            setActive(0);
        } else if (event.key === 'End') {
            event.preventDefault();
            setActive(Math.max(last, 0));
        } else if (event.key === 'Enter') {
            event.preventDefault();

            if (rows[active]) {
                choose(rows[active].value);
            }
        }
    };

    return (
        <Popover open={open} onOpenChange={onOpenChange}>
            <PopoverTrigger asChild>
                <button
                    ref={triggerRef}
                    id={id}
                    type="button"
                    onKeyDown={onTriggerKeyDown}
                    aria-invalid={invalid ? true : undefined}
                    aria-describedby={describedBy}
                    className={cn(
                        'bg-surface border-divider hover:bg-ink/[0.07] flex h-11 w-full items-center justify-between gap-2 border px-3 text-left text-[13px] md:h-9',
                        invalid && 'border-destructive border-2',
                        className,
                    )}
                >
                    <span className="truncate">
                        {selected ? texts.selected(selected.label) : label}
                    </span>
                    <ChevronDown
                        aria-hidden="true"
                        className="size-4 shrink-0"
                    />
                </button>
            </PopoverTrigger>
            <PopoverContent
                aria-label={label}
                className="w-[min(340px,calc(100vw-2rem))]"
                onKeyDown={onContentKeyDown}
                onOpenAutoFocus={(event) => {
                    event.preventDefault();
                    searchRef.current?.focus();
                }}
            >
                <div className="border-divider flex items-center gap-2 border-b px-3">
                    <Search aria-hidden="true" className="size-4 shrink-0" />
                    <input
                        ref={searchRef}
                        type="text"
                        role="combobox"
                        aria-expanded={open}
                        aria-controls={listId}
                        aria-autocomplete="list"
                        aria-activedescendant={
                            rows[active] ? optionId(active) : undefined
                        }
                        aria-label={texts.searchPlaceholder}
                        placeholder={texts.searchPlaceholder}
                        value={query}
                        onChange={(event) => {
                            scrollToActive.current = true;
                            setQuery(event.target.value);
                            setActive(0);
                        }}
                        onKeyDown={onSearchKeyDown}
                        className="placeholder:text-muted-foreground h-11 min-w-0 flex-1 bg-transparent text-[13px] md:h-10"
                    />
                </div>
                <div
                    id={listId}
                    role="listbox"
                    aria-label={label}
                    // Panel dirender di portal, di luar pohon DOM dialog modal;
                    // penguncian gulir dialog (react-remove-scroll) memblokir
                    // wheel di luar kontennya. Hentikan perambatan agar daftar
                    // tetap bisa digulir dengan roda mouse (issue #194).
                    onWheel={(event) => event.stopPropagation()}
                    className="max-h-64 overflow-y-auto"
                >
                    {rows.map((row, index) => {
                        const isSelected = row.value === value;

                        return (
                            <div
                                key={row.value === '' ? '__all' : row.value}
                                id={optionId(index)}
                                role="option"
                                aria-selected={isSelected}
                                onMouseMove={() => {
                                    scrollToActive.current = false;
                                    setActive(index);
                                }}
                                onClick={() => choose(row.value)}
                                className={cn(
                                    'flex min-h-11 cursor-pointer items-center justify-between gap-2 px-3 py-2 text-[13px] md:min-h-8 md:py-1.5',
                                    isSelected && 'bg-surface font-bold',
                                    index === active &&
                                        'bg-ink/[0.07] outline-primary outline-2 -outline-offset-2',
                                )}
                            >
                                <span>{row.label}</span>
                                {isSelected && (
                                    <Check
                                        aria-hidden="true"
                                        className="size-4 shrink-0"
                                    />
                                )}
                            </div>
                        );
                    })}
                    {rows.length === 0 && (
                        <div className="px-3 py-4 text-[13px]">
                            <p className="font-bold">{texts.empty}</p>
                        </div>
                    )}
                </div>
                <p
                    role="status"
                    className="text-muted-foreground border-divider border-t px-3 py-2 text-[11px]"
                >
                    {rows.length === 0
                        ? texts.emptyDetail
                        : searching
                          ? texts.results(filtered.length)
                          : texts.hint(options.length)}
                </p>
            </PopoverContent>
        </Popover>
    );
}
