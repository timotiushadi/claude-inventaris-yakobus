import { Head, Link } from '@inertiajs/react';
import LocationController from '@/actions/App/Http/Controllers/LocationController';
import RoomController from '@/actions/App/Http/Controllers/RoomController';
import { useTranslation } from '@/lib/translations';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

type MainLocation = {
    id: string;
    code: string;
    name: string;
    is_unknown_placeholder: boolean;
    room_count: number;
    asset_count: number;
};

type Props = {
    mainLocations: MainLocation[];
};

/**
 * SCR-E01 Daftar Lokasi Utama (`location_list`), checkpoint 3.6. Dilihat
 * seluruh 7 role -- pengelolaan kode ada di Master Data (SCR-L15). Tabel
 * disaring ke tenant aktif saja; kolom tenant pemilik sengaja tidak
 * dikirim server (v2.0 -- H-27, U-35). Lokasi Utama sengaja tanpa
 * karakteristik/foto/QR (FR-03) -- penegas itu ditulis di bawah tabel.
 *
 * Tombol "Lihat Daftar Ruangan" (checkpoint 3.7 -- tambal celah navigasi
 * 3.6: sebelum ini tidak ada jalan dari layar ini ke SCR-E02, cuma bisa
 * lewat URL langsung). Sama kapabilitas (`location.view`), jadi selalu
 * tampil bagi siapa pun yang bisa membuka layar ini.
 */
export default function LocationsIndex({ mainLocations }: Props) {
    const t = useTranslation();

    return (
        <>
            <Head title={t('locations.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="flex flex-col gap-1">
                        <h1 className="text-h5 text-foreground font-extrabold">
                            {t('locations.title')}
                        </h1>
                        <p className="text-foreground text-[13px]">
                            {t('locations.subtitle')}
                        </p>
                    </div>
                    <Button asChild variant="outline">
                        <Link href={RoomController.index().url}>
                            {t('locations.view_rooms')}
                        </Link>
                    </Button>
                </div>

                {mainLocations.length === 0 ? (
                    <p className="text-foreground text-[13px]">
                        {t('locations.empty')}
                    </p>
                ) : (
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{t('locations.code')}</TableHead>
                                <TableHead>{t('locations.name')}</TableHead>
                                <TableHead>
                                    {t('locations.room_count')}
                                </TableHead>
                                <TableHead>
                                    {t('locations.asset_count')}
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {mainLocations.map((location) => (
                                <TableRow key={location.id}>
                                    <TableCell>{location.code}</TableCell>
                                    <TableCell>
                                        {location.name}
                                        {location.is_unknown_placeholder && (
                                            <span className="text-muted-foreground ml-2 text-xs">
                                                (
                                                {t(
                                                    'locations.unknown_placeholder',
                                                )}
                                                )
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell>{location.room_count}</TableCell>
                                    <TableCell>
                                        {location.asset_count}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}

                <p className="bg-surface text-foreground w-full px-3 py-2.5 text-[13px]">
                    {t('master_data.main_locations.unknown_placeholder_note')}
                </p>
            </div>
        </>
    );
}

LocationsIndex.layout = {
    breadcrumbs: [
        { title: 'Lokasi & Ruangan', href: LocationController.index() },
    ],
};
