import type { Page } from '@inertiajs/core';
import { Form, Head, Link, useForm } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import AssetDraftController from '@/actions/App/Http/Controllers/Assets/AssetDraftController';
import AssetInvoiceController from '@/actions/App/Http/Controllers/Assets/AssetInvoiceController';
import ItemController from '@/actions/App/Http/Controllers/MasterData/ItemController';
import PartnerController from '@/actions/App/Http/Controllers/MasterData/PartnerController';
import { DraftBanner } from '@/components/assets/draft-banner';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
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
import { compressImage } from '@/lib/compress-image';
import { formatRupiah } from '@/lib/format';
import { useTranslation } from '@/lib/translations';

type Option = { id: string; label: string };

type CustomField = {
    id: string;
    name: string;
    data_type: 'text' | 'number' | 'date' | 'boolean' | 'choice';
    options: string[];
    is_required: boolean;
};

type ItemOption = { id: string; name: string; consumable_keywords: string[] };

type Subcategory = {
    id: string;
    name: string;
    requires_photo: boolean;
    default_useful_life_years: number | null;
    default_tax_group: string | null;
    custom_fields: CustomField[];
    items: ItemOption[];
};

type Category = {
    id: string;
    code: string;
    name: string;
    subcategories: Subcategory[];
};

type DraftPhoto = { path: string; url: string; is_primary: boolean };

type Payload = Partial<Record<string, string | null>> & {
    custom_fields?: Record<string, string>;
    photos?: DraftPhoto[];
    bulk_units?: {
        serial_number: string | null;
        location_id: string | null;
        custom_fields?: Record<string, string>;
    }[];
};

type BulkUnit = {
    serial_number: string;
    location_id: string;
    custom_fields: Record<string, string>;
};

type Props = {
    categories: Category[];
    rooms: Option[];
    divisions: Option[];
    suppliers: Option[];
    donors: Option[];
    taxGroups: string[];
    draft: { id: string; payload: Payload } | null;
    today: string;
    canAddItemType: boolean;
    canAddPartner: boolean;
    bulk: boolean;
    maxUnits: number;
    maxPhotos: number;
};

type NewPhoto = { file: File; preview: string };

const STEPS = ['item', 'value', 'photo', 'review'] as const;

/** Nilai isian teks; kosong dikirim sebagai string kosong. */
function text(value: string | number | null | undefined): string {
    return value === null || value === undefined ? '' : String(value);
}

/** Uang dalam sen, supaya penjumlahan tidak memakai pecahan biner. */
function toCents(value: string): number | null {
    if (value.trim() === '' || !/^\d+(\.\d{1,2})?$/.test(value.trim())) {
        return null;
    }

    const [whole, fraction = ''] = value.trim().split('.');

    return Number(whole) * 100 + Number(fraction.padEnd(2, '0'));
}

/**
 * SCR-C04 Catat Aset — Input Tunggal (`asset_create`), checkpoint 4.2a, dan
 * SCR-C05 Input Massal (`asset_create_bulk`), checkpoint 4.3a: halaman yang
 * sama dengan `bulk` menyala, ditambah jumlah unit (maks 100, BR-157) dan
 * rincian per unit. Harga barang di mode massal adalah harga per unit; biaya
 * lain-lain dibagi rata, sisa pembulatan ke unit pertama (BR-115).
 * Pola ST-P2 wizard: Data barang → Nilai → Foto → Tinjau. Langkah unggah
 * invoice (SCR-C07) menyusul di 4.2b. Seluruh isian tersimpan sebagai draft
 * dulu; Finalkan menyimpan draft lalu membuka SCR-C09, tempat kelengkapan
 * diperiksa penuh dan nomor aset terbit.
 */
