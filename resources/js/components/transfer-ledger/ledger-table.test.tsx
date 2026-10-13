import { render, screen, within } from '@testing-library/react';
import type { ReactNode } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { LedgerTable } from './ledger-table';
import { ledgerRowKey } from './types';
import type {
    IncomingGrantRow,
    IncomingRow,
    OutgoingGrantRow,
    OutgoingRow,
} from './types';

vi.mock('@inertiajs/react', () => ({
    Link: ({
        href,
        children,
    }: {
        href: string | { url: string };
        children: ReactNode;
    }) => <a href={typeof href === 'string' ? href : href.url}>{children}</a>,
    useForm: () => ({ errors: {}, processing: false, post: () => {} }),
}));

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

const outgoing = (overrides: Partial<OutgoingRow> = {}): OutgoingRow => ({
    id: 'u1',
    direction: 'out',
    type: 'pinjam',
    status: 'berjalan',
    held: false,
    held_step: null,
    transfer_number: 'SY-BP-2026-0001',
    asset_number: 'SY-070-000015-2026',
    item_description: 'Kursi Lipat',
    counterparty_code: 'KJP',
    from_room_text: '0102 · Aula',
    note: null,
    backfilled: false,
    asset_href: '/assets/a1',
    steps: [
        {
            step: 'diajukan',
            occurred_at: '2026-10-09T08:00:00+00:00',
            actor: 'Petugas Satu',
        },
        {
            step: 'berjalan',
            occurred_at: '2026-10-09T08:00:00+00:00',
            actor: 'Petugas Satu',
        },
    ],
    ...overrides,
});

const incoming = (overrides: Partial<IncomingRow> = {}): IncomingRow => ({
    direction: 'in',
    type: 'pinjam',
    status: 'berjalan',
    held: false,
    held_step: null,
    transfer_number: 'KJP-BP-2026-0007',
    asset_number: 'KJP-070-000001-2026',
    item_description: 'Meja Lipat',
    counterparty_code: 'SY',
    steps: [
        { step: 'diajukan', occurred_at: '2026-10-09' },
        { step: 'berjalan', occurred_at: '2026-10-09' },
    ],
    ...overrides,
});

describe('LedgerTable sisi asal', () => {
    it('menampilkan baris lengkap: tanggal+jam WIB, nomor, arah, aset tertaut, ruangan, status teks, langkah dengan pelaku', () => {
        render(<LedgerTable rows={[outgoing()]} />);

        const table = screen.getByRole('table');

        expect(
            within(table).getByText('transfer_ledger.caption'),
        ).toBeInTheDocument();
        expect(within(table).getAllByRole('columnheader')).toHaveLength(8);
        for (const header of within(table).getAllByRole('columnheader')) {
            expect(header).toHaveAttribute('scope', 'col');
        }
        expect(within(table).getByText('SY-BP-2026-0001')).toBeInTheDocument();
        expect(
            within(table).getByText(
                'transfer_ledger.direction.out {"code":"KJP"}',
            ),
        ).toBeInTheDocument();
        expect(
            within(table).getByRole('link', { name: /SY-070-000015-2026/ }),
        ).toHaveAttribute('href', '/assets/a1');
        expect(within(table).getByText('0102 · Aula')).toBeInTheDocument();
        // Status berupa teks biasa, bukan badge Kanal 1.
        expect(
            within(table)
                .getAllByText('transfer_ledger.status.berjalan')[0]
                .closest('[data-slot="badge"]'),
        ).toBeNull();
        expect(
            within(table).getAllByText('9 Oktober 2026 pukul 15.00').length,
        ).toBeGreaterThan(0);
        expect(
            table.textContent?.match(
                /transfer_ledger\.step_by \{"name":"Petugas Satu"\}/g,
            ),
        ).toHaveLength(2);
    });

    it('baris isi mundur ditandai teks "Diisi mundur" dan catatan tampil di bawah ruangan', () => {
        render(
            <LedgerTable
                rows={[outgoing({ backfilled: true, note: 'Untuk misa' })]}
            />,
        );

        const table = screen.getByRole('table');

        expect(
            within(table).getByText('transfer_ledger.backfilled'),
        ).toBeInTheDocument();
        expect(within(table).getByText('Untuk misa')).toBeInTheDocument();
    });

    it('baris biasa tidak diberi penanda isi mundur', () => {
        render(<LedgerTable rows={[outgoing()]} />);

        expect(screen.queryByText('transfer_ledger.backfilled')).toBeNull();
    });

    it('tanpa asset_href nomor aset bukan tautan', () => {
        render(<LedgerTable rows={[outgoing({ asset_href: null })]} />);

        expect(
            within(screen.getByRole('table')).queryByRole('link'),
        ).toBeNull();
    });
});

