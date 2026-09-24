import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

/** Nilai pilihan "ikuti induk" -- dikirim sebagai isian kosong. */
export const INHERIT = '__inherit';

export type ChoiceOption = { value: string; label: string };

type Props = {
    name: string;
    label: string;
    value: string;
    onChange: (value: string) => void;
    options: ChoiceOption[];
    placeholder?: string;
    error?: string;
    hint?: string;
};

/**
 * Daftar pilihan tertutup untuk form master (Satuan Hitung, Kelompok Pajak,
 * saklar tiga keadaan Sub-kategori). Nilainya dikirim lewat input
 * tersembunyi supaya `Form` Inertia membacanya seperti isian biasa; pilihan
 * {@link INHERIT} dikirim kosong, yang di server berarti "ikuti Kategori
 * Induk" (BR-174).
 */
export function ChoiceField({
    name,
    label,
    value,
    onChange,
    options,
    placeholder,
    error,
    hint,
}: Props) {
    const id = `field-${name}`;

    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            <input
                type="hidden"
                name={name}
                value={value === INHERIT ? '' : value}
            />
            <Select value={value || undefined} onValueChange={onChange}>
                <SelectTrigger id={id} className="w-full">
                    <SelectValue placeholder={placeholder} />
                </SelectTrigger>
                <SelectContent>
                    {options.map((option) => (
                        <SelectItem key={option.value} value={option.value}>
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
