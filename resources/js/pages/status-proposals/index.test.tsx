import { cleanup, render, screen, within } from '@testing-library/react';
import type { AnchorHTMLAttributes, ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import AssetController from '@/actions/App/Http/Controllers/Assets/AssetController';
import type { PendingProposalsPageProps } from '@/components/follow-ups/types';
import { formatDateTimeWib } from '@/lib/format';
import { resetSkeletonRows } from '@/lib/list-skeleton-rows';
import { paginated, pendingRow } from '@/tests/follow-ups';
import { resetDeferred, setDeferredPage } from '@/tests/inertia-deferred';
import StatusProposalsIndex from './index';

const shell = vi.hoisted(() => ({ mobile: false }));

vi.mock('@inertiajs/react', async () => ({
    Head: () => null,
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
    Deferred: (await import('@/tests/inertia-deferred')).Deferred,
    router: { reload: (await import('@/tests/inertia-deferred')).reload },
}));

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

vi.mock('@/hooks/use-mobile-shell', () => ({
    useIsMobileShell: () => shell.mobile,
}));

const page = (props: Partial<PendingProposalsPageProps> = {}) => {
    const merged: PendingProposalsPageProps = {
        pending_proposals: paginated([pendingRow()]),
        can: { view_asset: true, view_purchase_order: true },
        ...props,
    };

    setDeferredPage(merged);

    return <StatusProposalsIndex {...merged} />;
};

beforeEach(() => {
    resetDeferred();
    resetSkeletonRows();
    shell.mobile = false;
});

afterEach(() => {
    cleanup();
});

describe('Usulan Status Vendor lintas PO (IA 7.5, FP1..FP3)', () => {
    it('FP1: urutan fixture, dua badge, SPK, waktu WIB, dan tautan "Lihat usulan" persis', () => {
        render(
            page({
                pending_proposals: paginated([
                    pendingRow({
                        id: 'p2',
                        created_at: '2026-11-17T03:00:00+00:00',
                    }),
                    pendingRow({
                        id: 'p1',
                        created_at: '2026-11-16T03:00:00+00:00',
                    }),
                ]),
            }),
        );

        const body = within(screen.getByRole('table'));
        expect(
            body.getAllByText(/^SY-P\d$/).map((element) => element.textContent),
        ).toEqual(['SY-P2', 'SY-P1']);
        expect(body.getAllByText('Baik')).toHaveLength(2);
        expect(body.getAllByText('Rusak Berat')).toHaveLength(2);
        expect(
            body.getAllByText(
                'status_proposal.row.session {"spk":"SPK/2026/01"}',
            ),
        ).toHaveLength(2);
        expect(
            body.getByText(
                `status_proposal.row.proposed_at {"time":"${formatDateTimeWib('2026-11-16T03:00:00+00:00')}"}`,
            ),
        ).toBeInTheDocument();
        expect(
            body.getAllByRole('link', {
                name: 'follow_up.row.view_proposal',
            })[0],
        ).toHaveAttribute('href', '/purchase-orders/po1?tab=status_proposals');
        expect(body.getByRole('link', { name: 'SY-P2' })).toHaveAttribute(
            'href',
            AssetController.show('a-p2').url,
        );
    });

    it('FP2: kunci asing (catatan vendor) tidak pernah tampil dan tidak ada tombol keputusan', () => {
        const row = {
            ...pendingRow(),
            vendor_note: 'RAHASIA',
            decision_note: 'RAHASIA',
        } as ReturnType<typeof pendingRow>;
        render(page({ pending_proposals: paginated([row]) }));

        expect(document.body.textContent).not.toContain('RAHASIA');
        // Satu-satunya tombol adalah paginasi (nonaktif di ujung daftar); tidak ada tombol aksi usulan.
        expect(
            screen
                .queryAllByRole('button')
                .map((button) => button.getAttribute('aria-label')),
        ).toEqual(['follow_up.list.previous', 'follow_up.list.next']);
        expect(
            screen.queryByText(/status_proposal\.actions\.(approve|reject)/),
        ).not.toBeInTheDocument();
    });

    it('FP3: keadaan kosong positif, tanpa view_asset teks biasa, dan satu set DOM per cabang', () => {
        const empty = render(
            page({ pending_proposals: paginated([], { total: 0 }) }),
        );
        expect(
            screen.getByText('status_proposal.list.empty'),
        ).toBeInTheDocument();
        empty.unmount();

        const noAsset = render(
            page({ can: { view_asset: false, view_purchase_order: false } }),
        );
        expect(
            screen.queryByRole('link', { name: 'SY-P1' }),
        ).not.toBeInTheDocument();
        expect(screen.getByText('SY-P1')).toBeInTheDocument();
        expect(
            screen.queryByRole('link', { name: 'follow_up.row.view_proposal' }),
        ).not.toBeInTheDocument();
        noAsset.unmount();

        shell.mobile = true;
        const mobile = render(page());
        expect(screen.queryByRole('table')).not.toBeInTheDocument();
        expect(mobile.container.querySelectorAll('ul')).toHaveLength(1);
        expect(screen.getAllByText('SY-P1')).toHaveLength(1);
    });
});
