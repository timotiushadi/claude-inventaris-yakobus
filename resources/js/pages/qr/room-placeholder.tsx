import { Head, Link } from '@inertiajs/react';
import RoomController from '@/actions/App/Http/Controllers/RoomController';
import { index as locationsIndex } from '@/routes/locations';
import { ZoomablePhoto } from '@/components/photos/photo-zoom-dialog';
import { useTranslation } from '@/lib/translations';

type Room = {
    id: string;
    room_number: string;
    name: string;
    main_location_name: string | null;
    photo_url: string | null;
};

type Props = {
    room: Room;
};

/**
 * SCR-D02 Halaman QR Ruangan -- checkpoint 3.7, keputusan K-5. Tautan
 * `/qr/ruangan/{id}` dicetak di QR Ruangan (SCR-E07) dan tidak pernah
 * berubah, tapi layar lapangan sungguhannya (Grup D: tambah aset, pindah
 * aset, mulai audit langsung dari scan) belum dibangun. Sampai saat itu,
 * halaman ini hanya menegaskan QR-nya berfungsi dan menunjuk ke Ruangan
 * yang benar, tanpa berpura-pura sudah punya fitur lapangan.
 */
export default function RoomQrPlaceholder({ room }: Props) {
    const t = useTranslation();

    return (
        <>
            <Head title={t('qr_room_placeholder.title')} />

            <div className="flex h-full flex-1 flex-col items-center gap-6 p-4 text-center">
                {room.photo_url && (
                    <ZoomablePhoto
                        photos={[{ url: room.photo_url }]}
                        title={room.room_number}
                        kind="room"
                        alt={room.name}
                        className="rounded-md"
                        imgClassName="border-divider h-32 w-32 rounded-md border object-cover"
                    />
                )}

                <div className="flex flex-col gap-1">
                    <h1 className="text-h5 text-foreground font-extrabold">
                        {room.room_number} — {room.name}
                    </h1>
                    {room.main_location_name && (
                        <p className="text-foreground text-[13px]">
                            {t('qr_room_placeholder.room_label')}:{' '}
                            {room.main_location_name}
                        </p>
                    )}
                </div>

                <p className="bg-surface text-foreground w-full max-w-md px-3 py-2.5 text-[13px]">
                    {t('qr_room_placeholder.coming_soon')}
                </p>

                <Link
                    href={RoomController.show(room.id).url}
                    className="text-foreground text-[13px] underline underline-offset-4"
                >
                    {t('rooms.detail_title')}
                </Link>
            </div>
        </>
    );
}

RoomQrPlaceholder.layout = {
    breadcrumbs: [
        { title: 'Lokasi & Ruangan', href: locationsIndex() },
        { title: 'Halaman QR Ruangan', href: locationsIndex() },
    ],
};
