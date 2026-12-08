import { BackLink } from '@/components/back-link';
import { DefaultContainer } from '@/components/default-container';
import { cn } from '@/lib/utils';
import { ReactNode } from 'react';

interface PageHeaderProps {
    title: ReactNode;
    description?: ReactNode;
    badge?: ReactNode;
    backLink?: { href: string; label: string };
    actions?: ReactNode;
    children?: ReactNode;
    className?: string;
    /** `compact` for pages whose content matters more than their title, such as a single street's calendar. */
    size?: 'default' | 'compact';
}

export function PageHeader({ title, description, badge, backLink, actions, children, className, size = 'default' }: PageHeaderProps) {
    const isCompact = size === 'compact';

    return (
        <div className={cn('relative', className)}>
            <header className="border-border bg-background border-b">
                <DefaultContainer className={cn('flex flex-col', isCompact ? 'gap-6 py-8 md:py-10' : 'gap-8 py-12 md:py-16')}>
                    <div className="flex flex-col justify-between gap-6 lg:flex-row lg:items-end">
                        <div className={cn('flex max-w-3xl min-w-0 flex-col', isCompact ? 'gap-4' : 'gap-5')}>
                            {backLink && <BackLink {...backLink} />}
                            <div className={cn('flex flex-col', isCompact ? 'gap-2' : 'gap-3')}>
                                {badge && <div className="text-eyebrow text-accent-700 dark:text-accent-400">{badge}</div>}
                                <h1
                                    className={cn(
                                        'font-display tracking-display text-foreground leading-tight font-semibold',
                                        isCompact ? 'text-3xl sm:text-4xl' : 'text-4xl sm:text-5xl lg:text-[56px]',
                                    )}
                                >
                                    {title}
                                </h1>
                                {description && (
                                    <p className={cn('text-muted-foreground max-w-2xl leading-7', isCompact ? 'text-base' : 'text-base sm:text-lg')}>
                                        {description}
                                    </p>
                                )}
                            </div>
                        </div>
                        {actions && <div className="flex shrink-0 flex-wrap items-center gap-3">{actions}</div>}
                    </div>
                    {children && <div className="relative">{children}</div>}
                </DefaultContainer>
            </header>
        </div>
    );
}
