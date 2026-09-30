import { Lock } from 'lucide-react';
import { formatRupiah } from '@/lib/format';
import { useTranslation } from '@/lib/translations';

export type ReadonlyValues = {
    purchase_price: string | null;
    other_costs: string | null;
    acquisition_value: string | null;
    useful_life_years: number | null;
    tax_group: string | null;
    book_value_accounting: string | null;
    book_value_tax: string | null;
};

/**
 * Nilai aset baca-saja di Edit Aset (SCR-C11, G-23): panel penegas
 * (`bg-surface`) berisi keterangan bergembok dan tujuh baris label/nilai,
 * sama urutan dan katanya dengan sekat Nilai di Detail Aset (label memakai
 * kunci `asset_detail.fields.*`). Tanpa input -- nilai hanya berubah lewat
 * hitung ulang di modul Penyusutan (BR-19).
 */
export function AssetValueReadonlyPanel({
    values,
}: {
    values: ReadonlyValues;
}) {
    const t = useTranslation();
    const empty = t('asset_edit.values.empty');
    const money = (amount: string | null) =>
        amount === null ? empty : formatRupiah(Number(amount));

    const rows: [string, string][] = [
        [t('asset_detail.fields.purchase_price'), money(values.purchase_price)],
        [t('asset_detail.fields.other_costs'), money(values.other_costs)],
        [
            t('asset_detail.fields.acquisition_value'),
            money(values.acquisition_value),
        ],
        [
            t('asset_detail.fields.useful_life_years'),
            values.useful_life_years === null
                ? empty
                : t('asset_detail.years', {
                      count: values.useful_life_years,
                  }),
        ],
        [t('asset_detail.fields.tax_group'), values.tax_group ?? empty],
        [
            t('asset_detail.fields.book_value_accounting'),
            money(values.book_value_accounting),
        ],
        [t('asset_detail.fields.book_value_tax'), money(values.book_value_tax)],
    ];

    return (
        <div
            data-slot="asset-value-readonly-panel"
            className="bg-surface text-foreground grid gap-3 px-3 py-3 text-[13px]"
        >
            <p className="flex items-start gap-2 font-bold">
                <Lock aria-hidden="true" className="mt-0.5 size-3.5 shrink-0" />
                {t('asset_edit.values.notice')}
            </p>
            <dl className="grid gap-2">
                {rows.map(([label, value]) => (
                    <div
                        key={label}
                        className="flex items-baseline justify-between gap-4"
                    >
                        <dt>{label}</dt>
                        <dd className="text-right font-bold">{value}</dd>
                    </div>
                ))}
            </dl>
        </div>
    );
}