describe('LedgerTable sisi tujuan', () => {
    it('tanpa ruangan, pelaku, catatan, dan tautan aset; langkah hanya tanggal', () => {
        render(<LedgerTable rows={[incoming()]} />);

        const table = screen.getByRole('table');

        expect(within(table).queryByRole('link')).toBeNull();
        expect(
            within(table).getByText(
                'transfer_ledger.direction.in {"code":"SY"}',
            ),
        ).toBeInTheDocument();
        expect(
            within(table).getByText('KJP-070-000001-2026'),
        ).toBeInTheDocument();
        // Ruangan: strip dan teks pembaca layar, bukan nilai.
        expect(
            within(table).getByText('transfer_ledger.columns.room_hidden'),
        ).toHaveClass('sr-only');
        expect(table.textContent).not.toMatch(/Aula|step_by|pukul/);
        // Tanggal kalender murni, tanpa jam: tanggal dicatat + dua langkah.
        expect(within(table).getAllByText('9 Oktober 2026')).toHaveLength(3);
    });

    it('kunci baris sisi tujuan memakai transfer_number, sisi asal memakai id', () => {
        expect(ledgerRowKey(incoming())).toBe('in-KJP-BP-2026-0007');
        expect(ledgerRowKey(outgoing())).toBe('out-u1');
    });

    it('nilai held_step di luar dua yang dikenal jatuh ke teks umum Tertahan', () => {
        render(
            <LedgerTable
                rows={[incoming({ held: true, held_step: 'selesai' })]}
            />,
        );

        expect(
            screen.getAllByText('transfer_ledger.held.generic').length,
        ).toBeGreaterThan(0);
    });

    it('dua baris tujuan dengan nomor berbeda dirender tanpa peringatan kunci ganda', () => {
        const error = vi.spyOn(console, 'error').mockImplementation(() => {});

        render(
            <LedgerTable
                rows={[
                    incoming(),
                    incoming({ transfer_number: 'KJP-BP-2026-0008' }),
                ]}
            />,
        );

        expect(error).not.toHaveBeenCalled();
        error.mockRestore();
    });
});

describe('LedgerTable Tertahan', () => {
    it('teks Tertahan memakai held_step dari server, bukan status, dengan kelas varian chip kondisi dan ikon', () => {
        render(
            <LedgerTable
                rows={[
                    outgoing({
                        status: 'berjalan',
                        held: true,
                        held_step: 'dikembalikan',
                    }),
                ]}
            />,
        );

        const table = screen.getByRole('table');
        const marker = within(table).getByText(
            'transfer_ledger.held.dikembalikan',
        );

        expect(marker).toHaveClass('border-accent-700', 'text-accent-700');
        expect(marker.querySelector('svg')).toHaveAttribute(
            'aria-hidden',
            'true',
        );
        expect(
            within(table).getByText('transfer_ledger.held_hint'),
        ).toBeInTheDocument();
    });

    it('tampil juga di sisi tujuan; tidak ada penanda bila held false', () => {
        const { rerender } = render(
            <LedgerTable
                rows={[
                    incoming({
                        status: 'selesai',
                        held: true,
                        held_step: 'berjalan',
                    }),
                ]}
            />,
        );

        expect(
            screen.getAllByText('transfer_ledger.held.berjalan').length,
        ).toBeGreaterThan(0);

        rerender(<LedgerTable rows={[incoming()]} />);
        expect(document.querySelector('[data-held]')).toBeNull();
    });
});

describe('LedgerTable hanya-tambah dan kartu ponsel', () => {
    it('tanpa tombol dan tanpa kolom aksi (S-04)', () => {
        render(<LedgerTable rows={[outgoing(), incoming()]} />);

        expect(screen.queryByRole('button')).toBeNull();
        expect(
            screen.queryByRole('columnheader', { name: /actions|aksi/i }),
        ).toBeNull();
    });

    it('kartu ponsel memakai urutan nomor aset, uraian, jenis/arah, status, nomor perpindahan, ruangan, langkah', () => {
        render(
            <LedgerTable
                rows={[outgoing({ held: true, held_step: 'dikembalikan' })]}
            />,
        );

        const card = screen
            .getAllByRole('listitem')
            .find((item) =>
                item.textContent?.includes('SY-070-000015-2026'),
            ) as HTMLElement;
        const text = card.textContent ?? '';
        const order = [
            'SY-070-000015-2026',
            'Kursi Lipat',
            'transfer_ledger.type.pinjam',
            'transfer_ledger.status.berjalan',
            'transfer_ledger.held.dikembalikan',
            'SY-BP-2026-0001',
            '0102 · Aula',
            'transfer_ledger.status.diajukan',
        ].map((needle) => text.indexOf(needle));

        expect(order.every((index) => index >= 0)).toBe(true);
        expect([...order].sort((a, b) => a - b)).toEqual(order);
    });

    it('kartu ponsel sisi tujuan tidak memuat ruangan', () => {
        render(<LedgerTable rows={[incoming()]} />);

        const card = screen.getAllByRole('listitem')[0];

        expect(card.textContent).not.toContain('transfer_ledger.columns.room');
    });
});

