import { readFileSync } from 'node:fs';
import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { ScheduleDueMarker, scheduleMarkerProps } from './schedule-due-marker';
import type { MaintenanceDueStateValue } from './schedule-due-marker';

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

const show = (
    dueState: MaintenanceDueStateValue,
    isActive = true,
    daysRemaining: number | null = null,
    daysOverdue: number | null = null,
) =>
    render(
        <ScheduleDueMarker
            dueState={dueState}
            isActive={isActive}
            daysRemaining={daysRemaining}
            daysOverdue={daysOverdue}
        />,
    );

describe('ScheduleDueMarker (K-4): satu pemetaan dari due_state server ke DueMarker', () => {
    it('V2: overdue, due, upcoming, later, dan none memetakan ke teks penanda yang benar', () => {
        const cases: [
            MaintenanceDueStateValue,
            boolean,
            number | null,
            number | null,
            string,
            string,
        ][] = [
            [
                'overdue',
                true,
                null,
                4,
                'overdue',
                'child_item.marker.overdue {"days":4}',
            ],
            ['due', true, 0, null, 'approaching', 'child_item.marker.today'],
            [
                'upcoming',
                true,
                3,
                null,
                'approaching',
                'child_item.marker.approaching {"days":3}',
            ],
            ['later', true, 40, null, 'normal', 'child_item.marker.normal'],
            [
                'none',
                false,
                null,
                null,
                'inactive',
                'child_item.marker.inactive',
            ],
        ];

        for (const [state, active, remaining, overdue, marker, text] of cases) {
            const { container, unmount } = show(
                state,
                active,
                remaining,
                overdue,
            );

            expect(container.querySelector('[data-marker]')).toHaveAttribute(
                'data-marker',
                marker,
            );
            expect(screen.getByText(text)).toBeInTheDocument();
            unmount();
        }
    });

    it('V2: none pada jadwal AKTIF (mis. aset milik proses) tampil strip, bukan "Nonaktif"', () => {
        const { container } = show('none', true);

        expect(container.querySelector('[data-marker]')).toHaveAttribute(
            'data-marker',
            'unknown',
        );
        expect(container).toHaveTextContent('—');
        expect(
            screen.queryByText('child_item.marker.inactive'),
        ).not.toBeInTheDocument();
    });

    it('V2: due dipetakan ke penanda mendekati dengan 0 hari, bukan ke "Aman"', () => {
        expect(scheduleMarkerProps('due', true, 0, null)).toEqual({
            state: 'approaching',
            days: 0,
            isActive: true,
        });
        expect(scheduleMarkerProps('later', true, 40, null).state).toBe(
            'normal',
        );
    });

    it('V2: komponen penanda, tabel, dan halaman tidak menghitung tanggal di klien', () => {
        for (const file of [
            'schedule-due-marker.tsx',
            'recommendation-table.tsx',
            '../../pages/maintenance/recommendations.tsx',
            '../assets/maintenance-schedule/maintenance-schedule-tab.tsx',
        ]) {
            const source = readFileSync(new URL(file, import.meta.url), 'utf8');

            expect(source, file).not.toContain('todayInWib');
            expect(source, file).not.toMatch(/new Date\(|Date\.now\(/);
        }
    });
});
