import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';

/**
 * Tones matched in order against the lowercased category with umlauts spelled out, because imported categories use
 * both spellings ("Märkte", "Maerkte"). Unknown categories keep the neutral badge so each colour keeps one meaning.
 */
const categoryTones: { keywords: string[]; className: string }[] = [
    { keywords: ['kinder', 'familie', 'jugend'], className: 'bg-orange-100 text-orange-800 dark:bg-orange-400/15 dark:text-orange-300' },
    { keywords: ['musik', 'konzert', 'jazz', 'chor'], className: 'bg-violet-100 text-violet-800 dark:bg-violet-400/15 dark:text-violet-300' },
    { keywords: ['markt', 'maerkt', 'basar'], className: 'bg-amber-100 text-amber-800 dark:bg-amber-400/15 dark:text-amber-300' },
    { keywords: ['theater', 'buehne', 'comedy', 'kabarett', 'tanz'], className: 'bg-rose-100 text-rose-800 dark:bg-rose-400/15 dark:text-rose-300' },
    {
        keywords: ['vortrag', 'lesung', 'information', 'weiterbildung', 'workshop', 'kurs', 'seminar'],
        className: 'bg-sky-100 text-sky-800 dark:bg-sky-400/15 dark:text-sky-300',
    },
    { keywords: ['fuehrung', 'rundgang', 'ausflug'], className: 'bg-lime-100 text-lime-800 dark:bg-lime-400/15 dark:text-lime-300' },
    { keywords: ['treffen', 'stammtisch'], className: 'bg-teal-100 text-teal-800 dark:bg-teal-400/15 dark:text-teal-300' },
    { keywords: ['sport', 'lauf'], className: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-400/15 dark:text-emerald-300' },
    { keywords: ['film', 'kino'], className: 'bg-indigo-100 text-indigo-800 dark:bg-indigo-400/15 dark:text-indigo-300' },
    { keywords: ['fest', 'feier', 'party', 'kirmes'], className: 'bg-fuchsia-100 text-fuchsia-800 dark:bg-fuchsia-400/15 dark:text-fuchsia-300' },
];

const toneClassNameOf = (label: string): string | undefined => {
    const normalizedLabel = label.toLowerCase().replaceAll('ä', 'ae').replaceAll('ö', 'oe').replaceAll('ü', 'ue').replaceAll('ß', 'ss');

    return categoryTones.find(({ keywords }) => keywords.some((keyword) => normalizedLabel.includes(keyword)))?.className;
};

/** Words the city's event import spells without umlauts, also inside combined categories such as "Event und Aktion, Maerkte". */
const umlautSpellings = new Map([
    ['Ausfluege', 'Ausflüge'],
    ['Maerkte', 'Märkte'],
    ['Stadtfuehrungen', 'Stadtführungen'],
]);

const displayLabelOf = (label: string): string => label.replace(/\p{L}+/gu, (word) => umlautSpellings.get(word) ?? word);

export function EventCategoryBadge({ label, className }: { label: string; className?: string }) {
    return (
        <Badge
            variant="secondary"
            className={cn(toneClassNameOf(label), className)}
        >
            {displayLabelOf(label)}
        </Badge>
    );
}
