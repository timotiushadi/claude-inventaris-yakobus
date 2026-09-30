import InputError from '@/components/input-error';
import { MoneyInput } from '@/components/money-input';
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
                <SelectTrigger id={id} className="w-full">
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
            <InputError message={error} />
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
            ) : (
                <Input
                    id={id}
                    type={type}
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                    {...rest}
                />
            )}
            {hint && <p className="text-foreground/70 text-xs">{hint}</p>}
            <InputError message={error} />
        </div>
    );
}
