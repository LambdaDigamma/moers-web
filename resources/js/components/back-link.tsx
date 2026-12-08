import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';
import { ChevronLeft } from 'lucide-react';

interface BackLinkProps {
    href: string;
    label: string;
    className?: string;
}

/** The link above a page title that returns to the list or page the visitor came from. */
export function BackLink({ href, label, className }: BackLinkProps) {
    return (
        <Link
            href={href}
            className={cn(
                'text-muted-foreground hover:text-foreground focus-visible:outline-ring -ml-1 inline-flex w-fit items-center gap-1 rounded-sm text-sm font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-4',
                className,
            )}
        >
            <ChevronLeft className="size-4 shrink-0" />
            {label}
        </Link>
    );
}
