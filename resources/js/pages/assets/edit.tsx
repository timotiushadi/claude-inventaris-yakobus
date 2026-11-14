import { Head, Link, router, useForm } from '@inertiajs/react';
import { ImageOff } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import AssetController from '@/actions/App/Http/Controllers/Assets/AssetController';
import AssetEditController from '@/actions/App/Http/Controllers/Assets/AssetEditController';
import { AcquisitionDateFields } from '@/components/assets/acquisition-date-fields';
import { AddItemTypeDialog } from '@/components/assets/add-item-type-dialog';
import { AddPartnerDialog } from '@/components/assets/add-partner-dialog';
import {
    AssetErrorSummary,
    buildErrorLinks,
} from '@/components/assets/asset-error-summary';
import type { ErrorTarget } from '@/components/assets/asset-error-summary';
import {
    FieldError,
    SelectField,
    TextField,
} from '@/components/assets/asset-form-fields';
import { AssetFormSection } from '@/components/assets/asset-form-section';
import type {
    CustomField,
    Option,
    Subcategory,
} from '@/components/assets/asset-form-types';
import { AssetLockedField } from '@/components/assets/asset-locked-field';
import { AssetValueReadonlyPanel } from '@/components/assets/asset-value-readonly-panel';
import type { ReadonlyValues } from '@/components/assets/asset-value-readonly-panel';
import { CustomFieldInput } from '@/components/assets/custom-field-input';
import { PhotoTile } from '@/components/assets/photo-tile';
import { StatusBadge } from '@/components/assets/status-badge';
import type { AssetStatus } from '@/components/assets/status-badge';
import { Button } from '@/components/ui/button';
import { compressImage } from '@/lib/compress-image';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';

type EditOption = Option & { inactive: boolean };

type Props = {
    asset: {
        id: string;
        master_item_id: string;
        name_note: string | null;
        brand: string | null;
        model_type: string | null;
        serial_number: string | null;
        acquired_day: number | null;
        acquired_month: number | null;
        acquired_year: number | null;
        division_id: string;
        unit_type: string;
        acquisition_source: string | null;
        invoice_number: string | null;
        purchase_date: string | null;
        mitra_id: string | null;
        donor_id: string | null;
        requires_photo: boolean;
        imported_without_photo: boolean;
        custom_fields: (CustomField & { value: string | null })[];
        photos: { id: string; url: string; is_primary: boolean }[];
    };
    locked: {
        asset_number: string;
        category: string;
        subcategory: string;
        room: string;
        status: string;
    };
    status_badge: AssetStatus;
    readonly: ReadonlyValues;
    options: {
        items: EditOption[];
        divisions: EditOption[];
        suppliers: EditOption[];
        donors: EditOption[];
    };
    subcategory_id: string;
    restricted: boolean;
    restricted_reason: string | null;
    restricted_fields: string[];
    /** Aset hasil Terima Hibah antar tenant (5.6b): sumber dan tanggal perolehan dikunci server. */
    grant_locked?: boolean;
    origin_asset_number?: string | null;
    updated_at: string | null;
    today: string;
    maxPhotos: number;
    canAddItemType: boolean;
    canAddPartner: boolean;
};

type NewPhoto = { file: File; preview: string };

/** id field yang dituju tautan ringkasan galat, per kunci galat server. */
const FIELD_IDS: Record<string, string> = {
    master_item_id: 'asset-item',
    name_note: 'asset-name-note',
    brand: 'asset-brand',
    model_type: 'asset-model-type',
    serial_number: 'asset-serial',
    division_id: 'asset-division',
    unit_type: 'asset-unit-type-0',
    acquired_day: 'asset-acquired-day',
    acquired_month: 'asset-acquired-month',
    acquired_year: 'asset-acquired-year',
    acquisition_source: 'asset-source-0',
    invoice_number: 'asset-invoice-number',
    purchase_date: 'asset-purchase-date',
    mitra_id: 'asset-supplier',
    donor_id: 'asset-donor',
};

/** Kunci galat -> field-nya; kunci yang tidak dikenal tampil sebagai teks biasa. */
function resolveTarget(key: string): ErrorTarget | null {
    if (key.startsWith('custom_fields.')) {
        return { id: `custom-field-${key.slice('custom_fields.'.length)}` };
    }

    if (
        key === 'photos' ||
        key.startsWith('photos.') ||
        key === 'remove_photos' ||
        key.startsWith('remove_photos.') ||
        key === 'primary_photo'
    ) {
        return { id: 'asset-photos-area' };
    }

    return FIELD_IDS[key] ? { id: FIELD_IDS[key] } : null;
}

