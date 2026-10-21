import InputError from '@/components/input-error';
import { MoneyInput } from '@/components/money-input';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { Option } from './asset-form-types';

/**
 * Pesan galat satu field: 12px di bawah kotaknya dan `id` yang dirujuk
 * `aria-describedby` kotak field (SCR-C11, varian Galat Validasi). Sengaja
 * tanpa `role="alert"`: pengumuman assertive hanya milik ringkasan galat di
 * atas form (FOUNDATION §9), supaya pesan tidak dibacakan berulang.
 */
export function FieldError({ id, message }: { id: string; message?: string }) {
    return (
        <InputError id={`${id}-error`} message={message} className="text-xs" />
    );
}

export function SelectField({
    id,
    label,
    value,
    options,
    onChange,
    placeholder,
    disabled,
    error,
    hint,
}: {
    id: string;
    label: string;
    value: string;
    options: Option[];
    onChange: (value: string) => void;
    placeholder?: string;
    disabled?: boolean;
    error?: string;
    hint?: string;
}) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            <Select
                value={value || undefined}
                onValueChange={onChange}
                disabled={disabled}
            >
                <SelectTrigger
                    id={id}
                    className="w-full aria-invalid:border-2"
                    aria-invalid={error ? true : undefined}
                    aria-describedby={error ? `${id}-error` : undefined}
                >
                    <SelectValue placeholder={placeholder} />
                </SelectTrigger>
                <SelectContent avoidCollisions>
                    {options.map((option) => (
                        <SelectItem key={option.id} value={option.id}>
                            {option.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            {hint && <p className="text-foreground/70 text-xs">{hint}</p>}
            <FieldError id={id} message={error} />
        </div>
    );
}

export function TextField({
    id,
    label,
    value,
    onChange,
    hint,
    error,
    type = 'text',
    money = false,
    ...rest
}: {
    id: string;
    label: string;
    value: string;
    onChange: (value: string) => void;
    hint?: string;
    error?: string;
    type?: string;
    money?: boolean;
    maxLength?: number;
    max?: string;
    inputMode?: 'text' | 'numeric' | 'decimal';
}) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            {money ? (
                <MoneyInput id={id} value={value} onValueChange={onChange} />
            ) : type === 'date' ? (
                <DateField
                    id={id}
                    value={value}
                    onChange={onChange}
                    max={rest.max}
                    className="aria-invalid:border-2"
                    aria-invalid={error ? true : undefined}
                    aria-describedby={error ? `${id}-error` : undefined}
                />
            ) : (
                <Input
                    id={id}
                    type={type}
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                    className="aria-invalid:border-2"
                    aria-invalid={error ? true : undefined}
                    aria-describedby={error ? `${id}-error` : undefined}
                    {...rest}
                />
            )}
            {hint && <p className="text-foreground/70 text-xs">{hint}</p>}
            <FieldError id={id} message={error} />
        </div>
    );
}
