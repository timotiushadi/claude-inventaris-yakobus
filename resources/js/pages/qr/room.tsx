import { Head, Link } from '@inertiajs/react';
import { useId } from 'react';
import AssetDraftController from '@/actions/App/Http/Controllers/Assets/AssetDraftController';
import QrRoomController from '@/actions/App/Http/Controllers/QrRoomController';
import RoomController from '@/actions/App/Http/Controllers/RoomController';
import { ZoomablePhoto } from '@/components/photos/photo-zoom-dialog';
import { MoveHerePanel } from '@/components/rooms/move-here-panel';
import { RoomAssetList } from '@/components/rooms/room-asset-list';
import type {
    RoomArchive,
    RoomAssetsPage,
} from '@/components/rooms/room-asset-list';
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

type Room = {
    id: string;
    room_number: string;
    name: string;
    main_location_name: string | null;
    photo_url: string | null;
    is_active: boolean;
    is_unknown_placeholder: boolean;
};

type Characteristic = {
    id: string;
    name: string;
    quantity: string;
    unit: string;
    notes: string | null;
};

type Props = {
    room: Room;
    characteristics: Characteristic[];
    /** null tanpa `asset.view` (G-116): blok aset tidak dirender. */
    assets: RoomAssetsPage | null;
    archived: RoomArchive | null;
    can: {
        view_assets: boolean;
        move_here: boolean;
        scan: boolean;
        add_asset: boolean;
    };
    move_here_blocked_reason: string | null;
};

/**
 * SCR-D02 Halaman QR Ruangan (`room_qr_page`), layar lapangan -- checkpoint
 * 5.7 (G-98, G-99, G-183). Tautan `/qr/ruangan/{id}` dicetak di QR Ruangan dan
 * tidak pernah berubah. Ponsel dahulu: header, bar aksi lapangan, karakteristik
 * (kartu), lalu daftar aset. Tombol yang terkunci karena wewenang tidak
 * dirender; yang terkunci karena aturan bisnis nonaktif beserta alasannya
 * (S-01). Mulai Audit sengaja nonaktif sampai modul Audit ada, dan audit tidak
 * pernah dimulai otomatis oleh scan (BR-58). Pengelolaan ruangan ada di SCR-E03.
 */
