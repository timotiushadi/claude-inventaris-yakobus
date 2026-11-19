import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { AnchorHTMLAttributes, ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import StatusProposalController from '@/actions/App/Http/Controllers/PurchaseOrders/StatusProposalController';
import type { StatusProposalRow } from '@/components/purchase-orders/types';
import { formatDateTimeWib } from '@/lib/format';
import { badge, proposalRow } from '@/tests/status-proposals';
import { PoStatusProposalsPanel } from './po-status-proposals-panel';

type PostCall = { url: string; payload: Record<string, unknown> };

const inertia = vi.hoisted(() => ({
    calls: [] as unknown[],
}));

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');

    return {
        Link: ({
            href,
            children,
            ...rest
        }: {
            href: string | { url: string };
            children: ReactNode;
        } & Omit<AnchorHTMLAttributes<HTMLAnchorElement>, 'href'>) => (
            <a href={typeof href === 'string' ? href : href.url} {...rest}>
                {children}
            </a>
        ),
        useForm: (initial: Record<string, unknown>) => {
            const [data, setState] = React.useState(initial);

            return {
                data,
                setData: (key: string, value: unknown) =>
                    setState((current) => ({ ...current, [key]: value })),
                errors: {},
                processing: false,
                transform: () => {},
                post: (url: string) => {
                    inertia.calls.push({ url, payload: data });
                },
            };
        },
    };
});

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

const calls = () => inertia.calls as PostCall[];

const APPROVE = 'status_proposal.actions.approve';
const REJECT = 'status_proposal.actions.reject';

const renderPanel = (
    proposals: StatusProposalRow[],
    extra: { pendingCount?: number | null; canViewAsset?: boolean } = {},
) =>
    render(
        <PoStatusProposalsPanel
            order={{ id: 'po1' }}
            proposals={proposals}
            pendingCount={
                extra.pendingCount === undefined
                    ? proposals.filter((row) => row.decision === 'menunggu')
                          .length
                    : extra.pendingCount
            }
            canViewAsset={extra.canViewAsset ?? true}
        />,
    );

beforeEach(() => {
    inertia.calls = [];
});

afterEach(() => {
    cleanup();
});

describe('Tab Usulan Status: urutan dan angka (SP1, SP8, SP9)', () => {
    it('SP1: urutan DOM = urutan fixture server (tidak diurutkan klien); menunggu dulu, final di Riwayat', () => {
        renderPanel([
            proposalRow({ id: 'p2', created_at: '2026-11-10T03:00:00+00:00' }),
            proposalRow({ id: 'p1', created_at: '2026-11-16T03:00:00+00:00' }),
            proposalRow({ id: 'p3', created_at: '2026-11-12T03:00:00+00:00' }),
            proposalRow({
                id: 'p4',
                decision: 'disetujui',
                decided_by_name: 'Budi',
            }),
        ]);

        const numbers = screen
            .getAllByRole('listitem')
            .map((item) => item.querySelector('a, span')?.textContent);

        expect(numbers).toEqual(['SY-P2', 'SY-P1', 'SY-P3', 'SY-P4']);
        expect(
            screen.getByText('status_proposal.panel.history_heading'),
        ).toBeInTheDocument();
    });

    it('SP8: judul bagian menunggu memakai pending_proposal_count server, bukan jumlah baris', () => {
        renderPanel([proposalRow({ id: 'p1' }), proposalRow({ id: 'p2' })], {
            pendingCount: 5,
        });

        expect(
            screen.getByText(
                'status_proposal.panel.pending_heading {"count":5}',
            ),
        ).toBeInTheDocument();
    });

    it('SP9: satu set DOM: dua baris menunggu menghasilkan dua tombol Setujui', () => {
        renderPanel([proposalRow({ id: 'p1' }), proposalRow({ id: 'p2' })]);

        expect(screen.getAllByRole('button', { name: APPROVE })).toHaveLength(
            2,
        );
        expect(screen.getAllByRole('button', { name: REJECT })).toHaveLength(2);
    });
});

