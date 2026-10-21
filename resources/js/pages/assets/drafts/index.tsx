import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import AssetController from '@/actions/App/Http/Controllers/Assets/AssetController';
import AssetDraftController from '@/actions/App/Http/Controllers/Assets/AssetDraftController';
import AssetFinalizationController from '@/actions/App/Http/Controllers/Assets/AssetFinalizationController';
import { DraftBanner } from '@/components/assets/draft-banner';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useTranslation } from '@/lib/translations';

type DraftRow = {
    id: string;
    item_name: string | null;
    name_note: string | null;
    quantity: number | null;
    category: string | null;
    created_by: string | null;
    created_at: string | null;
    age_days: number;
    is_stale: boolean;
    /** Kode tenant asal bila ini draft penerima hibah antar tenant (5.6b); null untuk draft biasa. */
    grant_from?: string | null;
};

type Props = {
    drafts: DraftRow[];
};

/**
 * SCR-C02 Daftar Draft Aset (`asset_drafts`), checkpoint 4.2a. Pola ST-P1
 * dengan pita draft tingkat halaman (Kanal 3). Draft menggantung lebih dari
 * sebulan ditandai (BR-123); pengiriman notifikasinya menyusul di Fase 10.
 */
export default function AssetDraftsIndex({ drafts }: Props) {
    const t = useTranslation();
    const [discarding, setDiscarding] = useState<DraftRow | null>(null);
    const staleCount = drafts.filter((draft) => draft.is_stale).length;

    const nameOf = (draft: DraftRow) =>
        draft.item_name ?? draft.name_note ?? t('asset_drafts.unnamed');

    const discard = () => {
        if (!discarding) {
            return;
        }

        router.delete(AssetDraftController.destroy(discarding.id).url, {
            preserveScroll: true,
            onFinish: () => setDiscarding(null),
        });
    };

    return (
        <>
            <Head title={t('asset_drafts.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h1 className="text-h5 text-foreground font-extrabold">
                        {t('asset_drafts.title')}
                    </h1>
                    <Button asChild>
                        <Link href={AssetDraftController.create()}>
                            {t('asset_drafts.create')}
                        </Link>
                    </Button>
                </div>

                <DraftBanner />

                <p className="bg-surface text-foreground px-3 py-2.5 text-[13px]">
                    {t('asset_drafts.notice.excluded')}
                </p>

                {staleCount > 0 && (
                    <p
                        role="alert"
                        className="border-warning-600 bg-warning-200 text-warning-800 dark:border-warning-500 dark:bg-warning-900 dark:text-warning-200 border-y-2 px-3 py-2.5 text-[13px]"
                    >
                        {t('asset_drafts.stale_banner', { count: staleCount })}
                    </p>
                )}

                {drafts.length === 0 ? (
                    <p className="text-foreground py-8 text-center text-sm">
                        {t('asset_drafts.empty')}
                    </p>
                ) : (
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>
                                    {t('asset_drafts.columns.name')}
                                </TableHead>
                                <TableHead>
                                    {t('asset_drafts.columns.category')}
                                </TableHead>
                                <TableHead>
                                    {t('asset_drafts.columns.created_by')}
                                </TableHead>
                                <TableHead>
                                    {t('asset_drafts.columns.created_at')}
                                </TableHead>
                                <TableHead>
                                    {t('asset_drafts.columns.age')}
                                </TableHead>
                                <TableHead className="text-right">
                                    {t('asset_drafts.columns.actions')}
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {drafts.map((draft) => (
                                <TableRow key={draft.id}>
                                    <TableCell className="font-bold">
                                        {nameOf(draft)}
                                        {draft.quantity !== null && (
                                            <span className="text-foreground/70 ml-2 text-xs font-normal">
                                                {t('asset_drafts.bulk_units', {
                                                    count: draft.quantity,
                                                })}
                                            </span>
                                        )}
                                        <span className="text-foreground/70 block text-xs font-normal">
                                            {t('draft.no_number')}
                                        </span>
                                        {typeof draft.grant_from ===
                                            'string' && (
                                            <span
                                                data-grant-draft
                                                className="border-divider text-foreground mt-1 inline-block border px-2 py-0.5 text-xs font-medium"
                                            >
                                                {draft.grant_from === ''
                                                    ? t(
                                                          'asset_drafts.grant_badge_unknown',
                                                      )
                                                    : t(
                                                          'asset_drafts.grant_badge',
                                                          {
                                                              code: draft.grant_from,
                                                          },
                                                      )}
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell>
                                        {draft.category ?? '—'}
                                    </TableCell>
                                    <TableCell>
                                        {draft.created_by ?? '—'}
                                    </TableCell>
                                    <TableCell>
                                        {draft.created_at ?? '—'}
                                    </TableCell>
                                    <TableCell>
                                        {t('asset_drafts.age_days', {
                                            count: draft.age_days,
                                        })}
                                        {draft.is_stale && (
                                            <span className="text-warning-800 dark:text-warning-200 block text-xs font-bold">
                                                {t('asset_drafts.stale')}
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell>
                                        <div className="flex flex-wrap justify-end gap-2">
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                asChild
                                            >
                                                <Link
                                                    href={AssetDraftController.edit(
                                                        draft.id,
                                                    )}
                                                >
                                                    {t(
                                                        'draft.actions.continue',
                                                    )}
                                                </Link>
                                            </Button>
                                            <Button size="sm" asChild>
                                                <Link
                                                    href={AssetFinalizationController.show(
                                                        draft.id,
                                                    )}
                                                >
                                                    {t(
                                                        'draft.actions.finalize',
                                                    )}
                                                </Link>
                                            </Button>
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    setDiscarding(draft)
                                                }
                                            >
                                                {t('draft.actions.discard')}
                                            </Button>
                                        </div>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
            </div>

            <AlertDialog
                open={discarding !== null}
                onOpenChange={(open) => !open && setDiscarding(null)}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            {t('asset_drafts.discard_confirm_title')}
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            {t('asset_drafts.discard_confirm_text')}
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>
                            {t('asset_drafts.discard_cancel')}
                        </AlertDialogCancel>
                        <AlertDialogAction onClick={discard}>
                            {t('draft.actions.discard')}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </>
    );
}

AssetDraftsIndex.layout = {
    breadcrumbs: [
        {
            titleKey: 'asset_breadcrumb.asset',
            href: AssetController.index(),
        },
        {
            titleKey: 'asset_breadcrumb.drafts',
            href: AssetDraftController.index(),
        },
    ],
};