export default function QrRoom({
    room,
    characteristics,
    assets,
    archived,
    can,
    move_here_blocked_reason: moveHereBlockedReason,
}: Props) {
    const t = useTranslation();
    const uid = useId();
    const auditNoteId = `${uid}-audit-note`;
    const addBlockedId = `${uid}-add-blocked`;
    const detailHref = RoomController.show(room.id).url;
    const addAssetBlocked = !room.is_active;

    return (
        <>
            <Head title={`${room.room_number} — ${room.name}`} />

            <div className="flex h-full flex-1 flex-col gap-5 p-4">
                <header className="flex items-start gap-3">
                    {room.photo_url && (
                        <ZoomablePhoto
                            photos={[{ url: room.photo_url }]}
                            title={room.room_number}
                            kind="room"
                            alt={room.name}
                            className="shrink-0 rounded-md"
                            imgClassName="border-divider size-20 rounded-md border object-cover"
                        />
                    )}
                    <div className="grid min-w-0 gap-1">
                        <p className="text-foreground font-mono text-xs">
                            {room.room_number}
                        </p>
                        <h1 className="text-h5 text-foreground font-extrabold">
                            {room.name}
                        </h1>
                        {room.main_location_name && (
                            <p className="text-foreground text-[13px]">
                                {t('room_qr.main_location')}:{' '}
                                {room.main_location_name}
                            </p>
                        )}
                        {!room.is_active && (
                            <p className="text-foreground text-[13px] font-bold">
                                {t('room_qr.inactive_label')}
                            </p>
                        )}
                    </div>
                </header>

                {room.is_unknown_placeholder && (
                    <p className="bg-surface text-foreground px-3 py-2.5 text-[13px]">
                        {t('room_qr.placeholder_note')}
                    </p>
                )}

                <div
                    role="group"
                    aria-label={t('room_qr.actions_label')}
                    className="grid gap-3"
                >
                    {can.move_here && (
                        <MoveHerePanel
                            roomId={room.id}
                            canScan={can.scan}
                            blockedReason={moveHereBlockedReason}
                        />
                    )}

                    <div className="flex flex-wrap items-start gap-3">
                        {can.add_asset &&
                            (addAssetBlocked ? (
                                <div className="grid gap-1">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        aria-disabled="true"
                                        aria-describedby={addBlockedId}
                                        className="min-h-11 w-full aria-disabled:opacity-45 sm:w-fit"
                                    >
                                        {t('room_qr.add_asset')}
                                    </Button>
                                    <p
                                        id={addBlockedId}
                                        className="text-foreground text-xs"
                                    >
                                        {t('room_qr.add_asset_blocked')}
                                    </p>
                                </div>
                            ) : (
                                <Button
                                    asChild
                                    variant="outline"
                                    className="min-h-11 w-full sm:w-fit"
                                >
                                    <Link
                                        href={AssetDraftController.create({
                                            query: { location_id: room.id },
                                        })}
                                    >
                                        {t('room_qr.add_asset')}
                                    </Link>
                                </Button>
                            ))}

                        <div className="grid gap-1">
                            <Button
                                type="button"
                                variant="outline"
                                aria-disabled="true"
                                aria-describedby={auditNoteId}
                                className="min-h-11 w-full aria-disabled:opacity-45 sm:w-fit"
                            >
                                {t('room_qr.start_audit.label')}
                            </Button>
                            <p
                                id={auditNoteId}
                                className="text-foreground max-w-md text-xs"
                            >
                                {t('room_qr.start_audit.note_br58')}
                            </p>
                        </div>
                    </div>
                </div>

                <section aria-labelledby={`${uid}-characteristics`}>
                    <h2
                        id={`${uid}-characteristics`}
                        className="text-foreground mb-2 text-[15px] font-extrabold"
                    >
                        {t('room_qr.characteristics.title')}
                    </h2>

                    {characteristics.length === 0 ? (
                        <p className="bg-surface text-foreground px-3 py-2.5 text-[13px]">
                            {t('room_qr.characteristics.empty')}
                        </p>
                    ) : (
                        <>
                            <ul className="grid gap-3 md:hidden">
                                {characteristics.map((row) => (
                                    <li
                                        key={row.id}
                                        className="border-divider grid min-h-11 gap-0.5 border-b pb-2.5"
                                    >
                                        <p className="text-foreground font-bold">
                                            {row.name}
                                        </p>
                                        <p className="text-foreground text-[13px]">
                                            {t(
                                                'room_qr.characteristics.quantity_unit',
                                                {
                                                    quantity: row.quantity,
                                                    unit: row.unit,
                                                },
                                            )}
                                        </p>
                                        {row.notes && (
                                            <p className="text-foreground/70 text-xs">
                                                {row.notes}
                                            </p>
                                        )}
                                    </li>
                                ))}
                            </ul>
                            <div className="hidden md:block">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>
                                                {t('room_characteristics.name')}
                                            </TableHead>
                                            <TableHead>
                                                {t(
                                                    'room_characteristics.quantity',
                                                )}
                                            </TableHead>
                                            <TableHead>
                                                {t('room_characteristics.unit')}
                                            </TableHead>
                                            <TableHead>
                                                {t(
                                                    'room_characteristics.notes',
                                                )}
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {characteristics.map((row) => (
                                            <TableRow key={row.id}>
                                                <TableCell>
                                                    {row.name}
                                                </TableCell>
                                                <TableCell>
                                                    {row.quantity}
                                                </TableCell>
                                                <TableCell>
                                                    {row.unit}
                                                </TableCell>
                                                <TableCell>
                                                    {row.notes ?? '—'}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                        </>
                    )}
                </section>

                {assets !== null ? (
                    <RoomAssetList
                        assets={assets}
                        archived={archived}
                        canAddAsset={can.add_asset && !addAssetBlocked}
                        detailHref={detailHref}
                    />
                ) : (
                    <Link
                        href={detailHref}
                        className="text-foreground inline-flex min-h-11 items-center text-[13px] underline underline-offset-4"
                    >
                        {t('room_qr.detail_link')}
                    </Link>
                )}
            </div>
        </>
    );
}

/** Butir terakhir = URL halaman QR Ruangan ini sendiri (issue #192). */
QrRoom.layout = (props: { room: { id: string } }) => ({
    breadcrumbs: [
        {
            titleKey: 'room_qr.breadcrumb',
            href: QrRoomController.show(props.room.id),
        },
    ],
});
