import { fireEvent, render, screen, within } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { ComponentStatusDialog } from './component-status-dialog';
import type { ChildItemB, ComponentStatus } from './types';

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

const asset = { id: 'a1', asset_number: 'SY-0102-001' };

const status = (
    id: string,
    name: string,
    counted: boolean,
): ComponentStatus => ({
    id,
    name,
    dihitung_aset_aktif: counted,
    wajib_diaudit: true,
    mengunci_transaksi: false,
});

const baik = status('st1', 'Baik', true);
const rusak = status('st2', 'Rusak Ringan', true);
const keluar = status('st3', 'Status Keluar', false);

const item = (overrides: Partial<ChildItemB> = {}): ChildItemB => ({
    id: 'b1',
    name: 'Ban Serep',
    quantity: 2,
    unit: { id: 'u1', name: 'Buah' },
    status: baik,
    is_status_owned_by_process: false,
    ...overrides,
});

const dialog = (component: ChildItemB = item()) => (
    <ComponentStatusDialog
        open
        onOpenChange={vi.fn()}
        asset={asset}
        item={component}
        statuses={[baik, rusak, keluar]}
    />
);

const choose = (id: string) =>
    fireEvent.change(
        screen.getByLabelText('child_item_b.status_dialog.new_status'),
        { target: { value: id } },
    );

const save = () =>
    fireEvent.click(
        screen.getByRole('button', { name: 'child_item.form.save' }),
    );

beforeEach(() => {
    inertia.errors = {};
    inertia.processing = false;
    inertia.transformer = null;
    inertia.calls = [];
});

describe('ComponentStatusDialog', () => {
    it('judul memuat nama komponen dan status sekarang tidak ada di pilihan', () => {
        render(dialog());

        expect(
            screen.getByText(
                'child_item_b.status_dialog.title {"name":"Ban Serep"}',
            ),
        ).toBeInTheDocument();

        const select = screen.getByLabelText(
            'child_item_b.status_dialog.new_status',
        ) as HTMLSelectElement;

        expect(Array.from(select.options).map((option) => option.text)).toEqual(
            [
                'child_item_b.status_dialog.status_placeholder',
                'Rusak Ringan',
                'Status Keluar',
            ],
        );
    });

    it('mengirim status_id, expected_status_id, dan catatan ke rute status', () => {
        render(dialog());
        choose('st2');
        fireEvent.change(
            screen.getByLabelText('child_item_b.status_dialog.note'),
            { target: { value: 'Bocor halus' } },
        );
        save();

        expect(inertia.calls).toHaveLength(1);
        expect(inertia.calls[0].url).toBe('/assets/a1/child-items/b1/status');
        expect(inertia.calls[0].payload).toEqual({
            status_id: 'st2',
            expected_status_id: 'st1',
            note: 'Bocor halus',
        });
    });

    it('pratinjau Ya/Tidak mengikuti penanda status terpilih', () => {
        render(dialog());

        const row = () =>
            screen
                .getByText('child_item_b.status_dialog.counts_in_pieces')
                .closest('div') as HTMLElement;

        expect(row()).toHaveTextContent('asset_detail.empty_value');

        choose('st2');
        expect(row()).toHaveTextContent('asset_status_change.yes');

        choose('st3');
        expect(row()).toHaveTextContent('asset_status_change.no');
    });

    it('expected_status_id dibekukan walau prop komponen berganti', () => {
        const { rerender } = render(dialog());
        choose('st2');

        // Server memuat ulang: komponen kini berstatus lain di prop.
        rerender(dialog(item({ status: rusak })));
        fireEvent.change(
            screen.getByLabelText('child_item_b.status_dialog.note'),
            { target: { value: 'x' } },
        );
        save();

        expect(inertia.calls[0].payload.expected_status_id).toBe('st1');
    });

    it('catatan wajib: bidang required dan galat server tampil di bidangnya', () => {
        inertia.errors = {
            note: 'Catatan wajib diisi untuk perubahan status komponen.',
        };
        render(dialog());

        const note = screen.getByLabelText('child_item_b.status_dialog.note');

        expect(note).toBeRequired();
        expect(note).toHaveAttribute('aria-invalid', 'true');
        expect(note.getAttribute('aria-describedby')).toContain(
            screen.getByText(
                'Catatan wajib diisi untuk perubahan status komponen.',
            ).id,
        );
    });

    it('galat stale_status (expected_status_id) tampil di kotak form beralert', () => {
        inertia.errors = {
            expected_status_id: 'Status komponen sudah berubah.',
        };
        render(dialog());

        expect(
            within(screen.getByRole('alert')).getByText(
                'Status komponen sudah berubah.',
            ),
        ).toBeInTheDocument();
        expect(
            screen.getByLabelText('child_item_b.status_dialog.new_status'),
        ).not.toHaveAttribute('aria-invalid');
    });

    it('galat status_id (mis. status sama) tetap tampil di bidang status baru', () => {
        inertia.errors = { status_id: 'Komponen sudah berstatus ini.' };
        render(dialog());

        expect(
            screen.getByLabelText('child_item_b.status_dialog.new_status'),
        ).toHaveAttribute('aria-invalid', 'true');
    });

    it('badge Status saat ini dan pilihan memakai status beku saat dibuka, bukan prop terbaru', () => {
        const { rerender } = render(dialog());

        rerender(dialog(item({ status: rusak })));

        const group = screen.getByRole('group', {
            name: 'child_item_b.status_dialog.current_status',
        });
        expect(group).toHaveTextContent('Baik');
        expect(group).not.toHaveTextContent('Rusak Ringan');

        const select = screen.getByLabelText(
            'child_item_b.status_dialog.new_status',
        ) as HTMLSelectElement;
        const names = Array.from(select.options).map((option) => option.text);
        expect(names).toContain('Rusak Ringan');
        expect(names).not.toContain('Baik');
    });

    it('galat tanpa bidang (asset) tampil di kotak form beralert', () => {
        inertia.errors = { asset: 'Komponen dipegang proses.' };
        render(dialog());

        expect(
            within(screen.getByRole('alert')).getByText(
                'Komponen dipegang proses.',
            ),
        ).toBeInTheDocument();
    });

    it('tanpa peringatan lunak mengunci transaksi', () => {
        render(dialog());
        choose('st3');

        expect(screen.queryByRole('note')).toBeNull();
    });
});
