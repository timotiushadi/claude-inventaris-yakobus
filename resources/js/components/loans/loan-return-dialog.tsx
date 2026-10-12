import { useForm } from '@inertiajs/react';
import { useId, useRef, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import AssetLoanReturnController from '@/actions/App/Http/Controllers/Assets/AssetLoanReturnController';
import {
    Field,
    fieldClass,
    FormErrorBox,
    formLevelErrors,
    invalidClass,
} from '@/components/assets/child-items/form-parts';
import InputError from '@/components/input-error';
import { InternalBorrowerTag } from '@/components/loans/internal-borrower-tag';
import type { LoanReturnTarget } from '@/components/loans/types';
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
import { formatCalendarDate, todayInWib } from '@/lib/format';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    assetId: string;
    assetNumber: string;
    /** Peminjaman yang dikembalikan; dibekukan saat dialog dibuka. */
    loan: LoanReturnTarget;
};

/** Bidang yang punya tempatnya sendiri; sisanya (asset, loan) masuk kotak form. */
const FIELD_KEYS = [
    'actual_return_date',
    'returned_by_name',
    'return_condition_note',
];

/**
 * Dialog Catat Pengembalian (SCR-F06, checkpoint 5.4b, BR-133). Dibuka dari
 * Detail Aset, kartu scan, dan Daftar Peminjaman Aktif (SCR-F05). Server yang
 * menegakkan aturan (sudah dikembalikan, tanggal melewati hari ini atau
 * sebelum tanggal pinjam); batas `min`/`max` tanggal hanya petunjuk. Nama
 * pengembali tidak diisi otomatis. Id peminjaman dan ringkasannya dibekukan
 * saat dialog dibuka, jadi pengembalian tidak pernah menimpa peminjaman lain
 * bila daftar di belakangnya dimuat ulang.
 */
