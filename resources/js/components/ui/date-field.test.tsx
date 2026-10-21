import { fireEvent, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useState } from 'react';
import { afterEach, beforeAll, describe, expect, it, vi } from 'vitest';
import { DateField } from '@/components/ui/date-field';

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string) => key,
}));

// Popper Radix membutuhkan ResizeObserver, yang tidak ada di jsdom.
beforeAll(() => {
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe() {}
            unobserve() {}
            disconnect() {}
        },
    );
});

afterEach(() => {
    vi.useRealTimers();
});

function Harness({
    initial = '',
    onChange = () => {},
    min,
    max,
}: {
    initial?: string;
    onChange?: (value: string) => void;
    min?: string;
    max?: string;
}) {
    const [value, setValue] = useState(initial);

    return (
        <>
            <label htmlFor="tanggal">Tanggal</label>
            <DateField
                id="tanggal"
                value={value}
                min={min}
                max={max}
                aria-describedby="tanggal-error"
                aria-required="true"
                onChange={(next) => {
                    setValue(next);
                    onChange(next);
                }}
            />
            <button type="button" onClick={() => setValue('')}>
                reset
            </button>
        </>
    );
}

const input = () => screen.getByLabelText('Tanggal') as HTMLInputElement;
const calendarButton = () =>
    screen.getByRole('button', { name: 'component.date_field.open_calendar' });
const day = (label: string) => screen.getByRole('gridcell', { name: label });

describe('DateField: ketikan bermasker', () => {
    it('F1: 17032026 menjadi 17/03/2026 dan onChange terakhir ISO', async () => {
        const onChange = vi.fn();
        render(<Harness onChange={onChange} />);

        await userEvent.type(input(), '17032026');

        expect(input()).toHaveValue('17/03/2026');
        expect(onChange).toHaveBeenLastCalledWith('2026-03-17');
    });

    it('F2: ketikan belum lengkap meneruskan teks mentah, bukan kosong', async () => {
        const onChange = vi.fn();
        render(<Harness onChange={onChange} />);

        await userEvent.type(input(), '1703');

        expect(input()).toHaveValue('17/03');
        expect(onChange).toHaveBeenLastCalledWith('17/03');
        expect(onChange).not.toHaveBeenCalledWith('');
    });

    it('F3: tanggal tidak sah (31/02/2026) meneruskan teks mentah dan tidak pernah ISO', async () => {
        const onChange = vi.fn();
        render(<Harness onChange={onChange} />);

        await userEvent.type(input(), '31022026');

        expect(input()).toHaveValue('31/02/2026');
        expect(onChange).toHaveBeenLastCalledWith('31/02/2026');
        expect(
            onChange.mock.calls.some(([value]) =>
                /^\d{4}-\d{2}-\d{2}$/.test(value as string),
            ),
        ).toBe(false);
    });

    it('F4: menghapus semua isi meneruskan string kosong', async () => {
        const onChange = vi.fn();
        render(<Harness initial="2026-03-17" onChange={onChange} />);

        await userEvent.clear(input());

        expect(input()).toHaveValue('');
        expect(onChange).toHaveBeenLastCalledWith('');
    });

    it('F13: tempelan ISO menjadi dd/mm/yyyy dan onChange ISO', async () => {
        const onChange = vi.fn();
        render(<Harness onChange={onChange} />);

        await userEvent.click(input());
        await userEvent.paste('2026-03-17');

        expect(input()).toHaveValue('17/03/2026');
        expect(onChange).toHaveBeenLastCalledWith('2026-03-17');
    });

    it('menolak huruf dan memotong di 8 digit', async () => {
        render(<Harness />);

        await userEvent.type(input(), 'ab17032026999');

        expect(input()).toHaveValue('17/03/2026');
    });
});

describe('DateField: sinkron dengan induk', () => {
    it('F5: nilai ISO dari induk tampil sebagai dd/mm/yyyy', () => {
        render(<Harness initial="2026-10-11" />);

        expect(input()).toHaveValue('11/10/2026');
    });

    it('F6: induk mengosongkan nilai (Reset filter), teks ikut kosong', async () => {
        render(<Harness initial="2026-10-11" />);

        await userEvent.click(screen.getByRole('button', { name: 'reset' }));

        expect(input()).toHaveValue('');
    });

    it('F6b: induk mengosongkan nilai yang berisi teks mentah', async () => {
        render(<Harness />);

        await userEvent.type(input(), '1703');
        await userEvent.click(screen.getByRole('button', { name: 'reset' }));

        expect(input()).toHaveValue('');
    });
});

describe('DateField: aksesibilitas', () => {
    it('F12: label menemukan kolom teks dan atribut ARIA diteruskan', () => {
        render(<Harness />);

        expect(input()).toHaveAttribute('type', 'text');
        expect(input()).toHaveAttribute('inputmode', 'numeric');
        expect(input()).toHaveAttribute(
            'placeholder',
            'component.date_field.placeholder',
        );
        expect(input()).toHaveAttribute('aria-describedby', 'tanggal-error');
        expect(input()).toHaveAttribute('aria-required', 'true');
    });
});

