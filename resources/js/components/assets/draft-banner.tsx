import { FilePen } from 'lucide-react';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { useTranslation } from '@/lib/translations';

/**
 * Pita draft Kanal 3 (FOUNDATION.md §4, UI Blueprint §4.4/§4.5). Selebar
 * halaman, bentuknya pita bergaris putus-putus -- sengaja tidak mirip badge
 * status (Kanal 1) maupun chip kondisi (Kanal 2), dan tidak berbagi kode
 * dengan keduanya. Tidak pernah dipakai untuk peringatan atau galat.
 */
export function DraftBanner() {
    const t = useTranslation();

    return (
        <Alert
            role="status"
            className="bg-surface text-foreground rounded-none border-x-0 border-y-2 border-dashed border-neutral-600"
        >
            <FilePen aria-hidden="true" />
            <AlertDescription className="text-foreground">
                <p>
                    <span className="font-extrabold tracking-wide">
                        {t('draft_banner.label')}
                    </span>
                    {' — '}
                    {t('draft_banner.text')}
                </p>
            </AlertDescription>
        </Alert>
    );
}
