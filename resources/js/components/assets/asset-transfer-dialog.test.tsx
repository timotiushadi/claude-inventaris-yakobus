import { fireEvent, render, screen, within } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { AssetTransferDialog } from './asset-transfer-dialog';
import type { TransferAsset, TransferOptions } from './asset-transfer-dialog';
import { AssetTransferTrigger } from './asset-transfer-trigger';

const inertia = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
    processing: false,
    transformer: null as null | ((data: unknown) => unknown),
    calls: [] as {
        method: string;
        url: string;
        payload: Record<string, unknown>;
    }[],
}));

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');

    return {
        useForm: (initial: Record<string, unknown>) => {
            const [data, setState] = React.useState(initial);

            return {
                data,
                setData: (key: string, value: unknown) =>
                    setState((current) => ({ ...current, [key]: value })),
                errors: inertia.errors,
                processing: inertia.processing,
                transform: (callback: (data: unknown) => unknown) => {
                    inertia.transformer = callback;
                },
                post: (url: string, options: object) => {
                    (options as { onStart?: () => void }).onStart?.();
                    inertia.calls.push({
                        method: 'post',
                        url,
                        payload: (inertia.transformer?.(data) ??
                            data) as Record<string, unknown>,
                    });
                },
            };
        },
    };
});

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

// Popover berportal sulit dioperasikan di jsdom; perilaku pencariannya diuji di komponennya sendiri.
vi.mock('@/components/ui/searchable-select', () => ({
    SearchableSelect: (props: {
        id?: string;
        label: string;
        value: string;
        options: { value: string; label: string; searchText?: string }[];
        onChange: (value: string) => void;
        invalid?: boolean;
        describedBy?: string;
    }) => (
        <select
            id={props.id}
            aria-label="destination"
            value={props.value}
            onChange={(event) => props.onChange(event.target.value)}
            aria-invalid={props.invalid ? true : undefined}
            aria-describedby={props.describedBy}
        >
            <option value="">{props.label}</option>
            {props.options.map((option) => (
                <option
                    key={option.value}
                    value={option.value}
                    data-search={option.searchText}
                >
                    {option.label}
                </option>
            ))}
        </select>
    ),
}));

const asset: TransferAsset = {
    id: 'a1',
    asset_number: 'SY-0102-001',
    location_id: 'loc-1',
    room: '0102 · Aula',
    main_location: 'Gedung Utama',
};

const options: TransferOptions = {
    rooms: [
        { id: 'r1', label: '0103 · Sakristi', main_location: 'Gedung Utama' },
        { id: 'r2', label: '0201 · Gudang', main_location: 'Gedung Barat' },
    ],
    reasons: [
        { id: 'p1', name: 'Renovasi' },
        { id: 'p2', name: 'Dipakai kegiatan' },
    ],
};

const dialog = (
    overrides: { asset?: TransferAsset; options?: TransferOptions } = {},
) => (
    <AssetTransferDialog
        open
        onOpenChange={vi.fn()}
        asset={overrides.asset ?? asset}
        options={overrides.options ?? options}
    />
);

const chooseRoom = (id: string) =>
    fireEvent.change(screen.getByLabelText('destination'), {
        target: { value: id },
    });

const chooseReason = (id: string) =>
    fireEvent.change(screen.getByLabelText('asset_transfer.reason'), {
        target: { value: id },
    });

// Saat mengirim, label berganti dari Pindahkan menjadi Memindahkan.
const saveButton = () =>
    screen.getByRole('button', { name: /^asset_transfer\.(save|saving)$/ });

const fill = () => {
    chooseRoom('r1');
    chooseReason('p2');
};

beforeEach(() => {
    inertia.errors = {};
    inertia.processing = false;
    inertia.transformer = null;
    inertia.calls = [];
});

