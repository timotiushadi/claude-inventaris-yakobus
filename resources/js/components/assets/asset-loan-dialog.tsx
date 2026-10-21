import { useForm } from '@inertiajs/react';
import { useId, useRef, useState } from 'react';
import type { FormEvent, RefObject } from 'react';
import AssetLoanController from '@/actions/App/Http/Controllers/Assets/AssetLoanController';
import {
    Field,
    fieldClass,
    FormErrorBox,
    formLevelErrors,
    invalidClass,
} from '@/components/assets/child-items/form-parts';
import InputError from '@/components/input-error';
import type { LoanAsset, LoanOptions } from '@/components/loans/types';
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
import { todayInWib } from '@/lib/format';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    asset: LoanAsset;
    options: LoanOptions;
    /**
     * Pemicu yang menerima fokus saat dialog ditutup. Radix Dialog hanya tahu
     * `DialogTrigger`; dialog terkendali yang dibuka dari menu tanpa itu
     * mengembalikan fokus ke <body>.
     */
    restoreFocusTo?: RefObject<HTMLElement | null>;
};

/** Bidang yang punya tempatnya sendiri; sisanya (asset) masuk kotak form. */
const FIELD_KEYS = ['borrower_id', 'loan_date', 'planned_return_date', 'note'];

/**
 * Dialog Pinjamkan Aset (SCR-F04, checkpoint 5.4b, BR-131, BR-148). Dipakai
 * Detail Aset dan kartu scan dengan props yang sama. Server yang menegakkan
 * aturan (aset sudah dipinjam, status mengunci, Peminjam tidak tersedia,
 * tanggal); atribut `min`/`max` tanggal hanya petunjuk. Larangan tingkat aset
 * (kolom `asset`) tampil di kotak galat form. Lokasi dan status aset tidak
 * berubah oleh peminjaman, dan itu ditegaskan di panel penegas. Id aset dan
 * Ruangan dibekukan saat dialog dibuka.
 */
