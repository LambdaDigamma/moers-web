import { DefaultContainer } from '@/components/default-container';
import { PageHeader } from '@/components/page-header';
import { RubbishStreetSearch } from '@/components/rubbish-street-search';
import { SeoHead } from '@/components/seo-head';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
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
import { dayKey } from '@/lib/date';
import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';
import { CalendarPlus, ChevronLeft, ChevronRight, Download, FileText, Leaf, Recycle, Star, Trash2 } from 'lucide-react';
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

const pickupMeta: Record<
    PickupItem['type'],
    {
        badgeClass: string;
        dotClass: string;
        icon: typeof Trash2;
        label: string;
    }
> = {
    residual: {
        label: 'Restmüll',
        icon: Trash2,
        badgeClass: 'bg-waste-residual text-background',
        dotClass: 'bg-waste-residual',
    },
    organic: {
        label: 'Biotonne',
        icon: Leaf,
        badgeClass: 'bg-waste-organic/10 text-waste-organic',
        dotClass: 'bg-waste-organic',
    },
    paper: {
        label: 'Papier',
        icon: FileText,
        badgeClass: 'bg-waste-paper/10 text-waste-paper',
        dotClass: 'bg-waste-paper',
    },
    plastic: {
        label: 'Gelber Sack',
        icon: Recycle,
        badgeClass: 'bg-waste-plastic/20 text-foreground',
        dotClass: 'bg-waste-plastic',
    },
    cuttings: {
        label: 'Grünschnitt',
        icon: Leaf,
        badgeClass: 'bg-waste-cuttings/10 text-waste-cuttings',
        dotClass: 'bg-waste-cuttings',
    },
};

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

const todayKey = dayKey(new Date());

