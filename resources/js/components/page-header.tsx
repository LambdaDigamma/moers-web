import { BackLink } from '@/components/back-link';
import { CrestPattern } from '@/components/crest-pattern';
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
    /** `compact` for detail pages whose content matters more than their title, such as a single street's calendar. */
    size?: 'default' | 'compact';
}

export function PageHeader({ title, description, badge, backLink, actions, children, className, size = 'default' }: PageHeaderProps) {
    const isCompact = size === 'compact';

    return (
        <div className={cn('relative', className)}>
            <header className="border-border bg-crest-wash relative border-b">
                <CrestPattern />
                <DefaultContainer className={cn('relative flex flex-col gap-6', isCompact ? 'py-8 md:py-10' : 'py-10 md:py-12')}>
                    <div className="flex flex-col justify-between gap-6 lg:flex-row lg:items-end">
                        <div className="flex max-w-3xl min-w-0 flex-col gap-4">
                            {backLink && <BackLink {...backLink} />}
                            <div className="flex flex-col gap-2.5">
                                {badge && <div className="text-eyebrow text-accent-700 dark:text-accent-400">{badge}</div>}
                                <h1
                                    className={cn(
                                        'font-display tracking-display text-foreground leading-[1.1] font-semibold text-balance',
                                        isCompact ? 'text-3xl sm:text-4xl' : 'text-4xl lg:text-[44px]',
                                    )}
                                >
                                    {title}
                                </h1>
                                {description && <p className="text-muted-foreground max-w-2xl text-base leading-7">{description}</p>}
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
