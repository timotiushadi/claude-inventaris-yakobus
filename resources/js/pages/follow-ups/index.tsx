import { Head, router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import FollowUpController from '@/actions/App/Http/Controllers/Maintenance/FollowUpController';
import { DeferredList } from '@/components/deferred-list';
import { FollowUpCloseDialog } from '@/components/follow-ups/follow-up-close-dialog';
import {
    FollowUpFilterForm,
    hasActiveFilter,
} from '@/components/follow-ups/follow-up-filters';
import { FollowUpList } from '@/components/follow-ups/follow-up-list';
import { closeTargetFor } from '@/components/follow-ups/follow-up-row-parts';
import type { CloseTarget } from '@/components/follow-ups/follow-up-row-parts';
import type {
    FollowUpFilters,
    FollowUpRow,
    FollowUpsPageProps,
} from '@/components/follow-ups/types';
import { useTranslation } from '@/lib/translations';

/**
 * SCR-G11 Daftar Tindak Lanjut (`follow-ups.index`), checkpoint 6.10b (BR-45, FR-15). Layar baca dengan satu aksi tulis: Tutup
 * dengan catatan (dialog), diwujudkan lewat penulis tunggal `FollowUpCloser` di server. Server membangun semua isi baris
 * (`FollowUpRowPayload`: asal, umur, hak Tutup); klien hanya menyajikannya. Baris dimuat tertunda (`DeferredList`); dialog
 * Tutup dirender DI LUAR daftar karena daftar kembali ke kerangka sesudah POST. Dialog menutup HANYA bila baris sasaran sudah
 * tidak terbuka menurut prop `follow_ups` pada render ini (diturunkan, tanpa efek dan tanpa memutuskan di `onSuccess`).
 */
export default function FollowUpsIndex({
    follow_ups: followUps,
    filters,
    has_any: hasAny,
    open_count: openCount,
    can,
}: FollowUpsPageProps) {
    const t = useTranslation();
    const filterValues: FollowUpFilters = Array.isArray(filters) ? {} : filters;
    const hasFilter = hasActiveFilter(filterValues);
    const headingRef = useRef<HTMLHeadingElement>(null);
    const lastTargetId = useRef<string | null>(null);
    const [target, setTarget] = useState<CloseTarget | null>(null);

    // Aturan tutup diturunkan dari prop pada setiap render: tertutup bila daftar sudah ada dan baris sasaran tidak lagi terbuka
    // (sukses, konflik `already_closed`, atau hilang dari tampilan). Selama `follow_ups` kosong (kerangka) dialog bertahan.
    const current =
        target === null
            ? undefined
            : followUps?.data.find((candidate) => candidate.id === target.id);
    const resolved =
        target !== null &&
        followUps !== undefined &&
        (current === undefined || current.status !== 'terbuka');

    if (resolved) {
        setTarget(null);
    }

    const visit = (params: Record<string, string>) => {
        router.get(FollowUpController.index().url, params, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const requestClose = (row: FollowUpRow) => {
        lastTargetId.current = row.id;
        setTarget(closeTargetFor(t, row));
    };

    const restoreFocus = (event: Event) => {
        const id = lastTargetId.current;
        const button =
            id === null
                ? null
                : document.getElementById(`follow-up-close-${id}`);
        const element = button?.isConnected ? button : headingRef.current;

        if (element) {
            event.preventDefault();
            element.focus();
        }
    };

    return (
        <>
            <Head title={t('follow_up.list.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div className="grid gap-1">
                    <h1
                        ref={headingRef}
                        tabIndex={-1}
                        className="text-h5 text-foreground font-extrabold"
                    >
                        {t('follow_up.list.title')}
                    </h1>
                    <p className="text-foreground text-sm">
                        {t('follow_up.list.open_count', { count: openCount })}
                    </p>
                </div>

                <p
                    role="note"
                    className="bg-surface text-foreground px-3 py-2.5 text-[13px]"
                >
                    {t('follow_up.list.note')}
                </p>

                {hasAny && (
                    <FollowUpFilterForm
                        filters={filterValues}
                        hasFilter={hasFilter}
                        onApply={visit}
                        onReset={() => visit({})}
                    />
                )}

                {/* Baris dimuat tertunda (G-191): semua yang membaca `follow_ups` ada di dalam. */}
                <DeferredList data="follow_ups">
                    <FollowUpList
                        followUps={followUps}
                        hasAny={hasAny}
                        hasFilter={hasFilter}
                        can={can}
                        onReset={() => visit({})}
                        onClose={requestClose}
                    />
                </DeferredList>
            </div>

            <FollowUpCloseDialog
                open={target !== null && !resolved}
                target={target}
                waiting={followUps === undefined}
                onClose={() => setTarget(null)}
                onCloseAutoFocus={restoreFocus}
            />
        </>
    );
}

FollowUpsIndex.layout = {
    breadcrumbs: [
        {
            titleKey: 'follow_up.list.title',
            href: FollowUpController.index(),
        },
    ],
};
