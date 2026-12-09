import appStoreBadge from '@/../images/badges/app-store-de.svg';
import googlePlayBadge from '@/../images/badges/google-play-de.png';
import { cn } from '@/lib/utils';

/** The official German store badges, served from this site so that loading the page sends nothing to Apple or Google. */
const badges = {
    ios: { src: appStoreBadge, alt: 'Laden im App Store' },
    android: { src: googlePlayBadge, alt: 'Jetzt bei Google Play' },
};

export function MobileAppBadge({ href, platform, className }: { href: string; platform: 'ios' | 'android'; className?: string }) {
    const badge = badges[platform];

    return (
        <a
            href={href}
            target="_blank"
            rel="noreferrer"
            className={cn(
                'focus-visible:outline-ring inline-flex rounded-[9px] transition hover:opacity-80 focus-visible:outline-2 focus-visible:outline-offset-2 active:scale-95',
                className,
            )}
        >
            <img
                src={badge.src}
                alt={badge.alt}
                className="h-11 w-auto sm:h-12"
            />
        </a>
    );
}
