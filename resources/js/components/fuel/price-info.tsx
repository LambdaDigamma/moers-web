import { Button } from '@/components/ui/button';
import { type FuelTips, type Grade, type Station, address, berlinDate, currentPrice, formatPrice, gradeKeys, grades } from '@/lib/fuel';
import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import { useEffect, useState } from 'react';

export function Price({ value }: { value: number | null | undefined }) {
    if (!value) return <span aria-label="Kein Preis">–</span>;
    const formatted = formatPrice(value);
    return (
        <span className="whitespace-nowrap tabular-nums">
            <span aria-hidden="true">
                {formatted.slice(0, -1)}
                <sup className="text-[0.68em]">{formatted.slice(-1)}</sup>
            </span>
            <span className="sr-only">{formatted}</span>
        </span>
    );
}

export function GradeSelector({ grade, onChange }: { grade: Grade; onChange: (grade: Grade) => void }) {
    return (
        <div
            role="group"
            aria-label="Kraftstoff"
            className="bg-background inline-flex gap-1 rounded-xl border p-1 shadow-xs"
        >
            {gradeKeys.map((key) => (
                <Button
                    key={key}
                    type="button"
                    aria-pressed={key === grade}
                    variant={grade === key ? 'default' : 'ghost'}
                    className="min-w-16 rounded-lg px-4"
                    onClick={() => onChange(key)}
                >
                    {grades[key]}
                </Button>
            ))}
        </div>
    );
}

export function PriceTime({ at, stale }: { at: string; stale: boolean }) {
    const [expired, setExpired] = useState<string | null>(null);
    useEffect(() => {
        if (stale) return;
        const timer = window.setTimeout(() => setExpired(at), Math.max(0, Date.parse(at) + 300000 - Date.now()));
        return () => window.clearTimeout(timer);
    }, [at, stale]);
    const old = stale || expired === at;
    return (
        <time
            dateTime={at}
            className={cn(old && 'text-warning font-medium')}
        >
            {old ? 'Veraltet · Stand ' : 'Stand '}
            {berlinDate(at, old ? { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' } : { timeStyle: 'short' })} Uhr
        </time>
    );
}

export function StationPrices({ station, grade, details = false }: { station: Station; grade: Grade; details?: boolean }) {
    return (
        <div
            className="flex flex-col gap-5 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between"
            aria-live="polite"
        >
            {details && (
                <div className="min-w-0 flex-1 sm:min-w-52">
                    <h2 className="font-display tracking-title text-lg leading-tight font-semibold">{station.name}</h2>
                    <p className="text-muted-foreground mt-1 text-sm">{address(station)}</p>
                </div>
            )}
            {station.is_open ? (
                <dl className="flex items-center justify-between gap-5 sm:gap-7">
                    {gradeKeys.map((key) => (
                        <div
                            key={key}
                            className={cn('flex flex-col gap-0.5', key !== grade && 'text-muted-foreground')}
                        >
                            <dt className="text-sm font-medium">{grades[key]}</dt>
                            <dd className="font-display tracking-heading text-xl font-semibold tabular-nums">
                                <Price value={currentPrice(station, key)} />{' '}
                                {currentPrice(station, key) && <span className="font-sans text-xs font-normal">€/l</span>}
                            </dd>
                        </div>
                    ))}
                </dl>
            ) : (
                <p className="text-muted-foreground text-sm">{station.is_open === false ? 'Geschlossen' : 'Keine aktuellen Preise verfügbar'}</p>
            )}
            {details && (
                <Button
                    asChild
                    size="lg"
                >
                    <Link href={route('fuel.show', { station: station.id, grade })}>
                        Details und Verlauf <ArrowRight />
                    </Link>
                </Button>
            )}
        </div>
    );
}

const weekdays = ['Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'];

export function CheapestHours({ tips, grade }: { tips: FuelTips | null; grade: Grade }) {
    if (!tips || !tips.grades[grade].length) return null;
    return (
        <section
            className="mt-10"
            aria-labelledby="cheap-hours"
        >
            <h2
                id="cheap-hours"
                className="font-display tracking-heading text-2xl font-semibold"
            >
                Wann war {grades[grade]} am günstigsten?
            </h2>
            <p className="text-muted-foreground mt-1 text-sm">
                Stundenmittel in Moers vom {berlinDate(tips.from)} bis {berlinDate(tips.to)}
            </p>
            <ul className="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-7">
                {tips.grades[grade].map((tip) => (
                    <li
                        key={tip.weekday}
                        className="flex flex-col gap-1 rounded-xl border p-4"
                    >
                        <span className="text-muted-foreground text-sm">{weekdays[tip.weekday - 1]}</span>
                        <strong className="font-display text-xl font-semibold">
                            {tip.hour}–{tip.hour + 1} Uhr
                        </strong>
                        <span className="tabular-nums">
                            <Price value={tip.price} /> €/l
                        </span>
                        <span className="text-muted-foreground text-xs">
                            {tip.weeks} Wochen{tip.weeks < 8 ? ' · vorläufig' : ''}
                        </span>
                    </li>
                ))}
            </ul>
            <p className="text-muted-foreground mt-3 max-w-3xl text-sm">
                Pro Wochentag zählt die günstigste Stunde mit Daten aus mindestens vier der letzten acht vollen Wochen. Eine Tankstelle zählt mit,
                wenn für mindestens 45 Minuten ein Preis vorlag.
            </p>
        </section>
    );
}

export function DataCredit({ archived = false }: { archived?: boolean }) {
    return (
        <p className="text-muted-foreground mt-6 text-sm leading-6 [&_a]:underline [&_a]:underline-offset-4">
            Preisdaten von <a href="https://creativecommons.tankerkoenig.de/">Tankerkönig</a> ·{' '}
            <a href="https://creativecommons.org/licenses/by/4.0/deed.de">CC BY 4.0</a>
            {archived && (
                <>
                    {' '}
                    · Archiv unter <a href="https://creativecommons.org/licenses/by-nc-sa/4.0/deed.de">CC BY-NC-SA 4.0</a>
                </>
            )}{' '}
            · Auswertung durch Mein Moers
        </p>
    );
}
