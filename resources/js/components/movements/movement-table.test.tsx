import { fireEvent, render, screen, within } from '@testing-library/react';
import type { ReactNode } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { MovementTable } from './movement-table';
import type { LoanRow, TransferRow } from './movement-table';

vi.mock('@inertiajs/react', () => ({
    Link: ({
        href,
        children,
    }: {
        href: string | { url: string };
        children: ReactNode;
    }) => <a href={typeof href === 'string' ? href : href.url}>{children}</a>,
    useForm: () => ({
        data: { master_transfer_reason_id: '' },
        setData: vi.fn(),
        errors: {},
        processing: false,
        post: vi.fn(),
    }),
}));

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

const row = (overrides: Partial<TransferRow> = {}): TransferRow => ({
    id: 'm1',
    type: 'transfer',
    kind: 'permanen',
    occurred_at: '2026-10-09T08:00:00+00:00',
    asset: {
        id: 'a1',
        asset_number: 'SY-070-000015-2026',
        name: 'Kursi Lipat',
    },
    from_room: '0102 · Aula',
    to_room: '0103 · Sakristi',
    reason: 'Renovasi',
    actor: 'Petugas Satu',
    during_audit_period: false,
    is_cancellation: false,
    cancels: null,
    cancelled_at: null,
    correction: null,
    ...overrides,
});

const options = { reasons: [{ id: 'p1', name: 'Salah ruangan' }] };

describe('MovementTable koreksi (SCR-F01 / SCR-F09)', () => {
    it('tanpa correction tidak ada tombol dan tidak ada kolom aksi', () => {
        render(
            <MovementTable
                rows={[row()]}
                canViewAsset
                correctionOptions={null}
            />,
        );

        expect(screen.queryByRole('button')).toBeNull();
        expect(
            screen.queryByText('movement_history.columns.actions'),
        ).toBeNull();
    });

    it('baris yang boleh dikoreksi punya tombol Koreksi berlabel nomor aset dan tanggal di tabel dan kartu', () => {
        render(
            <MovementTable
                rows={[row({ correction: { blocked_reason: null } })]}
                canViewAsset
                correctionOptions={options}
            />,
        );

        const label =
            'movement_correction.trigger_label {"number":"SY-070-000015-2026","date":"9 Oktober 2026 pukul 15.00"}';
        const buttons = screen.getAllByRole('button', { name: label });

        // Tabel desktop dan kartu ponsel sama-sama ada di DOM.
        expect(buttons).toHaveLength(2);
        expect(buttons[0]).not.toHaveAttribute('aria-disabled', 'true');
        expect(
            screen.getByText('movement_history.columns.actions'),
        ).toBeInTheDocument();
    });

    it('terhalang aturan: tombol nonaktif, alasan terlihat dan terhubung lewat aria-describedby, tidak membuka dialog', () => {
        render(
            <MovementTable
                rows={[
                    row({
                        correction: {
                            blocked_reason: 'Ruangan asal sudah tidak aktif.',
                        },
                    }),
                ]}
                canViewAsset
                correctionOptions={options}
            />,
        );

        const [button] = screen.getAllByRole('button', {
            name: /movement_correction\.trigger_label/,
        });

        expect(button).toHaveAttribute('aria-disabled', 'true');

        const reasonId = button.getAttribute('aria-describedby') as string;

        expect(document.getElementById(reasonId)).toHaveTextContent(
            'Ruangan asal sudah tidak aktif.',
        );

        fireEvent.click(button);
        expect(screen.queryByRole('dialog')).toBeNull();
    });

    it('menekan Koreksi membuka dialog untuk baris itu', () => {
        render(
            <MovementTable
                rows={[row({ correction: { blocked_reason: null } })]}
                canViewAsset
                correctionOptions={options}
            />,
        );

        fireEvent.click(
            screen.getAllByRole('button', {
                name: /movement_correction\.trigger_label/,
            })[0],
        );

        expect(
            within(screen.getByRole('dialog')).getByText(
                'movement_correction.title {"number":"SY-070-000015-2026"}',
            ),
        ).toBeInTheDocument();
    });

    it('baris pembatalan diberi label teks dan menyebut baris asal, tanpa tombol', () => {
        render(
            <MovementTable
                rows={[
                    row({
                        id: 'c1',
                        is_cancellation: true,
                        cancels: {
                            id: 'm1',
                            occurred_at: '2026-10-09T07:00:00+00:00',
                        },
                    }),
                ]}
                canViewAsset
                correctionOptions={options}
            />,
        );

        expect(
            screen.getAllByText('movement_history.cancellation_badge'),
        ).toHaveLength(2);
        expect(
            screen.getAllByText(
                /movement_history\.cancels \{"date":"9 Oktober 2026 pukul 14[.:]00"\}/,
            ),
        ).toHaveLength(2);
        expect(screen.queryByRole('button')).toBeNull();
    });

    it('baris yang sudah dibatalkan dicoret dan berlabel teks Dibatalkan, tanpa tombol', () => {
        render(
            <MovementTable
                rows={[row({ cancelled_at: '2026-10-09T09:00:00+00:00' })]}
                canViewAsset
                correctionOptions={options}
            />,
        );

        expect(
            screen.getAllByText('movement_history.cancelled_badge'),
        ).toHaveLength(2);
        expect(
            screen.getAllByText(
                'movement_history.transition {"from":"0102 · Aula","to":"0103 · Sakristi"}',
            )[0],
        ).toHaveClass('line-through');
        expect(screen.queryByRole('button')).toBeNull();
    });
});