describe('Tab Usulan Status: isi baris (SP2, SP3, SP4)', () => {
    it('SP2: nomor aset menaut ke Detail Aset hanya bila can.view_asset; dua badge status sekarang -> diusulkan + "saat diusulkan"', () => {
        const { container, unmount } = renderPanel([proposalRow({ id: 'p1' })]);

        expect(screen.getByRole('link', { name: 'SY-P1' })).toHaveAttribute(
            'href',
            '/assets/a-p1',
        );

        const names = [...container.querySelectorAll('[data-group]')].map(
            (element) => element.firstChild?.nextSibling?.textContent ?? '',
        );
        // Urutan: status sekarang (Baik) lalu status yang diusulkan (Rusak Berat); "Rusak Ringan" hanya teks kecil.
        expect(
            [...container.querySelectorAll('[data-group]')].map((element) =>
                element.textContent?.replace(/\(.*$/, '').trim(),
            ),
        ).toEqual(['Baik', 'Rusak Berat']);
        expect(names).toHaveLength(2);
        expect(
            screen.getByText(
                'status_proposal.row.at_proposal {"status":"Rusak Ringan"}',
            ),
        ).toBeInTheDocument();
        expect(
            screen.getByText(
                'status_proposal.row.session {"spk":"SPK/2026/01"}',
            ),
        ).toBeInTheDocument();
        expect(
            screen.getByText(
                `status_proposal.row.proposed_at {"time":"${formatDateTimeWib('2026-11-16T03:00:00+00:00')}"}`,
                { exact: false },
            ),
        ).toBeInTheDocument();
        screen
            .getAllByRole('button')
            .filter((button) => [APPROVE, REJECT].includes(button.textContent))
            .forEach((button) =>
                expect(button.className).toContain('min-h-11'),
            );
        unmount();

        renderPanel([proposalRow({ id: 'p1' })], { canViewAsset: false });
        expect(screen.queryByRole('link', { name: 'SY-P1' })).toBeNull();
        expect(screen.getByText('SY-P1')).toBeInTheDocument();
    });

    it('SP3: Setujui terhalang aria-disabled + alasan server terlihat dan terhubung; klik tidak membuka dialog; Tolak tetap membuka', () => {
        renderPanel([
            proposalRow({
                id: 'p1',
                can: { approve: false, reject: true },
                approve_blocked_reason: 'ALASAN SERVER X',
            }),
        ]);

        const approve = screen.getByRole('button', { name: APPROVE });
        expect(approve).toHaveAttribute('aria-disabled', 'true');
        expect(approve).not.toBeDisabled();
        const reasonId = approve.getAttribute('aria-describedby') as string;
        expect(document.getElementById(reasonId)).toHaveTextContent(
            'ALASAN SERVER X',
        );

        fireEvent.click(approve);
        expect(screen.queryByRole('dialog')).toBeNull();

        fireEvent.click(screen.getByRole('button', { name: REJECT }));
        expect(screen.getByRole('dialog')).toBeInTheDocument();
    });

    it('SP4b (6.11b): usulan ditolak otomatis saat PO ditutup memakai "Penutup PO" dan "Catatan", bukan label pembatalan', () => {
        renderPanel([
            proposalRow({
                id: 'p3',
                decision: 'ditolak',
                auto_rejection: 'po_ditutup',
                decided_by_name: 'Sari',
                decided_at: '2026-11-19T02:00:00+00:00',
                decision_note: 'PO ditutup uji',
            }),
        ]);

        expect(
            screen.getByText('status_proposal.auto_rejected.po_ditutup'),
        ).toBeInTheDocument();
        expect(
            screen.getByText('status_proposal.row.closer {"name":"Sari"}'),
        ).toBeInTheDocument();
        expect(
            screen.getByText(
                'status_proposal.row.closing_note {"note":"PO ditutup uji"}',
            ),
        ).toBeInTheDocument();
        expect(
            screen.queryByText(/row\.canceller|row\.cancel_reason/),
        ).toBeNull();
    });
    it('SP4: final manual dan otomatis memakai label masing-masing, tanpa tombol; pembatal PO bukan "diputuskan oleh"', () => {
        renderPanel([
            proposalRow({
                id: 'p1',
                decision: 'disetujui',
                decided_by_name: 'Sari',
                decided_at: '2026-11-17T01:00:00+00:00',
                decision_note: 'Sudah dicek lapangan',
            }),
            proposalRow({
                id: 'p2',
                decision: 'ditolak',
                auto_rejection: 'po_dibatalkan',
                decided_by_name: 'Budi',
                decided_at: '2026-11-17T02:00:00+00:00',
                decision_note: 'Alasan batal',
            }),
        ]);

        expect(
            screen.getByText('status_proposal.decision.disetujui'),
        ).toBeInTheDocument();
        expect(
            screen.getByText('status_proposal.row.decided_by {"name":"Sari"}'),
        ).toBeInTheDocument();
        expect(
            screen.getByText(
                'status_proposal.row.decision_note {"note":"Sudah dicek lapangan"}',
            ),
        ).toBeInTheDocument();

        expect(
            screen.getByText('status_proposal.auto_rejected.po_dibatalkan'),
        ).toBeInTheDocument();
        expect(
            screen.getByText('status_proposal.row.canceller {"name":"Budi"}'),
        ).toBeInTheDocument();
        expect(
            screen.getByText(
                'status_proposal.row.cancel_reason {"note":"Alasan batal"}',
            ),
        ).toBeInTheDocument();
        expect(
            screen.queryByText(
                'status_proposal.row.decided_by {"name":"Budi"}',
            ),
        ).toBeNull();
        expect(
            screen.queryByText('status_proposal.decision.ditolak'),
        ).toBeNull();
        expect(screen.queryByRole('button', { name: APPROVE })).toBeNull();
        expect(screen.queryByRole('button', { name: REJECT })).toBeNull();
        // Baris final menampilkan status saat diusulkan -> diusulkan, tanpa "saat diusulkan" kecil.
        expect(
            screen.queryByText(/status_proposal\.row\.at_proposal/),
        ).toBeNull();
    });
});

describe('Tab Usulan Status: teks dan foto (SP5, SP6, SP7)', () => {
    it('SP5: semua teks bebas dirender sebagai teks (baris tanpa foto: nol img)', () => {
        const hostile = (n: number) => `<img src=x onerror=alert(${n})>`;
        const { container } = renderPanel([
            proposalRow({
                id: 'p1',
                vendor_note: hostile(1),
                work: {
                    work_note: hostile(2),
                    is_unrepairable: true,
                    urgent_note: hostile(3),
                },
                session_label: hostile(4),
                asset: { id: 'a1', asset_number: 'SY-1', name: hostile(5) },
            }),
            proposalRow({
                id: 'p2',
                decision: 'disetujui',
                decided_by_name: hostile(6),
                decision_note: hostile(7),
            }),
        ]);

        expect(container.querySelector('img')).toBeNull();
        expect(container.querySelector('b')).toBeNull();

        for (let n = 1; n <= 7; n++) {
            expect(container.textContent).toContain(hostile(n));
        }

        expect(screen.getByText(hostile(1))).toHaveClass('whitespace-pre-wrap');
    });

    it('SP6: tiap foto memakai url server apa adanya, loading malas, nama tombol memuat nomor aset', () => {
        const { container } = renderPanel([
            proposalRow({
                id: 'p1',
                photos: {
                    before: [
                        {
                            id: 'f1',
                            url: '/purchase-orders/po1/vendor-photos/f1',
                        },
                        {
                            id: 'f2',
                            url: '/purchase-orders/po1/vendor-photos/f2',
                        },
                    ],
                    after: [
                        {
                            id: 'f3',
                            url: '/purchase-orders/po1/vendor-photos/f3',
                        },
                    ],
                },
            }),
        ]);

        const images = [...container.querySelectorAll('img')];
        expect(images.map((img) => img.getAttribute('src'))).toEqual([
            '/purchase-orders/po1/vendor-photos/f1',
            '/purchase-orders/po1/vendor-photos/f2',
            '/purchase-orders/po1/vendor-photos/f3',
        ]);
        images.forEach((img) =>
            expect(img.getAttribute('loading')).toBe('lazy'),
        );
        expect(
            screen.getByRole('button', {
                name: 'status_proposal.row.photo_before {"n":2,"asset":"SY-P1"}',
            }),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('button', {
                name: 'status_proposal.row.photo_after {"n":1,"asset":"SY-P1"}',
            }),
        ).toBeInTheDocument();
    });

    it('SP7: hanya baris final: kosong positif + penegas Tindak Lanjut; daftar kosong tanpa judul Riwayat', () => {
        const { unmount } = renderPanel([
            proposalRow({
                id: 'p1',
                decision: 'ditolak',
                decided_by_name: 'A',
            }),
        ]);

        expect(
            screen.getByText('status_proposal.panel.pending_empty'),
        ).toBeInTheDocument();
        expect(
            screen.getByText('status_proposal.panel.intro'),
        ).toBeInTheDocument();
        expect(
            screen.getByText('status_proposal.panel.history_heading'),
        ).toBeInTheDocument();
        unmount();

        renderPanel([]);
        expect(
            screen.getByText('status_proposal.panel.pending_empty'),
        ).toBeInTheDocument();
        expect(
            screen.queryByText('status_proposal.panel.history_heading'),
        ).toBeNull();
    });
});

describe('Tab Usulan Status: dialog di tingkat panel (SD4, SD8)', () => {
    const typeNote = (value: string) =>
        fireEvent.change(
            screen.getByLabelText('status_proposal.dialog.note_label'),
            { target: { value } },
        );

    it('SD4: id usulan dibekukan saat dialog dibuka walau daftar berubah; Kirim tetap ke usulan itu', () => {
        const rows = [proposalRow({ id: 'p1' })];
        const view = renderPanel(rows);

        fireEvent.click(screen.getByRole('button', { name: APPROVE }));
        // Daftar berubah: baris baru di depan.
        view.rerender(
            <PoStatusProposalsPanel
                order={{ id: 'po1' }}
                proposals={[proposalRow({ id: 'p0' }), ...rows]}
                pendingCount={2}
                canViewAsset
            />,
        );
        typeNote('ok');
        fireEvent.click(
            screen.getByRole('button', {
                name: 'status_proposal.dialog.confirm_approve',
            }),
        );

        expect(calls()).toHaveLength(1);
        expect(calls()[0].url).toBe(
            StatusProposalController.approve({
                purchaseOrder: 'po1',
                statusProposal: 'p1',
            }).url,
        );
        expect(calls()[0].payload).toEqual({ note: 'ok' });
    });

    it('SD8: baris berubah (Setujui kini terhalang) saat dialog terbuka: dialog tetap terpasang dengan isi beku', () => {
        const view = renderPanel([proposalRow({ id: 'p1' })]);

        fireEvent.click(screen.getByRole('button', { name: APPROVE }));
        const title = screen.getByRole('dialog');
        expect(title).toHaveTextContent('"asset":"SY-P1"');

        view.rerender(
            <PoStatusProposalsPanel
                order={{ id: 'po1' }}
                proposals={[
                    proposalRow({
                        id: 'p1',
                        current_status: badge('Dibuang'),
                        can: { approve: false, reject: true },
                        approve_blocked_reason: 'ALASAN BARU',
                    }),
                ]}
                pendingCount={1}
                canViewAsset
            />,
        );

        expect(screen.getByRole('dialog')).toBe(title);
        expect(screen.getByRole('dialog')).toHaveTextContent('"from":"Baik"');
        expect(screen.getByRole('dialog')).not.toHaveTextContent('Dibuang');
    });
});
