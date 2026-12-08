import { DefaultContainer } from '@/components/default-container';
import { PageHeader } from '@/components/page-header';
import { RubbishStreetSearch } from '@/components/rubbish-street-search';
import { SeoHead } from '@/components/seo-head';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { usePrimaryRubbishStreet } from '@/hooks/use-primary-rubbish-street';
import AppLayout from '@/layouts/app-layout';
import { dayDifference, dayKey } from '@/lib/date';
import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';
import { CalendarPlus, ChevronLeft, ChevronRight, Download, Star, Trash2 } from 'lucide-react';
import { ReactNode, useEffect, useState } from 'react';

type PickupItem = {
    date: string;
    type: 'organic' | 'paper' | 'residual' | 'plastic' | 'cuttings';
};

type PickupGroup = {
    date: string;
    items: PickupItem[];
};

type RubbishShowProps = {
    street: {
        id: number;
        name: string;
        street_addition: string | null;
    };
    pickupGroups: PickupGroup[];
    downloads: {
        pdf_download_url: string;
        pdf_view_url: string;
        full_pdf_url: string;
        ics_download_url: string;
        ics_subscribe_url: string;
        apple_calendar_url: string;
        google_calendar_url: string;
        outlook_calendar_url: string;
    };
};

const weekdayLabels = ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];

/** Tinted pills with a colour dot: the text stays in the foreground colour, so every type reads in light and dark mode. */
const pickupMeta: Record<PickupItem['type'], { label: string; tintClass: string; dotClass: string }> = {
    residual: { label: 'Restmüll', tintClass: 'bg-waste-residual/8 dark:bg-waste-residual/12', dotClass: 'bg-waste-residual' },
    organic: { label: 'Biotonne', tintClass: 'bg-waste-organic/12 dark:bg-waste-organic/20', dotClass: 'bg-waste-organic' },
    paper: { label: 'Papier', tintClass: 'bg-waste-paper/10 dark:bg-waste-paper/20', dotClass: 'bg-waste-paper' },
    plastic: {
        label: 'Gelber Sack',
        tintClass: 'bg-waste-plastic/20 dark:bg-waste-plastic/15',
        dotClass: 'bg-waste-plastic ring-1 ring-black/15 ring-inset dark:ring-0',
    },
    cuttings: { label: 'Grünschnitt', tintClass: 'bg-waste-cuttings/12 dark:bg-waste-cuttings/20', dotClass: 'bg-waste-cuttings' },
};

function PickupPill({ type, className }: { type: PickupItem['type']; className?: string }) {
    const meta = pickupMeta[type];

    return (
        <span
            className={cn(
                'text-foreground inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs leading-5 font-medium',
                meta.tintClass,
                className,
            )}
        >
            <span className={cn('size-2 rounded-full', meta.dotClass)} />
            {meta.label}
        </span>
    );
}

/** "Heute", "Morgen" or "in 5 Tagen" for an upcoming calendar day. */
function relativeDayLabel(date: string): string | null {
    const days = dayDifference(date);

    if (days < 0) {
        return null;
    }

    return days === 0 ? 'Heute' : days === 1 ? 'Morgen' : `in ${days} Tagen`;
}

