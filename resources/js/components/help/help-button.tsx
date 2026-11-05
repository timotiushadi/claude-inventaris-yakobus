import { usePage } from '@inertiajs/react';
import { CircleHelp } from 'lucide-react';
import { useRef } from 'react';
import {
    menuContentClass,
    menuItemClass,
    useDeferredMenuAction,
} from '@/components/assets/asset-menu';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useTour } from '@/hooks/use-tour';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';
import type { HelpTour } from '@/types';

type Props = {
    /** Desktop menampilkan teks "Bantuan" di samping ikon; ponsel hanya ikon. */
    showLabel?: boolean;
    className?: string;
};

const buttonClass =
    'focus-visible:ring-accent hover:bg-ink/[0.07] flex min-h-11 min-w-11 items-center justify-center gap-2 px-2 text-[13px] focus-visible:ring-2 focus-visible:outline-none';

/**
 * Tombol Bantuan (UI Blueprint §4.1/§4.2, ADR-0014). Dirender satu cabang
 * oleh `DesktopTopBar` atau `MobileHeader`, keduanya di layout persisten.
 * TIDAK dirender sama sekali bila server tidak mengirim `help.intro`
 * (layar tanpa tur untuk pengguna ini): tombol tanpa isi hanya membingungkan.
 */
export function HelpButton(props: Props) {
    const { help } = usePage().props;
    const tours = help?.intro ?? [];

    if (tours.length === 0) {
        return null;
    }

    return <HelpControl tours={tours} {...props} />;
}

/**
 * Satu tur = tombol langsung; lebih dari satu = menu pilihan. Memulai tur dari
 * menu lewat `useDeferredMenuAction`: tur dimulai SETELAH menu tertutup dan
 * fokus kembali ke pemicu, bukan berebut fokus dengan menu yang sedang menutup.
 */
function HelpControl({
    tours,
    showLabel = false,
    className,
}: Props & { tours: HelpTour[] }) {
    const t = useTranslation();
    const buttonRef = useRef<HTMLButtonElement>(null);
    const { start, announcement } = useTour(buttonRef);
    const deferred = useDeferredMenuAction();
    const single = tours.length === 1;

    const content = (
        <>
            <CircleHelp aria-hidden="true" className="size-5" />
            {showLabel && <span>{t('help.button')}</span>}
        </>
    );

    return (
        <>
            {single ? (
                <button
                    ref={buttonRef}
                    type="button"
                    aria-label={t('help.button_label')}
                    onClick={() => void start(tours[0].id)}
                    className={cn(buttonClass, className)}
                >
                    {content}
                </button>
            ) : (
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <button
                            ref={buttonRef}
                            type="button"
                            aria-label={t('help.menu_label')}
                            className={cn(buttonClass, className)}
                        >
                            {content}
                        </button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        align="end"
                        collisionPadding={8}
                        className={menuContentClass}
                        onCloseAutoFocus={deferred.run}
                    >
                        {tours.map((tour) => (
                            <DropdownMenuItem
                                key={tour.id}
                                className={menuItemClass}
                                onSelect={() =>
                                    deferred.defer(() => void start(tour.id))
                                }
                            >
                                {tour.title}
                            </DropdownMenuItem>
                        ))}
                    </DropdownMenuContent>
                </DropdownMenu>
            )}
            <span role="status" aria-live="polite" className="sr-only">
                {announcement}
            </span>
        </>
    );
}
