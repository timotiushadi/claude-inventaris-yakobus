import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { formatDisplayDate, isIsoDate } from '@/lib/format';
import { useTranslation } from '@/lib/translations';
import { SelectField, TextField } from './asset-form-fields';
import type { CustomField } from './asset-form-types';

export function CustomFieldInput({
    field,
    value,
    onChange,
    error,
}: {
    field: CustomField;
    value: string;
    onChange: (value: string) => void;
    error?: string;
}) {
    const t = useTranslation();
    const id = `custom-field-${field.id}`;
    const label = field.is_required ? `${field.name} *` : field.name;

    if (field.data_type === 'boolean') {
        return (
            <SelectField
                id={id}
                label={label}
                value={value}
                placeholder={t('asset_create.placeholders.choose')}
                options={[
                    { id: '1', label: t('asset_create.fields.yes') },
                    { id: '0', label: t('asset_create.fields.no') },
                ]}
                onChange={onChange}
                error={error}
            />
        );
    }

    if (field.data_type === 'choice') {
        return (
            <SelectField
                id={id}
                label={label}
                value={value}
                placeholder={t('asset_create.placeholders.choose')}
                options={field.options.map((option) => ({
                    id: option,
                    label: option,
                }))}
                onChange={onChange}
                error={error}
            />
        );
    }

    return (
        <TextField
            id={id}
            label={label}
            value={value}
            type={field.data_type === 'date' ? 'date' : 'text'}
            inputMode={field.data_type === 'number' ? 'decimal' : 'text'}
            maxLength={255}
            onChange={onChange}
            error={error}
        />
    );
}

/**
 * Isian Custom Field satu unit di tabel Input Massal. Kosong berarti ikut
 * nilai umum (ditampilkan sebagai petunjuk), terisi berarti menimpa (G-17).
 */
export function UnitCustomFieldInput({
    id,
    field,
    label,
    value,
    shared,
    onChange,
}: {
    /** Sasaran tautan ringkasan galat wizard. */
    id?: string;
    field: CustomField;
    label: string;
    value: string;
    shared: string;
    onChange: (value: string) => void;
}) {
    const t = useTranslation();

    if (field.data_type === 'boolean' || field.data_type === 'choice') {
        const options =
            field.data_type === 'boolean'
                ? [
                      { id: '1', label: t('asset_create.fields.yes') },
                      { id: '0', label: t('asset_create.fields.no') },
                  ]
                : field.options.map((option) => ({
                      id: option,
                      label: option,
                  }));
        const sharedLabel = options.find(
            (option) => option.id === shared,
        )?.label;

        return (
            <select
                id={id}
                aria-label={label}
                className="border-input bg-background h-9 w-full min-w-32 rounded-md border px-2 text-sm"
                value={value}
                onChange={(event) => onChange(event.target.value)}
            >
                <option value="">
                    {sharedLabel
                        ? t('asset_create.bulk.same_value', {
                              value: sharedLabel,
                          })
                        : t('asset_create.bulk.same_general')}
                </option>
                {options.map((option) => (
                    <option key={option.id} value={option.id}>
                        {option.label}
                    </option>
                ))}
            </select>
        );
    }

    const placeholder =
        shared !== ''
            ? t('asset_create.bulk.same_value', { value: shared })
            : t('asset_create.bulk.same_general');

    if (field.data_type === 'date') {
        const datePlaceholder =
            shared !== ''
                ? t('asset_create.bulk.same_value', {
                      value: isIsoDate(shared)
                          ? formatDisplayDate(shared)
                          : shared,
                  })
                : t('asset_create.bulk.same_general');

        return (
            <DateField
                id={id}
                aria-label={label}
                className="min-w-32"
                placeholder={datePlaceholder}
                value={value}
                onChange={onChange}
            />
        );
    }

    return (
        <Input
            id={id}
            aria-label={label}
            className="min-w-32"
            type="text"
            inputMode={field.data_type === 'number' ? 'decimal' : 'text'}
            maxLength={255}
            placeholder={placeholder}
            value={value}
            onChange={(event) => onChange(event.target.value)}
        />
    );
}
