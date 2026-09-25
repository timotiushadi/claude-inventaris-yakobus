import { Head, Link } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import RoomController from '@/actions/App/Http/Controllers/RoomController';
import { index as locationsIndex } from '@/routes/locations';
import InputError from '@/components/input-error';
import { MasterEditDialog } from '@/components/master-data/master-edit-dialog';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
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
    main_location_id: string;
    main_location_name: string | null;
    is_active: boolean;
    is_unknown_placeholder: boolean;
    photo_url: string | null;
    usage: number;
};

type MainLocationOption = {
    id: string;
    code: string;
    name: string;
    next_room_code: string;
};

type Props = {
    rooms: Room[];
    mainLocations: MainLocationOption[];
    canManage: boolean;
};

const ALL = '__all';

/**
 * SCR-E02 Daftar Ruangan (`room_list`) + SCR-E04 Form Ruangan tambah
 * (`room_form`), checkpoint 3.6. Dilihat seluruh 7 role; tombol "Tambah
 * Ruangan" hanya untuk Admin (`canManage`, can:master.other.manage).
 * Ubah/hapus Ruangan menyusul SCR-E03 di checkpoint 3.7.
 */
export default function RoomsIndex({ rooms, mainLocations, canManage }: Props) {
    const t = useTranslation();
    const [search, setSearch] = useState('');
    const [mainLocationFilter, setMainLocationFilter] = useState(ALL);
    const [statusFilter, setStatusFilter] = useState(ALL);
    const [adding, setAdding] = useState(false);
    const [selectedMainLocationId, setSelectedMainLocationId] = useState('');

    const filtered = useMemo(() => {
        const query = search.trim().toLocaleLowerCase('id');

        return rooms.filter((room) => {
            if (
                mainLocationFilter !== ALL &&
                room.main_location_id !== mainLocationFilter
            ) {
                return false;
            }

            if (statusFilter !== ALL) {
                const wantsActive = statusFilter === 'active';
                if (room.is_active !== wantsActive) {
                    return false;
                }
            }

            if (query === '') {
                return true;
            }

            return `${room.room_number} ${room.name}`
                .toLocaleLowerCase('id')
                .includes(query);
        });
    }, [rooms, search, mainLocationFilter, statusFilter]);

    const selectedMainLocation = mainLocations.find(
        (location) => location.id === selectedMainLocationId,
    );

    return (
        <>
            <Head title={t('rooms.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div className="flex flex-col gap-1">
                    <h1 className="text-h5 text-foreground font-extrabold">
                        {t('rooms.title')}
                    </h1>
                    <p className="text-foreground text-[13px]">
                        {t('rooms.subtitle')}
                    </p>
                </div>

                <div className="flex flex-wrap items-end gap-3">
                    <div className="grid gap-1">
                        <Label htmlFor="room-search">{t('rooms.search')}</Label>
                        <Input
                            id="room-search"
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder={t('rooms.search')}
                            className="w-56"
                        />
                    </div>
                    <div className="grid gap-1">
                        <Label>{t('rooms.filter_main_location')}</Label>
                        <Select
                            value={mainLocationFilter}
                            onValueChange={setMainLocationFilter}
                        >
                            <SelectTrigger className="w-48">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={ALL}>
                                    {t('rooms.filter_all')}
                                </SelectItem>
                                {mainLocations.map((location) => (
                                    <SelectItem
                                        key={location.id}
                                        value={location.id}
                                    >
                                        {location.code} — {location.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                    <div className="grid gap-1">
                        <Label>{t('rooms.filter_status')}</Label>
                        <Select
                            value={statusFilter}
                            onValueChange={setStatusFilter}
                        >
                            <SelectTrigger className="w-40">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={ALL}>
                                    {t('rooms.filter_all')}
                                </SelectItem>
                                <SelectItem value="active">
                                    {t('master_data.common.active')}
                                </SelectItem>
                                <SelectItem value="inactive">
                                    {t('master_data.common.inactive')}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    {canManage && (
                        <Button
                            type="button"
                            className="ml-auto"
                            onClick={() => {
                                setSelectedMainLocationId('');
                                setAdding(true);
                            }}
                        >
                            {t('rooms.add')}
                        </Button>
                    )}
                </div>

                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>{t('rooms.room_number')}</TableHead>
                            <TableHead>{t('rooms.name')}</TableHead>
                            <TableHead>{t('rooms.main_location')}</TableHead>
                            <TableHead>{t('rooms.usage')}</TableHead>
                            <TableHead>{t('rooms.status')}</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {filtered.length === 0 && (
                            <TableRow>
                                <TableCell
                                    colSpan={5}
                                    className="text-foreground text-center text-[13px]"
                                >
                                    {t('master_data.table.no_results')}
                                </TableCell>
                            </TableRow>
                        )}
                        {filtered.map((room) => (
                            <TableRow key={room.id}>
                                <TableCell>
                                    <Link
                                        href={RoomController.show(room.id).url}
                                        className="underline underline-offset-4"
                                    >
                                        {room.room_number}
                                    </Link>
                                </TableCell>
                                <TableCell>
                                    {room.name}
                                    {room.is_unknown_placeholder && (
                                        <span className="text-muted-foreground ml-2 text-xs">
                                            (
                                            {t('locations.unknown_placeholder')}
                                            )
                                        </span>
                                    )}
                                </TableCell>
                                <TableCell>{room.main_location_name}</TableCell>
                                <TableCell>{room.usage}</TableCell>
                                <TableCell>
                                    {room.is_active
                                        ? t('master_data.common.active')
                                        : t('master_data.common.inactive')}
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>

                <p className="bg-surface text-foreground w-full px-3 py-2.5 text-[13px]">
                    {t('rooms.unknown_placeholder_note')}
                </p>
            </div>

            {canManage && (
                <MasterEditDialog
                    key={adding ? 'new' : 'closed'}
                    open={adding}
                    onOpenChange={setAdding}
                    title={t('rooms.add_title')}
                    form={RoomController.store.form()}
                >
                    {({ errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="room-main-location">
                                    {t('rooms.main_location')}
                                </Label>
                                <input
                                    type="hidden"
                                    name="main_location_id"
                                    value={selectedMainLocationId}
                                />
                                <Select
                                    value={selectedMainLocationId || undefined}
                                    onValueChange={setSelectedMainLocationId}
                                >
                                    <SelectTrigger
                                        id="room-main-location"
                                        className="w-full"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {mainLocations.map((location) => (
                                            <SelectItem
                                                key={location.id}
                                                value={location.id}
                                            >
                                                {location.code} —{' '}
                                                {location.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.main_location_id} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="room-name">
                                    {t('rooms.name')}
                                </Label>
                                <Input
                                    id="room-name"
                                    name="name"
                                    maxLength={64}
                                    required
                                    autoFocus
                                />
                                <InputError message={errors.name} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="room-code">
                                    {t('rooms.code')}
                                </Label>
                                <Input
                                    id="room-code"
                                    name="code"
                                    key={selectedMainLocationId}
                                    defaultValue={
                                        selectedMainLocation?.next_room_code ??
                                        ''
                                    }
                                    maxLength={2}
                                    required
                                />
                                <p className="text-foreground text-xs">
                                    {t('rooms.code_hint')}
                                </p>
                                <InputError message={errors.code} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="room-photo">
                                    {t('rooms.photo')}
                                </Label>
                                <Input
                                    id="room-photo"
                                    name="photo"
                                    type="file"
                                    accept="image/*"
                                />
                                <InputError message={errors.photo} />
                            </div>
                        </>
                    )}
                </MasterEditDialog>
            )}
        </>
    );
}

RoomsIndex.layout = {
    breadcrumbs: [
        { title: 'Lokasi & Ruangan', href: locationsIndex() },
        { title: 'Daftar Ruangan', href: RoomController.index() },
    ],
};
