import { FieldError } from './asset-form-fields';
import { Input } from '@/components/ui/input';
import { useTranslation } from '@/lib/translations';

export function AcquisitionDateFields({
    id = 'acquisition-date',
    day,
    month,
    year,
    onDayChange,
    onMonthChange,
    onYearChange,
    error,
    label,
    hint,
}: {
    /** Dasar id: kotak diberi `{id}-day|month|year`, pesan galat `{id}-error`. */
    id?: string;
    day: string;
    month: string;
    year: string;
    onDayChange: (value: string) => void;
    onMonthChange: (value: string) => void;
    onYearChange: (value: string) => void;
    error?: string;
    /** Menimpa legenda bawaan (Edit Aset memakai kata sendiri). */
    label?: string;
    /** Menimpa keterangan bawaan. */
    hint?: string;
}) {
    const t = useTranslation();
    const invalid = error ? true : undefined;
    const describedBy = error ? `${id}-error` : undefined;

    return (
        <fieldset className="grid gap-2">
            <legend className="text-sm font-medium">
                {label ?? t('asset_create.fields.acquired_date')}
            </legend>
            <div className="flex gap-2">
                <Input
                    id={`${id}-day`}
                    aria-label={t('asset_create.placeholders.day')}
                    aria-invalid={invalid}
                    aria-describedby={describedBy}
                    placeholder={t('asset_create.placeholders.day')}
                    inputMode="numeric"
                    className="w-20 aria-invalid:border-2"
                    value={day}
                    onChange={(event) => onDayChange(event.target.value)}
                />
                <Input
                    id={`${id}-month`}
                    aria-label={t('asset_create.placeholders.month')}
                    aria-invalid={invalid}
                    aria-describedby={describedBy}
                    placeholder={t('asset_create.placeholders.month')}
                    inputMode="numeric"
                    className="w-20 aria-invalid:border-2"
                    value={month}
                    onChange={(event) => onMonthChange(event.target.value)}
                />
                <Input
                    id={`${id}-year`}
                    aria-label={t('asset_create.placeholders.year')}
                    aria-invalid={invalid}
                    aria-describedby={describedBy}
                    placeholder={t('asset_create.placeholders.year')}
                    inputMode="numeric"
                    className="w-28 aria-invalid:border-2"
                    value={year}
                    onChange={(event) => onYearChange(event.target.value)}
                />
            </div>
            <p className="text-foreground/70 text-xs">
                {hint ?? t('asset_create.fields.acquired_date_hint')}
            </p>
            <FieldError id={id} message={error} />
        </fieldset>
    );
}
