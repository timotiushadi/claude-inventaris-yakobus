import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { UnitCustomFieldInput } from './custom-field-input';

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

const dateField = {
    id: 'f1',
    name: 'Tanggal Servis',
    data_type: 'date' as const,
    options: [],
    is_required: false,
};

describe('UnitCustomFieldInput tanggal', () => {
    it('petunjuk "Sama: ..." menampilkan tanggal umum dalam dd/mm/yyyy, bukan ISO', () => {
        render(
            <UnitCustomFieldInput
                field={dateField}
                label="Tanggal Servis"
                value=""
                shared="2026-03-17"
                onChange={() => {}}
            />,
        );

        expect(screen.getByLabelText('Tanggal Servis')).toHaveAttribute(
            'placeholder',
            'asset_create.bulk.same_value {"value":"17/03/2026"}',
        );
    });
});
