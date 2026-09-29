import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { StatusBadge, statusGroup } from './status-badge';

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string) =>
        ({
            'status_badge.group.aktif': 'aktif',
            'status_badge.group.terkunci': 'terkunci',
            'status_badge.group.keluar': 'keluar dari pembukuan',
        })[key] ?? key,
}));

const flags = (counted: boolean, audited: boolean, locked: boolean) => ({
    dihitung_aset_aktif: counted,
    wajib_diaudit: audited,
    mengunci_transaksi: locked,
});

describe('statusGroup', () => {
    it('memetakan kedelapan status bawaan dari penanda, bukan nama', () => {
        expect(statusGroup({ name: 'Baik', ...flags(true, true, false) })).toBe(
            'aktif',
        );
        expect(
            statusGroup({ name: 'Rusak Berat', ...flags(true, true, false) }),
        ).toBe('aktif');
        expect(
            statusGroup({ name: 'Hilang', ...flags(true, true, true) }),
        ).toBe('terkunci');
        expect(
            statusGroup({
                name: 'Dalam Proses Penghapusan',
                ...flags(true, false, true),
            }),
        ).toBe('terkunci');
        expect(
            statusGroup({ name: 'Dihapus', ...flags(false, false, true) }),
        ).toBe('keluar');
        expect(
            statusGroup({ name: 'Dihibahkan', ...flags(false, false, true) }),
        ).toBe('keluar');
    });

    it('status buatan Admin mengikuti penandanya, nama apa pun', () => {
        expect(statusGroup({ name: 'Baik', ...flags(true, true, true) })).toBe(
            'terkunci',
        );
        expect(
            statusGroup({ name: 'Dihapus', ...flags(true, true, false) }),
        ).toBe('aktif');
    });
});

describe('StatusBadge', () => {
    it('menampilkan nama status dengan kelompoknya untuk pembaca layar', () => {
        const { container } = render(
            <StatusBadge
                status={{ name: 'Hilang', ...flags(true, true, true) }}
            />,
        );

        expect(
            screen.getByText('Hilang', { exact: false }),
        ).toBeInTheDocument();
        expect(screen.getByText('(terkunci)')).toHaveClass('sr-only');
        expect(container.firstElementChild).toHaveAttribute(
            'data-group',
            'terkunci',
        );
    });

    it('berbentuk persegi, tidak memakai rounded-full', () => {
        const { container } = render(
            <StatusBadge
                status={{ name: 'Baik', ...flags(true, true, false) }}
            />,
        );

        expect(container.firstElementChild).toHaveClass('rounded-none');
        expect(container.firstElementChild).not.toHaveClass('rounded-full');
    });
});
