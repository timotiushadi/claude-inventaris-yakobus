import {
    act,
    fireEvent,
    render,
    screen,
    waitFor,
} from '@testing-library/react';
import type { ReactNode } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { AssetStatusChangeDialog } from './asset-status-change-dialog';
import { AssetStatusChangeTrigger } from './asset-status-change-trigger';

// Keadaan Form dikendalikan tes: galat dan "sedang mengirim" datang dari server/Inertia.
const formState = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
    processing: false,
    // Callback siklus kirim yang diberikan dialog ke Form; tes memanggilnya seperti Inertia.
    callbacks: {} as {
        onStart?: () => void;
        onFinish?: () => void;
        onSuccess?: () => void;
    },
}));

vi.mock('@inertiajs/react', () => ({
    Form: ({
        children,
        className,
        onStart,
        onFinish,
        onSuccess,
    }: {
        children: (state: unknown) => ReactNode;
        className?: string;
        onStart?: () => void;
        onFinish?: () => void;
        onSuccess?: () => void;
    }) => {
        formState.callbacks = { onStart, onFinish, onSuccess };

        return (
            <form className={className}>
                {children({
                    errors: formState.errors,
                    processing: formState.processing,
                })}
            </form>
        );
    },
}));

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: { number?: string }) =>
        ({
            'asset_status_change.trigger': 'Ubah Status',
            'asset_status_change.title': `Ubah Status Aset — ${replacements?.number}`,
            'asset_status_change.subtitle':
                'Perubahan status di luar sesi audit.',
            'asset_status_change.current_status': 'Status Saat Ini',
            'asset_status_change.new_status': 'Status Baru',
            'asset_status_change.status_placeholder': 'Pilih status baru',
            'asset_status_change.note': 'Catatan (wajib)',
            'asset_status_change.note_placeholder': 'Jelaskan alasan',
            'asset_status_change.counts_as_active':
                'Dihitung sebagai Aset Aktif',
            'asset_status_change.must_be_audited': 'Wajib Diaudit',
            'asset_status_change.locks_transactions': 'Mengunci Transaksi',
            'asset_status_change.yes': 'Ya',
            'asset_status_change.no': 'Tidak',
            'asset_status_change.locking_warning':
                'Status baru mengunci transaksi',
            'asset_status_change.cancel': 'Batal',
            'asset_status_change.save': 'Simpan',
            'asset_status_change.saving': 'Menyimpan…',
            'asset_detail.empty_value': '—',
            'status_badge.group.aktif': 'aktif',
        })[key] ?? key,
}));

const flags = (counted: boolean, audited: boolean, locked: boolean) => ({
    dihitung_aset_aktif: counted,
    wajib_diaudit: audited,
    mengunci_transaksi: locked,
});

const asset = {
    id: 'aset-1',
    asset_number: 'SY-001',
    status: { name: 'Baik', ...flags(true, true, false) },
};

const statuses = [
    { id: 's-rr', name: 'Rusak Ringan', ...flags(true, true, false) },
    { id: 's-dp', name: 'Dipinjam Keluar', ...flags(true, false, true) },
];

function renderDialog(
    state: { errors?: Record<string, string>; processing?: boolean } = {},
    onOpenChange: (open: boolean) => void = () => {},
) {
    formState.errors = state.errors ?? {};
    formState.processing = state.processing ?? false;

    return render(
        <AssetStatusChangeDialog
            open
            onOpenChange={onOpenChange}
            asset={asset}
            statuses={statuses}
        />,
    );
}

function renderTrigger() {
    formState.errors = {};
    formState.processing = false;

    return render(
        <AssetStatusChangeTrigger
            allowed
            blockedReason={null}
            asset={asset}
            statuses={statuses}
        />,
    );
}

