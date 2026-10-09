import { useForm } from '@inertiajs/react';
import { useId, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import AssetTransferController from '@/actions/App/Http/Controllers/Assets/AssetTransferController';
import {
    Field,
    fieldClass,
    FormErrorBox,
    formLevelErrors,
    invalidClass,
} from '@/components/assets/child-items/form-parts';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { SearchableSelect } from '@/components/ui/searchable-select';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';

/** Aset yang dipindahkan, sebagaimana dilihat pengguna saat dialog dibuka. */
export type TransferAsset = {
    id: string;
    asset_number: string;
    /** Lokasi terkini; dibekukan saat dialog dibuka dan dikirim sebagai `expected_location_id`. */
    location_id: string;
    room: string;
    main_location: string | null;
};

/** `transfer_options` dari server (AssetTransferOptions). */
export type TransferOptions = {
    rooms: { id: string; label: string; main_location: string | null }[];
    reasons: { id: string; name: string }[];
};

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    asset: TransferAsset;
    options: TransferOptions;
};

/** Bidang yang punya tempatnya sendiri; sisanya (asset, expected_location_id, audit_period_confirmed) masuk kotak form. */
const FIELD_KEYS = ['to_location_id', 'master_transfer_reason_id'];

/**
 * Dialog Pindahkan Aset Permanen (SCR-F02, checkpoint 5.1b). Dipakai Detail
 * Aset dan kartu scan dengan props yang sama. Server yang menegakkan aturan;
 * dialog menampilkan galatnya dan tetap terbuka bila ada galat. Lokasi yang
 * dilihat pengguna dibekukan saat dialog dibuka dan dikirim sebagai
 * `expected_location_id`, jadi pemindahan yang sudah dilakukan orang lain
 * ditolak server (`stale_location`). Dialog Konfirmasi Periode Audit (BR-142)
 * belum dirender: kontrak G-71 selalu menjawab "tidak berjalan" sampai Fase 7.
 */
export function AssetTransferDialog({
    open,
    onOpenChange,
    asset,
    options,
}: Props) {
    const t = useTranslation();
    const [processing, setProcessing] = useState(false);

    // Dialog tidak boleh ditutup di tengah pengiriman.
    const handleOpenChange = (next: boolean) => {
        if (!processing) {
            onOpenChange(next);
        }
    };

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogContent
                className={cn(
                    'bg-ground max-h-[90vh] max-w-full gap-5 overflow-y-auto p-6 sm:max-w-[700px]',
                    // Tombol X bawaan tidak boleh tampak aktif saat dialog terkunci.
                    processing && '[&>button]:hidden',
                )}
            >
                <DialogHeader>
                    <DialogTitle className="text-[15px] font-bold">
                        {t('asset_transfer.title', {
                            number: asset.asset_number,
                        })}
                    </DialogTitle>
                    <DialogDescription className="text-foreground text-[13px]">
                        {t('asset_transfer.subtitle')}
                    </DialogDescription>
                </DialogHeader>

                {/* Isi hanya ada saat dialog terbuka, jadi lokasi beku dan isian mulai bersih di setiap pembukaan. */}
                <TransferForm
                    asset={asset}
                    options={options}
                    processing={processing}
                    setProcessing={setProcessing}
                    onCancel={() => handleOpenChange(false)}
                    onSaved={() => onOpenChange(false)}
                />
            </DialogContent>
        </Dialog>
    );
}

type FormProps = {
    asset: TransferAsset;
    options: TransferOptions;
    processing: boolean;
    setProcessing: (processing: boolean) => void;
    onCancel: () => void;
    onSaved: () => void;
};

