import { useState } from 'react';
import type { FormEvent } from 'react';
import type { FollowUpFilters } from '@/components/follow-ups/types';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { isIsoDate } from '@/lib/format';
import { useTranslation } from '@/lib/translations';

const selectClass =
    'bg-surface border-divider text-foreground focus-visible:border-primary h-11 w-full border px-2.5 text-sm md:h-9';

/** Nilai bawaan filter Status di server (`FollowUpListQuery::STATUS_OPEN`): tidak perlu dikirim. */
const DEFAULT_STATUS = 'terbuka';

type Values = {
    status: string;
    origin: string;
    asset: string;
    po: string;
    from: string;
    to: string;
};

/**
 * Parameter query dari isian filter (DA-6.10b-12): kunci kosong dibuang, `status=terbuka` (bawaan) dan tanggal yang belum lengkap
 * atau tidak sah tidak dikirim, `page` tidak pernah dikirim (kembali ke halaman 1).
 */
export function buildFilterParams(values: Values): Record<string, string> {
    const params: Record<string, string> = {};

    if (values.status !== '' && values.status !== DEFAULT_STATUS) {
        params.status = values.status;
    }

    if (values.origin !== '') {
        params.origin = values.origin;
    }

    if (values.asset.trim() !== '') {
        params.asset = values.asset;
    }

    if (values.po.trim() !== '') {
        params.po = values.po;
    }

    if (isIsoDate(values.from)) {
        params.from = values.from;
    }

    if (isIsoDate(values.to)) {
        params.to = values.to;
    }

    return params;
}

/** "Ada filter" = salah satu kunci terisi selain `status=terbuka` (bawaan). */
export function hasActiveFilter(filters: FollowUpFilters): boolean {
    return Object.entries(filters).some(
        ([key, value]) =>
            value !== undefined &&
            value !== '' &&
            !(key === 'status' && value === DEFAULT_STATUS),
    );
}

type Props = {
    filters: FollowUpFilters;
    hasFilter: boolean;
    onApply: (params: Record<string, string>) => void;
    onReset: () => void;
};

/** Panel filter (`role="search"`), hanya dirender bila ada Tindak Lanjut sama sekali. Isian awal dari `filters` server. */
export function FollowUpFilterForm({
    filters,
    hasFilter,
    onApply,
    onReset,
}: Props) {
    const t = useTranslation();
    const [values, setValues] = useState<Values>({
        status: filters.status ?? DEFAULT_STATUS,
        origin: filters.origin ?? '',
        asset: filters.asset ?? '',
        po: filters.po ?? '',
        from: filters.from ?? '',
        to: filters.to ?? '',
    });
    const set = (key: keyof Values) => (value: string) =>
        setValues((current) => ({ ...current, [key]: value }));

    const submit = (event: FormEvent) => {
        event.preventDefault();
        onApply(buildFilterParams(values));
    };

    const reset = () => {
        setValues({
            status: DEFAULT_STATUS,
            origin: '',
            asset: '',
            po: '',
            from: '',
            to: '',
        });
        onReset();
    };

    return (
        <form
            role="search"
            onSubmit={submit}
            className="flex flex-wrap items-end gap-2"
        >
            <div className="grid gap-1.5">
                <Label htmlFor="follow-up-status">
                    {t('follow_up.filters.status')}
                </Label>
                <select
                    id="follow-up-status"
                    value={values.status}
                    onChange={(event) => set('status')(event.target.value)}
                    className={selectClass}
                >
                    <option value="terbuka">
                        {t('follow_up.filters.status_open')}
                    </option>
                    <option value="ditutup">
                        {t('follow_up.filters.status_closed')}
                    </option>
                    <option value="semua">
                        {t('follow_up.filters.status_all')}
                    </option>
                </select>
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="follow-up-origin">
                    {t('follow_up.filters.origin')}
                </Label>
                <select
                    id="follow-up-origin"
                    value={values.origin}
                    onChange={(event) => set('origin')(event.target.value)}
                    className={selectClass}
                >
                    <option value="">
                        {t('follow_up.filters.origin_all')}
                    </option>
                    <option value="disetujui">
                        {t('follow_up.row.origin_approved')}
                    </option>
                    <option value="ditolak">
                        {t('follow_up.filters.origin_rejected')}
                    </option>
                </select>
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="follow-up-asset">
                    {t('follow_up.filters.asset')}
                </Label>
                <Input
                    id="follow-up-asset"
                    type="text"
                    maxLength={100}
                    value={values.asset}
                    onChange={(event) => set('asset')(event.target.value)}
                    className="h-11 md:h-9"
                />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="follow-up-po">
                    {t('follow_up.filters.po')}
                </Label>
                <Input
                    id="follow-up-po"
                    type="text"
                    maxLength={100}
                    value={values.po}
                    onChange={(event) => set('po')(event.target.value)}
                    className="h-11 md:h-9"
                />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="follow-up-from">
                    {t('follow_up.filters.from')}
                </Label>
                <DateField
                    id="follow-up-from"
                    value={values.from}
                    max={values.to || undefined}
                    onChange={set('from')}
                />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="follow-up-to">
                    {t('follow_up.filters.to')}
                </Label>
                <DateField
                    id="follow-up-to"
                    value={values.to}
                    min={values.from || undefined}
                    onChange={set('to')}
                />
            </div>
            <Button type="submit" className="h-11 md:h-9">
                {t('follow_up.filters.apply')}
            </Button>
            {hasFilter && (
                <Button
                    type="button"
                    variant="outline"
                    className="h-11 md:h-9"
                    onClick={reset}
                >
                    {t('follow_up.filters.reset')}
                </Button>
            )}
            <p className="text-foreground/70 w-full text-xs">
                {t('follow_up.filters.note')}
            </p>
        </form>
    );
}
