import { useForm } from '@inertiajs/react';
import { useRef } from 'react';
import IncomingGrantController from '@/actions/App/Http/Controllers/Movements/IncomingGrantController';
import {
    FormErrorBox,
    formLevelErrors,
} from '@/components/assets/child-items/form-parts';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/lib/translations';

type Props = {
    transferNumber: string;
    /** Judul kotak galat bila server menolak (mis. tenant penerima nonaktif). */
    errorTitle: string;
};

/**
 * Tombol Terima Hibah (SCR-F13 dan baris sisi tujuan SCR-F11, checkpoint 5.6b). Satu POST ke
 * `grants.incoming.receive` yang membuka draft Input Tunggal lalu mengalihkan ke wizard; kirim ganda dijaga
 * (ref + `processing`). Konflik 409 dan kegagalan konkurensi datang sebagai toast dari server; galat 422
 * (mis. tenant penerima nonaktif) tampil di bawah tombol sebagai kotak galat `role="alert"`. HANYA dirender
 * pemanggilnya bila server mengirim `receive_href` (bagi yang tidak berwenang tidak ada di DOM).
 */
export function ReceiveGrantButton({ transferNumber, errorTitle }: Props) {
    const t = useTranslation();
    const sending = useRef(false);
    const form = useForm({});
    const messages = formLevelErrors(form.errors, []);

    const submit = () => {
        if (form.processing || sending.current) {
            return;
        }

        sending.current = true;

        form.post(IncomingGrantController.receive(transferNumber).url, {
            preserveScroll: true,
            onFinish: () => {
                sending.current = false;
            },
        });
    };

    return (
        <div className="grid justify-items-start gap-1.5">
            <Button
                type="button"
                className="min-h-11"
                disabled={form.processing}
                aria-label={t('grant_receive.receive_aria', {
                    number: transferNumber,
                })}
                onClick={submit}
            >
                {form.processing
                    ? t('grant_receive.receiving')
                    : t('grant_receive.receive')}
            </Button>
            <FormErrorBox title={errorTitle} messages={messages} />
        </div>
    );
}