/** Nilai isian teks; kosong menjadi string kosong (kunci tetap dikirim, lihat `submit`). */
function text(value: string | number | null | undefined): string {
    return value === null || value === undefined ? '' : String(value);
}

/**
 * Pilihan dua arah bergaya pil: terpilih berisi aksen berteks terang, tak
 * terpilih bergaris tepi. Memakai radio asli (disembunyikan secara visual)
 * supaya papan ketik dan pembaca layar bekerja tanpa kode tambahan.
 */
function TogglePill({
    id,
    name,
    legend,
    value,
    options,
    onChange,
    disabled = false,
    hideLegend = false,
    errorId,
    hintId,
}: {
    /** Dasar id radio (`{id}-0`, `{id}-1`), sasaran tautan ringkasan galat. */
    id: string;
    /** Id pesan galat field ini, dirujuk `aria-describedby`. */
    errorId?: string;
    /** Id keterangan kecil di bawah pilihan, dirujuk `aria-describedby` bersama galat. */
    hintId?: string;
    name: string;
    legend: string;
    hideLegend?: boolean;
    value: string;
    options: Option[];
    onChange: (value: string) => void;
    disabled?: boolean;
}) {
    return (
        <fieldset
            className={cn('grid gap-2', disabled && 'opacity-[.45]')}
            disabled={disabled}
            aria-describedby={
                [errorId, hintId].filter(Boolean).join(' ') || undefined
            }
        >
            <legend className={hideLegend ? 'sr-only' : 'text-sm font-medium'}>
                {legend}
            </legend>
            <div className="flex flex-wrap gap-2">
                {options.map((option, index) => (
                    <label key={option.id} className="relative">
                        <input
                            id={`${id}-${index}`}
                            type="radio"
                            name={name}
                            value={option.id}
                            checked={value === option.id}
                            onChange={() => onChange(option.id)}
                            className="peer sr-only"
                        />
                        <span className="border-foreground text-foreground hover:bg-ink/[0.07] peer-checked:bg-accent-700 peer-checked:hover:bg-accent-700 peer-checked:border-accent-700 peer-focus-visible:outline-ring peer-disabled:peer-checked:hover:bg-accent-700 inline-flex min-h-[44px] cursor-pointer items-center border px-4 text-sm font-bold peer-checked:text-white peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-disabled:cursor-not-allowed peer-disabled:hover:bg-transparent">
                            {option.label}
                        </span>
                    </label>
                ))}
            </div>
        </fieldset>
    );
}

/** Tautan kecil bergaya aksen yang membuka dialog Tambah (bukan tombol berbingkai). */
function AddLink({
    onClick,
    children,
}: {
    onClick: () => void;
    children: ReactNode;
}) {
    return (
        <button
            type="button"
            onClick={onClick}
            className="text-accent-700 min-h-[44px] self-start text-xs font-semibold underline underline-offset-2 sm:min-h-0"
        >
            {children}
        </button>
    );
}

/**
 * SCR-C11 Edit Aset (`asset_edit`), checkpoint 4.4b. Satu halaman bersekat
 * (bukan wizard). Nomor aset, Kategori, Ruangan, dan status hanya tampil;
 * nilai uang baca-saja (G-23); aset berstatus milik proses hanya boleh
 * mengubah keterangan, Custom Field, dan foto (G-24).
 *
 * Server memperlakukan kunci yang TIDAK dikirim sebagai "tidak diubah", jadi
 * mengosongkan isian harus tetap mengirim kuncinya dengan nilai kosong:
 * semua isian yang dapat diubah selalu dikirim, kecuali bagian yang terkunci
 * status (tidak dikirim sama sekali).
 */
