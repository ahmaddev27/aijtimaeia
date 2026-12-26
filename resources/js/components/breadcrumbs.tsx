import { Link } from '@inertiajs/react';
import { Fragment } from 'react';
import {
    Breadcrumb,
    BreadcrumbItem,
    BreadcrumbLink,
    BreadcrumbList,
    BreadcrumbPage,
    BreadcrumbSeparator,
} from '@/components/ui/breadcrumb';
import { cn } from '@/lib/utils';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

/** A list page's trail is one crumb that repeats its heading; only deeper pages need it. */
export const hasBreadcrumbTrail = (
    breadcrumbs: BreadcrumbItemType[],
): boolean => breadcrumbs.length > 1;

/**
 * The trail stays on one line, inside the header: long titles are cut, the current page's first because the heading
 * under it repeats it. A phone shows only the direct parent; the bottom bar has the rest.
 */
export function Breadcrumbs({
    breadcrumbs,
}: {
    breadcrumbs: BreadcrumbItemType[];
}) {
    return (
        <>
            {hasBreadcrumbTrail(breadcrumbs) && (
                <Breadcrumb className="min-w-0 flex-1">
                    <BreadcrumbList className="flex-nowrap">
                        {breadcrumbs.map((item, index) => {
                            const isLast = index === breadcrumbs.length - 1;
                            const isDistant = index < breadcrumbs.length - 2;

                            return (
                                <Fragment key={index}>
                                    <BreadcrumbItem
                                        className={cn(
                                            isLast
                                                ? 'min-w-0'
                                                : 'max-w-[60%] shrink-0',
                                            isDistant && 'max-sm:hidden',
                                        )}
                                    >
                                        {isLast ? (
                                            <BreadcrumbPage className="truncate">
                                                {item.title}
                                            </BreadcrumbPage>
                                        ) : (
                                            <BreadcrumbLink
                                                asChild
                                                className="min-w-0"
                                            >
                                                <Link href={item.href}>
                                                    <span className="truncate">
                                                        {item.title}
                                                    </span>
                                                </Link>
                                            </BreadcrumbLink>
                                        )}
                                    </BreadcrumbItem>
                                    {!isLast && (
                                        <BreadcrumbSeparator
                                            className={cn(
                                                'shrink-0',
                                                isDistant && 'max-sm:hidden',
                                            )}
                                        />
                                    )}
                                </Fragment>
                            );
                        })}
                    </BreadcrumbList>
                </Breadcrumb>
            )}
        </>
    );
}
