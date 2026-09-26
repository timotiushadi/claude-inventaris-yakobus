import { Form, Head, Link } from '@inertiajs/react';
import AssetDraftController from '@/actions/App/Http/Controllers/Assets/AssetDraftController';
import AssetFinalizationController from '@/actions/App/Http/Controllers/Assets/AssetFinalizationController';
import { DraftBanner } from '@/components/assets/draft-banner';
import { Button } from '@/components/ui/button';
import { formatRupiah } from '@/lib/format';
import { useTranslation } from '@/lib/translations';

type Summary = {
    id: string;
    item_name: string | null;
    category: string | null;
    name_note: string | null;
    brand: string | null;
    model_type: string | null;
    serial_number: string | null;
    acquired_date: string | null;
    room: string | null;
    division: string | null;
    unit_type: string | null;
    purchase_price: string | null;
    other_costs: string | null;
    acquisition_source: string | null;
    supplier: string | null;
    donor: string | null;
    photo_count: number;
    number_preview: string | null;
};

type Props = {
    draft: Summary;
    problems: string[];
};

/**
 * SCR-C09 Konfirmasi Finalisasi (`asset_finalize`), checkpoint 4.2a. Penegas
 * wajib: nomor aset terbit permanen dan tidak pernah dipakai ulang (BR-12).
 * Tombol Finalkan terkunci selama draft belum lengkap dan selama proses
 * berjalan (NFR-06); server memeriksa ulang saat tombol ditekan.
 */
export default function AssetFinalize({ draft, problems }: Props) {
    const t = useTranslation();
    const money = (value: string | null) =>
        value === null || value === '' ? null : formatRupiah(Number(value));

    const rows: [string, string | null][] = [
        [t('asset_finalize.fields.item'), draft.item_name],
        [t('asset_finalize.fields.category'), draft.category],
        [t('asset_finalize.fields.name_note'), draft.name_note],
        [t('asset_finalize.fields.brand'), draft.brand],
        [t('asset_finalize.fields.model_type'), draft.model_type],
        [t('asset_finalize.fields.serial_number'), draft.serial_number],
        [t('asset_finalize.fields.acquired_date'), draft.acquired_date],
        [t('asset_finalize.fields.room'), draft.room],
        [t('asset_finalize.fields.division'), draft.division],
        [
            t('asset_finalize.fields.unit_type'),
            draft.unit_type
                ? t(`asset_create.fields.unit_types.${draft.unit_type}`)
                : null,
        ],
        [
            t('asset_finalize.fields.purchase_price'),
            money(draft.purchase_price),
        ],
        [t('asset_finalize.fields.other_costs'), money(draft.other_costs)],
        [
            t('asset_finalize.fields.acquisition_source'),
            draft.acquisition_source
                ? t(`asset_create.fields.sources.${draft.acquisition_source}`)
                : null,
        ],
        [
            draft.acquisition_source === 'donasi'
                ? t('asset_finalize.fields.donor')
                : t('asset_finalize.fields.supplier'),
            draft.acquisition_source === 'donasi'
                ? draft.donor
                : draft.supplier,
        ],
        [
            t('asset_finalize.fields.photos'),
            t('asset_finalize.fields.photo_count', {
                count: draft.photo_count,
            }),
        ],
    ];

    return (
        <>
            <Head title={t('asset_finalize.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <h1 className="text-h5 text-foreground font-extrabold">
                    {t('asset_finalize.title')}
                </h1>

                <DraftBanner />

                <div className="flex max-w-2xl flex-col gap-4">
                    <div
                        role="note"
                        className="border-warning-600 bg-warning-200 text-warning-800 dark:border-warning-500 dark:bg-warning-900 dark:text-warning-200 border-y-2 px-3 py-2.5 text-[13px]"
                    >
                        {t('asset_finalize.notice.permanent')}
                    </div>

                    {draft.number_preview && (
                        <p className="bg-surface text-foreground px-3 py-2.5 text-[13px]">
                            {t('asset_finalize.number_preview')}:{' '}
                            <span className="font-mono font-bold">
                                {draft.number_preview}
                            </span>
                            <span className="text-foreground/70 block text-xs">
                                {t('asset_finalize.number_preview_hint')}
                            </span>
                        </p>
                    )}

                    <dl className="grid grid-cols-1 gap-x-4 gap-y-2 text-sm sm:grid-cols-[12rem_1fr]">
                        {rows.map(([label, value]) => (
                            <div key={label} className="contents">
                                <dt className="text-foreground/70">{label}</dt>
                                <dd className="text-foreground font-bold">
                                    {value ?? '—'}
                                </dd>
                            </div>
                        ))}
                    </dl>

                    {problems.length > 0 && (
                        <div
                            role="alert"
                            className="border-destructive text-destructive border-y-2 px-3 py-2.5 text-[13px]"
                        >
                            <p className="font-extrabold">
                                {t('asset_finalize.problems_title')}
                            </p>
                            <ul className="list-disc pl-5">
                                {problems.map((problem) => (
                                    <li key={problem}>{problem}</li>
                                ))}
                            </ul>
                        </div>
                    )}

                    <Form
                        {...AssetFinalizationController.store.form(draft.id)}
                        className="flex flex-wrap items-center gap-2"
                    >
                        {({ processing, errors }) => (
                            <>
                                {Object.values(errors).length > 0 && (
                                    <ul className="text-destructive w-full list-disc pl-5 text-[13px]">
                                        {Object.values(errors).map(
                                            (message) => (
                                                <li key={message}>{message}</li>
                                            ),
                                        )}
                                    </ul>
                                )}
                                <Button type="button" variant="outline" asChild>
                                    <Link
                                        href={AssetDraftController.edit(
                                            draft.id,
                                        )}
                                    >
                                        {t('asset_finalize.actions.continue')}
                                    </Link>
                                </Button>
                                <Button
                                    type="submit"
                                    disabled={processing || problems.length > 0}
                                >
                                    {t('asset_finalize.actions.finalize')}
                                </Button>
                            </>
                        )}
                    </Form>
                </div>
            </div>
        </>
    );
}

AssetFinalize.layout = {
    breadcrumbs: [
        { title: 'Aset', href: AssetDraftController.index() },
        { title: 'Draft Aset', href: AssetDraftController.index() },
        { title: 'Konfirmasi Finalisasi', href: AssetDraftController.index() },
    ],
};
