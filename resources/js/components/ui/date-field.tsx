import { CalendarIcon, ChevronLeft, ChevronRight } from 'lucide-react';
import * as React from 'react';
import { Input } from '@/components/ui/input';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import {
    formatCalendarDate,
    formatDisplayDate,
    isIsoDate,
    parseDisplayDate,
    todayInWib,
} from '@/lib/format';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';

/**
 * Isian tanggal dd/mm/yyyy (polesan #192, G-191): satu-satunya isian tanggal
 * di aplikasi, menggantikan `<input type="date">` yang mengikuti locale
 * peramban. Kolom teks bermasker + kisi kalender sendiri di Popover.
 *
 * Kontrak `onChange`: lengkap dan sah -> 'YYYY-MM-DD'; kosong -> ''; selain
 * itu (belum lengkap atau tidak sah, mis. 31/02/2026) -> TEKS MENTAH apa
 * adanya, supaya isian nullable tidak hilang diam-diam. Server menolaknya
 * lewat `date_format:Y-m-d` dan pesannya tampil di InputError.
 */
type Props = Omit<
    React.ComponentProps<'input'>,
    'value' | 'onChange' | 'type' | 'min' | 'max' | 'defaultValue'
> & {
    value: string;
    onChange: (value: string) => void;
    /** Batas bawah 'YYYY-MM-DD'; bukan ISO sah diabaikan. */
    min?: string;
    /** Batas atas 'YYYY-MM-DD'; bukan ISO sah diabaikan. */
    max?: string;
};

/** Teks tampilan untuk nilai induk: ISO -> dd/mm/yyyy, selain itu apa adanya. */
function toDisplayText(value: string): string {
    return isIsoDate(value) ? formatDisplayDate(value) : value;
}

/** Apakah teks yang sedang diketik sudah mewakili `value` dari induk. */
function textMatchesValue(text: string, value: string): boolean {
    return isIsoDate(value)
        ? parseDisplayDate(text) === value
        : text === value;
}

/**
 * Masker ketikan: hanya angka, '/' otomatis, maksimum 8 digit. Tempelan ISO
 * ('2026-03-17') diubah menjadi '17/03/2026'.
 */
function maskDateInput(raw: string): string {
    const iso = /^\s*(\d{4})-(\d{2})-(\d{2})/.exec(raw);
    const digits = iso
        ? `${iso[3]}${iso[2]}${iso[1]}`
        : raw.replace(/\D/g, '').slice(0, 8);

    if (digits.length <= 2) {
        return digits;
    }

    if (digits.length <= 4) {
        return `${digits.slice(0, 2)}/${digits.slice(2)}`;
    }

    return `${digits.slice(0, 2)}/${digits.slice(2, 4)}/${digits.slice(4)}`;
}

function toUtc(iso: string): Date {
    const [year, month, day] = iso.split('-').map(Number);

    return new Date(Date.UTC(year, month - 1, day));
}

function fromUtc(date: Date): string {
    const year = String(date.getUTCFullYear()).padStart(4, '0');
    const month = String(date.getUTCMonth() + 1).padStart(2, '0');
    const day = String(date.getUTCDate()).padStart(2, '0');

    return `${year}-${month}-${day}`;
}

function addDays(iso: string, days: number): string {
    const date = toUtc(iso);
    date.setUTCDate(date.getUTCDate() + days);

    return fromUtc(date);
}

/** Geser bulan; hari dijepit ke akhir bulan tujuan (31 Mei + 1 bulan = 30 Juni). */
function addMonths(iso: string, months: number): string {
    const date = toUtc(iso);
    const day = date.getUTCDate();
    const target = new Date(
        Date.UTC(date.getUTCFullYear(), date.getUTCMonth() + months, 1),
    );
    const lastDay = new Date(
        Date.UTC(target.getUTCFullYear(), target.getUTCMonth() + 1, 0),
    ).getUTCDate();

    target.setUTCDate(Math.min(day, lastDay));

    return fromUtc(target);
}

/** Indeks hari dalam pekan yang mulai Senin: Senin = 0 ... Minggu = 6. */
function weekdayIndex(iso: string): number {
    return (toUtc(iso).getUTCDay() + 6) % 7;
}

function clamp(iso: string, min?: string, max?: string): string {
    if (min && iso < min) {
        return min;
    }

    if (max && iso > max) {
        return max;
    }

    return iso;
}

