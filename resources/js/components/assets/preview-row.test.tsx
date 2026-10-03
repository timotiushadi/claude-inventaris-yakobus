import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { PreviewRow } from './preview-row';

describe('PreviewRow', () => {
    it('menampilkan label sebagai dt dan nilai tebal sebagai dd', () => {
        render(
            <dl>
                <PreviewRow label="Dihitung" value="Ya" />
            </dl>,
        );

        expect(screen.getByText('Dihitung').tagName).toBe('DT');
        expect(screen.getByText('Ya').tagName).toBe('DD');
        expect(screen.getByText('Ya')).toHaveClass('font-bold');
    });
});
