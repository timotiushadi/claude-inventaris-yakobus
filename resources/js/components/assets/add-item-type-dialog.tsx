import type { Page } from '@inertiajs/core';
import { Form } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import ItemController from '@/actions/App/Http/Controllers/MasterData/ItemController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/lib/translations';
import type { Subcategory } from './asset-form-types';

/**
 * Tambah Jenis Barang langsung dari wizard (H-34). Aturannya sama dengan
 * SCR-L04: nama persis sama ditolak, nama mirip atau cocok kata kunci habis
 * pakai memunculkan peringatan dulu lalu tombol berubah jadi "Tetap simpan".
 * State wizard dipertahankan; Jenis Barang baru langsung terpilih.
 */
export function AddItemTypeDialog({
    open,
    onOpenChange,
    subcategory,
    categoryLabel,
    onCreated,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    subcategory: Subcategory;
    categoryLabel: string;
    onCreated: (id: string) => void;
}) {
    const t = useTranslation();
    const [name, setName] = useState('');
    const [warnedName, setWarnedName] = useState<string | null>(null);
    const [warnings, setWarnings] = useState<string[]>([]);
    const tidy = (value: string) => value.trim().replace(/\s+/g, ' ');
    const confirming = warnedName !== null && warnedName === tidy(name);

    const onSuccess = (page: Page) => {
        const flash = page.flash as {
            item_warnings?: {
                name: string;
                similar: { name: string; path: string }[];
                keywords: string[];
            };
            created_item?: { id: string };
        };

        if (flash.item_warnings) {
            setWarnedName(flash.item_warnings.name);
            setWarnings([
                ...flash.item_warnings.similar.map((other) =>
                    t('master_data.items.warning_similar', {
                        name: other.name,
                        path: other.path,
                    }),
                ),
                ...flash.item_warnings.keywords.map((keyword) =>
                    t('master_data.items.warning_keyword', { keyword }),
                ),
            ]);

            return;
        }

        if (flash.created_item) {
            onCreated(flash.created_item.id);
        }

        setName('');
        setWarnedName(null);
        onOpenChange(false);
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>
                        {t('asset_create.add_item_type_title')}
                    </DialogTitle>
                </DialogHeader>
                <Form
                    {...ItemController.storeFromWizard.form(subcategory.id)}
                    options={{ preserveState: true, preserveScroll: true }}
                    onSuccess={onSuccess}
                    className="flex flex-col gap-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="wizard-item-category">
                                    {t('master_data.items.category')}
                                </Label>
                                <Input
                                    id="wizard-item-category"
                                    value={categoryLabel}
                                    disabled
                                />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="wizard-item-name">
                                    {t('master_data.items.name')}
                                </Label>
                                <Input
                                    id="wizard-item-name"
                                    name="name"
                                    value={name}
                                    onChange={(event) =>
                                        setName(event.target.value)
                                    }
                                    maxLength={100}
                                    required
                                    autoFocus
                                />
                                <InputError message={errors.name} />
                            </div>
                            {confirming && (
                                <div
                                    role="alert"
                                    className="border-warning-600 bg-warning-200 text-warning-800 dark:border-warning-500 dark:bg-warning-900 dark:text-warning-200 flex gap-2 border-y-2 px-3 py-2.5 text-[13px]"
                                >
                                    <input
                                        type="hidden"
                                        name="confirm_name"
                                        value={warnedName ?? ''}
                                    />
                                    <TriangleAlert
                                        className="mt-0.5 size-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                    <div className="flex flex-col gap-1">
                                        <p className="font-extrabold">
                                            {t(
                                                'master_data.items.warning_title',
                                            )}
                                        </p>
                                        {warnings.map((line) => (
                                            <p key={line}>{line}</p>
                                        ))}
                                        <p>
                                            {t(
                                                'master_data.items.warning_note',
                                            )}
                                        </p>
                                    </div>
                                </div>
                            )}
                            <p className="text-foreground text-xs">
                                {t('master_data.items.name_hint')}
                            </p>
                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button type="button" variant="outline">
                                        {t('master_data.form.cancel')}
                                    </Button>
                                </DialogClose>
                                <Button type="submit" disabled={processing}>
                                    {confirming
                                        ? t('master_data.items.save_anyway')
                                        : t('master_data.form.save')}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
