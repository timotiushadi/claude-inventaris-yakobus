import { Deferred, usePage } from '@inertiajs/react';
import { useTranslation } from '@/lib/translations';
import type {
    DashboardBlockDataByKey,
    DashboardBlockKey,
    DashboardDeferredBlock,
} from '@/types/dashboard';
import { BlockBody } from './block-body';
import { BlockCard } from './block-card';
import { BlockSkeleton } from './block-skeleton';

type Props<K extends DashboardBlockKey> = {
    blockKey: K;
};

/**
 * Satu blok Level 2/3, dimuat lewat deferred prop `dashboard.blocks.{key}`
 * milik kunci ini sendiri (bukan grup bersama -- lihat PHPDoc
 * `DashboardController::deferredBlocks()`) supaya blok cepat benar-benar
 * tidak menunggu blok lambat (ST-P1).
 *
 * `<Deferred>` hanya memutuskan kapan prop-nya sudah siap; nilainya sendiri
 * tetap dibaca lewat `usePage()` di sini begitu siap (perilaku bawaan
 * `@inertiajs/react`).
 */
export function DeferredBlock<K extends DashboardBlockKey>({
    blockKey,
}: Props<K>) {
    const t = useTranslation();

    return (
        <Deferred
            data={`dashboard.blocks.${blockKey}`}
            fallback={<BlockSkeleton />}
        >
            <ResolvedBlock
                blockKey={blockKey}
                title={t(`dashboard.blocks.${blockKey}.title`)}
            />
        </Deferred>
    );
}

function ResolvedBlock<K extends DashboardBlockKey>({
    blockKey,
    title,
}: {
    blockKey: K;
    title: string;
}) {
    const { dashboard } = usePage<{
        dashboard: {
            blocks: Record<
                string,
                DashboardDeferredBlock<DashboardBlockDataByKey[K]>
            >;
        };
    }>().props;
    const block = dashboard.blocks[blockKey];

    return (
        <BlockCard title={title} detailHref={block.detailHref}>
            <BlockBody blockKey={blockKey} data={block.data} />
        </BlockCard>
    );
}