export function LoanReturnDialog({
    open,
    onOpenChange,
    assetId,
    assetNumber,
    loan,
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
                        {t('asset_loan.return.title', { number: assetNumber })}
                    </DialogTitle>
                    <DialogDescription className="text-foreground text-[13px]">
                        {t('asset_loan.return.subtitle')}
                    </DialogDescription>
                </DialogHeader>

                {/* Isi hanya ada saat dialog terbuka, jadi ringkasan beku dan isian mulai bersih di setiap pembukaan. */}
                <ReturnForm
                    assetId={assetId}
                    loan={loan}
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
    assetId: string;
    loan: LoanReturnTarget;
    processing: boolean;
    setProcessing: (processing: boolean) => void;
    onCancel: () => void;
    onSaved: () => void;
};

function ReturnForm({
    assetId,
    loan,
    processing,
    setProcessing,
    onCancel,
    onSaved,
}: FormProps) {
    const t = useTranslation();
    const uid = useId();
    const submitting = useRef(false);
    // Dibekukan saat dialog dibuka: peminjaman yang dilihat pengguna, bukan yang terkini dari prop.
    const [seen] = useState(loan);
    const [today] = useState(todayInWib);

    const form = useForm({
        actual_return_date: today,
        returned_by_name: '',
        return_condition_note: '',
    });
    const { data, setData, errors } = form;
    const busy = processing || form.processing;
    const complete =
        data.actual_return_date !== '' && data.returned_by_name.trim() !== '';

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

        form.post(
            AssetLoanReturnController.store({
                asset: assetId,
                loan: String(seen.id),
            }).url,
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setProcessing(true),
                onSuccess: onSaved,
                onFinish: () => {
                    submitting.current = false;
                    setProcessing(false);
                },
            },
        );
    };

    return (
        <form onSubmit={submit} className="flex flex-col gap-5" noValidate>
            <FormErrorBox
                title={t('asset_loan.return.error_title')}
                messages={formLevelErrors(errors, FIELD_KEYS)}
            />

            <div className="grid gap-2">
                <span
                    id={id('summary-label')}
                    className="text-foreground text-sm font-bold"
                >
                    {t('asset_loan.return.summary.title')}
                </span>
                <dl
                    role="group"
                    aria-labelledby={id('summary-label')}
                    className="bg-surface text-foreground grid gap-1 px-2.5 py-2 text-sm sm:grid-cols-2"
                >
                    <SummaryItem
                        label={t('asset_loan.return.summary.borrower')}
                    >
                        {seen.borrower.name}
                        <InternalBorrowerTag
                            internalTenant={seen.borrower.internal_tenant}
                            className="ml-1.5"
                        />
                    </SummaryItem>
                    <SummaryItem
                        label={t('asset_loan.return.summary.institution')}
                    >
                        {seen.borrower.institution}
                    </SummaryItem>
                    <SummaryItem
                        label={t('asset_loan.return.summary.loan_date')}
                    >
                        {formatCalendarDate(seen.loan_date)}
                    </SummaryItem>
                    <SummaryItem
                        label={t(
                            'asset_loan.return.summary.planned_return_date',
                        )}
                    >
                        {formatCalendarDate(seen.planned_return_date)}
                    </SummaryItem>
                    {seen.note && (
                        <SummaryItem
                            label={t('asset_loan.return.summary.note')}
                        >
                            {seen.note}
                        </SummaryItem>
                    )}
                </dl>
            </div>

            <Field>
                <Label htmlFor={id('actual_return_date')}>
                    {t('asset_loan.return.actual_return_date')}
                </Label>
                <input
                    id={id('actual_return_date')}
                    type="date"
                    value={data.actual_return_date}
                    min={seen.loan_date}
                    max={today}
                    onChange={(event) =>
                        setData('actual_return_date', event.target.value)
                    }
                    required
                    aria-invalid={errors.actual_return_date ? true : undefined}
                    aria-describedby={describedBy('actual_return_date')}
                    className={cn(
                        fieldClass,
                        errors.actual_return_date && invalidClass,
                    )}
                />
                <InputError
                    id={id('actual_return_date-error')}
                    className="text-xs"
                    message={errors.actual_return_date}
                />
            </Field>

            <Field>
                <Label htmlFor={id('returned_by_name')}>
                    {t('asset_loan.return.returned_by_name')}
                </Label>
                <input
                    id={id('returned_by_name')}
                    type="text"
                    value={data.returned_by_name}
                    maxLength={100}
                    onChange={(event) =>
                        setData('returned_by_name', event.target.value)
                    }
                    required
                    autoComplete="off"
                    aria-invalid={errors.returned_by_name ? true : undefined}
                    aria-describedby={describedBy(
                        'returned_by_name',
                        id('returned_by_name-hint'),
                    )}
                    className={cn(
                        fieldClass,
                        errors.returned_by_name && invalidClass,
                    )}
                />
                <p
                    id={id('returned_by_name-hint')}
                    className="text-foreground/70 text-xs"
                >
                    {t('asset_loan.return.returned_by_name_hint')}
                </p>
                <InputError
                    id={id('returned_by_name-error')}
                    className="text-xs"
                    message={errors.returned_by_name}
                />
            </Field>

            <Field>
                <Label htmlFor={id('return_condition_note')}>
                    {t('asset_loan.return.return_condition_note')}
                </Label>
                <textarea
                    id={id('return_condition_note')}
                    value={data.return_condition_note}
                    maxLength={1000}
                    rows={3}
                    onChange={(event) =>
                        setData('return_condition_note', event.target.value)
                    }
                    aria-invalid={
                        errors.return_condition_note ? true : undefined
                    }
                    aria-describedby={describedBy('return_condition_note')}
                    className={cn(
                        fieldClass,
                        'min-h-20',
                        errors.return_condition_note && invalidClass,
                    )}
                />
                <InputError
                    id={id('return_condition_note-error')}
                    className="text-xs"
                    message={errors.return_condition_note}
                />
            </Field>

            <p className="bg-surface text-foreground px-3 py-2.5 text-[13px]">
                {t('asset_loan.return.notice.closes')}
            </p>

            <DialogFooter className="flex-row justify-end gap-2">
                <Button
                    type="button"
                    variant="outline"
                    disabled={busy}
                    onClick={onCancel}
                    className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                >
                    {t('asset_loan.return.cancel')}
                </Button>
                <Button
                    type="submit"
                    disabled={busy || !complete}
                    className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                >
                    {busy
                        ? t('asset_loan.return.saving')
                        : t('asset_loan.return.save')}
                </Button>
            </DialogFooter>
        </form>
    );
}

function SummaryItem({
    label,
    children,
}: {
    label: string;
    children: ReactNode;
}) {
    return (
        <div className="grid gap-0.5">
            <dt className="text-foreground/70 text-xs">{label}</dt>
            <dd className="text-[13px]">{children}</dd>
        </div>
    );
}