const outgoingGrant = (
    overrides: Partial<OutgoingGrantRow> = {},
): OutgoingGrantRow => ({
    ...outgoing(),
    type: 'hibah',
    status: 'ditutup_di_asal',
    transfer_number: 'SY-BP-2026-0009',
    ba_status: 'final',
    ba_number: 'BA/RAHASIA/012',
    cancel_reason: null,
    to_asset_number: null,
    grant_href: '/grants/u9',
    steps: [
        {
            step: 'diajukan',
            occurred_at: '2026-10-09T08:00:00+00:00',
            actor: 'Petugas Satu',
        },
        {
            step: 'ditutup_di_asal',
            occurred_at: '2026-10-10T08:00:00+00:00',
            actor: 'Petugas Dua',
        },
    ],
    ...overrides,
});

describe('LedgerTable baris Hibah (5.6a)', () => {
    it('sisi asal: blok BA (status, nomor), nomor aset tujuan sebagai teks, dan tautan Buka BA', () => {
        render(
            <LedgerTable
                rows={[
                    outgoingGrant({ to_asset_number: 'KJP-070-000009-2026' }),
                ]}
            />,
        );

        const desktop = document.querySelector('table') as HTMLElement;
        const block = desktop.querySelector(
            '[data-grant-details]',
        ) as HTMLElement;

        expect(block).toHaveTextContent('transfer_ledger.grant.ba_label');
        expect(block).toHaveTextContent(
            'transfer_ledger.grant.ba_status.final',
        );
        expect(block).toHaveTextContent('BA/RAHASIA/012');
        const toAsset = within(block).getByText('KJP-070-000009-2026');
        expect(toAsset.closest('a')).toBeNull();
        expect(
            within(block).getByRole('link', {
                name: 'transfer_ledger.grant.open_ba',
            }),
        ).toHaveAttribute('href', '/grants/u9');
    });

    it('tanpa grant_href (tak berwenang) tautan Buka BA tidak dirender', () => {
        render(<LedgerTable rows={[outgoingGrant({ grant_href: null })]} />);

        expect(
            screen.queryAllByText('transfer_ledger.grant.open_ba'),
        ).toHaveLength(0);
    });

    it('dibatalkan: status dan alasan batal tampil di sisi asal', () => {
        render(
            <LedgerTable
                rows={[
                    outgoingGrant({
                        status: 'dibatalkan',
                        ba_status: 'draft',
                        ba_number: null,
                        cancel_reason: 'Salah pilih aset',
                    }),
                ]}
            />,
        );

        const desktop = document.querySelector('table') as HTMLElement;
        expect(desktop).toHaveTextContent('transfer_ledger.status.dibatalkan');
        expect(desktop).toHaveTextContent('Salah pilih aset');
        expect(desktop).toHaveTextContent(
            'transfer_ledger.grant.ba_status.draft',
        );
    });

    it('Tertahan Hibah memakai held_step server dan petunjuk khusus Hibah', () => {
        render(
            <LedgerTable
                rows={[
                    outgoingGrant({
                        held: true,
                        held_step: 'terbit_di_tujuan',
                    }),
                ]}
            />,
        );

        const desktop = document.querySelector('table') as HTMLElement;
        expect(desktop.querySelector('[data-held="true"]')).toHaveTextContent(
            'transfer_ledger.held.terbit_di_tujuan',
        );
        expect(desktop).toHaveTextContent('transfer_ledger.grant.held_hint');
        expect(desktop).not.toHaveTextContent('transfer_ledger.held_hint');
    });

    it('sisi tujuan Hibah: hanya kunci putih; tanpa BA, alasan, tautan, ruangan asal; kunci = transfer_number', () => {
        const row = incoming({
            type: 'hibah',
            status: 'ditutup_di_asal',
            transfer_number: 'SY-BP-2026-0009',
            steps: [
                { step: 'diajukan', occurred_at: '2026-10-09' },
                { step: 'ditutup_di_asal', occurred_at: '2026-10-10' },
            ],
        });

        render(<LedgerTable rows={[row]} />);

        const desktop = document.querySelector('table') as HTMLElement;
        expect(desktop).toHaveTextContent('transfer_ledger.type.hibah');
        expect(desktop).toHaveTextContent('SY-BP-2026-0009');
        expect(desktop.querySelector('[data-grant-details]')).toBeNull();
        expect(desktop.querySelector('a')).toBeNull();
        expect(desktop).toHaveTextContent(
            'transfer_ledger.columns.room_hidden',
        );
        expect(desktop).not.toHaveTextContent('transfer_ledger.grant');
        expect(ledgerRowKey(row)).toBe('in-SY-BP-2026-0009');
    });
});