describe('AssetStatusChangeDialog', () => {
    it('menampilkan judul bernomor aset dan status saat ini', () => {
        renderDialog();

        expect(
            screen.getByRole('dialog', { name: 'Ubah Status Aset — SY-001' }),
        ).toBeInTheDocument();
        expect(screen.getByText('Status Saat Ini')).toBeInTheDocument();
        expect(screen.getByText('Baik')).toBeInTheDocument();
    });

    it('memuat pratinjau dari penanda status terpilih dan menahan peringatan bagi yang tidak mengunci', () => {
        renderDialog();

        fireEvent.change(screen.getByLabelText('Status Baru'), {
            target: { value: 's-rr' },
        });

        expect(screen.queryByText('Status baru mengunci transaksi')).toBeNull();
        expect(screen.getAllByText('Ya')).toHaveLength(2);
        expect(screen.getAllByText('Tidak')).toHaveLength(1);
    });

    it('menampilkan peringatan lunak hanya untuk status yang mengunci transaksi, tanpa memblokir Simpan', () => {
        renderDialog();

        fireEvent.change(screen.getByLabelText('Status Baru'), {
            target: { value: 's-dp' },
        });

        expect(
            screen.getByText('Status baru mengunci transaksi'),
        ).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Simpan' })).toBeEnabled();
    });

    it('menautkan galat server ke field-nya dan menandainya tidak valid', () => {
        renderDialog({
            errors: {
                note: 'Catatan wajib diisi untuk perubahan status manual.',
            },
        });

        const note = screen.getByLabelText('Catatan (wajib)');

        expect(note).toHaveAttribute('aria-invalid', 'true');
        expect(note).toHaveAccessibleDescription(
            'Catatan wajib diisi untuk perubahan status manual.',
        );
        expect(screen.getByRole('alert')).toHaveTextContent(
            'Catatan wajib diisi untuk perubahan status manual.',
        );
    });

    it('menautkan galat status ke pilihan Status Baru lewat aria-describedby', () => {
        renderDialog({
            errors: { status_id: 'Status tujuan sama dengan status saat ini.' },
        });

        const select = screen.getByLabelText('Status Baru');

        expect(select).toHaveAttribute('aria-invalid', 'true');
        expect(select).toHaveAccessibleDescription(
            'Status tujuan sama dengan status saat ini.',
        );
    });

    it('menonaktifkan kedua tombol dan mengganti label selama memproses', () => {
        renderDialog({ processing: true });

        expect(
            screen.getByRole('button', { name: 'Menyimpan…' }),
        ).toBeDisabled();
        expect(screen.getByRole('button', { name: 'Batal' })).toBeDisabled();
    });

    it('mengosongkan pilihan bila status terpilih hilang dari daftar yang dimuat ulang', () => {
        const { rerender } = renderDialog();

        fireEvent.change(screen.getByLabelText('Status Baru'), {
            target: { value: 's-dp' },
        });
        expect(screen.getByLabelText('Status Baru')).toHaveValue('s-dp');

        rerender(
            <AssetStatusChangeDialog
                open
                onOpenChange={() => {}}
                asset={asset}
                statuses={[statuses[0]]}
            />,
        );

        expect(screen.getByLabelText('Status Baru')).toHaveValue('');
        expect(screen.getAllByText('—')).toHaveLength(3);
        expect(screen.queryByText('Status baru mengunci transaksi')).toBeNull();
    });

    it('menaruh peringatan pengunci dalam wadah aria-live yang selalu ada di DOM', () => {
        const { baseElement } = renderDialog();
        const live = baseElement.querySelector('[aria-live="polite"]');

        expect(live).not.toBeNull();
        expect(live).toBeEmptyDOMElement();

        fireEvent.change(screen.getByLabelText('Status Baru'), {
            target: { value: 's-dp' },
        });

        expect(live).toContainElement(
            screen.getByText('Status baru mengunci transaksi'),
        );
    });

    it('menyembunyikan tombol X bawaan dan menolak penutupan selama memproses', () => {
        const onOpenChange = vi.fn();
        renderDialog({}, onOpenChange);
        const dialog = screen.getByRole('dialog');

        expect(dialog.className).not.toContain('[&>button]:hidden');

        act(() => formState.callbacks.onStart?.());

        expect(dialog.className).toContain('[&>button]:hidden');
        expect(screen.getByRole('button', { name: 'Batal' })).toBeDisabled();
        fireEvent.keyDown(dialog, { key: 'Escape' });
        expect(onOpenChange).not.toHaveBeenCalled();

        act(() => formState.callbacks.onFinish?.());

        expect(dialog.className).not.toContain('[&>button]:hidden');
        expect(screen.getByRole('button', { name: 'Batal' })).toBeEnabled();
    });

    it('memberi id unik pada dua dialog yang terbuka bersamaan', () => {
        renderDialog();
        render(
            <AssetStatusChangeDialog
                open
                onOpenChange={() => {}}
                asset={asset}
                statuses={statuses}
            />,
        );

        const ids = screen
            .getAllByLabelText('Status Baru')
            .map((select) => select.id);

        expect(ids).toHaveLength(2);
        expect(new Set(ids).size).toBe(2);
    });
});

