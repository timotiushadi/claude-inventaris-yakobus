import { Form } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useTranslation } from '@/lib/translations';
import type { RouteFormDefinition } from '@/wayfinder';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    form: RouteFormDefinition<'post' | 'put'>;
    /** Tombol tambahan di kiri bawah, mis. "Hapus" pada form kategori. */
    extraAction?: ReactNode;
    /** Lebar tambahan untuk form yang lebih panjang. */
    wide?: boolean;
    children: (state: {
        errors: Record<string, string>;
        processing: boolean;
    }) => ReactNode;
};

/**
 * Dialog tambah/ubah master sederhana (keputusan 3.2-F; Figma halaman 3
 * "Dialog · Tambah/Ubah ..."). Isian dirender pemanggil; dialog hanya
 * membungkus `Form` Inertia, tombol Batal/Simpan, dan menutup diri begitu
 * server menerima.
 */
export function MasterEditDialog({
    open,
    onOpenChange,
    title,
    form,
    extraAction,
    wide = false,
    children,
}: Props) {
    const t = useTranslation();

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                className={
                    wide
                        ? 'max-h-[90vh] overflow-y-auto sm:max-w-lg'
                        : 'sm:max-w-md'
                }
            >
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                </DialogHeader>
                <Form
                    {...form}
                    options={{ preserveScroll: true }}
                    onSuccess={() => onOpenChange(false)}
                    className="flex flex-col gap-4"
                >
                    {({ errors, processing }) => (
                        <>
                            {children({ errors, processing })}
                            <DialogFooter>
                                {extraAction && (
                                    <div className="sm:mr-auto">
                                        {extraAction}
                                    </div>
                                )}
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
