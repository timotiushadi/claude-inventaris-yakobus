import { Head } from '@inertiajs/react';
import QRCode from 'qrcode';
import { useCallback, useEffect, useState } from 'react';
import LocationCharacteristicController from '@/actions/App/Http/Controllers/LocationCharacteristicController';
import AssetController from '@/actions/App/Http/Controllers/Assets/AssetController';
import RoomController from '@/actions/App/Http/Controllers/RoomController';
import { index as locationsIndex } from '@/routes/locations';
import InputError from '@/components/input-error';
import { BooleanField } from '@/components/master-data/boolean-field';
import { MasterEditDialog } from '@/components/master-data/master-edit-dialog';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { ZoomablePhoto } from '@/components/photos/photo-zoom-dialog';
import { RoomAssetList } from '@/components/rooms/room-asset-list';
import type {
    RoomArchive,
    RoomAssetsPage,
} from '@/components/rooms/room-asset-list';
import { Label } from '@/components/ui/label';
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
    code: string;
    room_number: string;
    name: string;
    main_location_id: string;
    main_location_name: string | null;
    is_active: boolean;
    photo_url: string | null;
    usage: number;
};

type Characteristic = {
    id: string;
    name: string;
    quantity: string;
    unit: string;
    notes: string | null;
};

type HistoryEntry = {
    id: string;
    changes: string[];
    actor: string;
    created_at: string;
};

type Props = {
    room: Room;
    characteristics: Characteristic[];
    history: HistoryEntry[];
    qrUrl: string;
    /** Halaman pertama aset aktif + arsip; null tanpa `asset.view` (G-116): tab Daftar Aset tidak dirender. */
    assets: RoomAssetsPage | null;
    archived: RoomArchive | null;
    can: { view_assets: boolean };
    canManageRoom: boolean;
    canManageCharacteristics: boolean;
};

type CharacteristicRow = {
    key: string;
    id?: string;
    name: string;
    quantity: string;
    unit: string;
    notes: string | null;
};

const TABS = ['characteristics', 'assets', 'qr', 'history'] as const;

type Tab = (typeof TABS)[number];

/**
 * SCR-E03 Detail Ruangan (`room_detail`), checkpoint 3.7. Empat tab
 * (Karakteristik/Daftar Aset/QR Ruangan/Riwayat Perubahan) satu halaman,
 * ditukar di klien tanpa navigasi terpisah -- keputusan implementasi
 * checkpoint ini, bukan empat rute berbeda walau SCR-E05/E06/E07 tercatat
 * sebagai "layar" sendiri di UI Blueprint.
 *
 * Tab Daftar Aset sungguhan sejak 5.7 (G-183): halaman pertama aset aktif
 * dan bagian arsip lewat `RoomAssetList`, dengan tautan ke Daftar Aset
 * bila isinya lebih banyak. Tab disembunyikan bagi peran tanpa `asset.view`.
 *
 * Kelola Karakteristik (SCR-E05) adalah dialog di halaman ini, bukan rute
 * terpisah, submit ke `rooms.characteristics.update`. Tombol Mulai Audit
 * sengaja nonaktif: modul periode Audit belum ada (Fase 7), dan BR-58
 * melarang audit dimulai otomatis -- termasuk dari tombol ini.
 */