const monthTitle = new Intl.DateTimeFormat('id-ID', {
    month: 'long',
    year: 'numeric',
    timeZone: 'UTC',
});

const weekdayShort = new Intl.DateTimeFormat('id-ID', {
    weekday: 'short',
    timeZone: 'UTC',
});

/** Tajuk hari Senin..Minggu dari Senin 5 Oktober 2026 (sembarang pekan Senin-mulai). */
const WEEKDAY_HEADERS = Array.from({ length: 7 }, (_, index) =>
    weekdayShort.format(new Date(Date.UTC(2026, 9, 5 + index))),
);

type CalendarProps = {
    value: string;
    min?: string;
    max?: string;
    onPick: (iso: string) => void;
};

function CalendarGrid({ value, min, max, onPick }: CalendarProps) {
    const t = useTranslation();
    const today = todayInWib();
    const [focused, setFocused] = React.useState(() =>
        clamp(isIsoDate(value) ? value : today, min, max),
    );
    // Fokus DOM hanya dipindah setelah navigasi keyboard atau saat dibuka,
    // bukan saat tombol bulan sebelum/berikut ditekan.
    const moveFocus = React.useRef(true);
    const gridRef = React.useRef<HTMLDivElement>(null);

    React.useEffect(() => {
        if (!moveFocus.current) {
            return;
        }

        gridRef.current
            ?.querySelector<HTMLButtonElement>(`[data-iso="${focused}"]`)
            ?.focus();
    }, [focused]);

    const first = `${focused.slice(0, 8)}01`;
    const lastDay = new Date(
        Date.UTC(
            toUtc(focused).getUTCFullYear(),
            toUtc(focused).getUTCMonth() + 1,
            0,
        ),
    ).getUTCDate();
    const lead = weekdayIndex(first);
    const cells: (string | null)[] = [
        ...Array.from({ length: lead }, () => null),
        ...Array.from(
            { length: lastDay },
            (_, index) => `${focused.slice(0, 8)}${String(index + 1).padStart(2, '0')}`,
        ),
    ];

    while (cells.length % 7 !== 0) {
        cells.push(null);
    }

    const rows = Array.from({ length: cells.length / 7 }, (_, index) =>
        cells.slice(index * 7, index * 7 + 7),
    );

    const previousMonthLast = addDays(first, -1);
    const nextMonthFirst = addDays(`${focused.slice(0, 8)}${String(lastDay).padStart(2, '0')}`, 1);
    const canGoPrevious = !min || previousMonthLast >= min;
    const canGoNext = !max || nextMonthFirst <= max;

    const goTo = (iso: string, shiftFocus: boolean) => {
        moveFocus.current = shiftFocus;
        setFocused(clamp(iso, min, max));
    };

    const onKeyDown = (event: React.KeyboardEvent<HTMLDivElement>) => {
        const offset = weekdayIndex(focused);
        let target: string | null = null;

        switch (event.key) {
            case 'ArrowLeft':
                target = addDays(focused, -1);
                break;
            case 'ArrowRight':
                target = addDays(focused, 1);
                break;
            case 'ArrowUp':
                target = addDays(focused, -7);
                break;
            case 'ArrowDown':
                target = addDays(focused, 7);
                break;
            case 'PageUp':
                target = addMonths(focused, -1);
                break;
            case 'PageDown':
                target = addMonths(focused, 1);
                break;
            case 'Home':
                target = addDays(focused, -offset);
                break;
            case 'End':
                target = addDays(focused, 6 - offset);
                break;
            default:
                return;
        }

        event.preventDefault();
        goTo(target, true);
    };

    return (
        <div className="grid gap-2">
            <div className="flex items-center justify-between gap-2">
                <button
                    type="button"
                    aria-label={t('component.date_field.previous_month')}
                    disabled={!canGoPrevious}
                    onClick={() => goTo(addMonths(focused, -1), false)}
                    className="border-divider flex min-h-11 min-w-11 items-center justify-center border disabled:opacity-45"
                >
                    <ChevronLeft className="size-4" aria-hidden="true" />
                </button>
                <p className="text-sm font-bold" aria-live="polite">
                    {monthTitle.format(toUtc(focused))}
                </p>
                <button
                    type="button"
                    aria-label={t('component.date_field.next_month')}
                    disabled={!canGoNext}
                    onClick={() => goTo(addMonths(focused, 1), false)}
                    className="border-divider flex min-h-11 min-w-11 items-center justify-center border disabled:opacity-45"
                >
                    <ChevronRight className="size-4" aria-hidden="true" />
                </button>
            </div>

            <div
                ref={gridRef}
                role="grid"
                aria-label={monthTitle.format(toUtc(focused))}
                onKeyDown={onKeyDown}
                className="grid gap-1"
            >
                <div role="row" className="grid grid-cols-7 gap-1">
                    {WEEKDAY_HEADERS.map((name) => (
                        <span
                            key={name}
                            role="columnheader"
                            className="text-muted-foreground text-center text-xs"
                        >
                            {name}
                        </span>
                    ))}
                </div>
                {rows.map((row, rowIndex) => (
                    <div
                        key={rowIndex}
                        role="row"
                        className="grid grid-cols-7 gap-1"
                    >
                        {row.map((iso, cellIndex) => {
                            if (iso === null) {
                                return (
                                    <span
                                        key={`blank-${cellIndex}`}
                                        role="gridcell"
                                        aria-hidden="true"
                                    />
                                );
                            }

                            const outOfRange =
                                (min !== undefined && iso < min) ||
                                (max !== undefined && iso > max);
                            const selected = iso === value;

                            return (
                                <button
                                    key={iso}
                                    type="button"
                                    role="gridcell"
                                    data-iso={iso}
                                    aria-label={formatCalendarDate(iso)}
                                    aria-selected={selected}
                                    aria-current={
                                        iso === today ? 'date' : undefined
                                    }
                                    disabled={outOfRange}
                                    tabIndex={iso === focused ? 0 : -1}
                                    onClick={() => onPick(iso)}
                                    className={cn(
                                        'flex min-h-11 items-center justify-center text-sm disabled:opacity-35',
                                        selected
                                            ? 'bg-primary text-primary-foreground font-bold'
                                            : 'hover:bg-surface',
                                        iso === today &&
                                            !selected &&
                                            'border-ink border',
                                    )}
                                >
                                    {Number(iso.slice(8))}
                                </button>
                            );
                        })}
                    </div>
                ))}
            </div>
        </div>
    );
}

