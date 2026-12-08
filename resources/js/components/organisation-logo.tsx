import { cn } from '@/lib/utils';

/** Up to two initials of an organisation, such as `GK` for "Grafschafter Kulturverein e. V.". */
function initialsOf(name: string): string {
    return name
        .split(/\s+/)
        .filter((word) => /^\p{L}{2,}/u.test(word))
        .slice(0, 2)
        .map((word) => word[0].toLocaleUpperCase('de'))
        .join('');
}

/**
 * An organisation's logo, or its initials while it has none. Size and corner radius come from
 * `className`; the initials scale with the container's font size.
 */
export function OrganisationLogo({ name, logoPath, className }: { name: string; logoPath?: string | null; className?: string }) {
    return (
        <div
            className={cn(
                'border-border flex shrink-0 items-center justify-center overflow-hidden rounded-lg border',
                logoPath ? 'bg-white' : 'bg-muted text-muted-foreground font-display font-semibold',
                className,
            )}
            aria-hidden={logoPath ? undefined : true}
        >
            {logoPath ? (
                <img
                    src={logoPath}
                    alt={`Logo von ${name}`}
                    loading="lazy"
                    className="size-full object-contain p-[8%]"
                />
            ) : (
                initialsOf(name) || name.slice(0, 1).toLocaleUpperCase('de')
            )}
        </div>
    );
}