export default function RoomShow({
    room,
    characteristics,
    history,
    qrUrl,
    assets,
    archived,
    canManageRoom,
    canManageCharacteristics,
}: Props) {
    const t = useTranslation();
    const [tab, setTab] = useState<Tab>('characteristics');
    const [editOpen, setEditOpen] = useState(false);
    const [manageOpen, setManageOpen] = useState(false);
    const [rows, setRows] = useState<CharacteristicRow[]>(() =>
        characteristics.map((row) => ({ key: row.id, ...row })),
    );
    const [qrDataUrl, setQrDataUrl] = useState<string | null>(null);
    const [qrFailed, setQrFailed] = useState(false);

    const generateQr = useCallback(() => {
        setQrFailed(false);
        QRCode.toDataURL(qrUrl, { width: 240, margin: 1 })
            .then(setQrDataUrl)
            .catch(() => setQrFailed(true));
    }, [qrUrl]);

    useEffect(() => {
        generateQr();
    }, [generateQr]);

    const downloadQr = () => {
        if (!qrDataUrl) {
            return;
        }

        const link = document.createElement('a');
        link.href = qrDataUrl;
        link.download = `qr-ruangan-${room.room_number}.png`;
        link.click();
    };

    const openManage = () => {
        setRows(characteristics.map((row) => ({ key: row.id, ...row })));
        setManageOpen(true);
    };

    const addRow = () => {
        setRows((current) => [
            ...current,
            {
                key: `new-${current.length}-${Date.now()}`,
                id: undefined,
                name: '',
                quantity: '',
                unit: '',
                notes: '',
            },
        ]);
    };

    const tabs = TABS.filter((value) => value !== 'assets' || assets !== null);

    const tabLabel: Record<Tab, string> = {
        characteristics: t('rooms.tab_characteristics'),
        assets: t('rooms.tab_assets'),
        qr: t('rooms.tab_qr'),
        history: t('rooms.tab_history'),
    };

    return (
        <>
            <Head title={`${room.room_number} — ${room.name}`} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-start gap-4">
                    {room.photo_url && (
                        <ZoomablePhoto
                            photos={[{ url: room.photo_url }]}
                            title={room.room_number}
                            kind="room"
                            alt={room.name}
                            className="rounded-md"
                            imgClassName="border-divider h-20 w-20 rounded-md border object-cover"
                        />
                    )}
                    <div className="flex flex-col gap-1">
                        <h1 className="text-h5 text-foreground font-extrabold">
                            {room.room_number} — {room.name}
                        </h1>
                        <p className="text-foreground text-[13px]">
                            {room.main_location_name} ·{' '}
                            {room.is_active
                                ? t('master_data.common.active')
                                : t('master_data.common.inactive')}{' '}
                            · {t('rooms.usage')}: {room.usage}
                        </p>
                    </div>
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    {canManageRoom && (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setEditOpen(true)}
                        >
                            {t('rooms.edit_title')}
                        </Button>
                    )}
                    {canManageCharacteristics && (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={openManage}
                        >
                            {t('rooms.manage_characteristics')}
                        </Button>
                    )}
                    <Button
                        type="button"
                        variant="outline"
                        onClick={downloadQr}
                        disabled={!qrDataUrl}
                    >
                        {t('rooms.download_qr')}
                    </Button>
                    <Button type="button" variant="outline" disabled>
                        {t('rooms.start_audit')}
                    </Button>
                </div>
                <p className="text-foreground text-xs">
                    {t('rooms.start_audit_disabled_note')}
                </p>

                <div
                    role="tablist"
                    className="border-divider flex flex-wrap gap-1 border-b"
                >
                    {tabs.map((value) => (
                        <button
                            key={value}
                            type="button"
                            role="tab"
                            aria-selected={tab === value}
                            onClick={() => setTab(value)}
                            className={
                                tab === value
                                    ? 'text-foreground border-foreground -mb-px border-b-2 px-3 py-2 text-[13px] font-bold'
                                    : 'text-foreground/70 px-3 py-2 text-[13px]'
                            }
                        >
                            {tabLabel[value]}
                        </button>
                    ))}
                </div>

                {tab === 'characteristics' && (
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>
                                    {t('room_characteristics.name')}
                                </TableHead>
                                <TableHead>
                                    {t('room_characteristics.quantity')}
                                </TableHead>
                                <TableHead>
                                    {t('room_characteristics.unit')}
                                </TableHead>
                                <TableHead>
                                    {t('room_characteristics.notes')}
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {characteristics.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={4}
                                        className="text-foreground text-center text-[13px]"
                                    >
                                        {t('room_characteristics.empty')}
                                    </TableCell>
                                </TableRow>
                            )}
                            {characteristics.map((row) => (
                                <TableRow key={row.id}>
                                    <TableCell>{row.name}</TableCell>
                                    <TableCell>{row.quantity}</TableCell>
                                    <TableCell>{row.unit}</TableCell>
                                    <TableCell>{row.notes ?? '—'}</TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}

                {tab === 'assets' && assets !== null && (
                    <RoomAssetList
                        assets={assets}
                        archived={archived}
                        viewAllHref={
                            AssetController.index({ query: { room: room.id } })
                                .url
                        }
                    />
                )}

                {tab === 'qr' && (
                    <div className="flex flex-col items-start gap-3">
                        {qrFailed ? (
                            <div className="flex flex-col gap-2">
                                <p className="text-destructive text-[13px]">
                                    {t('room_qr.generate_error')}
                                </p>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={generateQr}
                                >
                                    {t('room_qr.retry')}
                                </Button>
                            </div>
                        ) : (
                            qrDataUrl && (
                                <img
                                    src={qrDataUrl}
                                    alt={t('room_qr.preview_alt')}
                                    className="border-divider h-40 w-40 border"
                                />
                            )
                        )}
                        <p className="text-foreground text-xs">
                            {t('room_qr.link_label')}: {qrUrl}
                        </p>
                        <p className="bg-surface text-foreground w-full px-3 py-2.5 text-[13px]">
                            {t('room_qr.note')}
                        </p>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={downloadQr}
                            disabled={!qrDataUrl}
                        >
                            {t('rooms.download_qr')}
                        </Button>
                    </div>
                )}

                {tab === 'history' && (
                    <div className="flex flex-col gap-3">
                        {history.length === 0 && (
                            <p className="text-foreground text-[13px]">
                                {t('room_history.empty')}
                            </p>
                        )}
                        {history.map((entry) => (
                            <div
                                key={entry.id}
                                className="border-divider flex flex-col gap-1 border-b pb-3 text-[13px]"
                            >
                                <p className="text-foreground/70 text-xs">
                                    {entry.created_at} ·{' '}
                                    {t('room_history.actor')}: {entry.actor}
                                </p>
                                {entry.changes.map((line, index) => (
                                    <p key={index} className="text-foreground">
                                        {line}
                                    </p>
                                ))}
                            </div>
                        ))}
                    </div>
                )}
            </div>

            {canManageRoom && (
                <MasterEditDialog
                    key={editOpen ? 'open' : 'closed'}
                    open={editOpen}
                    onOpenChange={setEditOpen}
                    title={t('rooms.edit_title')}
                    form={RoomController.update.form(room.id)}
                >
                    {({ errors }) => (
                        <>
                            <input
                                type="hidden"
                                name="main_location_id"
                                value={room.main_location_id}
                            />
                            <div className="grid gap-2">
                                <Label>{t('rooms.main_location')}</Label>
                                <p className="text-foreground text-[13px]">
                                    {room.main_location_name}
                                </p>
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="room-edit-name">
                                    {t('rooms.name')}
                                </Label>
                                <Input
                                    id="room-edit-name"
                                    name="name"
                                    defaultValue={room.name}
                                    maxLength={64}
                                    required
                                    autoFocus
                                />
                                <InputError message={errors.name} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="room-edit-code">
                                    {t('rooms.code')}
                                </Label>
                                <Input
                                    id="room-edit-code"
                                    name="code"
                                    defaultValue={room.code}
                                    maxLength={2}
                                    required
                                />
                                <InputError message={errors.code} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="room-edit-photo">
                                    {t('rooms.photo')}
                                </Label>
                                {room.photo_url && (
                                    <ZoomablePhoto
                                        photos={[{ url: room.photo_url }]}
                                        title={room.room_number}
                                        kind="room"
                                        alt={room.name}
                                        className="w-fit rounded-md"
                                        imgClassName="border-divider h-16 w-16 rounded-md border object-cover"
                                    />
                                )}
                                <Input
                                    id="room-edit-photo"
                                    name="photo"
                                    type="file"
                                    accept="image/*"
                                />
                                <InputError message={errors.photo} />
                            </div>
                            <div className="grid gap-1">
                                <BooleanField
                                    name="is_active"
                                    label={t('master_data.form.active')}
                                    defaultChecked={room.is_active}
                                />
                                <p className="text-foreground text-xs">
                                    {t('rooms.deactivate_warning')}
                                </p>
                            </div>
                        </>
                    )}
                </MasterEditDialog>
            )}

            {canManageCharacteristics && (
                <MasterEditDialog
                    key={manageOpen ? 'open' : 'closed'}
                    open={manageOpen}
                    onOpenChange={setManageOpen}
                    title={t('room_characteristics.title')}
                    form={LocationCharacteristicController.update.form(room.id)}
                    wide
                    submitLabel={t('room_characteristics.save')}
                >
                    {({ errors }) => (
                        <>
                            {rows.length === 0 && (
                                <p className="text-foreground text-[13px]">
                                    {t('room_characteristics.empty')}
                                </p>
                            )}
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>
                                            {t('room_characteristics.name')}
                                        </TableHead>
                                        <TableHead>
                                            {t('room_characteristics.quantity')}
                                        </TableHead>
                                        <TableHead>
                                            {t('room_characteristics.unit')}
                                        </TableHead>
                                        <TableHead>
                                            {t('room_characteristics.notes')}
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {rows.map((row, index) => (
                                        <TableRow key={row.key}>
                                            <TableCell>
                                                {row.id && (
                                                    <input
                                                        type="hidden"
                                                        name={`characteristics[${index}][id]`}
                                                        value={row.id}
                                                    />
                                                )}
                                                <Input
                                                    name={`characteristics[${index}][name]`}
                                                    defaultValue={row.name}
                                                    maxLength={100}
                                                    required
                                                />
                                                <InputError
                                                    message={
                                                        errors[
                                                            `characteristics.${index}.name`
                                                        ]
                                                    }
                                                />
                                            </TableCell>
                                            <TableCell>
                                                <Input
                                                    name={`characteristics[${index}][quantity]`}
                                                    type="number"
                                                    step="0.01"
                                                    min="0"
                                                    defaultValue={row.quantity}
                                                    required
                                                />
                                                <InputError
                                                    message={
                                                        errors[
                                                            `characteristics.${index}.quantity`
                                                        ]
                                                    }
                                                />
                                            </TableCell>
                                            <TableCell>
                                                <Input
                                                    name={`characteristics[${index}][unit]`}
                                                    defaultValue={row.unit}
                                                    maxLength={30}
                                                    required
                                                />
                                                <InputError
                                                    message={
                                                        errors[
                                                            `characteristics.${index}.unit`
                                                        ]
                                                    }
                                                />
                                            </TableCell>
                                            <TableCell>
                                                <Input
                                                    name={`characteristics[${index}][notes]`}
                                                    defaultValue={
                                                        row.notes ?? ''
                                                    }
                                                    maxLength={1000}
                                                />
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={addRow}
                            >
                                {t('room_characteristics.add_row')}
                            </Button>
                        </>
                    )}
                </MasterEditDialog>
            )}
        </>
    );
}

// Fungsi supaya butir terakhir menunjuk Detail Ruangan yang sedang dibuka.
RoomShow.layout = (props: { room: { id: string } }) => ({
    breadcrumbs: [
        { title: 'Lokasi & Ruangan', href: locationsIndex() },
        { title: 'Daftar Ruangan', href: RoomController.index() },
        { title: 'Detail Ruangan', href: RoomController.show(props.room.id) },
    ],
});