function TransferForm({
    asset,
    options,
    processing,
    setProcessing,
    onCancel,
    onSaved,
}: FormProps) {
    const t = useTranslation();
    const uid = useId();
    const submitting = useRef(false);
    // Dibekukan saat dialog dibuka: lokasi yang dilihat pengguna, bukan yang terkini dari prop.
    const [seen] = useState({
        locationId: asset.location_id,
        room: asset.room,
        mainLocation: asset.main_location,
    });

    const form = useForm({
        to_location_id: '',
        master_transfer_reason_id: '',
    });
    const { data, setData, errors } = form;
    const busy = processing || form.processing;

    const { rooms, reasons } = options;
    const hasOptions = rooms.length > 0 && reasons.length > 0;
    const reasonChosen = reasons.some(
        (reason) => reason.id === data.master_transfer_reason_id,
    );
    const complete =
        rooms.some((room) => room.id === data.to_location_id) && reasonChosen;

    const id = (name: string) => `${uid}-${name}`;
    const describedBy = (
        name: 'to_location_id' | 'master_transfer_reason_id',
    ) => (errors[name] ? id(`${name}-error`) : undefined);

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (busy || submitting.current || !complete) {
            return;
        }

        submitting.current = true;

        form.transform((current) => ({
            to_location_id: current.to_location_id,
            master_transfer_reason_id: current.master_transfer_reason_id,
            expected_location_id: seen.locationId,
        }));

        form.post(AssetTransferController.store(asset.id).url, {
            preserveScroll: true,
            preserveState: true,
            onStart: () => setProcessing(true),
            onSuccess: onSaved,
            onFinish: () => {
                submitting.current = false;
                setProcessing(false);
            },
        });
    };

    const currentLocation = seen.mainLocation
        ? `${seen.mainLocation} › ${seen.room}`
        : seen.room;

    return (
        <form onSubmit={submit} className="flex flex-col gap-5" noValidate>
            <FormErrorBox
                title={t('asset_transfer.error_title')}
                messages={formLevelErrors(errors, FIELD_KEYS)}
            />

            <div className="grid gap-2">
                <span
                    id={id('current-label')}
                    className="text-foreground text-sm font-bold"
                >
                    {t('asset_transfer.current_location')}
                </span>
                <div
                    role="group"
                    aria-labelledby={id('current-label')}
                    className="bg-surface text-foreground flex min-h-11 items-center px-2.5 py-1.5 text-sm"
                >
                    {currentLocation}
                </div>
            </div>

            {hasOptions ? (
                <>
                    <Field>
                        <Label htmlFor={id('to_location_id')}>
                            {t('asset_transfer.destination')}
                        </Label>
                        <SearchableSelect
                            id={id('to_location_id')}
                            label={t('asset_transfer.destination_placeholder')}
                            value={data.to_location_id}
                            options={rooms.map((room) => ({
                                value: room.id,
                                label: room.label,
                                searchText: room.main_location ?? undefined,
                            }))}
                            onChange={(value) =>
                                setData('to_location_id', value)
                            }
                            invalid={Boolean(errors.to_location_id)}
                            describedBy={describedBy('to_location_id')}
                            texts={{
                                searchPlaceholder: t(
                                    'asset_transfer.destination_search.placeholder',
                                ),
                                allOption: t(
                                    'asset_transfer.destination_placeholder',
                                ),
                                empty: t(
                                    'asset_transfer.destination_search.empty',
                                ),
                                emptyDetail: t(
                                    'asset_transfer.destination_search.empty_detail',
                                ),
                                hint: (count) =>
                                    t(
                                        'asset_transfer.destination_search.hint',
                                        { count },
                                    ),
                                results: (count) =>
                                    t(
                                        'asset_transfer.destination_search.results',
                                        { count },
                                    ),
                                selected: (room) =>
                                    t(
                                        'asset_transfer.destination_search.selected',
                                        { room },
                                    ),
                            }}
                        />
                        <InputError
                            id={id('to_location_id-error')}
                            className="text-xs"
                            message={errors.to_location_id}
                        />
                    </Field>

                    <Field>
                        <Label htmlFor={id('master_transfer_reason_id')}>
                            {t('asset_transfer.reason')}
                        </Label>
                        <select
                            id={id('master_transfer_reason_id')}
                            value={
                                reasonChosen
                                    ? data.master_transfer_reason_id
                                    : ''
                            }
                            onChange={(event) =>
                                setData(
                                    'master_transfer_reason_id',
                                    event.target.value,
                                )
                            }
                            required
                            aria-invalid={
                                errors.master_transfer_reason_id
                                    ? true
                                    : undefined
                            }
                            aria-describedby={describedBy(
                                'master_transfer_reason_id',
                            )}
                            className={cn(
                                fieldClass,
                                errors.master_transfer_reason_id &&
                                    invalidClass,
                            )}
                        >
                            <option value="">
                                {t('asset_transfer.reason_placeholder')}
                            </option>
                            {reasons.map((reason) => (
                                <option key={reason.id} value={reason.id}>
                                    {reason.name}
                                </option>
                            ))}
                        </select>
                        <InputError
                            id={id('master_transfer_reason_id-error')}
                            className="text-xs"
                            message={errors.master_transfer_reason_id}
                        />
                    </Field>

                    <section
                        aria-labelledby={id('notice-title')}
                        className="bg-surface grid gap-1.5 px-3 py-2.5"
                    >
                        <h3
                            id={id('notice-title')}
                            className="text-foreground text-[13px] font-bold"
                        >
                            {t('asset_transfer.notice.title')}
                        </h3>
                        <ul className="text-foreground list-disc pl-5 text-[13px]">
                            <li>
                                {t('asset_transfer.notice.number_unchanged')}
                            </li>
                            <li>
                                {t('asset_transfer.notice.components_follow')}
                            </li>
                            <li>
                                {t('asset_transfer.notice.division_unchanged')}
                            </li>
                        </ul>
                    </section>

                    <DialogFooter className="flex-row justify-end gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            disabled={busy}
                            onClick={onCancel}
                            className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                        >
                            {t('asset_transfer.cancel')}
                        </Button>
                        <Button
                            type="submit"
                            disabled={busy || !complete}
                            className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                        >
                            {busy
                                ? t('asset_transfer.saving')
                                : t('asset_transfer.save')}
                        </Button>
                    </DialogFooter>
                </>
            ) : (
                <>
                    <div className="bg-surface text-foreground grid gap-1.5 px-3 py-2.5 text-[13px]">
                        {rooms.length === 0 && (
                            <p>{t('asset_transfer.no_destination')}</p>
                        )}
                        {reasons.length === 0 && (
                            <p>{t('asset_transfer.no_reason')}</p>
                        )}
                    </div>
                    <DialogFooter className="flex-row justify-end gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onCancel}
                            className="min-h-11 flex-1 sm:flex-none"
                        >
                            {t('asset_transfer.close')}
                        </Button>
                    </DialogFooter>
                </>
            )}
        </form>
    );
}
