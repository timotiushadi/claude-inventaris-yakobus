import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import type { ReactNode } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import AssetCreate from './create';

// useForm ditiru: galat datang dari server lewat `inertia.errors`.
const inertia = vi.hoisted(() => ({ errors: {} as Record<string, string> }));

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');

    return {
        Head: () => null,
        Link: ({
            href,
            children,
        }: {
            href: string | { url: string };
            children: ReactNode;
        }) => (
            <a href={typeof href === 'string' ? href : href.url}>{children}</a>
        ),
        useForm: (initial: Record<string, unknown>) => {
            const [data, setState] = React.useState(initial);
            const setData = (
                key: string | ((current: typeof initial) => typeof initial),
                value?: unknown,
            ) =>
                setState((current) =>
                    typeof key === 'function'
                        ? key(current)
                        : { ...current, [key]: value },
                );

            return {
                data,
                setData,
                errors: inertia.errors,
                processing: false,
                transform: () => {},
                post: () => {},
            };
        },
    };
});

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

const renderWizard = () =>
    render(
        <AssetCreate
            categories={[]}
            rooms={[]}
            divisions={[]}
            suppliers={[]}
            donors={[]}
            taxGroups={[]}
            draft={null}
            today="2026-09-30"
            canAddItemType={false}
            canAddPartner={false}
            bulk={false}
            maxUnits={100}
            maxPhotos={5}
        />,
    );

const createObjectURL = vi.fn();
const revokeObjectURL = vi.fn();

beforeEach(() => {
    inertia.errors = {};
    let counter = 0;
    createObjectURL.mockReset();
    createObjectURL.mockImplementation(() => `blob:preview-${counter++}`);
    revokeObjectURL.mockReset();
    URL.createObjectURL = createObjectURL;
    URL.revokeObjectURL = revokeObjectURL;
});

describe('AssetCreate (wizard Catat Aset) ringkasan galat', () => {
    it('judul menghitung butir yang tampil dan hanya ringkasan yang beralarm', () => {
        inertia.errors = {
            acquired_day: 'Tanggal tidak valid.',
            acquired_year: 'Tanggal tidak valid.',
            brand: 'Merek terlalu panjang.',
        };
        renderWizard();

        const alerts = screen.getAllByRole('alert');
        expect(alerts).toHaveLength(1);
        expect(alerts[0]).toHaveTextContent(
            'asset_create.error_summary {"count":2}',
        );
        expect(alerts[0]).toHaveFocus();
        expect(
            screen.getByLabelText('asset_create.fields.brand'),
        ).toHaveAttribute('aria-invalid', 'true');
    });

    it('butir di langkah yang sama bertaut dan memindahkan fokus ke field', () => {
        inertia.errors = { brand: 'Merek terlalu panjang.' };
        renderWizard();

        const link = screen.getByRole('link', {
            name: 'Merek terlalu panjang.',
        });
        expect(link).toHaveAttribute('href', '#asset-brand');

        fireEvent.click(link);

        expect(
            screen.getByLabelText('asset_create.fields.brand'),
        ).toHaveFocus();
    });

    it('butir untuk field di langkah lain membuka langkah itu lalu memfokuskannya', () => {
        inertia.errors = { purchase_price: 'Harga wajib diisi.' };
        renderWizard();
        expect(
            screen.queryByLabelText('asset_create.fields.purchase_price'),
        ).toBeNull();

        fireEvent.click(
            screen.getByRole('link', { name: 'Harga wajib diisi.' }),
        );

        expect(
            screen.getByLabelText('asset_create.fields.purchase_price'),
        ).toHaveFocus();
    });

    it('galat foto membuka langkah Foto dan memfokuskan areanya', () => {
        inertia.errors = { 'photos.0': 'Foto bukan gambar.' };
        const { container } = renderWizard();

        fireEvent.click(
            screen.getByRole('link', { name: 'Foto bukan gambar.' }),
        );

        expect(container.querySelector('#asset-photos-area')).toHaveFocus();
    });

    it('pratinjau foto baru dibebaskan saat foto dibuang', async () => {
        // Langkah Foto dibuka lewat butir ringkasan galat (pola tes di atas).
        inertia.errors = { 'photos.0': 'Foto bukan gambar.' };
        const { container } = renderWizard();
        fireEvent.click(
            screen.getByRole('link', { name: 'Foto bukan gambar.' }),
        );

        fireEvent.change(
            container.querySelector('input[type="file"]') as HTMLInputElement,
            {
                target: {
                    files: [
                        new File(['x'], 'baru.jpg', { type: 'image/jpeg' }),
                    ],
                },
            },
        );
        await waitFor(() => expect(createObjectURL).toHaveBeenCalled());
        fireEvent.click(
            await screen.findByRole('button', {
                name: 'asset_create.fields.remove_photo',
            }),
        );

        expect(revokeObjectURL).toHaveBeenCalledWith('blob:preview-0');
    });
});

describe('AssetCreate Ruangan awal dari halaman ruangan (SCR-D02, 5.7)', () => {
    const ROOM_ID = '00000000-0000-4000-8000-000000000900';
    const rooms = [
        { id: '00000000-0000-4000-8000-000000000901', label: '0101 · Aula' },
        { id: ROOM_ID, label: '0102 · Sakristi' },
    ];

    const renderWith = (extra: Record<string, unknown> = {}) =>
        render(
            <AssetCreate
                categories={[]}
                rooms={rooms}
                divisions={[]}
                suppliers={[]}
                donors={[]}
                taxGroups={[]}
                draft={null}
                today="2026-09-30"
                canAddItemType={false}
                canAddPartner={false}
                bulk={false}
                maxUnits={100}
                maxPhotos={5}
                {...extra}
            />,
        );

    it('preset_location_id mengisi pilihan Ruangan awal di wizard baru', () => {
        renderWith({ preset_location_id: ROOM_ID });

        expect(
            screen.getByLabelText('asset_create.fields.room'),
        ).toHaveTextContent('0102 · Sakristi');
    });

    it('tanpa preset Ruangan awal kosong (tampil placeholder)', () => {
        renderWith({ preset_location_id: null });

        const trigger = screen.getByLabelText('asset_create.fields.room');
        expect(trigger).not.toHaveTextContent('Sakristi');
        expect(trigger).toHaveTextContent('asset_create.placeholders.choose');
    });

    it('melanjutkan draft tidak tertimpa preset: Ruangan tersimpan di draft menang, draft kosong tetap kosong', () => {
        const { unmount } = renderWith({
            preset_location_id: ROOM_ID,
            draft: {
                id: 'd1',
                payload: { location_id: rooms[0].id },
                grant: null,
            },
        });
        expect(
            screen.getByLabelText('asset_create.fields.room'),
        ).toHaveTextContent('0101 · Aula');
        unmount();

        renderWith({
            preset_location_id: ROOM_ID,
            draft: { id: 'd2', payload: {}, grant: null },
        });
        expect(
            screen.getByLabelText('asset_create.fields.room'),
        ).not.toHaveTextContent('Sakristi');
    });
});