describe('LedgerTable baris Hibah sisi tujuan (5.6b)', () => {
    const grantIn = (
        overrides: Partial<IncomingGrantRow> = {},
    ): IncomingGrantRow => ({
        ...incoming({ transfer_number: 'SY-BP-2026-0009' }),
        type: 'hibah',
        status: 'ditutup_di_asal',
        receive_href: '/grants/incoming/SY-BP-2026-0009/receive',
        to_asset_number: null,
        to_asset_href: null,
        steps: [
            { step: 'diajukan', occurred_at: '2026-10-09' },
            { step: 'ditutup_di_asal', occurred_at: '2026-10-10' },
        ],
        ...overrides,
    });

    it('Ditutup di Asal dan berwenang: tombol Terima ada; tanpa BA, ruangan asal, atau pelaku', () => {
        render(<LedgerTable rows={[grantIn()]} />);

        const desktop = document.querySelector('table') as HTMLElement;
        expect(
            within(desktop).getByRole('button', {
                name: 'grant_receive.receive_aria {"number":"SY-BP-2026-0009"}',
            }),
        ).toBeInTheDocument();
        expect(desktop.querySelector('[data-grant-details]')).toBeNull();
        expect(desktop).not.toHaveTextContent('transfer_ledger.grant.ba_label');
        expect(desktop).toHaveTextContent(
            'transfer_ledger.columns.room_hidden',
        );
    });

    it('Tertahan (draft sudah dibuka): tidak ada tombol Terima, diganti tautan ke Terima Hibah', () => {
        render(
            <LedgerTable
                rows={[grantIn({ held: true, held_step: 'terbit_di_tujuan' })]}
            />,
        );

        const desktop = document.querySelector('table') as HTMLElement;
        expect(within(desktop).queryByRole('button')).toBeNull();
        expect(
            within(desktop).getByRole('link', {
                name: 'transfer_ledger.grant.continue_in_receive',
            }),
        ).toHaveAttribute('href', '/grants/incoming');
    });

    it('tanpa receive_href (tak berwenang atau bukan Ditutup di Asal) tidak ada tombol', () => {
        render(<LedgerTable rows={[grantIn({ receive_href: null })]} />);

        expect(screen.queryByRole('button')).toBeNull();
    });

    it('sesudah Selesai: nomor aset BARU tertaut ke aset milik sendiri, tanpa tautan ke aset asal', () => {
        const row = grantIn({
            status: 'selesai',
            receive_href: null,
            to_asset_number: 'JP-070-000001-2024',
            to_asset_href: '/assets/new-asset',
        });

        render(<LedgerTable rows={[row]} />);

        const desktop = document.querySelector('table') as HTMLElement;
        const link = within(desktop).getByRole('link', {
            name: /JP-070-000001-2024/,
        });
        expect(link).toHaveAttribute('href', '/assets/new-asset');
        expect(desktop).toHaveTextContent(
            'transfer_ledger.grant.to_asset_number',
        );
        // Nomor aset asal tetap teks biasa, bukan tautan (BR-145).
        expect(
            within(desktop).queryByRole('link', { name: /SY-070|KJP-070/ }),
        ).toBeNull();
        expect(screen.queryByRole('button')).toBeNull();
    });

    it('tanpa to_asset_href (tak boleh melihat aset) nomor baru tampil sebagai teks', () => {
        render(
            <LedgerTable
                rows={[
                    grantIn({
                        status: 'selesai',
                        receive_href: null,
                        to_asset_number: 'JP-070-000001-2024',
                        to_asset_href: null,
                    }),
                ]}
            />,
        );

        expect(screen.queryByRole('link')).toBeNull();
        expect(document.querySelector('table')).toHaveTextContent(
            'JP-070-000001-2024',
        );
    });

    it('kunci baris tujuan tetap transfer_number', () => {
        expect(ledgerRowKey(grantIn())).toBe('in-SY-BP-2026-0009');
    });
});