export function AssetLoanDialog({
    open,
    onOpenChange,
    asset,
    options,
    restoreFocusTo,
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
                onCloseAutoFocus={(event) => {
                    if (restoreFocusTo?.current) {
                        event.preventDefault();
                        restoreFocusTo.current.focus();
                    }
                }}
                className={cn(
                    'bg-ground max-h-[90vh] max-w-full gap-5 overflow-y-auto p-6 sm:max-w-[700px]',
                    // Tombol X bawaan tidak boleh tampak aktif saat dialog terkunci.
                    processing && '[&>button]:hidden',
                )}
            >
                <DialogHeader>
                    <DialogTitle className="text-[15px] font-bold">
                        {t('asset_loan.record.title', {
                            number: asset.asset_number,
                        })}
                    </DialogTitle>
                    <DialogDescription className="text-foreground text-[13px]">
                        {t('asset_loan.record.subtitle')}
                    </DialogDescription>
                </DialogHeader>

                {/* Isi hanya ada saat dialog terbuka, jadi isian mulai bersih dan aset beku di setiap pembukaan. */}
                <LoanForm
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
    asset: LoanAsset;
    options: LoanOptions;
    processing: boolean;
    setProcessing: (processing: boolean) => void;
    onCancel: () => void;
    onSaved: () => void;
};

function LoanForm({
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
    // Dibekukan saat dialog dibuka: aset yang dilihat pengguna, bukan yang terkini dari prop.
    const [seen] = useState({
        id: asset.id,
        room: asset.room,
        mainLocation: asset.main_location,
    });
    const [today] = useState(todayInWib);

    const form = useForm({
        borrower_id: '',
        loan_date: today,
        planned_return_date: '',
        note: '',
    });
    const { data, setData, errors } = form;
    const busy = processing || form.processing;

    const { borrowers } = options;
    const chosenBorrower = borrowers.find(
        (borrower) => borrower.id === data.borrower_id,
    );
    const borrowerChosen = chosenBorrower !== undefined;
    // Panel tambahan hanya untuk Peminjam bertanda Internal (G-163).
    const internalTenant = chosenBorrower?.internal_tenant ?? null;
    const complete =
        borrowerChosen &&
        data.loan_date !== '' &&
        data.planned_return_date !== '';

    const id = (name: string) => `${uid}-${name}`;
    const describedBy = (name: keyof typeof data, hint?: string) =>
        [errors[name] ? id(`${name}-error`) : null, hint ?? null]
            .filter(Boolean)
            .join(' ') || undefined;

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (busy || submitting.current || !complete) {
            return;
        }

        submitting.current = true;

        form.post(AssetLoanController.store(seen.id).url, {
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
                title={t('asset_loan.record.error_title')}
                messages={formLevelErrors(errors, FIELD_KEYS)}
            />

            <div className="grid gap-2">
                <span
                    id={id('current-label')}
                    className="text-foreground text-sm font-bold"
                >
                    {t('asset_loan.record.current_location')}
                </span>
                <div
                    role="group"
                    aria-labelledby={id('current-label')}
                    className="bg-surface text-foreground flex min-h-11 items-center px-2.5 py-1.5 text-sm"
                >
                    {currentLocation}
                </div>
            </div>

            {borrowers.length > 0 ? (
                <>
                    <Field>
                        <Label htmlFor={id('borrower_id')}>
                            {t('asset_loan.record.borrower')}
                        </Label>
                        <SearchableSelect
                            id={id('borrower_id')}
                            label={t('asset_loan.record.borrower_placeholder')}
                            value={borrowerChosen ? data.borrower_id : ''}
                            options={borrowers.map((borrower) => ({
                                value: borrower.id,
                                label: borrower.internal_tenant
                                    ? `${borrower.name} · ${borrower.institution} · ${t('borrower_internal.tag', { code: borrower.internal_tenant.code })}`
                                    : `${borrower.name} · ${borrower.institution}`,
                                searchText: borrower.institution,
                            }))}
                            onChange={(value) => setData('borrower_id', value)}
                            invalid={Boolean(errors.borrower_id)}
                            describedBy={describedBy('borrower_id')}
                            texts={{
                                searchPlaceholder: t(
                                    'asset_loan.record.borrower_search.placeholder',
                                ),
                                allOption: t(
                                    'asset_loan.record.borrower_placeholder',
                                ),
                                empty: t(
                                    'asset_loan.record.borrower_search.empty',
                                ),
                                emptyDetail: t(
                                    'asset_loan.record.borrower_search.empty_detail',
                                ),
                                hint: (count) =>
                                    t(
                                        'asset_loan.record.borrower_search.hint',
                                        { count },
                                    ),
                                results: (count) =>
                                    t(
                                        'asset_loan.record.borrower_search.results',
                                        { count },
                                    ),
                                selected: (borrower) =>
                                    t(
                                        'asset_loan.record.borrower_search.selected',
                                        { borrower },
                                    ),
                            }}
                        />
                        <InputError
                            id={id('borrower_id-error')}
                            className="text-xs"
                            message={errors.borrower_id}
                        />
                    </Field>

                    <div className="grid gap-5 sm:grid-cols-2">
                        <Field>
                            <Label htmlFor={id('loan_date')}>
                                {t('asset_loan.record.loan_date')}
                            </Label>
                            <input
                                id={id('loan_date')}
                                type="date"
                                value={data.loan_date}
                                max={today}
                                onChange={(event) =>
                                    setData('loan_date', event.target.value)
                                }
                                required
                                aria-invalid={
                                    errors.loan_date ? true : undefined
                                }
                                aria-describedby={describedBy('loan_date')}
                                className={cn(
                                    fieldClass,
                                    errors.loan_date && invalidClass,
                                )}
                            />
                            <InputError
                                id={id('loan_date-error')}
                                className="text-xs"
                                message={errors.loan_date}
                            />
                        </Field>

                        <Field>
                            <Label htmlFor={id('planned_return_date')}>
                                {t('asset_loan.record.planned_return_date')}
                            </Label>
                            <input
                                id={id('planned_return_date')}
                                type="date"
                                value={data.planned_return_date}
                                min={data.loan_date || undefined}
                                onChange={(event) =>
                                    setData(
                                        'planned_return_date',
                                        event.target.value,
                                    )
                                }
                                required
                                aria-invalid={
                                    errors.planned_return_date
                                        ? true
                                        : undefined
                                }
                                aria-describedby={describedBy(
                                    'planned_return_date',
                                )}
                                className={cn(
                                    fieldClass,
                                    errors.planned_return_date && invalidClass,
                                )}
                            />
                            <InputError
                                id={id('planned_return_date-error')}
                                className="text-xs"
                                message={errors.planned_return_date}
                            />
                        </Field>
                    </div>

                    <Field>
                        <Label htmlFor={id('note')}>
                            {t('asset_loan.record.note')}
                        </Label>
                        <textarea
                            id={id('note')}
                            value={data.note}
                            maxLength={1000}
                            rows={3}
                            onChange={(event) =>
                                setData('note', event.target.value)
                            }
                            aria-invalid={errors.note ? true : undefined}
                            aria-describedby={describedBy(
                                'note',
                                id('note-hint'),
                            )}
                            className={cn(
                                fieldClass,
                                'min-h-20',
                                errors.note && invalidClass,
                            )}
                        />
                        <p
                            id={id('note-hint')}
                            className="text-foreground/70 text-xs"
                        >
                            {t('asset_loan.record.note_hint')}
                        </p>
                        <InputError
                            id={id('note-error')}
                            className="text-xs"
                            message={errors.note}
                        />
                    </Field>

                    {/* Wilayah aria-live selalu ada di DOM supaya pengumuman muncul saat panel Internal dipasang. */}
                    <div aria-live="polite">
                        {internalTenant !== null && (
                            <section
                                aria-labelledby={id('internal-title')}
                                className="bg-surface grid gap-1.5 px-3 py-2.5"
                            >
                                <h3
                                    id={id('internal-title')}
                                    className="text-foreground text-[13px] font-bold"
                                >
                                    {t('asset_loan.internal_notice.title', {
                                        code: internalTenant.code,
                                    })}
                                </h3>
                                <ul className="text-foreground list-disc pl-5 text-[13px]">
                                    {(
                                        [
                                            'data_stays',
                                            'no_access',
                                            'physical_confirm',
                                            'ledger_created',
                                        ] as const
                                    ).map((key) => (
                                        <li key={key}>
                                            {t(
                                                `asset_loan.internal_notice.${key}`,
                                                { code: internalTenant.code },
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        )}
                    </div>

                    <section
                        aria-labelledby={id('notice-title')}
                        className="bg-surface grid gap-1.5 px-3 py-2.5"
                    >
                        <h3
                            id={id('notice-title')}
                            className="text-foreground text-[13px] font-bold"
                        >
                            {t('asset_loan.record.notice.title')}
                        </h3>
                        <ul className="text-foreground list-disc pl-5 text-[13px]">
                            <li>
                                {t(
                                    'asset_loan.record.notice.location_unchanged',
                                )}
                            </li>
                            <li>
                                {t('asset_loan.record.notice.status_unchanged')}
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
                            {t('asset_loan.record.cancel')}
                        </Button>
                        <Button
                            type="submit"
                            disabled={busy || !complete}
                            className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                        >
                            {busy
                                ? t('asset_loan.record.saving')
                                : t('asset_loan.record.save')}
                        </Button>
                    </DialogFooter>
                </>
            ) : (
                <>
                    <div className="bg-surface text-foreground px-3 py-2.5 text-[13px]">
                        <p>{t('asset_loan.record.no_borrower')}</p>
                    </div>
                    <DialogFooter className="flex-row justify-end gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onCancel}
                            className="min-h-11 flex-1 sm:flex-none"
                        >
                            {t('asset_loan.record.close')}
                        </Button>
                    </DialogFooter>
                </>
            )}
        </form>
    );
}
