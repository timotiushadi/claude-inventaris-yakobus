import { useState } from 'react';
import CustomFieldController from '@/actions/App/Http/Controllers/MasterData/CustomFieldController';
import InputError from '@/components/input-error';
import { BooleanField } from '@/components/master-data/boolean-field';
import { ChoiceField } from '@/components/master-data/choice-field';
import { DiscardRowButton } from '@/components/master-data/discard-row-button';
import { MasterEditDialog } from '@/components/master-data/master-edit-dialog';
import { ScopeNotice } from '@/components/master-data/scope-notice';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/lib/translations';

export type CustomFieldRow = {
    id: string;
    name: string;
    data_type: string;
    options: string[];
    is_required: boolean;
    sort_order: number;
    is_active: boolean;
    /** Tipe data terkunci karena field sudah dipakai aset (3.3b-C). */
    type_locked: boolean;
    usage: number;
};

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    category: { id: string; label: string };
    field: CustomFieldRow | null;
    types: string[];
    nextOrder: number;
};

/**
 * Dialog tambah/ubah Custom Field (Figma halaman 3 "Dialog · Tambah/Ubah
 * Custom Field"; FR-02). Kolom Pilihan hanya muncul untuk tipe Pilihan dan
 * dikirim sebagai teks satu pilihan per baris. Tipe data field yang sudah
 * dipakai aset terkunci: kolomnya nonaktif dan nilainya tetap dikirim
 * lewat input tersembunyi (3.3b-C).
 */
export function CustomFieldDialog({
    open,
    onOpenChange,
    category,
    field,
    types,
    nextOrder,
}: Props) {
    const t = useTranslation();
    const [type, setType] = useState(field?.data_type ?? '');
    const locked = field?.type_locked ?? false;

    return (
        <MasterEditDialog
            open={open}
            onOpenChange={onOpenChange}
            wide
            title={
                field
                    ? t('master_data.custom_fields.edit_title')
                    : t('master_data.custom_fields.add_title')
            }
            form={
                field
                    ? CustomFieldController.update.form(field.id)
                    : CustomFieldController.store.form(category.id)
            }
            extraAction={
                field && (
                    <DiscardRowButton
                        url={CustomFieldController.destroy().url}
                        id={field.id}
                        name={field.name}
                        onDone={() => onOpenChange(false)}
                    />
                )
            }
        >
            {({ errors }) => (
                <>
                    <ScopeNotice scope="shared" />
                    <p className="text-foreground text-[13px]">
                        {t('master_data.custom_fields.category')}:{' '}
                        {category.label}
                    </p>

                    <div className="grid gap-2">
                        <Label htmlFor="field-name">
                            {t('master_data.custom_fields.form.name')}
                        </Label>
                        <Input
                            id="field-name"
                            name="name"
                            defaultValue={field?.name ?? ''}
                            maxLength={64}
                            required
                            autoFocus
                        />
                        <InputError message={errors.name} />
                    </div>

                    {locked ? (
                        <div className="grid gap-2">
                            <Label htmlFor="field-type-locked">
                                {t('master_data.custom_fields.form.type')}
                            </Label>
                            <input
                                type="hidden"
                                name="data_type"
                                value={type}
                            />
                            <Input
                                id="field-type-locked"
                                value={t(
                                    `master_data.custom_fields.types.${type}`,
                                )}
                                disabled
                            />
                            <p className="text-foreground/70 text-xs">
                                {t(
                                    'master_data.custom_fields.form.type_locked',
                                )}
                            </p>
                            <InputError message={errors.data_type} />
                        </div>
                    ) : (
                        <ChoiceField
                            name="data_type"
                            label={t('master_data.custom_fields.form.type')}
                            value={type}
                            onChange={setType}
                            options={types.map((value) => ({
                                value,
                                label: t(
                                    `master_data.custom_fields.types.${value}`,
                                ),
                            }))}
                            placeholder={t(
                                'master_data.custom_fields.form.type_placeholder',
                            )}
                            error={errors.data_type}
                        />
                    )}

                    {type === 'choice' && (
                        <div className="grid gap-2">
                            <Label htmlFor="field-options">
                                {t('master_data.custom_fields.form.options')}
                            </Label>
                            <textarea
                                id="field-options"
                                name="options_text"
                                defaultValue={(field?.options ?? []).join('\n')}
                                rows={5}
                                className="border-input focus-visible:border-ring focus-visible:ring-ring/50 w-full rounded-md border bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:ring-[3px] md:text-sm"
                            />
                            <p className="text-foreground/70 text-xs">
                                {t(
                                    'master_data.custom_fields.form.options_hint',
                                )}
                            </p>
                            <InputError
                                message={
                                    errors.options ??
                                    Object.entries(errors).find(([key]) =>
                                        key.startsWith('options.'),
                                    )?.[1]
                                }
                            />
                        </div>
                    )}

                    <BooleanField
                        name="is_required"
                        label={t('master_data.custom_fields.form.required')}
                        defaultChecked={field?.is_required ?? false}
                    />

                    <div className="grid gap-2">
                        <Label htmlFor="field-order">
                            {t('master_data.custom_fields.form.order')}
                        </Label>
                        <Input
                            id="field-order"
                            name="sort_order"
                            type="number"
                            min={1}
                            max={999}
                            defaultValue={field?.sort_order ?? nextOrder}
                        />
                        <p className="text-foreground/70 text-xs">
                            {t('master_data.custom_fields.form.order_hint')}
                        </p>
                        <InputError message={errors.sort_order} />
                    </div>

                    {field && (
                        <BooleanField
                            name="is_active"
                            label={t('master_data.form.active')}
                            defaultChecked={field.is_active}
                        />
                    )}
                </>
            )}
        </MasterEditDialog>
    );
}
