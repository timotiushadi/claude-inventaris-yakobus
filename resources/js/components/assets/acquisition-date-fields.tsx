import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { useTranslation } from '@/lib/translations';

export function AcquisitionDateFields({
    day,
    month,
    year,
    onDayChange,
    onMonthChange,
    onYearChange,
    error,
}: {
    day: string;
    month: string;
    year: string;
    onDayChange: (value: string) => void;
    onMonthChange: (value: string) => void;
    onYearChange: (value: string) => void;
    error?: string;
}) {
    const t = useTranslation();

    return (
        <fieldset className="grid gap-2">
            <legend className="text-sm font-medium">
                {t('asset_create.fields.acquired_date')}
            </legend>
            <div className="flex gap-2">
                <Input
                    aria-label={t('asset_create.placeholders.day')}
                    placeholder={t('asset_create.placeholders.day')}
                    inputMode="numeric"
                    className="w-20"
                    value={day}
                    onChange={(event) => onDayChange(event.target.value)}
                />
                <Input
                    aria-label={t('asset_create.placeholders.month')}
                    placeholder={t('asset_create.placeholders.month')}
                    inputMode="numeric"
                    className="w-20"
                    value={month}
                    onChange={(event) => onMonthChange(event.target.value)}
                />
                <Input
                    aria-label={t('asset_create.placeholders.year')}
                    placeholder={t('asset_create.placeholders.year')}
                    inputMode="numeric"
                    className="w-28"
                    value={year}
                    onChange={(event) => onYearChange(event.target.value)}
                />
            </div>
            <p className="text-foreground/70 text-xs">
                {t('asset_create.fields.acquired_date_hint')}
            </p>
            <InputError message={error} />
        </fieldset>
    );
}
