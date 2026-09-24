import { Head, Link } from '@inertiajs/react';
import type { MasterScope } from '@/components/master-data/scope-notice';
import { useTranslation } from '@/lib/translations';
import { index as masterDataIndex } from '@/routes/master-data';

type Entry = {
    key: string;
    href: string;
    scope: MasterScope | null;
};

type Props = {
    entries: Entry[];
};

/**
 * Halaman pintu masuk Master Data (checkpoint 3.1, keputusan navigasi pemilik
 * proyek; Figma halaman 3 "Master Data · Halaman Pintu Masuk"). Daftar
 * kartunya sudah tersaring kapabilitas dan rute terdaftar di server
 * (`MasterDataCatalog`); halaman ini hanya merender.
 */
export default function MasterDataIndex({ entries }: Props) {
    const t = useTranslation();

    return (
        <>
            <Head title={t('master_data.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div className="flex flex-col gap-1">
                    <h1 className="text-h5 text-foreground font-extrabold">
                        {t('master_data.title')}
                    </h1>
                    <p className="text-foreground text-[13px]">
                        {t('master_data.subtitle')}
                    </p>
                </div>

                <ul className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    {entries.map((entry) => (
                        <li key={entry.key}>
                            <Link
                                href={entry.href}
                                className="bg-surface border-divider hover:bg-background flex h-full flex-col gap-1.5 border px-4 py-3.5"
                            >
                                <span className="text-foreground text-sm font-bold">
                                    {t(`master_data.entries.${entry.key}`)}
                                </span>
                                {entry.scope && (
                                    <span className="text-foreground text-xs">
                                        {t(`master_data.scope.${entry.scope}`)}
                                    </span>
                                )}
                            </Link>
                        </li>
                    ))}
                </ul>
            </div>
        </>
    );
}

MasterDataIndex.layout = {
    breadcrumbs: [
        {
            title: 'Master Data',
            href: masterDataIndex(),
        },
    ],
};
