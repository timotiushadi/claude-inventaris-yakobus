import { useState } from 'react';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';

type Props = {
    name: string;
    label: string;
    defaultChecked: boolean;
    disabled?: boolean;
};

/**
 * Kotak centang yang selalu mengirim nilai (`1`/`0`) lewat input
 * tersembunyi -- kotak centang HTML biasa tidak terkirim sama sekali saat
 * tidak dicentang, padahal penanda status wajib dinyatakan (BR-164).
 * Kotak yang dinonaktifkan tidak mengirim apa pun.
 */
export function BooleanField({ name, label, defaultChecked, disabled }: Props) {
    const [checked, setChecked] = useState(defaultChecked);
    const id = `field-${name}`;

    return (
        <div className="flex items-center gap-2">
            {!disabled && (
                <input type="hidden" name={name} value={checked ? '1' : '0'} />
            )}
            <Checkbox
                id={id}
                checked={checked}
                disabled={disabled}
                onCheckedChange={(value) => setChecked(value === true)}
            />
            <Label htmlFor={id} className="text-[13px] font-normal">
                {label}
            </Label>
        </div>
    );
}
