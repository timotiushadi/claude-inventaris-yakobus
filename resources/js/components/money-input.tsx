import { useLayoutEffect, useRef } from 'react';
import type { ComponentProps } from 'react';
import { Input } from '@/components/ui/input';
import { formatMoneyInput, parseMoneyInput } from '@/lib/money';

type Props = Omit<
    ComponentProps<typeof Input>,
    'value' | 'onChange' | 'type' | 'inputMode'
> & {
    /** Nilai mentah: "1500000" atau "1500000.5" (titik = desimal). */
    value: string;
    onValueChange: (raw: string) => void;
};

/**
 * Kolom uang Rupiah dengan titik ribuan saat mengetik ("7.119.000"; koma
 * untuk desimal). State pemanggil tetap nilai mentah tanpa titik ribuan,
 * jadi perhitungan dan kiriman ke server tidak berubah. Kursor dijaga di
 * angka yang sama supaya menyunting di tengah angka tidak melompat.
 */
export function MoneyInput({ value, onValueChange, ...rest }: Props) {
    const ref = useRef<HTMLInputElement>(null);
    const caret = useRef<number | null>(null);
    const display = formatMoneyInput(value);

    useLayoutEffect(() => {
        if (caret.current === null || !ref.current) {
            return;
        }

        // Cari posisi sesudah `caret` angka/koma yang sama pada teks baru.
        let seen = 0;
        let position = 0;

        while (position < display.length && seen < caret.current) {
            if (display[position] !== '.') {
                seen += 1;
            }

            position += 1;
        }

        ref.current.setSelectionRange(position, position);
        caret.current = null;
    });

    return (
        <Input
            {...rest}
            ref={ref}
            type="text"
            inputMode="decimal"
            autoComplete="off"
            value={display}
            onChange={(event) => {
                const typed = event.target.value;
                const before = typed.slice(
                    0,
                    event.target.selectionStart ?? typed.length,
                );
                caret.current = before.replace(/[^\d,]/g, '').length;
                onValueChange(parseMoneyInput(typed));
            }}
        />
    );
}