export default function AssetEdit({
    asset,
    locked,
    status_badge: statusBadge,
    readonly: values,
    options,
    subcategory_id: subcategoryId,
    restricted,
    restricted_fields: restrictedFields,
    grant_locked: grantLocked = false,
    origin_asset_number: originAssetNumber = null,
    updated_at: updatedAt,
    today,
    maxPhotos,
    canAddItemType,
    canAddPartner,
}: Props) {
    const t = useTranslation();
    const summaryRef = useRef<HTMLDivElement>(null);
    // Penjaga kirim ganda selain `processing`, yang baru menyala setelah render berikutnya.
    const submittingRef = useRef(false);
    const newPhotosRef = useRef<NewPhoto[]>([]);
    const [existingPhotos, setExistingPhotos] = useState(asset.photos);
    const [newPhotos, setNewPhotos] = useState<NewPhoto[]>([]);
    const [addingItem, setAddingItem] = useState(false);
    const [addingPartner, setAddingPartner] = useState(false);

    const form = useForm({
        updated_at: updatedAt ?? '',
        master_item_id: text(asset.master_item_id),
        name_note: text(asset.name_note),
        brand: text(asset.brand),
        model_type: text(asset.model_type),
        serial_number: text(asset.serial_number),
        acquired_day: text(asset.acquired_day),
        acquired_month: text(asset.acquired_month),
        acquired_year: text(asset.acquired_year),
        division_id: text(asset.division_id),
        unit_type: text(asset.unit_type),
        acquisition_source: text(asset.acquisition_source),
        invoice_number: text(asset.invoice_number),
        purchase_date: text(asset.purchase_date),
        mitra_id: text(asset.mitra_id),
        donor_id: text(asset.donor_id),
        custom_fields: Object.fromEntries(
            asset.custom_fields.map((field) => [field.id, text(field.value)]),
        ) as Record<string, string>,
        photos: [] as File[],
        remove_photos: [] as string[],
        // Kosong = tidak memilih ulang; server mempertahankan foto utama lama.
        primary_photo: '',
    });
    const { data, setData, errors, processing } = form;
    const errorOf = (key: string): string | undefined =>
        (errors as Record<string, string | undefined>)[key];

    const isLocked = (key: string) =>
        restricted && restrictedFields.includes(key);
    // Butir ringkasan: satu per pesan berbeda, masing-masing bertaut ke fieldnya.
    const errorLinks = buildErrorLinks(
        errors as Record<string, string | undefined>,
        resolveTarget,
    );
    const errorCount = Object.keys(errors).length;
    const stale = errorOf('updated_at') !== undefined;

    // Pindahkan fokus ke ringkasan galat supaya pembaca layar dan papan ketik
    // langsung sampai pada apa yang perlu diperbaiki.
    useEffect(() => {
        if (errorCount > 0) {
            summaryRef.current?.focus();
        }
    }, [errors, errorCount]);

    // Pratinjau foto baru memakai object URL; bebaskan saat halaman dilepas.
    useEffect(() => {
        newPhotosRef.current = newPhotos;
    }, [newPhotos]);
    useEffect(
        () => () =>
            newPhotosRef.current.forEach((photo) =>
                URL.revokeObjectURL(photo.preview),
            ),
        [],
    );

    const labelOf = (list: EditOption[], id: string) => {
        const found = list.find((option) => option.id === id);

        return found
            ? found.inactive
                ? `${found.label} ${t('asset_edit.fields.inactive_suffix')}`
                : found.label
            : t('asset_edit.values.empty');
    };
    const selectable = (list: EditOption[]): Option[] =>
        list.map((option) => ({
            id: option.id,
            label: option.inactive
                ? `${option.label} ${t('asset_edit.fields.inactive_suffix')}`
                : option.label,
        }));
    const lockedNote = t('asset_edit.restricted.field_note', {
        status: locked.status,
    });

    const photoCount = existingPhotos.length + newPhotos.length;
    const explicitPrimary = data.primary_photo;
    const explicitValid = explicitPhotoIsValid(
        explicitPrimary,
        existingPhotos,
        newPhotos.length,
    );
    const shownPrimary = explicitValid
        ? explicitPrimary
        : (existingPhotos.find((photo) => photo.is_primary)?.id ??
          existingPhotos[0]?.id ??
          (newPhotos.length > 0 ? 'new:0' : ''));

    const addFiles = async (files: FileList | null) => {
        if (!files) {
            return;
        }

        const room = Math.max(0, maxPhotos - photoCount);
        const picked = await Promise.all(
            Array.from(files)
                .slice(0, room)
                .map((file) => compressImage(file)),
        );
        const next = [
            ...newPhotos,
            ...picked.map((file) => ({
                file,
                preview: URL.createObjectURL(file),
            })),
        ];
        setNewPhotos(next);
        setData(
            'photos',
            next.map((photo) => photo.file),
        );
    };

    // S-01: Kategori wajib foto -> foto terakhir yang tersimpan tidak dapat
    // dihapus selama belum ada foto baru penggantinya.
    const lastPhotoLocked =
        asset.requires_photo &&
        existingPhotos.length === 1 &&
        newPhotos.length === 0;

    const removeExisting = (id: string) => {
        if (lastPhotoLocked) {
            return;
        }

        setExistingPhotos((current) =>
            current.filter((photo) => photo.id !== id),
        );
        setData((current) => ({
            ...current,
            remove_photos: [...current.remove_photos, id],
            primary_photo:
                current.primary_photo === id ? '' : current.primary_photo,
        }));
    };

    const removeNew = (index: number) => {
        const removed = newPhotos[index];

        if (removed) {
            URL.revokeObjectURL(removed.preview);
        }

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

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (processing || submittingRef.current) {
            return;
        }

        submittingRef.current = true;

        form.transform((current) => {
            const sent: Record<string, unknown> = { ...current };

            if (restricted) {
                // Bagian yang dikunci status tidak dikirim: server mengisinya dari nilai tersimpan.
                restrictedFields.forEach((key) => delete sent[key]);
            } else if (current.acquisition_source === 'donasi') {
                sent.invoice_number = '';
                sent.purchase_date = '';
                sent.mitra_id = '';
            } else if (current.acquisition_source === 'pembelian') {
                sent.donor_id = '';
            }

            return sent;
        });

        form.post(AssetEditController.update(asset.id).url, {
            forceFormData: true,
            preserveState: true,
            preserveScroll: true,
            onFinish: () => {
                submittingRef.current = false;
            },
        });
    };

    const reload = () =>
        router.visit(AssetEditController.edit(asset.id).url, {
            preserveState: false,
        });

    const dateText = [
        data.acquired_day,
        data.acquired_month,
        data.acquired_year,
    ]
        .filter(Boolean)
        .join('/');
    // Aset hasil hibah: opsi ketiga tampil terpilih dan terkunci (nilai yang sama terkirim, server menolak yang beda).
    const sources: Option[] = [
        'pembelian',
        'donasi',
        ...(grantLocked ? ['hibah_antar_tenant'] : []),
    ].map((value) => ({
        id: value,
        label: t(`asset_create.fields.sources.${value}`),
    }));
    const unitTypes: Option[] = ['benda_sendiri', 'wadah_set'].map((value) => ({
        id: value,
        label: t(`asset_edit.fields.unit_types.${value}`),
    }));
    const subcategory: Subcategory = {
        id: subcategoryId,
        name: locked.subcategory,
        requires_photo: asset.requires_photo,
        default_useful_life_years: null,
        default_tax_group: null,
        custom_fields: [],
        items: [],
    };
    const photoError =
        errorOf('photos') ??
        errorOf('remove_photos') ??
        errorOf('primary_photo') ??
        Object.entries(errors).find(([key]) => key.startsWith('photos.'))?.[1];

    // Urutan tampil foto (tersimpan lalu baru) untuk zoom antar foto.
    const zoomPhotos = [
        ...existingPhotos.map((photo) => ({
            url: photo.url,
            isPrimary: shownPrimary === photo.id,
        })),
        ...newPhotos.map((photo, index) => ({
            url: photo.preview,
            isPrimary: shownPrimary === `new:${index}`,
        })),
    ];

    return (
        <>
            <Head title={t('asset_edit.head_title')} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div className="flex max-w-3xl flex-wrap items-start justify-between gap-3">
                    <div className="grid gap-1">
                        <h1 className="text-h5 text-foreground font-extrabold">
                            {t('asset_edit.title')} —{' '}
                            <span className="font-mono">
                                {locked.asset_number}
                            </span>
                        </h1>
                        <p className="text-foreground/70 text-sm">
                            {t('asset_edit.subtitle')}
                        </p>
                    </div>
                    <StatusBadge status={statusBadge} />
                </div>

                <form
                    onSubmit={submit}
                    noValidate
                    className="flex max-w-3xl flex-col gap-8"
                >
                    {restricted && (
                        <div className="bg-surface text-foreground grid gap-1 px-3 py-2.5 text-[13px]">
                            <p className="font-bold">
                                {t('asset_edit.restricted.title', {
                                    status: locked.status,
                                })}
                            </p>
                            <p>{t('asset_edit.restricted.detail')}</p>
                        </div>
                    )}

                    {stale ? (
                        <div
                            ref={summaryRef}
                            tabIndex={-1}
                            role="alert"
                            className="border-destructive bg-destructive/10 text-foreground grid gap-1 border-2 px-3 py-2.5 text-[13px]"
                        >
                            <p className="text-destructive font-bold">
                                {t('asset_edit.errors.stale_title')}
                            </p>
                            <p>{t('asset_edit.errors.stale_detail')}</p>
                        </div>
                    ) : (
                        errorLinks.length > 0 && (
                            <AssetErrorSummary
                                ref={summaryRef}
                                title={t('asset_edit.errors.summary', {
                                    count: errorLinks.length,
                                })}
                                links={errorLinks}
                            />
                        )
                    )}

                    <AssetFormSection
                        id="asset-edit-identity"
                        title={t('asset_edit.sections.identity')}
                        description={t('asset_edit.sections.identity_note')}
                    >
                        <div className="grid gap-4 sm:grid-cols-2">
                            <AssetLockedField
                                label={t('asset_edit.fields.asset_number')}
                                value={locked.asset_number}
                                mono
                            />
                            <AssetLockedField
                                label={t('asset_edit.fields.room')}
                                value={locked.room}
                                note={t('asset_edit.fields.room_note')}
                            />
                            <AssetLockedField
                                label={t('asset_edit.fields.category')}
                                value={locked.category}
                                note={t('asset_edit.fields.category_note')}
                            />
                            <AssetLockedField
                                label={t('asset_edit.fields.subcategory')}
                                value={locked.subcategory}
                            />
                        </div>
                    </AssetFormSection>

                    <AssetFormSection
                        id="asset-edit-item"
                        title={t('asset_edit.sections.item')}
                    >
                        <div className="grid gap-4 sm:grid-cols-2">
                            {isLocked('master_item_id') ? (
                                <AssetLockedField
                                    label={t('asset_edit.fields.item')}
                                    value={labelOf(
                                        options.items,
                                        data.master_item_id,
                                    )}
                                    note={lockedNote}
                                />
                            ) : (
                                <div className="grid content-start gap-1">
                                    <SelectField
                                        id="asset-item"
                                        label={t('asset_edit.fields.item')}
                                        value={data.master_item_id}
                                        placeholder={t(
                                            'asset_create.placeholders.choose',
                                        )}
                                        options={selectable(options.items)}
                                        onChange={(id) =>
                                            setData('master_item_id', id)
                                        }
                                        error={errorOf('master_item_id')}
                                    />
                                    {canAddItemType && (
                                        <AddLink
                                            onClick={() => setAddingItem(true)}
                                        >
                                            {t('asset_edit.add_item_type')}
                                        </AddLink>
                                    )}
                                </div>
                            )}
                            <TextField
                                id="asset-name-note"
                                label={t('asset_edit.fields.name_note')}
                                value={data.name_note}
                                maxLength={255}
                                onChange={(value) =>
                                    setData('name_note', value)
                                }
                                error={errorOf('name_note')}
                            />
                            <TextField
                                id="asset-brand"
                                label={t('asset_create.fields.brand')}
                                value={data.brand}
                                maxLength={100}
                                onChange={(value) => setData('brand', value)}
                                error={errorOf('brand')}
                            />
                            <TextField
                                id="asset-model-type"
                                label={t('asset_create.fields.model_type')}
                                value={data.model_type}
                                maxLength={100}
                                onChange={(value) =>
                                    setData('model_type', value)
                                }
                                error={errorOf('model_type')}
                            />
                            <TextField
                                id="asset-serial"
                                label={t('asset_edit.fields.serial_number')}
                                value={data.serial_number}
                                maxLength={100}
                                onChange={(value) =>
                                    setData('serial_number', value)
                                }
                                error={errorOf('serial_number')}
                            />
                            {isLocked('division_id') ? (
                                <AssetLockedField
                                    label={t('asset_edit.fields.division')}
                                    value={labelOf(
                                        options.divisions,
                                        data.division_id,
                                    )}
                                    note={lockedNote}
                                />
                            ) : (
                                <SelectField
                                    id="asset-division"
                                    label={t('asset_edit.fields.division')}
                                    value={data.division_id}
                                    placeholder={t(
                                        'asset_create.placeholders.choose',
                                    )}
                                    options={selectable(options.divisions)}
                                    onChange={(id) =>
                                        setData('division_id', id)
                                    }
                                    error={errorOf('division_id')}
                                />
                            )}
                        </div>

                        <div className="grid gap-2">
                            <TogglePill
                                id="asset-unit-type"
                                errorId={
                                    errorOf('unit_type')
                                        ? 'unit-type-error'
                                        : undefined
                                }
                                hintId={
                                    isLocked('unit_type')
                                        ? undefined
                                        : 'unit-type-hint'
                                }
                                name="unit_type"
                                legend={t('asset_edit.fields.unit_type')}
                                value={data.unit_type}
                                options={unitTypes}
                                disabled={isLocked('unit_type')}
                                onChange={(value) =>
                                    setData('unit_type', value)
                                }
                            />
                            {!isLocked('unit_type') && (
                                <p
                                    id="unit-type-hint"
                                    className="text-foreground/70 text-xs"
                                >
                                    {t('asset_edit.fields.unit_type_hint')}
                                </p>
                            )}
                            <FieldError
                                id="unit-type"
                                message={errorOf('unit_type')}
                            />
                        </div>
                    </AssetFormSection>

                    <AssetFormSection
                        id="asset-edit-acquisition"
                        title={t('asset_edit.sections.acquisition')}
                    >
                        {grantLocked && (
                            <p
                                data-grant-locked
                                className="bg-surface text-foreground px-3 py-2.5 text-[13px]"
                            >
                                {t('asset_edit.grant_locked', {
                                    number: originAssetNumber ?? '—',
                                })}
                            </p>
                        )}

                        {isLocked('acquired_year') || grantLocked ? (
                            <AssetLockedField
                                label={t('asset_edit.fields.acquired_date')}
                                value={dateText || t('asset_edit.values.empty')}
                                note={
                                    grantLocked
                                        ? t('asset_edit.grant_locked_field')
                                        : lockedNote
                                }
                            />
                        ) : (
                            <AcquisitionDateFields
                                id="asset-acquired"
                                label={t('asset_edit.fields.acquired_date')}
                                hint={t('asset_edit.fields.acquired_date_hint')}
                                day={data.acquired_day}
                                month={data.acquired_month}
                                year={data.acquired_year}
                                onDayChange={(value) =>
                                    setData('acquired_day', value)
                                }
                                onMonthChange={(value) =>
                                    setData('acquired_month', value)
                                }
                                onYearChange={(value) =>
                                    setData('acquired_year', value)
                                }
                                error={
                                    errorOf('acquired_day') ??
                                    errorOf('acquired_month') ??
                                    errorOf('acquired_year')
                                }
                            />
                        )}

                        <div className="grid gap-2">
                            <h3 className="text-foreground text-sm font-bold">
                                {t('asset_edit.sections.source')}
                            </h3>
                            <TogglePill
                                id="asset-source"
                                errorId={
                                    errorOf('acquisition_source')
                                        ? 'acquisition-source-error'
                                        : undefined
                                }
                                name="acquisition_source"
                                legend={t('asset_edit.sections.source')}
                                hideLegend
                                value={data.acquisition_source}
                                options={sources}
                                disabled={
                                    isLocked('acquisition_source') ||
                                    grantLocked
                                }
                                onChange={(value) =>
                                    setData('acquisition_source', value)
                                }
                            />
                            <FieldError
                                id="acquisition-source"
                                message={errorOf('acquisition_source')}
                            />
                        </div>

                        {data.acquisition_source === 'pembelian' &&
                            (isLocked('mitra_id') ? (
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <AssetLockedField
                                        label={t('asset_edit.fields.supplier')}
                                        value={labelOf(
                                            options.suppliers,
                                            data.mitra_id,
                                        )}
                                        note={lockedNote}
                                    />
                                    <AssetLockedField
                                        label={t(
                                            'asset_edit.fields.invoice_number',
                                        )}
                                        value={
                                            data.invoice_number ||
                                            t('asset_edit.values.empty')
                                        }
                                    />
                                    <AssetLockedField
                                        label={t(
                                            'asset_edit.fields.purchase_date',
                                        )}
                                        value={
                                            data.purchase_date ||
                                            t('asset_edit.values.empty')
                                        }
                                    />
                                </div>
                            ) : (
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="grid content-start gap-1">
                                        <SelectField
                                            id="asset-supplier"
                                            label={t(
                                                'asset_edit.fields.supplier',
                                            )}
                                            value={data.mitra_id}
                                            placeholder={t(
                                                'asset_create.placeholders.choose',
                                            )}
                                            options={selectable(
                                                options.suppliers,
                                            )}
                                            onChange={(id) =>
                                                setData('mitra_id', id)
                                            }
                                            error={errorOf('mitra_id')}
                                        />
                                        {canAddPartner && (
                                            <AddLink
                                                onClick={() =>
                                                    setAddingPartner(true)
                                                }
                                            >
                                                {t('asset_edit.add_partner')}
                                            </AddLink>
                                        )}
                                    </div>
                                    <TextField
                                        id="asset-invoice-number"
                                        label={t(
                                            'asset_edit.fields.invoice_number',
                                        )}
                                        value={data.invoice_number}
                                        maxLength={100}
                                        onChange={(value) =>
                                            setData('invoice_number', value)
                                        }
                                        error={errorOf('invoice_number')}
                                    />
                                    <TextField
                                        id="asset-purchase-date"
                                        label={t(
                                            'asset_edit.fields.purchase_date',
                                        )}
                                        type="date"
                                        max={today}
                                        value={data.purchase_date}
                                        onChange={(value) =>
                                            setData('purchase_date', value)
                                        }
                                        error={errorOf('purchase_date')}
                                    />
                                </div>
                            ))}

                        {data.acquisition_source === 'donasi' &&
                            (isLocked('donor_id') ? (
                                <AssetLockedField
                                    label={t('asset_edit.fields.donor')}
                                    value={labelOf(
                                        options.donors,
                                        data.donor_id,
                                    )}
                                    note={lockedNote}
                                />
                            ) : (
                                <div className="grid sm:max-w-[calc(50%-0.5rem)]">
                                    <SelectField
                                        id="asset-donor"
                                        label={t('asset_edit.fields.donor')}
                                        hint={t(
                                            'asset_create.fields.donor_hint',
                                        )}
                                        value={data.donor_id}
                                        placeholder={t(
                                            'asset_create.placeholders.choose',
                                        )}
                                        options={selectable(options.donors)}
                                        onChange={(id) =>
                                            setData('donor_id', id)
                                        }
                                        error={errorOf('donor_id')}
                                    />
                                </div>
                            ))}
                    </AssetFormSection>

                    <AssetFormSection
                        id="asset-edit-values"
                        title={t('asset_edit.sections.values')}
                        description={t('asset_edit.sections.values_note')}
                    >
                        <AssetValueReadonlyPanel values={values} />
                    </AssetFormSection>

                    <AssetFormSection
                        id="asset-edit-custom-fields"
                        title={t('asset_edit.sections.custom_fields')}
                    >
                        {asset.custom_fields.length > 0 && (
                            <div className="grid gap-4 sm:grid-cols-2">
                                {asset.custom_fields.map((field) => (
                                    <CustomFieldInput
                                        key={field.id}
                                        field={field}
                                        value={
                                            data.custom_fields[field.id] ?? ''
                                        }
                                        error={errorOf(
                                            `custom_fields.${field.id}`,
                                        )}
                                        onChange={(value) =>
                                            setData('custom_fields', {
                                                ...data.custom_fields,
                                                [field.id]: value,
                                            })
                                        }
                                    />
                                ))}
                            </div>
                        )}
                    </AssetFormSection>

                    <AssetFormSection
                        id="asset-edit-photos"
                        title={t('asset_edit.sections.photos')}
                    >
                        <div
                            id="asset-photos-area"
                            tabIndex={-1}
                            className="grid gap-4"
                        >
                            <p className="text-foreground/70 text-xs">
                                {asset.requires_photo
                                    ? `${t('asset_edit.photos.required')} `
                                    : ''}
                                {t('asset_edit.photos.hint', {
                                    max: maxPhotos,
                                })}
                            </p>

                            {photoCount === 0 && (
                                <div className="bg-surface text-foreground/70 flex size-24 shrink-0 flex-col items-center justify-center gap-1 text-center text-[11px]">
                                    <ImageOff
                                        aria-hidden="true"
                                        className="size-5"
                                    />
                                    {t('asset_detail.no_photo')}
                                </div>
                            )}

                            <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                                {existingPhotos.map((photo, index) => (
                                    <PhotoTile
                                        key={photo.id}
                                        photos={zoomPhotos}
                                        index={index}
                                        zoomTitle={locked.asset_number}
                                        url={photo.url}
                                        primary={shownPrimary === photo.id}
                                        onPrimary={() =>
                                            setData('primary_photo', photo.id)
                                        }
                                        onRemove={() =>
                                            removeExisting(photo.id)
                                        }
                                        removeDisabled={lastPhotoLocked}
                                        removeDescribedBy="asset-photo-locked-note"
                                    />
                                ))}
                                {newPhotos.map((photo, index) => (
                                    <PhotoTile
                                        key={photo.preview}
                                        photos={zoomPhotos}
                                        index={existingPhotos.length + index}
                                        zoomTitle={locked.asset_number}
                                        url={photo.preview}
                                        primary={
                                            shownPrimary === `new:${index}`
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
                                {photoCount < maxPhotos && (
                                    <label className="border-divider text-foreground focus-within:outline-ring flex min-h-[44px] cursor-pointer items-center justify-center border-2 border-dashed p-4 text-sm font-semibold focus-within:outline-2 focus-within:outline-offset-2">
                                        {t('asset_edit.photos.add')}
                                        <input
                                            type="file"
                                            accept="image/*"
                                            multiple
                                            className="sr-only"
                                            aria-describedby={
                                                photoError
                                                    ? 'asset-photos-error'
                                                    : undefined
                                            }
                                            onChange={(event) => {
                                                void addFiles(
                                                    event.target.files,
                                                );
                                                event.target.value = '';
                                            }}
                                        />
                                    </label>
                                )}
                            </div>
                            {lastPhotoLocked && (
                                <p
                                    id="asset-photo-locked-note"
                                    className="text-foreground/70 text-xs"
                                >
                                    {t('asset_edit.photos.last_locked')}
                                </p>
                            )}
                            <FieldError
                                id="asset-photos"
                                message={photoError}
                            />
                        </div>
                    </AssetFormSection>

                    <div className="flex flex-wrap items-center justify-between gap-2 pt-2">
                        <Button variant="outline" asChild>
                            <Link href={AssetController.show(asset.id)}>
                                {t('asset_edit.actions.back')}
                            </Link>
                        </Button>
                        {stale ? (
                            <Button type="button" onClick={reload}>
                                {t('asset_edit.actions.reload')}
                            </Button>
                        ) : (
                            <Button type="submit" disabled={processing}>
                                {processing
                                    ? t('asset_edit.actions.saving')
                                    : t('asset_edit.actions.save')}
                            </Button>
                        )}
                    </div>
                </form>
            </div>

            {canAddPartner && !restricted && (
                <AddPartnerDialog
                    open={addingPartner}
                    onOpenChange={setAddingPartner}
                    onCreated={(id) => setData('mitra_id', id)}
                />
            )}

            {canAddItemType && !restricted && (
                <AddItemTypeDialog
                    open={addingItem}
                    onOpenChange={setAddingItem}
                    subcategory={subcategory}
                    categoryLabel={`${locked.category} › ${locked.subcategory}`}
                    onCreated={(id) => setData('master_item_id', id)}
                />
            )}
        </>
    );
}

/** Pilihan foto utama masih menunjuk foto yang ada (belum dihapus). */
function explicitPhotoIsValid(
    key: string,
    existing: { id: string }[],
    newCount: number,
): boolean {
    if (key === '') {
        return false;
    }

    if (key.startsWith('new:')) {
        return Number(key.slice(4)) < newCount;
    }

    return existing.some((photo) => photo.id === key);
}

// Fungsi (bukan objek) supaya remah roti kedua dapat menunjuk Detail Aset
// yang sedang diedit; Inertia memanggilnya dengan props halaman.
AssetEdit.layout = (props: { asset: { id: string } }) => ({
    breadcrumbs: [
        { titleKey: 'asset_breadcrumb.asset', href: AssetController.index() },
        {
            titleKey: 'asset_breadcrumb.edit',
            href: AssetController.show(props.asset.id),
        },
    ],
});