function DateField({
    value,
    onChange,
    min,
    max,
    className,
    disabled,
    placeholder,
    ...inputProps
}: Props) {
    const t = useTranslation();
    const [text, setText] = React.useState(() => toDisplayText(value));
    const [previousValue, setPreviousValue] = React.useState(value);
    const [open, setOpen] = React.useState(false);

    // Induk mengganti nilai (mis. Reset filter): ikuti, kecuali ketikan
    // sekarang sudah mewakilinya.
    if (value !== previousValue) {
        setPreviousValue(value);

        if (!textMatchesValue(text, value)) {
            setText(toDisplayText(value));
        }
    }

    const safeMin = isIsoDate(min) ? min : undefined;
    const safeMax = isIsoDate(max) ? max : undefined;

    const emitFor = (nextText: string) => {
        if (nextText === '') {
            onChange('');

            return;
        }

        onChange(parseDisplayDate(nextText) ?? nextText);
    };

    return (
        <div className="flex items-stretch gap-1.5">
            <Input
                {...inputProps}
                type="text"
                inputMode="numeric"
                autoComplete="off"
                placeholder={
                    placeholder ?? t('component.date_field.placeholder')
                }
                disabled={disabled}
                value={text}
                onChange={(event) => {
                    const next = maskDateInput(event.target.value);

                    setText(next);
                    emitFor(next);
                }}
                className={cn(className, 'min-w-0 flex-1')}
            />
            <Popover open={open} onOpenChange={setOpen}>
                <PopoverTrigger asChild>
                    <button
                        type="button"
                        disabled={disabled}
                        aria-haspopup="dialog"
                        aria-expanded={open}
                        aria-label={t('component.date_field.open_calendar')}
                        className="border-divider bg-surface flex min-h-11 min-w-11 shrink-0 items-center justify-center border"
                    >
                        <CalendarIcon className="size-4" aria-hidden="true" />
                    </button>
                </PopoverTrigger>
                <PopoverContent
                    aria-label={t('component.date_field.calendar_label')}
                    className="w-72 p-2"
                    onOpenAutoFocus={(event) => event.preventDefault()}
                >
                    <CalendarGrid
                        value={value}
                        min={safeMin}
                        max={safeMax}
                        onPick={(iso) => {
                            setText(formatDisplayDate(iso));
                            onChange(iso);
                            setOpen(false);
                        }}
                    />
                </PopoverContent>
            </Popover>
        </div>
    );
}

export { DateField };
