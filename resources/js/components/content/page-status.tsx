import { cn } from '@/lib/utils';

/** Where a page stands in one site: live, live with saved changes not yet published, or offline. */
export type PageStatus = 'published' | 'changed' | 'draft';

export const pageStatusLabels: Record<PageStatus, string> = {
    published: 'Veröffentlicht',
    changed: 'Unveröffentlichte Änderungen',
    draft: 'Entwurf',
};

export function pageStatusOf(published: boolean, hasWorkingCopy: boolean): PageStatus {
    if (!published) {
        return 'draft';
    }

    return hasWorkingCopy ? 'changed' : 'published';
}

/** A dot for the status: green when live, amber with unpublished changes, a gray ring when offline. */
export function StatusDot({ status, className }: { status: PageStatus; className?: string }) {
    return (
        <span
            className={cn(
                'inline-block size-2.5 shrink-0 rounded-full',
                status === 'published' && 'bg-green-600 dark:bg-green-500',
                status === 'changed' && 'bg-amber-500',
                status === 'draft' && 'border-muted-foreground/60 border-2',
                className,
            )}
            role="img"
            aria-label={pageStatusLabels[status]}
            title={pageStatusLabels[status]}
        />
    );
}
