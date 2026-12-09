import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/date-format';
import { ExternalLink, Mail, Phone, TriangleAlert } from 'lucide-react';
import { ReactNode } from 'react';

export type ParkingFeedStatus = {
    updatedAt: string | null;
    isOutdated: boolean;
};

const cityContact = {
    office: 'Fachdienst Straßen- und Verkehrsplanung',
    email: 'Verkehrsplanung@Moers.de',
    phone: '02841 201-942',
    phoneHref: 'tel:+492841201942',
    pageUrl: 'https://www.moers.de/rathaus-politik/rathaus/dienstleistungen/parkleitsystem',
};

/**
 * Covers the occupancy while the city's Parkleitsystem sends no current data, and names the city's
 * office that can fix the feed. It disappears by itself once the feed reports again.
 */
export function ParkingDataOutdatedOverlay({ feed, children }: { feed: ParkingFeedStatus; children: ReactNode }) {
    if (!feed.isOutdated) {
        return children;
    }

    const lastReport = formatDate(feed.updatedAt, { dateStyle: 'long', timeStyle: 'short' });
    const mailHref = `mailto:${cityContact.email}?subject=${encodeURIComponent('Parkleitsystem liefert keine aktuellen Belegungsdaten')}&body=${encodeURIComponent(
        `Hallo,\n\ndas Parkleitsystem der Stadt Moers liefert ${lastReport ? `seit dem ${lastReport} Uhr ` : ''}keine aktuellen Belegungsdaten mehr. Könnten Sie die Datenübertragung bitte prüfen?\n\nVielen Dank`,
    )}`;

    return (
        <div className="grid">
            <div
                inert
                className="col-start-1 row-start-1 opacity-40 blur-[3px] grayscale select-none"
            >
                {children}
            </div>
            <div className="z-10 col-start-1 row-start-1 flex items-start justify-center">
                <section
                    aria-labelledby="parking-data-outdated-title"
                    className="border-border bg-card sticky top-6 mt-2 flex w-full max-w-[40rem] flex-col gap-5 rounded-xl border p-6 shadow-[0_24px_48px_-16px_rgb(0_0_0/0.25)] sm:p-7"
                >
                    <div className="flex items-start gap-4">
                        <div className="bg-warning/10 text-warning flex size-10 shrink-0 items-center justify-center rounded-lg">
                            <TriangleAlert className="size-5" />
                        </div>
                        <div className="flex min-w-0 flex-col gap-2">
                            <h2
                                id="parking-data-outdated-title"
                                className="font-display tracking-title text-lg leading-6 font-semibold"
                            >
                                Keine aktuellen Parkdaten
                            </h2>
                            <p className="text-muted-foreground text-[15px] leading-6">
                                Das Parkleitsystem der Stadt Moers liefert {lastReport ? `seit dem ${lastReport} Uhr` : 'derzeit'} keine aktuellen
                                Belegungsdaten. Die Zahlen darunter sind veraltet und zeigen nicht, wie viele Plätze gerade frei sind.
                            </p>
                            <p className="text-muted-foreground text-[15px] leading-6">
                                Die Daten kommen direkt von der Stadt, deshalb kann nur sie den Fehler beheben. Melde ihn gern beim{' '}
                                {cityContact.office}.
                            </p>
                        </div>
                    </div>
                    <div className="flex flex-wrap items-center gap-2 sm:pl-14">
                        <Button asChild>
                            <a href={mailHref}>
                                <Mail data-icon="inline-start" />
                                Stadt Moers kontaktieren
                            </a>
                        </Button>
                        <Button
                            asChild
                            variant="outline"
                        >
                            <a
                                href={cityContact.pageUrl}
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                <ExternalLink data-icon="inline-start" />
                                Parkleitsystem auf moers.de
                            </a>
                        </Button>
                    </div>
                    <p className="text-muted-foreground flex flex-wrap items-center gap-x-4 gap-y-1 text-sm sm:pl-14">
                        <a
                            href={`mailto:${cityContact.email}`}
                            className="hover:text-foreground underline-offset-4 hover:underline"
                        >
                            {cityContact.email}
                        </a>
                        <a
                            href={cityContact.phoneHref}
                            className="hover:text-foreground inline-flex items-center gap-1.5 underline-offset-4 hover:underline"
                        >
                            <Phone className="size-3.5" />
                            {cityContact.phone}
                        </a>
                    </p>
                </section>
            </div>
        </div>
    );
}
