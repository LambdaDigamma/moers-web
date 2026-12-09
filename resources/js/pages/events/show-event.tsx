import { AutoDateRange } from '@/components/auto-timerange';
import { BackLink } from '@/components/back-link';
import { CrestPattern } from '@/components/crest-pattern';
import { DefaultContainer } from '@/components/default-container';
import { EventCategoryBadge } from '@/components/event-category-badge';
import { OrganisationLogo } from '@/components/organisation-logo';
import { SeoHead } from '@/components/seo-head';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Heading } from '@/components/ui/heading';
import AppLayout from '@/layouts/app-layout';
import { formatCollectionLabel, getEventAddressLabel, getEventLocationLabel, getEventMapsUrl, getEventPrimaryLabel } from '@/lib/events';
import { EventRow } from '@/pages/events/event-row';
import { Link } from '@inertiajs/react';
import { ArrowUpRight, CalendarDays, CalendarPlus, ChevronLeft, Mail, MapPin, Phone } from 'lucide-react';
import { ReactNode } from 'react';
import Event = Modules.Events.Data.Event;

const ShowEvent = ({ event, backUrl }: { event: Event; backUrl: string }) => {
    const primaryLabel = getEventPrimaryLabel(event);
    const collectionLabel = formatCollectionLabel(event.collection);
    const locationLabel = getEventLocationLabel(event);
    const addressLabel = getEventAddressLabel(event);
    const mapsUrl = getEventMapsUrl(event);
    const description = event.description?.trim() ?? null;
    const normalizedDescription = description?.replace(/\s+/g, ' ').trim() ?? null;
    const normalizedExcerpt = event.excerpt?.replace(/\s+/g, ' ').trim() ?? null;
    const excerptRepeatsDescription =
        normalizedExcerpt != null && normalizedDescription?.startsWith(normalizedExcerpt.replace(/(\.\.\.|…)$/, '').trim());
    const leadText = event.teaser?.trim() || (normalizedExcerpt && !excerptRepeatsDescription ? event.excerpt : null);
    const organizerAddress = [event.organizerStreet, [event.organizerPostcode, event.organizerCity].filter(Boolean).join(' ')]
        .filter(Boolean)
        .join(', ');
    const hasOrganizerDetails = Boolean(
        event.organisationName ||
        event.organisationSlug ||
        organizerAddress ||
        event.organizerPhone ||
        event.organizerEmail ||
        event.organizerWebsite,
    );
    const hasOrganizerContact = Boolean(organizerAddress || event.organizerPhone || event.organizerEmail);
    const hasVisibleDate = event.showsDateComponent && event.startDate;
    const scheduleSummary = hasVisibleDate ? (
        <AutoDateRange
            start={event.startDate}
            end={event.endDate}
            showTime={event.showsTimeComponent}
            isMultiDay={event.isMultiDay}
        />
    ) : (
        'Termin offen'
    );
    const scheduleLabel =
        event.showsDateComponent && !event.showsTimeComponent ? 'Datum' : event.showsTimeComponent && !event.endDate ? 'Beginn' : 'Termin';

    return (
        <>
            <SeoHead
                title={event.name}
                description={leadText ?? description ?? `Details, Termin und Informationen zu ${event.name} in Moers.`}
                imageUrl={event.headerImageUrl}
                type="article"
            />

            <div className="bg-background min-h-screen">
                {/* Header Section */}
                <header className="border-border bg-crest-wash relative border-b py-8 md:py-10">
                    <CrestPattern />
                    <DefaultContainer className="relative">
                        <BackLink
                            href={backUrl}
                            label="Alle Veranstaltungen"
                            className="mb-4 flex"
                        />

                        <div className="grid gap-10 lg:grid-cols-[minmax(0,1fr)_400px]">
                            <div className="flex flex-col justify-center gap-5">
                                {(primaryLabel || collectionLabel) && (
                                    <div className="flex flex-wrap gap-2">
                                        {primaryLabel ? <EventCategoryBadge label={primaryLabel} /> : null}
                                        {collectionLabel && collectionLabel !== primaryLabel ? (
                                            <Badge variant="outline">{collectionLabel}</Badge>
                                        ) : null}
                                    </div>
                                )}

                                <div className="flex flex-col gap-2.5">
                                    {event.parentEvent && (
                                        <Link
                                            href={route('events.show', [event.parentEvent.id])}
                                            className="text-accent-700 dark:text-accent-400 inline-flex w-fit items-center gap-1 text-sm font-semibold underline-offset-4 hover:underline"
                                        >
                                            <ChevronLeft className="size-3.5" />
                                            Teil von: {event.parentEvent.name}
                                        </Link>
                                    )}
                                    <h1 className="font-display tracking-display text-3xl leading-[1.1] font-semibold text-balance sm:text-4xl">
                                        {event.name}
                                    </h1>
                                    {event.subtitle ? <p className="text-muted-foreground text-base leading-7">{event.subtitle}</p> : null}
                                </div>

                                {/* Sneak Peek Info */}
                                <div className="flex flex-wrap items-center gap-x-8 gap-y-3">
                                    <div className="flex items-center gap-2.5">
                                        <div className="border-border bg-muted flex size-10 shrink-0 items-center justify-center rounded-lg border">
                                            <CalendarDays className="text-muted-foreground size-5" />
                                        </div>
                                        <div>
                                            <p className="text-muted-foreground text-xs font-medium">Datum</p>
                                            <div className="text-foreground text-sm font-semibold">{scheduleSummary}</div>
                                        </div>
                                    </div>

                                    <div className="flex items-center gap-2.5">
                                        <div className="border-border bg-muted flex size-10 shrink-0 items-center justify-center rounded-lg border">
                                            <MapPin className="text-muted-foreground size-5" />
                                        </div>
                                        <div>
                                            <p className="text-muted-foreground text-xs font-medium">Ort</p>
                                            <p className="text-foreground text-sm font-semibold">
                                                {locationLabel ?? (event.isOnline ? 'Online' : 'Moers')}
                                            </p>
                                        </div>
                                    </div>
                                </div>

                                {event.cancelledAt ? (
                                    <div className="border-destructive/30 bg-destructive/10 text-destructive-foreground inline-flex w-fit items-center gap-2 rounded-lg border px-3 py-2 text-sm font-semibold">
                                        Absage: Diese Veranstaltung fällt leider aus.
                                    </div>
                                ) : null}
                            </div>

                            {event.headerImageUrl ? (
                                <div className="bg-muted relative aspect-[4/3] w-full overflow-hidden rounded-xl">
                                    <img
                                        src={event.headerImageUrl}
                                        alt={event.name}
                                        className="h-full w-full object-cover"
                                    />
                                </div>
                            ) : null}
                        </div>
                    </DefaultContainer>
                </header>

                <DefaultContainer className="py-8 md:py-10">
                    <div className="grid gap-10 lg:grid-cols-[minmax(0,1fr)_340px]">
                        {/* Main Content */}
                        <div className="flex min-w-0 flex-col gap-8">
                            {leadText ? (
                                <div>
                                    <p className="text-foreground max-w-3xl text-lg leading-8">{leadText}</p>
                                </div>
                            ) : null}

                            <section className="flex flex-col gap-3">
                                <Heading
                                    level={2}
                                    className="text-xl"
                                >
                                    Über die Veranstaltung
                                </Heading>
                                <p className="text-muted-foreground max-w-3xl leading-7 whitespace-pre-line">
                                    {description ?? 'Zu dieser Veranstaltung liegt derzeit noch keine ausführliche Beschreibung vor.'}
                                </p>
                            </section>

                            {event.artists.length > 0 ? (
                                <section className="border-border flex flex-col gap-3 border-t pt-8">
                                    <Heading
                                        level={2}
                                        className="text-xl"
                                    >
                                        Mitwirkende
                                    </Heading>
                                    <div className="flex flex-wrap gap-2">
                                        {event.artists.map((artist) => (
                                            <Badge
                                                key={artist}
                                                variant="outline"
                                                className="px-2.5 py-1 text-sm"
                                            >
                                                {artist}
                                            </Badge>
                                        ))}
                                    </div>
                                </section>
                            ) : null}

                            {event.subEvents && event.subEvents.length > 0 && (
                                <section className="border-border flex flex-col gap-3 border-t pt-8">
                                    <div className="flex items-center justify-between gap-4">
                                        <Heading
                                            level={2}
                                            className="text-xl"
                                        >
                                            Programm
                                        </Heading>
                                        <span className="text-muted-foreground text-sm">{event.subEvents.length} Termine</span>
                                    </div>
                                    <div className="divide-border border-border bg-card divide-y overflow-hidden rounded-xl border">
                                        {event.subEvents.map((subEvent) => (
                                            <EventRow
                                                key={subEvent.id}
                                                event={subEvent}
                                                showParent={false}
                                            />
                                        ))}
                                    </div>
                                </section>
                            )}
                        </div>

                        {/* Sidebar */}
                        <aside className="flex flex-col gap-4">
                            <Card className="gap-0 py-0">
                                <CardHeader className="px-5 pt-5 pb-2">
                                    <CardTitle className="text-foreground text-sm font-semibold">Informationen</CardTitle>
                                </CardHeader>
                                <CardContent className="space-y-5 px-5 pt-2 pb-5">
                                    <div className="space-y-4">
                                        <DetailItem
                                            icon={<CalendarDays className="size-4" />}
                                            label={scheduleLabel}
                                            value={scheduleSummary}
                                        />
                                        <DetailItem
                                            icon={<MapPin className="size-4" />}
                                            label="Anschrift"
                                            value={addressLabel ?? locationLabel ?? (event.isOnline ? 'Online-Veranstaltung' : 'Noch nicht bekannt')}
                                        />
                                    </div>

                                    <div className="flex flex-col gap-2">
                                        {event.calendarUrl ? (
                                            <Button
                                                asChild
                                                className="w-full justify-start"
                                            >
                                                <a
                                                    href={event.calendarUrl}
                                                    download={`${event.name}.ics`}
                                                >
                                                    <CalendarPlus data-icon="inline-start" />
                                                    Termin speichern
                                                </a>
                                            </Button>
                                        ) : null}

                                        {mapsUrl ? (
                                            <Button
                                                asChild
                                                variant="outline"
                                                className="w-full justify-start"
                                            >
                                                <a
                                                    href={mapsUrl}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                >
                                                    <MapPin data-icon="inline-start" />
                                                    Anfahrt planen
                                                </a>
                                            </Button>
                                        ) : null}

                                        {event.url ? (
                                            <Button
                                                asChild
                                                variant="outline"
                                                className="w-full justify-start"
                                            >
                                                <a
                                                    href={event.url}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                >
                                                    <ArrowUpRight data-icon="inline-start" />
                                                    Website besuchen
                                                </a>
                                            </Button>
                                        ) : null}
                                    </div>
                                </CardContent>
                            </Card>

                            {hasOrganizerDetails ? (
                                <Card className="gap-0 py-0">
                                    <CardHeader className="px-5 pt-5 pb-2">
                                        <CardTitle className="text-foreground text-sm font-semibold">Veranstalter</CardTitle>
                                    </CardHeader>
                                    <CardContent className="space-y-5 px-5 pt-2 pb-5">
                                        <div className="flex items-center gap-3">
                                            <OrganisationLogo
                                                name={event.organisationName ?? 'Organisation'}
                                                logoPath={event.organisationLogoPath}
                                                className="size-11 text-base"
                                            />

                                            <div className="min-w-0 flex-1">
                                                <p className="text-foreground truncate text-sm font-semibold">
                                                    {event.organisationName ?? 'Organisation'}
                                                </p>
                                                {event.organisationSlug ? (
                                                    <Link
                                                        href={route('organisations.show', [event.organisationSlug])}
                                                        className="text-muted-foreground hover:text-foreground mt-0.5 inline-flex items-center gap-1 text-sm underline-offset-4 hover:underline"
                                                    >
                                                        Profil anzeigen
                                                        <ArrowUpRight className="size-3.5" />
                                                    </Link>
                                                ) : null}
                                            </div>
                                        </div>

                                        {hasOrganizerContact ? (
                                            <div className="border-border space-y-4 border-t pt-5">
                                                {organizerAddress ? (
                                                    <DetailItem
                                                        icon={<MapPin className="size-4" />}
                                                        label="Anschrift"
                                                        value={organizerAddress}
                                                    />
                                                ) : null}
                                                {event.organizerPhone ? (
                                                    <DetailItem
                                                        icon={<Phone className="size-4" />}
                                                        label="Telefon"
                                                        value={
                                                            <a
                                                                href={`tel:${event.organizerPhone}`}
                                                                className="underline-offset-4 hover:underline"
                                                            >
                                                                {event.organizerPhone}
                                                            </a>
                                                        }
                                                    />
                                                ) : null}
                                                {event.organizerEmail ? (
                                                    <DetailItem
                                                        icon={<Mail className="size-4" />}
                                                        label="E-Mail"
                                                        value={
                                                            <a
                                                                href={`mailto:${event.organizerEmail}`}
                                                                className="underline-offset-4 hover:underline"
                                                            >
                                                                {event.organizerEmail}
                                                            </a>
                                                        }
                                                    />
                                                ) : null}
                                            </div>
                                        ) : null}
                                    </CardContent>
                                </Card>
                            ) : null}
                        </aside>
                    </div>
                </DefaultContainer>
            </div>
        </>
    );
};

function DetailItem({ icon, label, value }: { icon: ReactNode; label: string; value: ReactNode }) {
    return (
        <div className="space-y-1">
            <div className="text-muted-foreground flex items-center gap-2 text-xs font-medium">
                <span className="text-muted-foreground">{icon}</span>
                <span>{label}</span>
            </div>
            <div className="text-foreground text-sm leading-relaxed font-medium">{value}</div>
        </div>
    );
}

ShowEvent.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;

export default ShowEvent;