function RubbishShow({ street, pickupGroups, downloads }: RubbishShowProps) {
    const { primaryStreet, isLoaded, setPrimaryStreet, clearPrimaryStreet } = usePrimaryRubbishStreet();
    const isPrimaryStreet = primaryStreet?.id === street.id;
    const monthKeys = Array.from(new Set(pickupGroups.map((group) => group.date.slice(0, 7))));
    const [selectedMonth, setSelectedMonth] = useState(monthKeys[0] ?? '');
    const pickupMap = Object.fromEntries(pickupGroups.map((group) => [group.date, group.items]));
    const monthIndex = monthKeys.indexOf(selectedMonth);
    const calendarDays = selectedMonth ? buildCalendarDays(selectedMonth) : [];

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
                                    className="h-9 px-3 sm:px-4"
                                >
                                    <Star className={cn('size-4', isPrimaryStreet && 'fill-current')} />
                                    {isPrimaryStreet ? 'Gespeichert' : 'Meine Straße'}
                                </Button>
                            ) : null}

                            <div className="hidden h-8 w-px bg-zinc-200 sm:block dark:bg-white/10" />

                            <div className="flex items-center gap-2">
                                <Button
                                    asChild
                                    variant="outline"
                                    size="sm"
                                    className="h-9 px-3 sm:px-4"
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
                                            className="h-9 px-3 sm:px-4"
                                        >
                                            <CalendarPlus className="size-4" />
                                            Abonnieren
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent
                                        align="end"
                                        className="w-56"
                                    >
                                        <DropdownMenuLabel className="text-[10px] font-semibold tracking-wider text-zinc-500 uppercase">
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
                                        <DropdownMenuLabel className="text-[10px] font-semibold tracking-wider text-zinc-500 uppercase">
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

                <DefaultContainer className="py-12">
                    {pickupGroups.length === 0 ? (
                        <div className="flex flex-col items-center justify-center rounded-xl border border-dashed border-zinc-300 py-24 text-center dark:border-white/10">
                            <Trash2 className="size-12 text-zinc-300 dark:text-zinc-700" />
                            <h3 className="text-foreground mt-4 text-lg font-semibold">Keine Termine verfügbar</h3>
                            <p className="text-muted-foreground mt-2 text-sm">Für diese Straße wurden aktuell keine Abholtermine gefunden.</p>
                        </div>
                    ) : (
                        <div className="space-y-8">
                            {/* Month Navigation - Spans full width */}
                            <div className="border-border bg-card flex items-center justify-between gap-4 rounded-xl border p-4">
                                <Button
                                    variant="ghost"
                                    size="lg"
                                    className="size-10"
                                    aria-label="Vorheriger Monat"
                                    disabled={monthIndex <= 0}
                                    onClick={() => setSelectedMonth(monthKeys[monthIndex - 1])}
                                >
                                    <ChevronLeft className="size-6" />
                                </Button>

                                <div className="font-display tracking-heading text-foreground text-2xl font-semibold">
                                    {selectedMonth ? formatMonthLabel(selectedMonth) : ''}
                                </div>

                                <Button
                                    variant="ghost"
                                    size="lg"
                                    className="size-10"
                                    aria-label="Nächster Monat"
                                    disabled={monthIndex >= monthKeys.length - 1}
                                    onClick={() => setSelectedMonth(monthKeys[monthIndex + 1])}
                                >
                                    <ChevronRight className="size-6" />
                                </Button>
                            </div>

                            <div className="grid gap-8 lg:grid-cols-12">
                                {/* Desktop: List */}
                                <div className="space-y-6 lg:col-span-5">
                                    <h2 className="text-foreground text-xl font-semibold">Termine in diesem Monat</h2>

                                    <div className="space-y-3">
                                        {pickupGroups
                                            .filter((group) => group.date.startsWith(selectedMonth))
                                            .map((group) => (
                                                <div
                                                    key={group.date}
                                                    className={cn(
                                                        'border-border bg-card flex items-center gap-4 rounded-lg border p-4 transition-colors',
                                                        group.date === todayKey && 'border-accent-500 bg-accent-50/30 ring-accent-500 ring-1',
                                                    )}
                                                >
                                                    <div className="border-border flex flex-col items-center border-r pr-4">
                                                        <div className="text-xs font-semibold text-zinc-400 uppercase">
                                                            {formatWeekday(group.date)}
                                                        </div>
                                                        <div className="text-xl font-semibold text-zinc-950 tabular-nums dark:text-white">
                                                            {group.date.slice(8, 10)}
                                                        </div>
                                                    </div>
                                                    <div className="flex flex-wrap gap-2">
                                                        {group.items.map((item, index) => (
                                                            <Badge
                                                                key={`${group.date}-${item.type}-${index}`}
                                                                className={cn(
                                                                    'rounded-full px-3 py-1 text-xs font-semibold',
                                                                    pickupMeta[item.type].badgeClass,
                                                                )}
                                                            >
                                                                <Trash2 className="mr-1.5 size-3" />
                                                                {pickupMeta[item.type].label}
                                                            </Badge>
                                                        ))}
                                                    </div>
                                                </div>
                                            ))}
                                    </div>
                                </div>

                                {/* Desktop: Calendar View */}
                                <Card className="gap-0 overflow-hidden py-0 shadow-none lg:sticky lg:top-6 lg:col-span-7 lg:self-start">
                                    <CardHeader className="border-border border-b px-6 py-4">
                                        <CardTitle className="text-base font-semibold">Kalenderansicht</CardTitle>
                                    </CardHeader>
                                    <CardContent className="p-6">
                                        {selectedMonth ? (
                                            <>
                                                <div className="mb-4 grid grid-cols-7 gap-1">
                                                    {weekdayLabels.map((label) => (
                                                        <div
                                                            key={label}
                                                            className="py-2 text-center text-[10px] font-semibold tracking-wider text-zinc-400 uppercase"
                                                        >
                                                            {label}
                                                        </div>
                                                    ))}
                                                </div>
                                                <div className="grid grid-cols-7 gap-px overflow-hidden rounded-xl border border-zinc-100 bg-zinc-100 dark:border-white/5 dark:bg-white/5">
                                                    {calendarDays.map((day) => {
                                                        const key = dateKey(day);
                                                        const isCurrentMonth = selectedMonth === key.slice(0, 7);
                                                        const isToday = key === todayKey;
                                                        const dayItems = pickupMap[key] || [];

                                                        const cell = (
                                                            <div
                                                                className={cn(
                                                                    'bg-card min-h-[80px] p-2 transition-colors',
                                                                    !isCurrentMonth ? 'bg-muted text-muted-foreground' : '',
                                                                    isToday &&
                                                                        'border-accent-500 bg-accent-50/30 ring-accent-500 dark:bg-accent-500/10 ring-2',
                                                                )}
                                                            >
                                                                <span
                                                                    className={cn(
                                                                        'text-sm font-medium',
                                                                        isToday && 'text-accent-700 dark:text-accent-400 font-semibold',
                                                                    )}
                                                                >
                                                                    {day.getDate()}
                                                                </span>
                                                                <div className="flex flex-wrap gap-1">
                                                                    {dayItems.slice(0, 3).map((item, index) => (
                                                                        <span
                                                                            key={`${key}-${item.type}-${index}`}
                                                                            className={cn('size-1.5 rounded-full', pickupMeta[item.type].dotClass)}
                                                                        />
                                                                    ))}
                                                                </div>
                                                            </div>
                                                        );

                                                        if (!isCurrentMonth || dayItems.length === 0) {
                                                            return <div key={key}>{cell}</div>;
                                                        }

                                                        return (
                                                            <Tooltip key={key}>
                                                                <TooltipTrigger asChild>
                                                                    <div>{cell}</div>
                                                                </TooltipTrigger>
                                                                <TooltipContent
                                                                    className="max-w-56 rounded-xl px-4 py-3 text-left"
                                                                    side="top"
                                                                >
                                                                    <div className="space-y-2">
                                                                        <div className="text-sm font-semibold">{formatLongDate(key)}</div>
                                                                        <div className="flex flex-wrap gap-1.5">
                                                                            {dayItems.map((item, index) => (
                                                                                <Badge
                                                                                    key={`${key}-${item.type}-${index}`}
                                                                                    className={cn(
                                                                                        'rounded-full px-2.5 py-1 text-[11px] font-medium',
                                                                                        pickupMeta[item.type].badgeClass,
                                                                                    )}
                                                                                >
                                                                                    {pickupMeta[item.type].label}
                                                                                </Badge>
                                                                            ))}
                                                                        </div>
                                                                    </div>
                                                                </TooltipContent>
                                                            </Tooltip>
                                                        );
                                                    })}
                                                </div>
                                            </>
                                        ) : null}
                                    </CardContent>
                                </Card>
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
