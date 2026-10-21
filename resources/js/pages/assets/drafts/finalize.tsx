import { Form, Head, Link } from '@inertiajs/react';
import AssetController from '@/actions/App/Http/Controllers/Assets/AssetController';
import AssetDraftController from '@/actions/App/Http/Controllers/Assets/AssetDraftController';
import AssetFinalizationController from '@/actions/App/Http/Controllers/Assets/AssetFinalizationController';
import { DraftBanner } from '@/components/assets/draft-banner';
import { GrantDataPanel } from '@/components/grants/grant-data-panel';
import type { GrantDraftSummary } from '@/components/grants/types';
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
    quantity: number | null;
    units: {
        serial_number: string | null;
        room: string | null;
        price: string | null;
        other_costs: string | null;
        custom_fields: { name: string; value: string }[];
    }[];
};

type Props = {
    draft: Summary;
    problems: string[];
    /** Ringkasan draft penerima hibah antar tenant (5.6b); null untuk draft biasa. */
    grant?: GrantDraftSummary | null;
};

/**
 * SCR-C09 Konfirmasi Finalisasi (`asset_finalize`), checkpoint 4.2a. Penegas
 * wajib: nomor aset terbit permanen dan tidak pernah dipakai ulang (BR-12).
 * Tombol Finalkan terkunci selama draft belum lengkap dan selama proses
 * berjalan (NFR-06); server memeriksa ulang saat tombol ditekan.
 *
 * Draft penerima hibah (`grant`, checkpoint 5.6b): blok baca-saja Data hibah dengan pratinjau nilai dari
 * server; baris harga, biaya, sumber, dan Mitra/Donatur diganti satu baris sumber (nilai ditetapkan
 * otomatis). Galat tingkat halaman (mis. tenant penerima nonaktif) tampil sebagai daftar `role="alert"`.
 */
export default function AssetFinalize({
    draft,
    problems,
    grant = null,
}: Props) {
    const t = useTranslation();
    const money = (value: string | null) =>
        value === null || value === '' ? null : formatRupiah(Number(value));

    const rows: [string, string | null][] = [
        ...(draft.quantity === null
            ? []
            : ([
                  [t('asset_finalize.fields.quantity'), String(draft.quantity)],
              ] as [string, string | null][])),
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
        ...(grant === null
            ? ([
                  [
                      t('asset_finalize.fields.purchase_price'),
                      money(draft.purchase_price),
                  ],
                  [
                      t('asset_finalize.fields.other_costs'),
                      money(draft.other_costs),
                  ],
                  [
                      t('asset_finalize.fields.acquisition_source'),
                      draft.acquisition_source
                          ? t(
                                `asset_create.fields.sources.${draft.acquisition_source}`,
                            )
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
              ] as [string, string | null][])
            : ([
                  [
                      t('asset_finalize.fields.acquisition_source'),
                      t('grant_wizard.source_label'),
                  ],
              ] as [string, string | null][])),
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

                    {grant !== null && <GrantDataPanel grant={grant} />}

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

                    {draft.quantity !== null && draft.units.length > 0 && (
                        <section className="flex flex-col gap-2">
                            <p className="bg-surface text-foreground px-3 py-2.5 text-[13px]">
                                {t('asset_finalize.bulk_notice', {
                                    count: draft.quantity,
                                })}
                            </p>
                            <div className="max-h-80 overflow-y-auto">
                                <table className="w-full text-sm">
                                    <thead className="text-foreground/70 text-left text-xs">
                                        <tr>
                                            <th className="py-1">#</th>
                                            <th className="py-1">
                                                {t(
                                                    'asset_finalize.fields.serial_number',
                                                )}
                                            </th>
                                            <th className="py-1">
                                                {t(
                                                    'asset_finalize.fields.room',
                                                )}
                                            </th>
                                            <th className="py-1 text-right">
                                                {t(
                                                    'asset_finalize.fields.other_costs',
                                                )}
                                            </th>
                                            <th className="py-1 pl-3">
                                                {t(
                                                    'asset_finalize.fields.custom_fields',
                                                )}
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {draft.units.map((unit, index) => (
                                            <tr key={index}>
                                                <td className="py-1">
                                                    {index + 1}
                                                </td>
                                                <td className="py-1">
                                                    {unit.serial_number ?? '—'}
                                                </td>
                                                <td className="py-1">
                                                    {unit.room ?? '—'}
                                                </td>
                                                <td className="py-1 text-right">
                                                    {money(unit.other_costs) ??
                                                        '—'}
                                                </td>
                                                <td className="py-1 pl-3">
                                                    {unit.custom_fields
                                                        .length === 0
                                                        ? '—'
                                                        : unit.custom_fields
                                                              .map(
                                                                  (field) =>
                                                                      `${field.name}: ${field.value}`,
                                                              )
                                                              .join('; ')}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </section>
                    )}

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
                                    <ul
                                        role="alert"
                                        className="text-destructive w-full list-disc pl-5 text-[13px]"
                                    >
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
                                    disabled={
                                        processing ||
                                        problems.length > 0 ||
                                        grant?.valuation_error === true
                                    }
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

/**
 * Butir terakhir = URL halaman ini sendiri (draft yang dikonfirmasi), supaya
 * `aria-current="page"` benar (issue #192). "Aset" menuju Daftar Aset.
 */
AssetFinalize.layout = (props: { draft: { id: string } }) => ({
    breadcrumbs: [
        {
            titleKey: 'asset_breadcrumb.asset',
            href: AssetController.index(),
        },
        {
            titleKey: 'asset_breadcrumb.drafts',
            href: AssetDraftController.index(),
        },
        {
            titleKey: 'asset_breadcrumb.finalize',
            href: AssetFinalizationController.show(props.draft.id),
        },
    ],
});
