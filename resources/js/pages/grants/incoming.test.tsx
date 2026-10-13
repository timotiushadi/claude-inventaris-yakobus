import { fireEvent, render, screen, within } from '@testing-library/react';
import type { ReactNode } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { IncomingGrant } from '@/components/grants/types';
import GrantIncoming from './incoming';

const inertia = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
    processing: false,
    posts: [] as { url: string; options: Record<string, unknown> }[],
}));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({
        href,
        children,
        ...rest
    }: {
        href: string | { url: string };
        children: ReactNode;
        'aria-label'?: string;
    }) => (
        <a href={typeof href === 'string' ? href : href.url} {...rest}>
            {children}
        </a>
    ),
    useForm: () => ({
        errors: inertia.errors,
        processing: inertia.processing,
        post: (url: string, options: Record<string, unknown>) => {
            inertia.posts.push({ url, options });
        },
    }),
}));

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

const grant = (overrides: Partial<IncomingGrant> = {}): IncomingGrant => ({
    transfer_number: 'SY-BP-2026-0009',
    asset_number: 'SY-070-000015-2024',
    item_description: 'Kursi Lipat Besi',
    counterparty_code: 'SY',
    status: 'ditutup_di_asal',
    closed_on: '2026-10-10',
    held: false,
    receive_href: '/grants/incoming/SY-BP-2026-0009/receive',
    draft_href: null,
    ...overrides,
});

const desktop = () => document.querySelector('table') as HTMLElement;
const mobile = () => document.querySelector('ul.grid') as HTMLElement;

beforeEach(() => {
    inertia.errors = {};
    inertia.processing = false;
    inertia.posts = [];
});

describe('GrantIncoming (SCR-F13)', () => {
    it('menampilkan nomor aset asal, uraian, tenant asal, status, tanggal Ditutup di Asal, dan nomor perpindahan', () => {
        render(<GrantIncoming incoming={[grant()]} />);

        const table = desktop();
        expect(table).toHaveTextContent('SY-070-000015-2024');
        expect(table).toHaveTextContent('Kursi Lipat Besi');
        expect(table).toHaveTextContent('SY');
        expect(table).toHaveTextContent(
            'transfer_ledger.status.ditutup_di_asal',
        );
        expect(table).toHaveTextContent('SY-BP-2026-0009');
        // Tanggal saja, tanpa jam (formatCalendarDate).
        expect(table).toHaveTextContent('10 Oktober 2026');
        expect(table).not.toHaveTextContent(':');
    });

    it('tabel punya caption, kolom ber-scope, dan tidak memuat kolom BA, ruangan asal, atau pelaku', () => {
        render(<GrantIncoming incoming={[grant()]} />);

        const table = desktop();
        expect(table.querySelector('caption')).toHaveTextContent(
            'grant_receive.caption',
        );
        table.querySelectorAll('th').forEach((th) => {
            expect(th).toHaveAttribute('scope', 'col');
        });
        expect(table).not.toHaveTextContent('ba_');
        expect(table).not.toHaveTextContent('room');
        expect(table).not.toHaveTextContent('actor');
    });

    it('tombol Terima per baris memposting ke rute Terima lewat nomor perpindahan', () => {
        render(<GrantIncoming incoming={[grant()]} />);

        fireEvent.click(
            within(desktop()).getByRole('button', {
                name: 'grant_receive.receive_aria {"number":"SY-BP-2026-0009"}',
            }),
        );

        expect(inertia.posts).toHaveLength(1);
        expect(inertia.posts[0].url).toBe(
            '/grants/incoming/SY-BP-2026-0009/receive',
        );
    });

    it('kirim ganda dijaga: dua klik beruntun hanya satu post sampai selesai', () => {
        render(<GrantIncoming incoming={[grant()]} />);
        const button = within(desktop()).getByRole('button', {
            name: /grant_receive.receive_aria/,
        });

        fireEvent.click(button);
        fireEvent.click(button);
        expect(inertia.posts).toHaveLength(1);

        (inertia.posts[0].options.onFinish as () => void)();
        fireEvent.click(button);
        expect(inertia.posts).toHaveLength(2);
    });

    it('sedang memproses: tombol berlabel membuka dan nonaktif', () => {
        inertia.processing = true;
        render(<GrantIncoming incoming={[grant()]} />);

        const button = within(desktop()).getByRole('button', {
            name: /grant_receive.receive_aria/,
        });
        expect(button).toBeDisabled();
        expect(button).toHaveTextContent('grant_receive.receiving');
    });

    it('galat dari server tampil sebagai kotak galat beralarm di dekat tombol', () => {
        inertia.errors = { incoming: 'Tenant tujuan sedang nonaktif.' };
        render(<GrantIncoming incoming={[grant()]} />);

        const alert = within(desktop()).getByRole('alert');
        expect(alert).toHaveTextContent('grant_receive.error_title');
        expect(alert).toHaveTextContent('Tenant tujuan sedang nonaktif.');
    });

    it('tanpa receive_href (tidak berwenang) tidak ada tombol Terima di DOM', () => {
        render(<GrantIncoming incoming={[grant({ receive_href: null })]} />);

        expect(screen.queryByRole('button')).toBeNull();
    });

    it('draft sudah dibuka: penanda Tertahan dan tautan Lanjutkan Draft, bukan tombol Terima', () => {
        render(
            <GrantIncoming
                incoming={[
                    grant({
                        held: true,
                        draft_href: '/assets/drafts/d1/edit',
                    }),
                ]}
            />,
        );

        const table = desktop();
        expect(table.querySelector('[data-held="true"]')).toHaveTextContent(
            'grant_receive.held',
        );
        expect(
            within(table).getByRole('link', {
                name: /grant_receive.continue_aria/,
            }),
        ).toHaveAttribute('href', '/assets/drafts/d1/edit');
        expect(within(table).queryByRole('button')).toBeNull();
    });

    it('kartu ponsel memuat urutan aset, asal, status, tanggal, nomor perpindahan, lalu tindakan', () => {
        render(<GrantIncoming incoming={[grant()]} />);

        const card = within(mobile()).getAllByRole('listitem')[0];
        const text = card.textContent ?? '';
        const order = [
            'SY-070-000015-2024',
            'grant_receive.from',
            'transfer_ledger.status.ditutup_di_asal',
            '10 Oktober 2026',
            'SY-BP-2026-0009',
            'grant_receive.receive',
        ].map((needle) => text.indexOf(needle));

        expect(order.every((index) => index >= 0)).toBe(true);
        expect([...order].sort((a, b) => a - b)).toEqual(order);
        expect(
            within(card).getByRole('button', {
                name: /grant_receive.receive_aria/,
            }),
        ).toBeInTheDocument();
    });

    it('keadaan kosong positif memberi langkah berikutnya dan tidak merender tabel', () => {
        render(<GrantIncoming incoming={[]} />);

        expect(document.querySelector('table')).toBeNull();
        expect(
            screen.getByRole('heading', { name: 'grant_receive.empty.title' }),
        ).toBeInTheDocument();
        expect(
            screen.getByText('grant_receive.empty.body'),
        ).toBeInTheDocument();
        expect(
            screen.getAllByRole('link', { name: 'grant_receive.ledger_link' })
                .length,
        ).toBeGreaterThan(0);
    });

    it('panel penegas: tenant tujuan bukan penandatangan BA', () => {
        render(<GrantIncoming incoming={[]} />);

        expect(
            screen.getByText('grant_receive.notice.signer'),
        ).toBeInTheDocument();
    });
});
