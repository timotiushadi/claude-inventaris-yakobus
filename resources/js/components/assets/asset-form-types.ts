export type Option = { id: string; label: string };

export type CustomField = {
    id: string;
    name: string;
    data_type: 'text' | 'number' | 'date' | 'boolean' | 'choice';
    options: string[];
    is_required: boolean;
};

export type ItemOption = {
    id: string;
    name: string;
    consumable_keywords: string[];
};

export type Subcategory = {
    id: string;
    name: string;
    requires_photo: boolean;
    default_useful_life_years: number | null;
    default_tax_group: string | null;
    custom_fields: CustomField[];
    items: ItemOption[];
};
