import { Form } from '@inertiajs/react';
import { useId } from 'react';
import ScanController from '@/actions/App/Http/Controllers/Scan/ScanController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/lib/translations';

type Props = {
    /** Galat `code` dari server (props errors); ditampilkan di bawah input. */
    error?: string;
};

/**
 * Input nomor aset manual SCR-D01. Selalu tampil: izin kamera ditolak, tidak
 * ada kamera, API tidak didukung, atau konteks tidak aman (HTTP) tidak boleh
 * menutup jalan masuk ini (keputusan pemilik, 4.6). Kode dikirim apa adanya;
 * pembedaan nomor aset / URL ruangan hanya di server (`ScanCodeResolver`).
 */
export function ManualCodeForm({ error }: Props) {
    const t = useTranslation();
    const inputId = useId();
    const hintId = useId();
    const errorId = useId();

    return (
        <Form
            {...ScanController.resolve.form()}
            options={{ preserveScroll: true }}
            className="grid gap-2"
        >
            {({ processing }) => (
                <>
                    <Label htmlFor={inputId}>
                        {t('asset_scan.manual_label')}
                    </Label>
                    <div className="flex gap-2">
                        <Input
                            id={inputId}
                            name="code"
                            type="text"
                            inputMode="text"
                            autoComplete="off"
                            autoCapitalize="characters"
                            spellCheck={false}
                            required
                            placeholder={t('asset_scan.manual_placeholder')}
                            aria-invalid={error ? true : undefined}
                            aria-describedby={
                                error ? `${hintId} ${errorId}` : hintId
                            }
                            className="min-h-11 flex-1 font-mono"
                        />
                        <Button
                            type="submit"
                            disabled={processing}
                            className="min-h-11"
                        >
                            {t('asset_scan.submit')}
                        </Button>
                    </div>
                    <p id={hintId} className="text-foreground text-xs">
                        {t('asset_scan.manual_hint')}
                    </p>
                    <InputError id={errorId} message={error} role="alert" />
                </>
            )}
        </Form>
    );
}
