import type { Page } from '@inertiajs/core';
import { Form } from '@inertiajs/react';
import PartnerController from '@/actions/App/Http/Controllers/MasterData/PartnerController';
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

/**
 * Tambah Mitra Supplier langsung dari draft aset. Isian wajib sama dengan
 * master Mitra (SavePartnerRequest); peran otomatis Supplier. Hanya dirender
 * bagi yang berhak mengelola Mitra (BR-152).
 */
export function AddPartnerDialog({
    open,
    onOpenChange,
    onCreated,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCreated: (id: string) => void;
}) {
    const t = useTranslation();

    const fields = [
        ['name', 'name', 150],
        ['bank_account', 'bank_account', 100],
        ['contact_pic', 'contact_pic', 150],
        ['address', 'address', 500],
    ] as const;

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>
                        {t('asset_create.add_partner_title')}
                    </DialogTitle>
                </DialogHeader>
                <Form
                    {...PartnerController.storeFromWizard.form()}
                    options={{ preserveState: true, preserveScroll: true }}
                    resetOnSuccess
                    onSuccess={(page: Page) => {
                        const flash = page.flash as {
                            created_partner?: { id: string };
                        };

                        if (flash.created_partner) {
                            onCreated(flash.created_partner.id);
                        }

                        onOpenChange(false);
                    }}
                    className="flex flex-col gap-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <input type="hidden" name="role" value="supplier" />
                            {fields.map(([name, key, max]) => (
                                <div key={name} className="grid gap-2">
                                    <Label htmlFor={`wizard-partner-${name}`}>
                                        {t(`master_data.partners.${key}`)}
                                    </Label>
                                    <Input
                                        id={`wizard-partner-${name}`}
                                        name={name}
                                        maxLength={max}
                                        required
                                        autoFocus={name === 'name'}
                                    />
                                    <InputError message={errors[name]} />
                                </div>
                            ))}
                            <p className="text-foreground/70 text-xs">
                                {t('asset_create.add_partner_hint')}
                            </p>
                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button type="button" variant="outline">
                                        {t('master_data.form.cancel')}
                                    </Button>
                                </DialogClose>
                                <Button type="submit" disabled={processing}>
                                    {t('master_data.form.save')}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
