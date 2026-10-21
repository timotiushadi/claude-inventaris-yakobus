import { Link } from '@inertiajs/react';
import { Fragment } from 'react';
import {
    Breadcrumb,
    BreadcrumbItem,
    BreadcrumbLink,
    BreadcrumbList,
    BreadcrumbSeparator,
} from '@/components/ui/breadcrumb';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useTranslation } from '@/lib/translations';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

/**
 * Remah roti. SEMUA butir, termasuk halaman yang sedang dibuka, adalah tautan
 * (butir terakhir ke URL halamannya sendiri; `aria-current="page"` hanya bila URL butir cocok dengan URL halaman, bukan karena posisinya; keputusan
 * pemilik 20 Oktober 2026, issue #192 R4). Dulu butir terakhir memakai
 * `BreadcrumbPage`, sebuah `<span>` tanpa href, jadi tidak bisa diklik.
 */
export function Breadcrumbs({
    breadcrumbs,
}: {
    breadcrumbs: BreadcrumbItemType[];
}) {
    const t = useTranslation();
    const { isCurrentUrl } = useCurrentUrl();
    // Hanya butir terakhir yang cocok dengan URL halaman yang bertanda; layar
    // yang butir terakhirnya bukan dirinya sendiri (mis. Pengguna) tidak berbohong.
    const currentIndex = breadcrumbs.findLastIndex((item) =>
        isCurrentUrl(item.href),
    );

    return (
        <>
            {breadcrumbs.length > 0 && (
                <Breadcrumb>
                    <BreadcrumbList>
                        {breadcrumbs.map((item, index) => {
                            const isLast = index === breadcrumbs.length - 1;
                            const title =
                                item.titleKey !== undefined
                                    ? t(item.titleKey)
                                    : item.title;

                            return (
                                <Fragment key={index}>
                                    <BreadcrumbItem>
                                        <BreadcrumbLink
                                            asChild
                                            className={
                                                isLast
                                                    ? 'text-foreground'
                                                    : undefined
                                            }
                                        >
                                            <Link
                                                href={item.href}
                                                aria-current={
                                                    index === currentIndex
                                                        ? 'page'
                                                        : undefined
                                                }
                                                className="inline-flex min-h-11 items-center underline-offset-2 hover:underline md:min-h-0"
                                            >
                                                {title}
                                            </Link>
                                        </BreadcrumbLink>
                                    </BreadcrumbItem>
                                    {!isLast && <BreadcrumbSeparator />}
                                </Fragment>
                            );
                        })}
                    </BreadcrumbList>
                </Breadcrumb>
            )}
        </>
    );
}