describe('MovementTable baris peminjaman (5.4b)', () => {
    const loanRow = (overrides: Partial<LoanRow> = {}): LoanRow => ({
        id: 'l1',
        type: 'loan',
        kind: 'peminjaman',
        occurred_at: '2026-10-09T08:00:00+00:00',
        asset: {
            id: 'a2',
            asset_number: 'SY-070-000020-2026',
            name: 'Proyektor',
        },
        actor: 'Petugas Dua',
        borrower: {
            name: 'Komunitas Lansia',
            institution: 'Paroki Barat',
            internal_tenant: null,
        },
        loan_date: '2026-10-01',
        planned_return_date: '2026-10-05',
        actual_return_date: null,
        state: 'overdue',
        ...overrides,
    });

    it('menampilkan Peminjam, tanggal kalender murni, keadaan sebagai teks, dan Bentuk Peminjaman', () => {
        render(<MovementTable rows={[loanRow()]} canViewAsset />);

        const table = screen.getByRole('table');

        expect(
            within(table).getByText(
                'movement_history.loan.borrower {"name":"Komunitas Lansia","institution":"Paroki Barat"}',
            ),
        ).toBeInTheDocument();
        expect(
            within(table).getByText(/movement_history\.loan\.loan_date/),
        ).toHaveTextContent('1 Oktober 2026');
        expect(
            within(table).getByText(/movement_history\.loan\.loan_date/),
        ).toHaveTextContent('5 Oktober 2026');
        expect(
            within(table).getByText(/movement_history\.loan\.loan_date/),
        ).toHaveTextContent('movement_history.loan.not_returned');
        expect(
            within(table).getByText('asset_loan.state.overdue'),
        ).toBeInTheDocument();
        expect(
            within(table).getByText('movement_history.kind.peminjaman'),
        ).toBeInTheDocument();
        // Tanpa Ruangan: tidak ada transisi Asal -> Tujuan.
        expect(
            within(table).queryByText(/movement_history\.transition/),
        ).toBeNull();
    });

    it('peminjaman ke Peminjam Internal tetap baris peminjaman, ditandai teks sekunder tanpa Koreksi', () => {
        render(
            <MovementTable
                rows={[
                    loanRow({
                        borrower: {
                            name: 'Internal — Tenant KJP',
                            institution: 'Kapel JP',
                            internal_tenant: { code: 'KJP' },
                        },
                    }),
                ]}
                canViewAsset
            />,
        );

        const table = screen.getByRole('table');
        const tag = within(table).getByText(
            'borrower_internal.tag {"code":"KJP"}',
        );

        expect(tag.className).not.toMatch(/border|bg-/);
        expect(
            within(table).getByText('movement_history.kind.peminjaman'),
        ).toBeInTheDocument();
        expect(screen.queryByRole('button')).toBeNull();
    });

    it('Peminjam biasa tidak diberi penanda Internal', () => {
        render(<MovementTable rows={[loanRow()]} canViewAsset />);

        expect(document.querySelector('[data-internal-borrower]')).toBeNull();
    });

    it('peminjaman yang dikembalikan menampilkan tanggal kembali dan keadaan Dikembalikan', () => {
        render(
            <MovementTable
                rows={[
                    loanRow({
                        actual_return_date: '2026-10-04',
                        state: 'returned',
                    }),
                ]}
                canViewAsset
            />,
        );

        const table = screen.getByRole('table');

        expect(
            within(table).getByText(/movement_history\.loan\.loan_date/),
        ).toHaveTextContent('4 Oktober 2026');
        expect(
            within(table).getByText('asset_loan.state.returned'),
        ).toBeInTheDocument();
    });

    it('baris peminjaman tidak pernah punya tombol Koreksi, walau baris pemindahan punya', () => {
        render(
            <MovementTable
                rows={[
                    loanRow(),
                    row({ id: 'm9', correction: { blocked_reason: null } }),
                ]}
                canViewAsset
                correctionOptions={{
                    reasons: [{ id: 'p1', name: 'Salah ruangan' }],
                }}
            />,
        );

        // Satu tombol Koreksi di tabel desktop dan satu di kartu ponsel: hanya dari baris pemindahan.
        expect(
            screen.getAllByRole('button', {
                name: /movement_correction\.trigger_label/,
            }),
        ).toHaveLength(2);
        expect(
            screen.queryByRole('button', {
                name: /SY-070-000020-2026/,
            }),
        ).toBeNull();
    });

    it('pemindahan dan peminjaman dengan id sama tidak bentrok kunci', () => {
        render(
            <MovementTable
                rows={[row({ id: 'x1' }), loanRow({ id: 'x1' })]}
                canViewAsset
            />,
        );

        expect(screen.getAllByText('Kursi Lipat').length).toBeGreaterThan(0);
        expect(screen.getAllByText('Proyektor').length).toBeGreaterThan(0);
    });
});