function formatLongDate(date: string): string {
    return new Intl.DateTimeFormat('de-DE', {
        weekday: 'long',
        day: '2-digit',
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(new Date(`${date}T00:00:00Z`));
}

/** The short weekday of a calendar day such as `2026-12-08`, as `Di`. */
function formatWeekday(date: string): string {
    return new Intl.DateTimeFormat('de-DE', { weekday: 'short', timeZone: 'UTC' }).format(new Date(`${date}T00:00:00Z`)).replace('.', '');
}

function formatMonthLabel(monthKey: string): string {
    return new Intl.DateTimeFormat('de-DE', {
        month: 'long',
        year: 'numeric',
    }).format(new Date(`${monthKey}-01T12:00:00`));
}

function buildCalendarDays(monthKey: string): Date[] {
    const [year, month] = monthKey.split('-').map(Number);
    const firstDay = new Date(year, month - 1, 1);
    const lastDay = new Date(year, month, 0);
    const firstWeekday = (firstDay.getDay() + 6) % 7;
    const lastWeekday = (lastDay.getDay() + 6) % 7;
    const start = new Date(year, month - 1, 1 - firstWeekday);
    const end = new Date(year, month - 1, lastDay.getDate() + (6 - lastWeekday));
    const days: Date[] = [];

    for (const cursor = new Date(start); cursor <= end; cursor.setDate(cursor.getDate() + 1)) {
        days.push(new Date(cursor));
    }

    return days;
}

function dateKey(date: Date): string {
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}

function RubbishShow({ street, pickupGroups, downloads }: RubbishShowProps) {
    const { primaryStreet, isLoaded, setPrimaryStreet, clearPrimaryStreet } = usePrimaryRubbishStreet();
    const isPrimaryStreet = primaryStreet?.id === street.id;
    const monthKeys = Array.from(new Set(pickupGroups.map((group) => group.date.slice(0, 7))));
    const [selectedMonth, setSelectedMonth] = useState(monthKeys[0] ?? '');
    const pickupMap = Object.fromEntries(pickupGroups.map((group) => [group.date, group.items]));
    const monthIndex = monthKeys.indexOf(selectedMonth);
    const calendarDays = selectedMonth ? buildCalendarDays(selectedMonth) : [];
    const todayKey = dayKey(new Date());
    const monthGroups = pickupGroups.filter((group) => group.date.startsWith(selectedMonth));
    const monthTypes = Array.from(new Set(monthGroups.flatMap((group) => group.items.map((item) => item.type))));

    useEffect(() => {
        if (!monthKeys.includes(selectedMonth)) {
            setSelectedMonth(monthKeys[0] ?? '');
        }
    }, [monthKeys, selectedMonth]);

    return (
        <>
            <SeoHead
                title={`Abfallkalender ${street.name}`}
                description={`Abholtermine für ${street.name} in Moers. Zeige die nächsten Termine an und lade den Kalender für deine Straße herunter.`}
            />

            <div className="bg-background min-h-screen">
                <PageHeader
                    size="compact"
                    badge={
                        <Link
                            href={route('rubbish.index')}
                            className="hover:text-accent-900 dark:hover:text-accent-300 flex items-center gap-1.5 transition-colors"
                        >
                            <ChevronLeft className="size-3.5" />
                            Abfallkalender Übersicht
                        </Link>
                    }
                    title={street.name}
                    description={street.street_addition || 'Abfallkalender und Terminübersicht'}
                    actions={
                        <div className="flex flex-wrap items-center gap-2 sm:gap-3">
                            {isLoaded ? (
                                <Button
                                    type="button"
                                    variant={isPrimaryStreet ? 'default' : 'outline'}
                                    size="sm"
                                    onClick={
                                        isPrimaryStreet
                                            ? clearPrimaryStreet
                                            : () =>
                                                  setPrimaryStreet({
                                                      id: street.id,
                                                      name: street.name,
                                                      street_addition: street.street_addition,
                                                  })
                                    }
                                    aria-pressed={isPrimaryStreet}
                                    className="h-9 px-3"
                                >
                                    <Star className={cn('size-4', isPrimaryStreet && 'fill-current')} />
                                    {isPrimaryStreet ? 'Gespeichert' : 'Meine Straße'}
                                </Button>
                            ) : null}

                            <div className="bg-border hidden h-6 w-px sm:block" />

                            <div className="flex items-center gap-2">
                                <Button
                                    asChild
                                    variant="outline"
                                    size="sm"
                                    className="h-9 px-3"
                                >
                                    <a
                                        href={downloads.pdf_download_url}
                                        target="_blank"
                                        rel="noreferrer"
                                        download
                                    >
                                        <Download className="size-4" />
                                        PDF
                                    </a>
                                </Button>

                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild>
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            className="h-9 px-3"
                                        >
                                            <CalendarPlus className="size-4" />
                                            Abonnieren
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent
                                        align="end"
                                        className="w-56"
                                    >
                                        <DropdownMenuLabel className="text-muted-foreground text-[10px] font-semibold tracking-wider uppercase">
                                            Downloads
                                        </DropdownMenuLabel>
                                        <DropdownMenuItem asChild>
                                            <a
                                                href={downloads.ics_download_url}
                                                download
                                                className="cursor-pointer"
                                            >
                                                ICS Kalenderdatei
                                            </a>
                                        </DropdownMenuItem>
                                        <DropdownMenuSeparator />
                                        <DropdownMenuLabel className="text-muted-foreground text-[10px] font-semibold tracking-wider uppercase">
                                            Kalender-Abo
                                        </DropdownMenuLabel>
                                        <DropdownMenuItem asChild>
                                            <a
                                                href={downloads.apple_calendar_url}
                                                className="cursor-pointer"
                                            >
                                                Apple Kalender
                                            </a>
                                        </DropdownMenuItem>
                                        <DropdownMenuItem asChild>
                                            <a
                                                href={downloads.google_calendar_url}
                                                target="_blank"
                                                rel="noreferrer"
                                                className="cursor-pointer"
                                            >
                                                Google Kalender
                                            </a>
                                        </DropdownMenuItem>
                                        <DropdownMenuItem asChild>
                                            <a
                                                href={downloads.outlook_calendar_url}
                                                target="_blank"
                                                rel="noreferrer"
                                                className="cursor-pointer"
                                            >
                                                Outlook / Web
                                            </a>
                                        </DropdownMenuItem>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </div>
                        </div>
                    }
                >
                    <div className="max-w-2xl">
                        <RubbishStreetSearch
                            activeStreet={street}
                            initialQuery={street.name}
                        />
                    </div>
                </PageHeader>

                <DefaultContainer className="py-8">
                    {pickupGroups.length === 0 ? (
                        <div className="border-border flex flex-col items-center justify-center rounded-xl border border-dashed px-6 py-16 text-center">
                            <Trash2 className="text-muted-foreground/60 size-10" />
                            <h2 className="text-foreground mt-4 text-base font-semibold">Keine Termine verfügbar</h2>
                            <p className="text-muted-foreground mt-1 text-sm">Für diese Straße wurden aktuell keine Abholtermine gefunden.</p>
                        </div>
                    ) : (
                        <div className="flex flex-col gap-4">
                            <div className="flex items-center justify-between gap-4">
                                <h2 className="font-display tracking-heading text-foreground text-xl font-semibold">
                                    {selectedMonth ? formatMonthLabel(selectedMonth) : ''}
                                    <span className="text-muted-foreground ml-2 text-sm font-normal">
                                        {monthGroups.length === 1 ? '1 Abholtag' : `${monthGroups.length} Abholtage`}
                                    </span>
                                </h2>
                                <div className="border-border bg-card flex items-center rounded-lg border p-0.5">
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        className="size-8"
                                        aria-label="Vorheriger Monat"
                                        disabled={monthIndex <= 0}
                                        onClick={() => setSelectedMonth(monthKeys[monthIndex - 1])}
                                    >
                                        <ChevronLeft className="size-4" />
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        className="size-8"
                                        aria-label="Nächster Monat"
                                        disabled={monthIndex >= monthKeys.length - 1}
                                        onClick={() => setSelectedMonth(monthKeys[monthIndex + 1])}
                                    >
                                        <ChevronRight className="size-4" />
                                    </Button>
                                </div>
                            </div>

                            <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]">
                                <ul className="border-border bg-card divide-border divide-y overflow-hidden rounded-xl border">
                                    {monthGroups.map((group) => {
                                        const isToday = group.date === todayKey;
                                        const relativeLabel = relativeDayLabel(group.date);

                                        return (
                                            <li
                                                key={group.date}
                                                className={cn(
                                                    'flex items-center gap-4 px-4 py-3',
                                                    isToday && 'bg-accent-500/[0.07] dark:bg-accent-500/10',
                                                )}
                                            >
                                                <div className="flex w-9 shrink-0 flex-col items-center leading-none">
                                                    <span
                                                        className={cn(
                                                            'text-[11px] font-semibold uppercase',
                                                            isToday ? 'text-accent-700 dark:text-accent-400' : 'text-muted-foreground',
                                                        )}
                                                    >
                                                        {formatWeekday(group.date)}
                                                    </span>
                                                    <span className="text-foreground mt-1 text-lg font-semibold tabular-nums">
                                                        {group.date.slice(8, 10)}
                                                    </span>
                                                </div>
                                                <div className="flex min-w-0 flex-1 flex-wrap gap-1.5">
                                                    {group.items.map((item, index) => (
                                                        <PickupPill
                                                            key={`${group.date}-${item.type}-${index}`}
                                                            type={item.type}
                                                        />
                                                    ))}
                                                </div>
                                                {relativeLabel && (
                                                    <span
                                                        className={cn(
                                                            'shrink-0 text-xs',
                                                            isToday ? 'text-accent-700 dark:text-accent-400 font-semibold' : 'text-muted-foreground',
                                                        )}
                                                    >
                                                        {relativeLabel}
                                                    </span>
                                                )}
                                            </li>
                                        );
                                    })}
                                </ul>

                                <section
                                    aria-label="Kalenderansicht"
                                    className="border-border bg-card flex flex-col gap-3 rounded-xl border p-4 lg:sticky lg:top-6"
                                >
                                    <div className="grid grid-cols-7">
                                        {weekdayLabels.map((label) => (
                                            <div
                                                key={label}
                                                className="text-muted-foreground text-center text-[11px] font-semibold tracking-wider uppercase"
                                            >
                                                {label}
                                            </div>
                                        ))}
                                    </div>
                                    <div className="bg-border border-border grid grid-cols-7 gap-px overflow-hidden rounded-lg border">
                                        {calendarDays.map((day) => {
                                            const key = dateKey(day);
                                            const isCurrentMonth = selectedMonth === key.slice(0, 7);
                                            const isToday = key === todayKey;
                                            const dayItems = isCurrentMonth ? (pickupMap[key] ?? []) : [];

                                            const cell = (
                                                <div
                                                    className={cn(
                                                        'flex h-12 flex-col justify-between p-1.5 sm:h-14',
                                                        isCurrentMonth ? 'bg-card' : 'bg-muted/50 dark:bg-background/60',
                                                        dayItems.length > 0 && 'hover:bg-muted dark:hover:bg-white/[0.04]',
                                                    )}
                                                >
                                                    <span
                                                        className={cn(
                                                            'flex size-6 items-center justify-center rounded-full text-xs tabular-nums',
                                                            isCurrentMonth ? 'text-foreground font-medium' : 'text-muted-foreground/60',
                                                            isToday && 'bg-accent-500 font-semibold text-zinc-950',
                                                        )}
                                                    >
                                                        {day.getDate()}
                                                    </span>
                                                    <div className="flex gap-1 px-1">
                                                        {dayItems.slice(0, 4).map((item, index) => (
                                                            <span
                                                                key={`${key}-${item.type}-${index}`}
                                                                className={cn('size-2 shrink-0 rounded-full', pickupMeta[item.type].dotClass)}
                                                            />
                                                        ))}
                                                    </div>
                                                </div>
                                            );

                                            if (dayItems.length === 0) {
                                                return <div key={key}>{cell}</div>;
                                            }

                                            return (
                                                <Tooltip key={key}>
                                                    <TooltipTrigger asChild>
                                                        <div>{cell}</div>
                                                    </TooltipTrigger>
                                                    <TooltipContent
                                                        className="bg-popover text-popover-foreground border-border max-w-60 rounded-lg border px-3 py-2.5 text-left shadow-md [&_svg]:hidden!"
                                                        side="top"
                                                    >
                                                        <div className="flex flex-col gap-2">
                                                            <div className="text-xs font-semibold">{formatLongDate(key)}</div>
                                                            <div className="flex flex-wrap gap-1.5">
                                                                {dayItems.map((item, index) => (
                                                                    <PickupPill
                                                                        key={`${key}-${item.type}-${index}`}
                                                                        type={item.type}
                                                                    />
                                                                ))}
                                                            </div>
                                                        </div>
                                                    </TooltipContent>
                                                </Tooltip>
                                            );
                                        })}
                                    </div>
                                    {monthTypes.length > 0 && (
                                        <ul className="text-muted-foreground flex flex-wrap gap-x-4 gap-y-1.5 text-xs">
                                            {monthTypes.map((type) => (
                                                <li
                                                    key={type}
                                                    className="flex items-center gap-1.5"
                                                >
                                                    <span className={cn('size-2 rounded-full', pickupMeta[type].dotClass)} />
                                                    {pickupMeta[type].label}
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                </section>
                            </div>
                        </div>
                    )}
                </DefaultContainer>
            </div>
        </>
    );
}

RubbishShow.layout = (page: ReactNode) => <AppLayout children={page} />;

export default RubbishShow;
