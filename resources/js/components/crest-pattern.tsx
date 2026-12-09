import AppLogoIcon from '@/components/app-logo-icon';
import { DefaultContainer } from '@/components/default-container';

/**
 * Gold dots and a faint crest behind a page header. Render it first inside a `relative` header with `bg-crest-wash`,
 * and make the header's content `relative` so it paints above the pattern.
 */
export function CrestPattern() {
    return (
        <div
            aria-hidden="true"
            className="pointer-events-none absolute inset-0 overflow-hidden"
        >
            <div className="bg-crest-dots absolute inset-0" />
            <DefaultContainer className="relative h-full">
                <AppLogoIcon className="text-accent-600 dark:text-accent-500 absolute -top-10 -right-28 size-60 opacity-[0.13] sm:-right-8 md:-top-12 md:size-80 dark:opacity-[0.06]" />
            </DefaultContainer>
        </div>
    );
}