describe('DateField: kalender', () => {
    it('F7: tombol kalender membuka dialog berlabel dengan judul bulan dan pekan mulai Senin', async () => {
        render(<Harness initial="2026-10-11" />);

        expect(calendarButton()).toHaveAttribute('aria-expanded', 'false');
        expect(calendarButton()).toHaveAttribute('aria-haspopup', 'dialog');

        await userEvent.click(calendarButton());

        expect(calendarButton()).toHaveAttribute('aria-expanded', 'true');
        expect(
            screen.getByRole('dialog', {
                name: 'component.date_field.calendar_label',
            }),
        ).toBeInTheDocument();
        expect(screen.getByText('Oktober 2026')).toBeInTheDocument();
        expect(screen.getAllByRole('columnheader')[0]).toHaveTextContent(
            'Sen',
        );
        expect(screen.getAllByRole('columnheader')[6]).toHaveTextContent(
            'Min',
        );
        // 1 Oktober 2026 hari Kamis: tiga sel kosong sebelum tanggal 1.
        expect(day('11 Oktober 2026')).toHaveAttribute(
            'aria-selected',
            'true',
        );
    });

    it('F8: memilih tanggal mengisi ISO, menutup popover, dan mengembalikan fokus ke tombol kalender', async () => {
        const onChange = vi.fn();
        render(<Harness initial="2026-10-11" onChange={onChange} />);

        await userEvent.click(calendarButton());
        await userEvent.click(day('5 Oktober 2026'));

        expect(onChange).toHaveBeenLastCalledWith('2026-10-05');
        expect(input()).toHaveValue('05/10/2026');
        expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
        expect(calendarButton()).toHaveFocus();
    });

    it('F9: tanggal di luar min/max nonaktif dan tidak memicu onChange', async () => {
        const onChange = vi.fn();
        render(
            <Harness
                initial="2026-10-11"
                min="2026-10-03"
                max="2026-10-20"
                onChange={onChange}
            />,
        );

        await userEvent.click(calendarButton());

        expect(day('2 Oktober 2026')).toBeDisabled();
        expect(day('21 Oktober 2026')).toBeDisabled();
        expect(day('3 Oktober 2026')).toBeEnabled();
        expect(day('20 Oktober 2026')).toBeEnabled();

        await userEvent.click(day('2 Oktober 2026'));
        await userEvent.click(day('21 Oktober 2026'));

        expect(onChange).not.toHaveBeenCalled();
    });

    it('min/max yang bukan ISO diabaikan', async () => {
        render(<Harness initial="2026-10-11" min="kemarin" max="17/03" />);

        await userEvent.click(calendarButton());

        expect(day('1 Oktober 2026')).toBeEnabled();
        expect(day('31 Oktober 2026')).toBeEnabled();
    });

    it('F10: panah kanan, PageDown, lalu Enter memilih 6 November 2026', async () => {
        const onChange = vi.fn();
        render(<Harness initial="2026-10-05" onChange={onChange} />);

        await userEvent.click(calendarButton());
        expect(day('5 Oktober 2026')).toHaveFocus();

        await userEvent.keyboard('{ArrowRight}{PageDown}{Enter}');

        expect(onChange).toHaveBeenLastCalledWith('2026-11-06');
    });

    it('panah bawah dan Home/End bergerak per pekan; Esc menutup dan mengembalikan fokus', async () => {
        render(<Harness initial="2026-10-14" />);

        await userEvent.click(calendarButton());
        await userEvent.keyboard('{ArrowDown}');
        expect(day('21 Oktober 2026')).toHaveFocus();

        // 21 Oktober 2026 hari Rabu: Home = Senin 19, End = Minggu 25.
        await userEvent.keyboard('{Home}');
        expect(day('19 Oktober 2026')).toHaveFocus();
        await userEvent.keyboard('{End}');
        expect(day('25 Oktober 2026')).toHaveFocus();

        await userEvent.keyboard('{Escape}');
        expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
        expect(calendarButton()).toHaveFocus();
    });

    it('F11: hari ini dihitung menurut WIB, bukan UTC', () => {
        // 18:30 UTC = 01:30 WIB hari berikutnya: 21 Oktober, bukan 20.
        vi.useFakeTimers({ toFake: ['Date'] });
        vi.setSystemTime(new Date('2026-10-20T18:30:00Z'));

        render(<Harness />);
        fireEvent.click(calendarButton());

        expect(day('21 Oktober 2026')).toHaveAttribute('aria-current', 'date');
        expect(day('20 Oktober 2026')).not.toHaveAttribute('aria-current');
    });

    it('tombol bulan berikut menampilkan November tanpa memindahkan isi kolom', async () => {
        render(<Harness initial="2026-10-11" />);

        await userEvent.click(calendarButton());
        await userEvent.click(
            screen.getByRole('button', {
                name: 'component.date_field.next_month',
            }),
        );

        expect(screen.getByText('November 2026')).toBeInTheDocument();
        expect(input()).toHaveValue('11/10/2026');
    });
});