describe('AssetTransferDialog', () => {
    it('menampilkan lokasi sekarang, panel penegas, dan pilihan dari server', () => {
        render(dialog());

        expect(
            screen.getByText('asset_transfer.title {"number":"SY-0102-001"}'),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('group', {
                name: 'asset_transfer.current_location',
            }),
        ).toHaveTextContent('Gedung Utama › 0102 · Aula');
        expect(
            screen.getByText('asset_transfer.notice.number_unchanged'),
        ).toBeInTheDocument();
        expect(
            screen.getByText('asset_transfer.notice.components_follow'),
        ).toBeInTheDocument();
        expect(
            screen.getByText('asset_transfer.notice.division_unchanged'),
        ).toBeInTheDocument();

        const reason = screen.getByLabelText(
            'asset_transfer.reason',
        ) as HTMLSelectElement;

        expect(Array.from(reason.options).map((option) => option.text)).toEqual(
            [
                'asset_transfer.reason_placeholder',
                'Renovasi',
                'Dipakai kegiatan',
            ],
        );
        // Nama Lokasi Utama ikut dicari lewat searchText.
        expect(
            screen
                .getByRole('option', { name: '0201 · Gudang' })
                .getAttribute('data-search'),
        ).toBe('Gedung Barat');
    });

    it('tombol Pindahkan terkunci sampai tujuan dan alasan terisi', () => {
        render(dialog());

        expect(saveButton()).toBeDisabled();

        chooseRoom('r1');
        expect(saveButton()).toBeDisabled();

        chooseReason('p1');
        expect(saveButton()).toBeEnabled();
    });

    it('mengirim tujuan, alasan, dan expected_location_id ke rute pemindahan', () => {
        render(dialog());
        fill();
        fireEvent.click(saveButton());

        expect(inertia.calls).toHaveLength(1);
        expect(inertia.calls[0].url).toBe('/assets/a1/transfers');
        expect(inertia.calls[0].payload).toEqual({
            to_location_id: 'r1',
            master_transfer_reason_id: 'p2',
            expected_location_id: 'loc-1',
        });
    });

    it('expected_location_id dibekukan walau prop aset berganti lokasi', () => {
        const { rerender } = render(dialog());
        fill();

        // Server memuat ulang: aset kini di lokasi lain di prop.
        rerender(
            dialog({
                asset: {
                    ...asset,
                    location_id: 'loc-baru',
                    room: '0999 · Baru',
                },
            }),
        );
        fireEvent.click(saveButton());

        expect(inertia.calls[0].payload.expected_location_id).toBe('loc-1');
        expect(
            screen.getByRole('group', {
                name: 'asset_transfer.current_location',
            }),
        ).toHaveTextContent('0102 · Aula');
    });

    it('tidak mengirim dua kali pada klik beruntun', () => {
        render(dialog());
        fill();
        const form = saveButton().closest('form') as HTMLFormElement;
        fireEvent.submit(form);
        fireEvent.submit(form);

        expect(inertia.calls).toHaveLength(1);
    });

    it('galat kolom tampil di bawah kolomnya dengan aria-invalid', () => {
        inertia.errors = {
            to_location_id: 'Ruangan tujuan tidak aktif.',
            master_transfer_reason_id: 'Alasan tidak aktif.',
        };
        render(dialog());

        const room = screen.getByLabelText('destination');
        const reason = screen.getByLabelText('asset_transfer.reason');

        expect(room).toHaveAttribute('aria-invalid', 'true');
        expect(room.getAttribute('aria-describedby')).toContain(
            screen.getByText('Ruangan tujuan tidak aktif.').id,
        );
        expect(reason).toHaveAttribute('aria-invalid', 'true');
        expect(reason.getAttribute('aria-describedby')).toContain(
            screen.getByText('Alasan tidak aktif.').id,
        );
        // Galat kolom tidak diulang di kotak form.
        expect(screen.queryByRole('alert')).toBeNull();
    });

    it('galat tanpa kolom (asset, expected_location_id) tampil di kotak form beralert', () => {
        inertia.errors = {
            asset: 'Aset berstatus yang mengunci transaksi.',
            expected_location_id: 'Lokasi aset sudah berubah.',
        };
        render(dialog());

        const box = screen.getByRole('alert');

        expect(
            within(box).getByText('Aset berstatus yang mengunci transaksi.'),
        ).toBeInTheDocument();
        expect(
            within(box).getByText('Lokasi aset sudah berubah.'),
        ).toBeInTheDocument();
        expect(screen.getByLabelText('destination')).not.toHaveAttribute(
            'aria-invalid',
        );
    });

    it('tombol terkunci dan dialog tidak bisa ditutup saat processing', () => {
        inertia.processing = true;
        render(dialog());
        fill();

        expect(saveButton()).toBeDisabled();
        expect(saveButton()).toHaveTextContent('asset_transfer.saving');
        expect(
            screen.getByRole('button', { name: 'asset_transfer.cancel' }),
        ).toBeDisabled();
    });

    it('tanpa Ruangan tujuan atau tanpa alasan: keterangan dan tombol Tutup saja', () => {
        render(dialog({ options: { rooms: [], reasons: options.reasons } }));

        expect(
            screen.getByText('asset_transfer.no_destination'),
        ).toBeInTheDocument();
        expect(screen.queryByText('asset_transfer.no_reason')).toBeNull();
        expect(
            screen.getByRole('button', { name: 'asset_transfer.close' }),
        ).toBeInTheDocument();
        expect(
            screen.queryByRole('button', { name: 'asset_transfer.save' }),
        ).toBeNull();
        expect(screen.queryByLabelText('destination')).toBeNull();
    });

    it('tanpa alasan aktif: keterangan alasan kosong', () => {
        render(dialog({ options: { rooms: options.rooms, reasons: [] } }));

        expect(
            screen.getByText('asset_transfer.no_reason'),
        ).toBeInTheDocument();
        expect(
            screen.queryByRole('button', { name: 'asset_transfer.save' }),
        ).toBeNull();
    });
});

describe('AssetTransferTrigger', () => {
    const trigger = (
        allowed: boolean,
        blockedReason: string | null,
        opts: TransferOptions | null = options,
    ) => (
        <AssetTransferTrigger
            allowed={allowed}
            blockedReason={blockedReason}
            asset={asset}
            options={opts}
        />
    );

    it('tidak dirender tanpa wewenang', () => {
        const { container } = render(trigger(false, null));

        expect(container).toBeEmptyDOMElement();
    });

    it('membuka dialog saat diklik', () => {
        render(trigger(true, null));

        expect(screen.queryByRole('dialog')).toBeNull();

        fireEvent.click(
            screen.getByRole('button', { name: 'asset_transfer.trigger' }),
        );

        expect(screen.getByRole('dialog')).toBeInTheDocument();
    });

    it('terhalang: aria-disabled, alasan terhubung, dan klik tidak membuka dialog', () => {
        render(trigger(true, 'Aset sedang dipinjam.', null));

        const button = screen.getByRole('button', {
            name: 'asset_transfer.trigger',
        });

        expect(button).toHaveAttribute('aria-disabled', 'true');
        expect(button.getAttribute('aria-describedby')).toBe(
            screen.getByText('Aset sedang dipinjam.').id,
        );

        fireEvent.click(button);

        expect(screen.queryByRole('dialog')).toBeNull();
    });
});
