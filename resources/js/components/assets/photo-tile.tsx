import { Button } from '@/components/ui/button';
import { useTranslation } from '@/lib/translations';

export function PhotoTile({
    url,
    primary,
    onPrimary,
    onRemove,
}: {
    url: string;
    primary: boolean;
    onPrimary: () => void;
    onRemove: () => void;
}) {
    const t = useTranslation();

    return (
        <div className="border-divider flex flex-col gap-2 border p-2">
            <img
                src={url}
                alt=""
                className="aspect-square w-full object-cover"
            />
            {primary ? (
                <p className="text-foreground text-xs font-bold">
                    {t('asset_create.fields.primary_photo')}
                </p>
            ) : (
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={onPrimary}
                >
                    {t('asset_create.fields.make_primary')}
                </Button>
            )}
            <Button
                type="button"
                size="sm"
                variant="outline"
                onClick={onRemove}
            >
                {t('asset_create.fields.remove_photo')}
            </Button>
        </div>
    );
}