export default function AssetCreate({
    categories,
    rooms,
    divisions,
    suppliers,
    donors,
    taxGroups,
    draft,
    today,
    canAddItemType,
    canAddPartner,
    bulk,
    maxUnits,
    maxPhotos,
}: Props) {
    const t = useTranslation();
    const payload: Payload = draft?.payload ?? {};

    // Posisi awal pilihan kategori saat melanjutkan draft; pilihan berikutnya
    // dipegang state.
    const [located] = useState(() => {
        for (const category of categories) {
            for (const sub of category.subcategories) {
                if (
                    sub.items.some((item) => item.id === payload.master_item_id)
                ) {
                    return { categoryId: category.id, subcategoryId: sub.id };
                }
            }
        }

        return { categoryId: '', subcategoryId: '' };
    });

    const [step, setStep] = useState(0);
    const [categoryId, setCategoryId] = useState(located.categoryId);
    const [subcategoryId, setSubcategoryId] = useState(located.subcategoryId);
    const [existingPhotos, setExistingPhotos] = useState<DraftPhoto[]>(
        payload.photos ?? [],
    );
    const [newPhotos, setNewPhotos] = useState<NewPhoto[]>([]);
    const [addingItem, setAddingItem] = useState(false);
    const [addingPartner, setAddingPartner] = useState(false);

    const form = useForm({
        master_item_id: text(payload.master_item_id),
        name_note: text(payload.name_note),
        brand: text(payload.brand),
        model_type: text(payload.model_type),
        serial_number: text(payload.serial_number),
        quantity: bulk ? text(payload.quantity) || '2' : '',
        bulk_units: (bulk
            ? Array.from(
                  { length: Number(payload.quantity) || 2 },
                  (_, index): BulkUnit => ({
                      serial_number: text(
                          payload.bulk_units?.[index]?.serial_number,
                      ),
                      location_id: text(
                          payload.bulk_units?.[index]?.location_id,
                      ),
                      custom_fields:
                          payload.bulk_units?.[index]?.custom_fields ?? {},
                  }),
              )
            : []) as BulkUnit[],
        acquired_day: text(payload.acquired_day),
        acquired_month: text(payload.acquired_month),
        acquired_year: text(payload.acquired_year),
        location_id: text(payload.location_id),
        division_id: text(payload.division_id),
        unit_type: text(payload.unit_type) || 'benda_sendiri',
        custom_fields: (payload.custom_fields ?? {}) as Record<string, string>,
        purchase_price: text(payload.purchase_price),
        other_costs: text(payload.other_costs),
        useful_life_years: text(payload.useful_life_years),
        tax_group: text(payload.tax_group),
        acquisition_source: text(payload.acquisition_source),
        invoice_number: text(payload.invoice_number),
        purchase_date: text(payload.purchase_date),
        mitra_id: text(payload.mitra_id),
        donor_id: text(payload.donor_id),
        photos: [] as File[],
        remove_photos: [] as string[],
        primary_photo: text(
            (payload.photos ?? []).find((photo) => photo.is_primary)?.path,
        ),
        intent: 'draft',
    });
    const { data, setData, errors, processing } = form;

    const category = categories.find((row) => row.id === categoryId);
    const subcategory = category?.subcategories.find(
        (row) => row.id === subcategoryId,
    );
    const item = subcategory?.items.find(
        (row) => row.id === data.master_item_id,
    );
    const photoCount = existingPhotos.length + newPhotos.length;

    const chooseSubcategory = (id: string) => {
        const sub = category?.subcategories.find((row) => row.id === id);
        setSubcategoryId(id);
        setData((current) => ({
            ...current,
            master_item_id: '',
            custom_fields: {},
            bulk_units: current.bulk_units.map((unit) => ({
                ...unit,
                custom_fields: {},
            })),
            useful_life_years: text(sub?.default_useful_life_years),
            tax_group: text(sub?.default_tax_group),
        }));
    };

    const addFiles = async (files: FileList | null) => {
        if (!files) {
            return;
        }

        const room = Math.max(0, maxPhotos - photoCount);
        const picked = await Promise.all(
            Array.from(files).slice(0, room).map(compressImage),
        );
        const added = picked.map((file) => ({
            file,
            preview: URL.createObjectURL(file),
        }));
        const next = [...newPhotos, ...added];
        setNewPhotos(next);
        setData(
            'photos',
            next.map((photo) => photo.file),
        );
    };

    const removeExisting = (path: string) => {
        setExistingPhotos((current) =>
            current.filter((photo) => photo.path !== path),
        );
        setData('remove_photos', [...data.remove_photos, path]);
    };

    const removeNew = (index: number) => {
        const next = newPhotos.filter((_, position) => position !== index);
        setNewPhotos(next);
        setData((current) => ({
            ...current,
            photos: next.map((photo) => photo.file),
            primary_photo: current.primary_photo.startsWith('new:')
                ? ''
                : current.primary_photo,
        }));
    };

    const submit = (intent: 'draft' | 'finalize') => {
        form.transform((current) => ({ ...current, intent }));

        const options = {
            forceFormData: true,
            preserveState: true,
            preserveScroll: true,
        };

        if (draft) {
            form.post(AssetDraftController.update(draft.id).url, options);
        } else {
            form.post(AssetDraftController.store().url, options);
        }
    };

    const units = bulk
        ? Math.min(
              maxUnits,
              Math.max(1, Math.trunc(Number(data.quantity)) || 1),
          )
        : 1;
    const quantityInvalid =
        bulk &&
        (!/^\d+$/.test(data.quantity) ||
            Number(data.quantity) < 1 ||
            Number(data.quantity) > maxUnits);

    const changeQuantity = (value: string) => {
        const wanted = Math.min(
            maxUnits,
            Math.max(0, Math.trunc(Number(value)) || 0),
        );

        setData((current) => ({
            ...current,
            quantity: value,
            bulk_units: Array.from(
                { length: wanted },
                (_, index) =>
                    current.bulk_units[index] ?? {
                        serial_number: '',
                        location_id: '',
                        custom_fields: {},
                    },
            ),
        }));
    };

    const setUnitField = (index: number, fieldId: string, value: string) =>
        setData(
            'bulk_units',
            data.bulk_units.map((unit, position) =>
                position === index
                    ? {
                          ...unit,
                          custom_fields: {
                              ...unit.custom_fields,
                              [fieldId]: value,
                          },
                      }
                    : unit,
            ),
        );

    const setUnit = (index: number, patch: Partial<BulkUnit>) =>
        setData(
            'bulk_units',
            data.bulk_units.map((unit, position) =>
                position === index ? { ...unit, ...patch } : unit,
            ),
        );

    const priceCents = toCents(data.purchase_price);
    const otherCents = toCents(data.other_costs) ?? 0;
    // Input Massal: harga per unit x jumlah unit + seluruh biaya lain-lain.
    const total =
        priceCents === null ? null : (priceCents * units + otherCents) / 100;
    const otherShares = Array.from(
        { length: units },
        (_, index) =>
            Math.trunc(otherCents / units) +
            (index === 0 ? otherCents % units : 0),
    );
    const errorList = Object.values(errors);
    const labelOf = (options: Option[], id: string) =>
        options.find((option) => option.id === id)?.label ?? '—';

    return (
        <>
            <Head
                title={
                    draft
                        ? t('asset_create.edit_title')
                        : t('asset_create.title')
                }
            />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div className="flex flex-col gap-1">
                    <h1 className="text-h5 text-foreground font-extrabold">
                        {bulk
                            ? t('asset_create.bulk_title')
                            : draft
                              ? t('asset_create.edit_title')
                              : t('asset_create.title')}
                    </h1>
                    <p className="text-foreground/70 text-sm">
                        {t('asset_create.step', {
                            current: step + 1,
                            total: STEPS.length,
                        })}{' '}
                        · {t(`asset_create.steps.${STEPS[step]}`)}
                    </p>
                </div>

                <DraftBanner />

                <ol className="flex flex-wrap gap-2 text-xs">
                    {STEPS.map((key, index) => (
                        <li key={key}>
                            <button
                                type="button"
                                onClick={() => setStep(index)}
                                aria-current={
                                    index === step ? 'step' : undefined
                                }
                                className={
                                    index === step
                                        ? 'bg-foreground text-background min-h-[44px] px-3 font-bold'
                                        : 'border-divider text-foreground min-h-[44px] border px-3'
                                }
                            >
                                {index + 1}. {t(`asset_create.steps.${key}`)}
                            </button>
                        </li>
                    ))}
                </ol>

                {errorList.length > 0 && (
                    <div
                        role="alert"
                        className="border-destructive text-destructive border-y-2 px-3 py-2.5 text-[13px]"
                    >
                        <p className="font-extrabold">
                            {t('asset_create.error_summary')}
                        </p>
                        <ul className="list-disc pl-5">
                            {errorList.map((message) => (
                                <li key={message}>{message}</li>
                            ))}
                        </ul>
                    </div>
                )}

                <div className="flex max-w-2xl flex-col gap-4">
                    {step === 0 && (
                        <>
                            <div className="bg-surface text-foreground flex flex-wrap items-center gap-3 px-3 py-2.5 text-[13px]">
                                <p>{t('asset_create.invoice_start')}</p>
                                <Button size="sm" variant="outline" asChild>
                                    <Link
                                        href={AssetInvoiceController.create()}
                                    >
                                        {t('asset_create.invoice_link')}
                                    </Link>
                                </Button>
                            </div>

                            <SelectField
                                id="asset-category"
                                label={t('asset_create.fields.category')}
                                value={categoryId}
                                placeholder={t(
                                    'asset_create.placeholders.choose',
                                )}
                                options={categories.map((row) => ({
                                    id: row.id,
                                    label: `${row.code} · ${row.name}`,
                                }))}
                                onChange={(id) => {
                                    setCategoryId(id);
                                    setSubcategoryId('');
                                    setData((current) => ({
                                        ...current,
                                        master_item_id: '',
                                        custom_fields: {},
                                        bulk_units: current.bulk_units.map(
                                            (unit) => ({
                                                ...unit,
                                                custom_fields: {},
                                            }),
                                        ),
                                    }));
                                }}
                            />

                            <SelectField
                                id="asset-subcategory"
                                label={t('asset_create.fields.subcategory')}
                                value={subcategoryId}
                                disabled={!category}
                                placeholder={
                                    category
                                        ? t('asset_create.placeholders.choose')
                                        : t(
                                              'asset_create.placeholders.choose_category_first',
                                          )
                                }
                                options={(category?.subcategories ?? []).map(
                                    (row) => ({
                                        id: row.id,
                                        label: row.name,
                                    }),
                                )}
                                onChange={chooseSubcategory}
                            />

                            <div className="flex flex-col gap-2">
                                <SelectField
                                    id="asset-item"
                                    label={t('asset_create.fields.item')}
                                    value={data.master_item_id}
                                    disabled={!subcategory}
                                    placeholder={
                                        subcategory
                                            ? t(
                                                  'asset_create.placeholders.choose',
                                              )
                                            : t(
                                                  'asset_create.placeholders.choose_subcategory_first',
                                              )
                                    }
                                    options={(subcategory?.items ?? []).map(
                                        (row) => ({
                                            id: row.id,
                                            label: row.name,
                                        }),
                                    )}
                                    onChange={(id) =>
                                        setData('master_item_id', id)
                                    }
                                    error={errors.master_item_id}
                                />
                                {canAddItemType && subcategory && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="self-start"
                                        onClick={() => setAddingItem(true)}
                                    >
                                        {t('asset_create.add_item_type')}
                                    </Button>
                                )}
                            </div>

                            {item && item.consumable_keywords.length > 0 && (
                                <div
                                    role="alert"
                                    className="border-warning-600 bg-warning-200 text-warning-800 dark:border-warning-500 dark:bg-warning-900 dark:text-warning-200 flex gap-2 border-y-2 px-3 py-2.5 text-[13px]"
                                >
                                    <TriangleAlert
                                        className="mt-0.5 size-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                    <p>
                                        {t('asset_create.consumable_warning', {
                                            keywords:
                                                item.consumable_keywords.join(
                                                    ', ',
                                                ),
                                        })}
                                    </p>
                                </div>
                            )}

                            <TextField
                                id="asset-name-note"
                                label={t('asset_create.fields.name_note')}
                                hint={t('asset_create.fields.name_note_hint')}
                                value={data.name_note}
                                maxLength={255}
                                onChange={(value) =>
                                    setData('name_note', value)
                                }
                                error={errors.name_note}
                            />
                            <TextField
                                id="asset-brand"
                                label={t('asset_create.fields.brand')}
                                value={data.brand}
                                maxLength={100}
                                onChange={(value) => setData('brand', value)}
                                error={errors.brand}
                            />
                            <TextField
                                id="asset-model-type"
                                label={t('asset_create.fields.model_type')}
                                value={data.model_type}
                                maxLength={100}
                                onChange={(value) =>
                                    setData('model_type', value)
                                }
                                error={errors.model_type}
                            />
                            {!bulk && (
                                <TextField
                                    id="asset-serial"
                                    label={t(
                                        'asset_create.fields.serial_number',
                                    )}
                                    hint={t(
                                        'asset_create.fields.serial_number_hint',
                                    )}
                                    value={data.serial_number}
                                    maxLength={100}
                                    onChange={(value) =>
                                        setData('serial_number', value)
                                    }
                                    error={errors.serial_number}
                                />
                            )}

                            <fieldset className="grid gap-2">
                                <legend className="text-sm font-medium">
                                    {t('asset_create.fields.acquired_date')}
                                </legend>
                                <div className="flex gap-2">
                                    <Input
                                        aria-label={t(
                                            'asset_create.placeholders.day',
                                        )}
                                        placeholder={t(
                                            'asset_create.placeholders.day',
                                        )}
                                        inputMode="numeric"
                                        className="w-20"
                                        value={data.acquired_day}
                                        onChange={(event) =>
                                            setData(
                                                'acquired_day',
                                                event.target.value,
                                            )
                                        }
                                    />
                                    <Input
                                        aria-label={t(
                                            'asset_create.placeholders.month',
                                        )}
                                        placeholder={t(
                                            'asset_create.placeholders.month',
                                        )}
                                        inputMode="numeric"
                                        className="w-20"
                                        value={data.acquired_month}
                                        onChange={(event) =>
                                            setData(
                                                'acquired_month',
                                                event.target.value,
                                            )
                                        }
                                    />
                                    <Input
                                        aria-label={t(
                                            'asset_create.placeholders.year',
                                        )}
                                        placeholder={t(
                                            'asset_create.placeholders.year',
                                        )}
                                        inputMode="numeric"
                                        className="w-28"
                                        value={data.acquired_year}
                                        onChange={(event) =>
                                            setData(
                                                'acquired_year',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </div>
                                <p className="text-foreground/70 text-xs">
                                    {t(
                                        'asset_create.fields.acquired_date_hint',
                                    )}
                                </p>
                                <InputError
                                    message={
                                        errors.acquired_day ??
                                        errors.acquired_month ??
                                        errors.acquired_year
                                    }
                                />
                            </fieldset>

                            <SelectField
                                id="asset-room"
                                label={t('asset_create.fields.room')}
                                value={data.location_id}
                                placeholder={t(
                                    'asset_create.placeholders.choose',
                                )}
                                options={rooms}
                                onChange={(id) => setData('location_id', id)}
                                error={errors.location_id}
                            />
                            <SelectField
                                id="asset-division"
                                label={t('asset_create.fields.division')}
                                value={data.division_id}
                                placeholder={t(
                                    'asset_create.placeholders.choose',
                                )}
                                options={divisions}
                                onChange={(id) => setData('division_id', id)}
                                error={errors.division_id}
                            />
                            <SelectField
                                id="asset-unit-type"
                                label={t('asset_create.fields.unit_type')}
                                value={data.unit_type}
                                options={['benda_sendiri', 'wadah_set'].map(
                                    (value) => ({
                                        id: value,
                                        label: t(
                                            `asset_create.fields.unit_types.${value}`,
                                        ),
                                    }),
                                )}
                                onChange={(value) =>
                                    setData('unit_type', value)
                                }
                                error={errors.unit_type}
                            />

                            {bulk && (
                                <>
                                    <div className="grid max-w-xs gap-2">
                                        <Label htmlFor="asset-quantity">
                                            {t('asset_create.fields.quantity')}
                                        </Label>
                                        <Input
                                            id="asset-quantity"
                                            inputMode="numeric"
                                            value={data.quantity}
                                            onChange={(event) =>
                                                changeQuantity(
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={quantityInvalid}
                                        />
                                        <p
                                            className={
                                                quantityInvalid
                                                    ? 'text-destructive text-xs'
                                                    : 'text-foreground/70 text-xs'
                                            }
                                        >
                                            {quantityInvalid
                                                ? t(
                                                      'asset_create.bulk.too_many',
                                                      { max: maxUnits },
                                                  )
                                                : t(
                                                      'asset_create.fields.quantity_hint',
                                                      { max: maxUnits },
                                                  )}
                                        </p>
                                        <InputError message={errors.quantity} />
                                    </div>

                                    {!quantityInvalid && (
                                        <fieldset className="flex flex-col gap-2">
                                            <legend className="text-sm font-bold">
                                                {t(
                                                    'asset_create.bulk.units_title',
                                                )}
                                            </legend>
                                            <p className="text-foreground/70 text-xs">
                                                {t(
                                                    'asset_create.bulk.units_hint',
                                                )}
                                            </p>
                                            <div className="max-h-96 overflow-auto">
                                                <table className="w-full text-sm">
                                                    <thead className="text-foreground/70 text-left text-xs">
                                                        <tr>
                                                            <th className="w-10 py-1">
                                                                #
                                                            </th>
                                                            <th className="py-1">
                                                                {t(
                                                                    'asset_create.fields.serial_number',
                                                                )}
                                                            </th>
                                                            <th className="py-1">
                                                                {t(
                                                                    'asset_create.fields.room',
                                                                )}
                                                            </th>
                                                            {(
                                                                subcategory?.custom_fields ??
                                                                []
                                                            ).map((field) => (
                                                                <th
                                                                    key={
                                                                        field.id
                                                                    }
                                                                    className="py-1 pl-2"
                                                                >
                                                                    {field.name}
                                                                </th>
                                                            ))}
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        {data.bulk_units.map(
                                                            (unit, index) => (
                                                                <tr key={index}>
                                                                    <td className="py-1 pr-2">
                                                                        {index +
                                                                            1}
                                                                    </td>
                                                                    <td className="py-1 pr-2">
                                                                        <Input
                                                                            aria-label={`${t('asset_create.fields.serial_number')} ${index + 1}`}
                                                                            maxLength={
                                                                                100
                                                                            }
                                                                            value={
                                                                                unit.serial_number
                                                                            }
                                                                            onChange={(
                                                                                event,
                                                                            ) =>
                                                                                setUnit(
                                                                                    index,
                                                                                    {
                                                                                        serial_number:
                                                                                            event
                                                                                                .target
                                                                                                .value,
                                                                                    },
                                                                                )
                                                                            }
                                                                        />
                                                                    </td>
                                                                    <td className="py-1">
                                                                        <select
                                                                            aria-label={`${t('asset_create.fields.room')} ${index + 1}`}
                                                                            className="border-input bg-background h-9 w-full rounded-md border px-2 text-sm"
                                                                            value={
                                                                                unit.location_id
                                                                            }
                                                                            onChange={(
                                                                                event,
                                                                            ) =>
                                                                                setUnit(
                                                                                    index,
                                                                                    {
                                                                                        location_id:
                                                                                            event
                                                                                                .target
                                                                                                .value,
                                                                                    },
                                                                                )
                                                                            }
                                                                        >
                                                                            <option value="">
                                                                                {t(
                                                                                    'asset_create.bulk.same_room',
                                                                                )}
                                                                            </option>
                                                                            {rooms.map(
                                                                                (
                                                                                    room,
                                                                                ) => (
                                                                                    <option
                                                                                        key={
                                                                                            room.id
                                                                                        }
                                                                                        value={
                                                                                            room.id
                                                                                        }
                                                                                    >
                                                                                        {
                                                                                            room.label
                                                                                        }
                                                                                    </option>
                                                                                ),
                                                                            )}
                                                                        </select>
                                                                    </td>
                                                                    {(
                                                                        subcategory?.custom_fields ??
                                                                        []
                                                                    ).map(
                                                                        (
                                                                            field,
                                                                        ) => (
                                                                            <td
                                                                                key={
                                                                                    field.id
                                                                                }
                                                                                className="py-1 pl-2"
                                                                            >
                                                                                <UnitCustomFieldInput
                                                                                    field={
                                                                                        field
                                                                                    }
                                                                                    label={`${field.name} ${index + 1}`}
                                                                                    value={
                                                                                        unit
                                                                                            .custom_fields[
                                                                                            field
                                                                                                .id
                                                                                        ] ??
                                                                                        ''
                                                                                    }
                                                                                    shared={
                                                                                        data
                                                                                            .custom_fields[
                                                                                            field
                                                                                                .id
                                                                                        ] ??
                                                                                        ''
                                                                                    }
                                                                                    onChange={(
                                                                                        value,
                                                                                    ) =>
                                                                                        setUnitField(
                                                                                            index,
                                                                                            field.id,
                                                                                            value,
                                                                                        )
                                                                                    }
                                                                                />
                                                                            </td>
                                                                        ),
                                                                    )}
                                                                </tr>
                                                            ),
                                                        )}
                                                    </tbody>
                                                </table>
                                            </div>
                                        </fieldset>
                                    )}
                                </>
                            )}

                            {subcategory &&
                                subcategory.custom_fields.length > 0 && (
                                    <fieldset className="flex flex-col gap-4">
                                        <legend className="text-sm font-bold">
                                            {t(
                                                bulk
                                                    ? 'asset_create.bulk.custom_fields_shared'
                                                    : 'asset_create.fields.custom_fields',
                                            )}
                                        </legend>
                                        {bulk && (
                                            <p className="text-foreground/70 text-xs">
                                                {t(
                                                    'asset_create.bulk.custom_fields_hint',
                                                )}
                                            </p>
                                        )}
                                        {subcategory.custom_fields.map(
                                            (field) => (
                                                <CustomFieldInput
                                                    key={field.id}
                                                    field={field}
                                                    value={
                                                        data.custom_fields[
                                                            field.id
                                                        ] ?? ''
                                                    }
                                                    error={
                                                        errors[
                                                            `custom_fields.${field.id}` as keyof typeof errors
                                                        ]
                                                    }
                                                    onChange={(value) =>
                                                        setData(
                                                            'custom_fields',
                                                            {
                                                                ...data.custom_fields,
                                                                [field.id]:
                                                                    value,
                                                            },
                                                        )
                                                    }
                                                />
                                            ),
                                        )}
                                    </fieldset>
                                )}
                        </>
                    )}

                    {step === 1 && (
                        <>
                            <TextField
                                id="asset-price"
                                label={
                                    bulk
                                        ? t(
                                              'asset_create.fields.purchase_price_per_unit',
                                          )
                                        : t(
                                              'asset_create.fields.purchase_price',
                                          )
                                }
                                value={data.purchase_price}
                                money
                                onChange={(value) =>
                                    setData('purchase_price', value)
                                }
                                error={errors.purchase_price}
                            />
                            <TextField
                                id="asset-other-costs"
                                label={t('asset_create.fields.other_costs')}
                                hint={
                                    bulk
                                        ? t(
                                              'asset_create.fields.other_costs_hint_bulk',
                                          )
                                        : t(
                                              'asset_create.fields.other_costs_hint',
                                          )
                                }
                                value={data.other_costs}
                                money
                                onChange={(value) =>
                                    setData('other_costs', value)
                                }
                                error={errors.other_costs}
                            />
                            <p className="bg-surface text-foreground px-3 py-2.5 text-[13px]">
                                {t('asset_create.fields.total')}:{' '}
                                <span className="font-bold">
                                    {total === null ? '—' : formatRupiah(total)}
                                </span>
                            </p>

                            {bulk &&
                                priceCents !== null &&
                                !quantityInvalid && (
                                    <section className="flex flex-col gap-2">
                                        <h3 className="text-sm font-bold">
                                            {t('asset_create.bulk.cost_title')}
                                        </h3>
                                        <p className="text-foreground/70 text-xs">
                                            {t('asset_create.bulk.cost_hint', {
                                                count: units,
                                            })}
                                        </p>
                                        <div className="max-h-72 overflow-y-auto">
                                            <table className="w-full text-sm">
                                                <thead className="text-foreground/70 text-left text-xs">
                                                    <tr>
                                                        <th className="py-1">
                                                            #
                                                        </th>
                                                        <th className="py-1 text-right">
                                                            {t(
                                                                'asset_create.fields.purchase_price',
                                                            )}
                                                        </th>
                                                        <th className="py-1 text-right">
                                                            {t(
                                                                'asset_create.fields.other_costs',
                                                            )}
                                                        </th>
                                                        <th className="py-1 text-right">
                                                            {t(
                                                                'asset_create.fields.acquisition_value',
                                                            )}
                                                        </th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    {otherShares.map(
                                                        (share, index) => (
                                                            <tr key={index}>
                                                                <td className="py-1">
                                                                    {index + 1}
                                                                </td>
                                                                <td className="py-1 text-right">
                                                                    {formatRupiah(
                                                                        priceCents /
                                                                            100,
                                                                    )}
                                                                </td>
                                                                <td className="py-1 text-right">
                                                                    {formatRupiah(
                                                                        share /
                                                                            100,
                                                                    )}
                                                                </td>
                                                                <td className="py-1 text-right font-bold">
                                                                    {formatRupiah(
                                                                        (priceCents +
                                                                            share) /
                                                                            100,
                                                                    )}
                                                                </td>
                                                            </tr>
                                                        ),
                                                    )}
                                                </tbody>
                                            </table>
                                        </div>
                                    </section>
                                )}

                            <SelectField
                                id="asset-source"
                                label={t(
                                    'asset_create.fields.acquisition_source',
                                )}
                                value={data.acquisition_source}
                                placeholder={t(
                                    'asset_create.placeholders.choose',
                                )}
                                options={['pembelian', 'donasi'].map(
                                    (value) => ({
                                        id: value,
                                        label: t(
                                            `asset_create.fields.sources.${value}`,
                                        ),
                                    }),
                                )}
                                onChange={(value) =>
                                    setData('acquisition_source', value)
                                }
                                error={errors.acquisition_source}
                            />

                            {data.acquisition_source === 'pembelian' && (
                                <>
                                    <TextField
                                        id="asset-invoice-number"
                                        label={t(
                                            'asset_create.fields.invoice_number',
                                        )}
                                        value={data.invoice_number}
                                        maxLength={100}
                                        onChange={(value) =>
                                            setData('invoice_number', value)
                                        }
                                        error={errors.invoice_number}
                                    />
                                    <TextField
                                        id="asset-purchase-date"
                                        label={t(
                                            'asset_create.fields.purchase_date',
                                        )}
                                        type="date"
                                        max={today}
                                        value={data.purchase_date}
                                        onChange={(value) =>
                                            setData('purchase_date', value)
                                        }
                                        error={errors.purchase_date}
                                    />
                                    <SelectField
                                        id="asset-supplier"
                                        label={t(
                                            'asset_create.fields.supplier',
                                        )}
                                        value={data.mitra_id}
                                        placeholder={t(
                                            'asset_create.placeholders.choose',
                                        )}
                                        options={suppliers}
                                        onChange={(id) =>
                                            setData('mitra_id', id)
                                        }
                                        error={errors.mitra_id}
                                    />
                                    {canAddPartner && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            className="self-start"
                                            onClick={() =>
                                                setAddingPartner(true)
                                            }
                                        >
                                            {t('asset_create.add_partner')}
                                        </Button>
                                    )}
                                </>
                            )}

                            {data.acquisition_source === 'donasi' && (
                                <SelectField
                                    id="asset-donor"
                                    label={t('asset_create.fields.donor')}
                                    hint={t('asset_create.fields.donor_hint')}
                                    value={data.donor_id}
                                    placeholder={t(
                                        'asset_create.placeholders.choose',
                                    )}
                                    options={donors}
                                    onChange={(id) => setData('donor_id', id)}
                                    error={errors.donor_id}
                                />
                            )}

                            <TextField
                                id="asset-useful-life"
                                label={t('asset_create.fields.useful_life')}
                                hint={t('asset_create.fields.from_category')}
                                value={data.useful_life_years}
                                inputMode="numeric"
                                onChange={(value) =>
                                    setData('useful_life_years', value)
                                }
                                error={errors.useful_life_years}
                            />
                            <SelectField
                                id="asset-tax-group"
                                label={t('asset_create.fields.tax_group')}
                                hint={t('asset_create.fields.from_category')}
                                value={data.tax_group}
                                placeholder={t(
                                    'asset_create.placeholders.choose',
                                )}
                                options={taxGroups.map((value) => ({
                                    id: value,
                                    label: value,
                                }))}
                                onChange={(value) =>
                                    setData('tax_group', value)
                                }
                                error={errors.tax_group}
                            />
                        </>
                    )}

                    {step === 2 && (
                        <>
                            <p className="bg-surface text-foreground px-3 py-2.5 text-[13px]">
                                {subcategory?.requires_photo
                                    ? t('asset_create.fields.photos_required')
                                    : t(
                                          'asset_create.fields.photos_optional',
                                      )}{' '}
                                {t('asset_create.fields.photos_hint', {
                                    max: maxPhotos,
                                })}
                            </p>

                            <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                                {existingPhotos.map((photo) => (
                                    <PhotoTile
                                        key={photo.path}
                                        url={photo.url}
                                        primary={
                                            data.primary_photo === photo.path
                                        }
                                        onPrimary={() =>
                                            setData('primary_photo', photo.path)
                                        }
                                        onRemove={() =>
                                            removeExisting(photo.path)
                                        }
                                    />
                                ))}
                                {newPhotos.map((photo, index) => (
                                    <PhotoTile
                                        key={photo.preview}
                                        url={photo.preview}
                                        primary={
                                            data.primary_photo ===
                                            `new:${index}`
                                        }
                                        onPrimary={() =>
                                            setData(
                                                'primary_photo',
                                                `new:${index}`,
                                            )
                                        }
                                        onRemove={() => removeNew(index)}
                                    />
                                ))}
                            </div>

                            {photoCount < maxPhotos && (
                                <div className="grid gap-2">
                                    <Label htmlFor="asset-photos">
                                        {t('asset_create.fields.add_photo')}
                                    </Label>
                                    <Input
                                        id="asset-photos"
                                        type="file"
                                        accept="image/*"
                                        multiple
                                        onChange={(event) => {
                                            void addFiles(event.target.files);
                                            event.target.value = '';
                                        }}
                                    />
                                </div>
                            )}
                            <InputError message={errors.photos} />
                        </>
                    )}

                    {step === 3 && (
                        <div className="flex flex-col gap-3">
                            <h2 className="text-foreground font-extrabold">
                                {t('asset_create.review.title')}
                            </h2>
                            <dl className="grid grid-cols-1 gap-x-4 gap-y-2 text-sm sm:grid-cols-[12rem_1fr]">
                                <ReviewRow
                                    label={t('asset_create.fields.item')}
                                    value={
                                        item
                                            ? `${category?.code} · ${subcategory?.name} › ${item.name}`
                                            : ''
                                    }
                                />
                                <ReviewRow
                                    label={t('asset_create.fields.name_note')}
                                    value={data.name_note}
                                />
                                <ReviewRow
                                    label={t('asset_create.fields.brand')}
                                    value={data.brand}
                                />
                                <ReviewRow
                                    label={t('asset_create.fields.model_type')}
                                    value={data.model_type}
                                />
                                {bulk ? (
                                    <>
                                        <ReviewRow
                                            label={t(
                                                'asset_create.fields.quantity',
                                            )}
                                            value={String(units)}
                                        />
                                        <ReviewRow
                                            label={t(
                                                'asset_create.fields.serial_number',
                                            )}
                                            value={data.bulk_units
                                                .map(
                                                    (unit) =>
                                                        unit.serial_number,
                                                )
                                                .filter(Boolean)
                                                .join(', ')}
                                        />
                                    </>
                                ) : (
                                    <ReviewRow
                                        label={t(
                                            'asset_create.fields.serial_number',
                                        )}
                                        value={data.serial_number}
                                    />
                                )}
                                <ReviewRow
                                    label={t(
                                        'asset_create.fields.acquired_date',
                                    )}
                                    value={[
                                        data.acquired_day,
                                        data.acquired_month,
                                        data.acquired_year,
                                    ]
                                        .filter(Boolean)
                                        .join('/')}
                                />
                                <ReviewRow
                                    label={t('asset_create.fields.room')}
                                    value={
                                        data.location_id
                                            ? labelOf(rooms, data.location_id)
                                            : ''
                                    }
                                />
                                <ReviewRow
                                    label={t('asset_create.fields.division')}
                                    value={
                                        data.division_id
                                            ? labelOf(
                                                  divisions,
                                                  data.division_id,
                                              )
                                            : ''
                                    }
                                />
                                <ReviewRow
                                    label={t('asset_create.fields.unit_type')}
                                    value={t(
                                        `asset_create.fields.unit_types.${data.unit_type}`,
                                    )}
                                />
                                <ReviewRow
                                    label={t('asset_create.fields.total')}
                                    value={
                                        total === null
                                            ? ''
                                            : formatRupiah(total)
                                    }
                                />
                                <ReviewRow
                                    label={t(
                                        'asset_create.fields.acquisition_source',
                                    )}
                                    value={
                                        data.acquisition_source
                                            ? t(
                                                  `asset_create.fields.sources.${data.acquisition_source}`,
                                              )
                                            : ''
                                    }
                                />
                                <ReviewRow
                                    label={t('asset_create.fields.photos')}
                                    value={String(photoCount)}
                                />
                            </dl>
                            <p className="text-foreground/70 text-xs">
                                {t('draft.qr_pending')}
                            </p>
                        </div>
                    )}

                    <div className="flex flex-wrap items-center gap-2 pt-2">
                        {step > 0 && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setStep(step - 1)}
                            >
                                {t('asset_create.actions.back')}
                            </Button>
                        )}
                        {step < STEPS.length - 1 && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setStep(step + 1)}
                            >
                                {t('asset_create.actions.next')}
                            </Button>
                        )}
                        <Button
                            type="button"
                            variant="outline"
                            disabled={processing}
                            onClick={() => submit('draft')}
                        >
                            {t('asset_create.actions.save_draft')}
                        </Button>
                        {step === STEPS.length - 1 && (
                            <Button
                                type="button"
                                disabled={processing}
                                onClick={() => submit('finalize')}
                            >
                                {t('asset_create.actions.finalize')}
                            </Button>
                        )}
                    </div>
                </div>
            </div>

            {canAddPartner && (
                <AddPartnerDialog
                    open={addingPartner}
                    onOpenChange={setAddingPartner}
                    onCreated={(id) => setData('mitra_id', id)}
                />
            )}

            {subcategory && canAddItemType && (
                <AddItemTypeDialog
                    open={addingItem}
                    onOpenChange={setAddingItem}
                    subcategory={subcategory}
                    categoryLabel={
                        category
                            ? `${category.code} · ${category.name} › ${subcategory.name}`
                            : subcategory.name
                    }
                    onCreated={(id) => setData('master_item_id', id)}
                />
            )}
        </>
    );
}