describe('AssetStatusChangeTrigger', () => {
    it('tidak merender apa pun bila tidak berwenang', () => {
        const { container } = render(
            <AssetStatusChangeTrigger
                allowed={false}
                blockedReason={null}
                asset={asset}
                statuses={statuses}
            />,
        );

        expect(container).toBeEmptyDOMElement();
    });

    it('tampil nonaktif dengan alasan terhubung lewat aria-describedby bila terkunci', () => {
        render(
            <AssetStatusChangeTrigger
                allowed
                blockedReason="Aset dipegang proses resminya."
                asset={asset}
                statuses={[]}
            />,
        );

        const button = screen.getByRole('button', { name: 'Ubah Status' });
        expect(button).toHaveAttribute('aria-disabled', 'true');
        expect(button).toHaveAccessibleDescription(
            'Aset dipegang proses resminya.',
        );

        fireEvent.click(button);
        expect(screen.queryByRole('dialog')).toBeNull();
    });

    it('membuka dialog saat diklik bila tidak terkunci', () => {
        renderTrigger();

        fireEvent.click(screen.getByRole('button', { name: 'Ubah Status' }));

        expect(screen.getByRole('dialog')).toBeInTheDocument();
    });

    it.each([
        [
            'tombol Batal',
            () =>
                fireEvent.click(screen.getByRole('button', { name: 'Batal' })),
        ],
        [
            'tombol Esc',
            () =>
                fireEvent.keyDown(screen.getByRole('dialog'), {
                    key: 'Escape',
                }),
        ],
    ])(
        'membuka ulang dialog dalam keadaan bersih setelah ditutup lewat %s',
        async (_nama, close) => {
            renderTrigger();

            fireEvent.click(
                screen.getByRole('button', { name: 'Ubah Status' }),
            );
            fireEvent.change(screen.getByLabelText('Status Baru'), {
                target: { value: 's-dp' },
            });
            fireEvent.change(screen.getByLabelText('Catatan (wajib)'), {
                target: { value: 'sedang dipinjam' },
            });
            expect(
                screen.getByText('Status baru mengunci transaksi'),
            ).toBeInTheDocument();

            close();
            await waitFor(() =>
                expect(screen.queryByRole('dialog')).toBeNull(),
            );

            fireEvent.click(
                screen.getByRole('button', { name: 'Ubah Status' }),
            );

            expect(screen.getByLabelText('Status Baru')).toHaveValue('');
            expect(screen.getByLabelText('Catatan (wajib)')).toHaveValue('');
            expect(
                screen.queryByText('Status baru mengunci transaksi'),
            ).toBeNull();
            expect(screen.getAllByText('—')).toHaveLength(3);
        },
    );

    it('membuka ulang dialog dalam keadaan bersih setelah simpan berhasil', async () => {
        renderTrigger();

        fireEvent.click(screen.getByRole('button', { name: 'Ubah Status' }));
        fireEvent.change(screen.getByLabelText('Status Baru'), {
            target: { value: 's-rr' },
        });
        act(() => formState.callbacks.onSuccess?.());
        await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull());

        fireEvent.click(screen.getByRole('button', { name: 'Ubah Status' }));

        expect(screen.getByLabelText('Status Baru')).toHaveValue('');
    });
});
