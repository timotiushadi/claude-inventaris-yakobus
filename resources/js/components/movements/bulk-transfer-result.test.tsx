import { render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { BulkTransferResult } from './bulk-transfer-result';
import type { BulkTransferResultData } from './bulk-transfer-result';

vi.mock('@inertiajs/react', () => ({
    Link: ({
        href,
        children,
    }: {
        href: string | { url: string };
        children: ReactNode;
    }) => <a href={typeof href === 'string' ? href : href.url}>{children}</a>,
}));

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

const makeResult = (): BulkTransferResultData => ({
    batch_id: null,
    moved: [],
    rejected: [],
});

describe('BulkTransferResult', () => {
    it('is a labelled section without a live region role', () => {
        render(
            <BulkTransferResult
                result={makeResult()}
                skipped={0}
                canViewHistory={false}
            />,
        );

        expect(screen.queryByRole('status')).toBeNull();
        expect(
            screen.getByRole('region', { name: 'movement_bulk.result.title' }),
        ).toBeInTheDocument();
    });

    it('moves focus to the title for every new result, even when batch_id stays null', () => {
        const { rerender } = render(
            <BulkTransferResult
                result={makeResult()}
                skipped={0}
                canViewHistory={false}
            />,
        );
        const title = screen.getByRole('heading', {
            name: 'movement_bulk.result.title',
        });

        expect(title).toHaveFocus();

        title.blur();
        expect(title).not.toHaveFocus();

        rerender(
            <BulkTransferResult
                result={makeResult()}
                skipped={1}
                canViewHistory={false}
            />,
        );

        expect(title).toHaveFocus();
    });
});