AssetCreate.layout = {
    breadcrumbs: [
        { title: 'Aset', href: AssetDraftController.index() },
        { title: 'Catat Aset Baru', href: AssetDraftController.create() },
    ],
};

function SelectField({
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

function TextField({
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

function CustomFieldInput({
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
function UnitCustomFieldInput({
    field,
    label,
    value,
    shared,
    onChange,
}: {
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

    return (
        <Input
            aria-label={label}
            className="min-w-32"
            type={field.data_type === 'date' ? 'date' : 'text'}
            inputMode={field.data_type === 'number' ? 'decimal' : 'text'}
            maxLength={255}
            placeholder={
                shared !== ''
                    ? t('asset_create.bulk.same_value', { value: shared })
                    : t('asset_create.bulk.same_general')
            }
            value={value}
            onChange={(event) => onChange(event.target.value)}
        />
    );
}

function PhotoTile({
    url,
    primary,
    onPrimary,
    onRemove,
}: {
    url: string;
    primary: boolean;
    onPrimary: () => void;
    onRemove: () => void;
}) {
    const t = useTranslation();

    return (
        <div className="border-divider flex flex-col gap-2 border p-2">
            <img
                src={url}
                alt=""
                className="aspect-square w-full object-cover"
            />
            {primary ? (
                <p className="text-foreground text-xs font-bold">
                    {t('asset_create.fields.primary_photo')}
                </p>
            ) : (
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={onPrimary}
                >
                    {t('asset_create.fields.make_primary')}
                </Button>
            )}
            <Button
                type="button"
                size="sm"
                variant="outline"
                onClick={onRemove}
            >
                {t('asset_create.fields.remove_photo')}
            </Button>
        </div>
    );
}

function ReviewRow({ label, value }: { label: string; value: string }) {
    const t = useTranslation();

    return (
        <>
            <dt className="text-foreground/70">{label}</dt>
            <dd className="text-foreground font-bold">
                {value || t('asset_create.review.empty_value')}
            </dd>
        </>
    );
}

/**
 * Tambah Jenis Barang langsung dari wizard (H-34). Aturannya sama dengan
 * SCR-L04: nama persis sama ditolak, nama mirip atau cocok kata kunci habis
 * pakai memunculkan peringatan dulu lalu tombol berubah jadi "Tetap simpan".
 * State wizard dipertahankan; Jenis Barang baru langsung terpilih.
 */
function AddItemTypeDialog({
    open,
    onOpenChange,
    subcategory,
    categoryLabel,
    onCreated,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    subcategory: Subcategory;
    categoryLabel: string;
    onCreated: (id: string) => void;
}) {
    const t = useTranslation();
    const [name, setName] = useState('');
    const [warnedName, setWarnedName] = useState<string | null>(null);
    const [warnings, setWarnings] = useState<string[]>([]);
    const tidy = (value: string) => value.trim().replace(/\s+/g, ' ');
    const confirming = warnedName !== null && warnedName === tidy(name);

    const onSuccess = (page: Page) => {
        const flash = page.flash as {
            item_warnings?: {
                name: string;
                similar: { name: string; path: string }[];
                keywords: string[];
            };
            created_item?: { id: string };
        };

        if (flash.item_warnings) {
            setWarnedName(flash.item_warnings.name);
            setWarnings([
                ...flash.item_warnings.similar.map((other) =>
                    t('master_data.items.warning_similar', {
                        name: other.name,
                        path: other.path,
                    }),
                ),
                ...flash.item_warnings.keywords.map((keyword) =>
                    t('master_data.items.warning_keyword', { keyword }),
                ),
            ]);

            return;
        }

        if (flash.created_item) {
            onCreated(flash.created_item.id);
        }

        setName('');
        setWarnedName(null);
        onOpenChange(false);
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>
                        {t('asset_create.add_item_type_title')}
                    </DialogTitle>
                </DialogHeader>
                <Form
                    {...ItemController.storeFromWizard.form(subcategory.id)}
                    options={{ preserveState: true, preserveScroll: true }}
                    onSuccess={onSuccess}
                    className="flex flex-col gap-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="wizard-item-category">
                                    {t('master_data.items.category')}
                                </Label>
                                <Input
                                    id="wizard-item-category"
                                    value={categoryLabel}
                                    disabled
                                />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="wizard-item-name">
                                    {t('master_data.items.name')}
                                </Label>
                                <Input
                                    id="wizard-item-name"
                                    name="name"
                                    value={name}
                                    onChange={(event) =>
                                        setName(event.target.value)
                                    }
                                    maxLength={100}
                                    required
                                    autoFocus
                                />
                                <InputError message={errors.name} />
                            </div>
                            {confirming && (
                                <div
                                    role="alert"
                                    className="border-warning-600 bg-warning-200 text-warning-800 dark:border-warning-500 dark:bg-warning-900 dark:text-warning-200 flex gap-2 border-y-2 px-3 py-2.5 text-[13px]"
                                >
                                    <input
                                        type="hidden"
                                        name="confirm_name"
                                        value={warnedName ?? ''}
                                    />
                                    <TriangleAlert
                                        className="mt-0.5 size-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                    <div className="flex flex-col gap-1">
                                        <p className="font-extrabold">
                                            {t(
                                                'master_data.items.warning_title',
                                            )}
                                        </p>
                                        {warnings.map((line) => (
                                            <p key={line}>{line}</p>
                                        ))}
                                        <p>
                                            {t(
                                                'master_data.items.warning_note',
                                            )}
                                        </p>
                                    </div>
                                </div>
                            )}
                            <p className="text-foreground text-xs">
                                {t('master_data.items.name_hint')}
                            </p>
                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button type="button" variant="outline">
                                        {t('master_data.form.cancel')}
                                    </Button>
                                </DialogClose>
                                <Button type="submit" disabled={processing}>
                                    {confirming
                                        ? t('master_data.items.save_anyway')
                                        : t('master_data.form.save')}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

/**
 * Tambah Mitra Supplier langsung dari draft aset. Isian wajib sama dengan
 * master Mitra (SavePartnerRequest); peran otomatis Supplier. Hanya dirender
 * bagi yang berhak mengelola Mitra (BR-152).
 */
function AddPartnerDialog({
    open,
    onOpenChange,
    onCreated,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCreated: (id: string) => void;
}) {
    const t = useTranslation();

    const fields = [
        ['name', 'name', 150],
        ['bank_account', 'bank_account', 100],
        ['contact_pic', 'contact_pic', 150],
        ['address', 'address', 500],
    ] as const;

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>
                        {t('asset_create.add_partner_title')}
                    </DialogTitle>
                </DialogHeader>
                <Form
                    {...PartnerController.storeFromWizard.form()}
                    options={{ preserveState: true, preserveScroll: true }}
                    resetOnSuccess
                    onSuccess={(page: Page) => {
                        const flash = page.flash as {
                            created_partner?: { id: string };
                        };

                        if (flash.created_partner) {
                            onCreated(flash.created_partner.id);
                        }

                        onOpenChange(false);
                    }}
                    className="flex flex-col gap-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <input type="hidden" name="role" value="supplier" />
                            {fields.map(([name, key, max]) => (
                                <div key={name} className="grid gap-2">
                                    <Label htmlFor={`wizard-partner-${name}`}>
                                        {t(`master_data.partners.${key}`)}
                                    </Label>
                                    <Input
                                        id={`wizard-partner-${name}`}
                                        name={name}
                                        maxLength={max}
                                        required
                                        autoFocus={name === 'name'}
                                    />
                                    <InputError message={errors[name]} />
                                </div>
                            ))}
                            <p className="text-foreground/70 text-xs">
                                {t('asset_create.add_partner_hint')}
                            </p>
                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button type="button" variant="outline">
                                        {t('master_data.form.cancel')}
                                    </Button>
                                </DialogClose>
                                <Button type="submit" disabled={processing}>
                                    {t('master_data.form.save')}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
