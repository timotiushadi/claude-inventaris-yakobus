import { useId } from 'react';
import {
    fieldClass,
    invalidClass,
} from '@/components/assets/child-items/form-parts';
import InputError from '@/components/input-error';
import { MoneyInput } from '@/components/money-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';
import type { PoFormRow } from './types';

type Props = {
    rows: PoFormRow[];
    /** Galat server per kunci (`items.0.unit_price`, ...). */
    errors: Partial<Record<string, string>>;
    onChange: (index: number, patch: Partial<PoFormRow>) => void;
    onRemove: (index: number) => void;
};

/**
 * Baris aset form PO (SCR-G04/G05): SATU set DOM untuk semua lebar (bukan tabel + kartu yang disembunyikan CSS,
 * DA-9). Tiap baris: identitas aset (dari server), petunjuk terhalang, harga satuan, jumlah, catatan, dan Hapus.
 * Harga adalah string mentah (`MoneyInput`); TIDAK ada total di form (Q4): total hanya dihitung server dan tampil di
 * Detail PO.
 */
export function PoItemRows({ rows, errors, onChange, onRemove }: Props) {
    const t = useTranslation();
    const uid = useId();

    return (
        <ul className="grid gap-3">
            {rows.map((row, index) => {
                const rowId = `${uid}-${row.asset_id}`;
                const blockedId = `${rowId}-blocked`;
                const priceError = errors[`items.${index}.unit_price`];
                const quantityError = errors[`items.${index}.quantity`];
                const noteError = errors[`items.${index}.note`];

                return (
                    <li
                        key={row.asset_id}
                        data-testid="po-item-row"
                        className="border-divider grid gap-3 border p-3"
                    >
                        <div className="flex items-start justify-between gap-3">
                            <div className="grid min-w-0 gap-0.5">
                                <p className="font-mono text-xs break-all">
                                    {row.asset_number}
                                </p>
                                <p className="text-foreground text-sm font-bold">
                                    {row.name}
                                </p>
                                <p className="text-foreground/70 text-xs">
                                    {row.room}
                                </p>
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                className="min-h-11 shrink-0"
                                aria-label={t(
                                    'purchase_order.form.remove_label',
                                    {
                                        number: row.asset_number,
                                    },
                                )}
                                onClick={() => onRemove(index)}
                            >
                                {t('purchase_order.form.remove')}
                            </Button>
                        </div>

                        {row.blocked_reason !== null && (
                            <p
                                id={blockedId}
                                role="note"
                                className="border-warning-600 bg-warning-200 text-warning-800 dark:border-warning-500 dark:bg-warning-900 dark:text-warning-200 border-y-2 px-3 py-2 text-[13px]"
                            >
                                {row.blocked_reason}
                            </p>
                        )}

                        <div className="grid items-start gap-3 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                            <div className="grid gap-2">
                                <Label htmlFor={`${rowId}-price`}>
                                    {t('purchase_order.form.unit_price')}
                                </Label>
                                <MoneyInput
                                    id={`${rowId}-price`}
                                    value={row.unit_price}
                                    onValueChange={(raw) =>
                                        onChange(index, { unit_price: raw })
                                    }
                                    aria-invalid={priceError ? true : undefined}
                                    aria-describedby={
                                        [
                                            priceError
                                                ? `${rowId}-price-error`
                                                : null,
                                            row.blocked_reason !== null
                                                ? blockedId
                                                : null,
                                        ]
                                            .filter(Boolean)
                                            .join(' ') || undefined
                                    }
                                    className={cn(
                                        'min-h-11',
                                        priceError && invalidClass,
                                    )}
                                />
                                <InputError
                                    id={`${rowId}-price-error`}
                                    className="text-xs"
                                    message={priceError}
                                />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor={`${rowId}-quantity`}>
                                    {t('purchase_order.form.quantity')}
                                </Label>
                                <input
                                    id={`${rowId}-quantity`}
                                    type="number"
                                    inputMode="numeric"
                                    min={1}
                                    max={9999}
                                    value={row.quantity}
                                    onChange={(event) =>
                                        onChange(index, {
                                            quantity: event.target.value,
                                        })
                                    }
                                    aria-invalid={
                                        quantityError ? true : undefined
                                    }
                                    aria-describedby={
                                        quantityError
                                            ? `${rowId}-quantity-error`
                                            : undefined
                                    }
                                    className={cn(
                                        fieldClass,
                                        quantityError && invalidClass,
                                    )}
                                />
                                <InputError
                                    id={`${rowId}-quantity-error`}
                                    className="text-xs"
                                    message={quantityError}
                                />
                            </div>
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor={`${rowId}-note`}>
                                {t('purchase_order.form.row_note')}
                            </Label>
                            <input
                                id={`${rowId}-note`}
                                type="text"
                                value={row.note}
                                onChange={(event) =>
                                    onChange(index, {
                                        note: event.target.value,
                                    })
                                }
                                aria-invalid={noteError ? true : undefined}
                                aria-describedby={
                                    noteError
                                        ? `${rowId}-note-error`
                                        : undefined
                                }
                                className={cn(
                                    fieldClass,
                                    noteError && invalidClass,
                                )}
                            />
                            <InputError
                                id={`${rowId}-note-error`}
                                className="text-xs"
                                message={noteError}
                            />
                        </div>
                    </li>
                );
            })}
        </ul>
    );
}
