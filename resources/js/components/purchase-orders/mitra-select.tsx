import { useId } from 'react';
import {
    fieldClass,
    invalidClass,
} from '@/components/assets/child-items/form-parts';
import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';
import type { MitraOption } from './types';

type Props = {
    value: string;
    options: MitraOption[];
    onChange: (value: string) => void;
    error?: string;
};

/**
 * Pilihan Mitra (Vendor) form PO. Daftar dari server (`Partner::eligibleForPurchaseOrder()`, satu aturan dengan
 * penulis Draft); pada Ubah, Mitra terpasang yang tak layak lagi tetap ada di daftar dengan penanda, supaya nilai
 * terpasang tidak hilang diam-diam (pola Peminjam, G-168) dan server yang memutuskan saat simpan.
 */
export function MitraSelect({ value, options, onChange, error }: Props) {
    const t = useTranslation();
    const id = useId();
    const errorId = `${id}-error`;

    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{t('purchase_order.form.mitra')}</Label>
            <select
                id={id}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                aria-invalid={error ? true : undefined}
                aria-describedby={error ? errorId : undefined}
                className={cn(fieldClass, error && invalidClass)}
            >
                <option value="">
                    {t('purchase_order.form.mitra_placeholder')}
                </option>
                {options.map((option) => {
                    const label = option.work_category
                        ? `${option.name} · ${option.work_category}`
                        : option.name;

                    return (
                        <option key={option.id} value={option.id}>
                            {option.is_eligible
                                ? label
                                : t('purchase_order.form.mitra_ineligible', {
                                      name: label,
                                  })}
                        </option>
                    );
                })}
            </select>
            {options.length === 0 && (
                <p className="text-foreground/70 text-xs">
                    {t('purchase_order.form.mitra_empty')}
                </p>
            )}
            <InputError id={errorId} className="text-xs" message={error} />
        </div>
    );
}
