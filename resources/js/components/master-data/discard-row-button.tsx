import { router } from '@inertiajs/react';
import { useState } from 'react';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/lib/translations';

type Props = {
    /** Alamat hapus massal master itu (`Controller.destroy().url`). */
    url: string;
    id: string;
    name: string;
    onDone: () => void;
};

/**
 * Tombol Hapus di kiri bawah form master satu baris, dengan konfirmasi.
 * Server yang menolak baris yang masih dipakai (BR-09) dan melaporkannya
 * lewat pesan -- sama dengan bar hapus massal pada `MasterTable`.
 */
export function DiscardRowButton({ url, id, name, onDone }: Props) {
    const t = useTranslation();
    const [confirming, setConfirming] = useState(false);

    const discard = () =>
        router.delete(url, {
            data: { ids: [id] },
            preserveScroll: true,
            onSuccess: onDone,
        });

    return (
        <>
            <Button
                type="button"
                variant="outline"
                onClick={() => setConfirming(true)}
            >
                {t('master_data.form.discard')}
            </Button>
            <AlertDialog open={confirming} onOpenChange={setConfirming}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            {t('master_data.form.discard_confirm_title', {
                                name,
                            })}
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            {t('master_data.table.discard_confirm_body')}
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>
                            {t('master_data.table.cancel')}
                        </AlertDialogCancel>
                        <AlertDialogAction onClick={discard}>
                            {t('master_data.table.discard')}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </>
    );
}
