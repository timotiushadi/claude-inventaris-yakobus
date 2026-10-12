import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { InternalBorrowerTag } from './internal-borrower-tag';

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

describe('InternalBorrowerTag', () => {
    it('Peminjam biasa tidak dirender', () => {
        const { container } = render(
            <InternalBorrowerTag internalTenant={null} />,
        );

        expect(container).toBeEmptyDOMElement();
    });

    it('menampilkan "Internal · Kode" sebagai teks sekunder tanpa garis tepi, isian, atau warna tenant', () => {
        render(<InternalBorrowerTag internalTenant={{ code: 'KJP' }} />);

        const tag = screen.getByText('borrower_internal.tag {"code":"KJP"}');

        expect(tag.tagName).toBe('SPAN');
        expect(tag.className).not.toMatch(
            /border|bg-|tenant-|accent|warning|destructive/,
        );
        expect(tag).toHaveClass('text-foreground/70');
        expect(tag.querySelector('svg')).toBeNull();
    });

    it('menerima kelas tambahan dari pemanggil', () => {
        render(
            <InternalBorrowerTag
                internalTenant={{ code: 'AG' }}
                className="block"
            />,
        );

        expect(
            screen.getByText('borrower_internal.tag {"code":"AG"}'),
        ).toHaveClass('block');
    });
});
