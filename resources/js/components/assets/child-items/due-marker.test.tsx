import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { DueMarker, dueMarkerKind } from './due-marker';

vi.mock('@/lib/translations', () => ({
    useTranslation:
        () =>
        (key: string, r: Record<string, number> = {}) =>
            (
                ({
                    'child_item.marker.approaching': `Mendekati · ${r.days} hari`,
                    'child_item.marker.today': 'Jatuh tempo hari ini',
                    'child_item.marker.overdue': `Lewat · ${r.days} hari`,
                    'child_item.marker.normal': 'Aman',
                    'child_item.marker.inactive': 'Nonaktif',
                    'child_item.marker.finished': 'Selesai',
                }) as Record<string, string>
            )[key] ?? key,
}));

const show = (
    state: 'none' | 'normal' | 'approaching' | 'overdue',
    days: number | null,
    isActive = true,
    isFinished = false,
) =>
    render(
        <DueMarker
            state={state}
            days={days}
            isActive={isActive}
            isFinished={isFinished}
        />,
    );

describe('DueMarker', () => {
    it('mendekati: teks dengan hari, latar dan garis tepi peringatan, ikon aria-hidden', () => {
        const { container } = show('approaching', 14);
        const marker = screen.getByText('Mendekati · 14 hari');

        expect(marker).toHaveAttribute('data-marker', 'approaching');
        expect(marker).toHaveClass(
            'bg-warning-200',
            'border-warning-600',
            'text-warning-800',
            'border',
            'dark:bg-warning-900',
            'dark:text-warning-200',
        );
        expect(container.querySelector('svg')).toHaveAttribute(
            'aria-hidden',
            'true',
        );
    });

    it('mendekati dengan 0 hari: jatuh tempo hari ini', () => {
        show('approaching', 0);

        expect(screen.getByText('Jatuh tempo hari ini')).toHaveAttribute(
            'data-marker',
            'approaching',
        );
    });

    it('lewat: nilai mutlak hari, tanpa latar, garis tepi 2px aksen, ikon aria-hidden', () => {
        const { container } = show('overdue', -11);
        const marker = screen.getByText('Lewat · 11 hari');

        expect(marker).toHaveClass(
            'border-2',
            'border-accent-700',
            'text-accent-700',
        );
        expect(marker).toHaveClass(
            'dark:border-accent-500',
            'dark:text-accent-500',
        );
        expect(marker.className).not.toMatch(/(^|\s)bg-/);
        expect(marker.className).not.toMatch(/(^|\s)text-accent(\s|$)/);
        expect(container.querySelector('svg')).toHaveAttribute(
            'aria-hidden',
            'true',
        );
    });

    it('ikon mendekati dan lewat berbeda', () => {
        const a = show('approaching', 3).container.querySelector('svg');
        const o = show('overdue', -3).container.querySelector('svg');

        expect(a?.getAttribute('class')).toContain('lucide-clock');
        expect(o?.getAttribute('class')).toContain('lucide-triangle-alert');
    });

    it('aman: teks polos tanpa kotak dan tanpa ikon', () => {
        const { container } = show('normal', 120);

        expect(screen.getByText('Aman')).toHaveAttribute(
            'data-marker',
            'normal',
        );
        expect(container.querySelector('svg')).toBeNull();
        expect(screen.getByText('Aman').className).not.toMatch(/border|bg-/);
    });

    it('nonaktif: teks, ikon jeda, garis tepi netral, redup', () => {
        const { container } = show('none', null, false);
        const marker = screen.getByText('Nonaktif');

        expect(marker).toHaveClass(
            'border-foreground/40',
            'text-foreground/70',
        );
        expect(marker).not.toHaveClass('opacity-60');
        expect(container.querySelector('svg')).toHaveAttribute(
            'aria-hidden',
            'true',
        );
        expect(container.querySelector('svg')?.getAttribute('class')).toContain(
            'lucide-pause',
        );
    });

    it('selesai: teks, ikon centang, garis tepi netral, tidak redup', () => {
        const { container } = show('none', null, true, true);
        const marker = screen.getByText('Selesai');

        expect(marker).toHaveClass('border-foreground/40');
        expect(marker).not.toHaveClass('opacity-60');
        expect(marker).not.toHaveClass('text-foreground/70');
        expect(container.querySelector('svg')?.getAttribute('class')).toContain(
            'lucide-check',
        );
    });

    it('selesai lebih diutamakan daripada nonaktif dan keadaan server', () => {
        expect(dueMarkerKind('overdue', false, true)).toBe('finished');
        expect(dueMarkerKind('overdue', false, false)).toBe('inactive');
        expect(dueMarkerKind('overdue', true, false)).toBe('overdue');
    });

    it('aktif belum selesai tanpa tenggat aktif: strip, bukan Aman', () => {
        show('none', null);

        expect(screen.getByText('—')).toHaveAttribute('data-marker', 'unknown');
        expect(screen.queryByText('Aman')).toBeNull();
    });
});
