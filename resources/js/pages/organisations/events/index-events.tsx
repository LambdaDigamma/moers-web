import { DefaultContainer } from '@/components/default-container';
import Heading from '@/components/heading';
import { SeoHead } from '@/components/seo-head';
import { Button } from '@/components/ui/button-catalyst';
import { default as AppLayout } from '@/layouts/app-layout';
import { EventRow } from '@/pages/events/event-row';
import OrganisationLayout from '@/pages/organisations/organisation-layout';
import React from 'react';
import Event = Modules.Events.Data.Event;
import Organisation = Modules.Management.Data.Organisation;

export const IndexEvents = ({
    organisation,
    events,
    canCreateEvents,
}: {
    organisation: Organisation;
    events: Paginator<Event>;
    canCreateEvents?: boolean;
}) => {
    return (
        <>
            <SeoHead
                title={`Veranstaltungen von ${organisation.name}`}
                description={`Kommende Veranstaltungen von ${organisation.name} in Moers und Umgebung.`}
            />
            <DefaultContainer className="flex flex-col gap-6 py-8">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <Heading
                        title="Veranstaltungen"
                        description={`Die Termine von ${organisation.name}.`}
                    />
                    {canCreateEvents && (
                        <div className="flex gap-4">
                            <Button>Neue erstellen</Button>
                        </div>
                    )}
                </div>

                <div>
                    <div className="divide-border border-border bg-card divide-y overflow-hidden rounded-xl border">
                        {events.data.length > 0 ? (
                            events.data.map((event) => (
                                <EventRow
                                    key={event.id}
                                    event={event}
                                />
                            ))
                        ) : (
                            <div className="py-12 text-center">
                                <p className="text-muted-foreground text-sm">Keine Veranstaltungen gefunden.</p>
                            </div>
                        )}
                    </div>
                </div>
            </DefaultContainer>
        </>
    );
};

IndexEvents.layout = (page: React.ReactNode) => (
    <AppLayout>
        <OrganisationLayout>{page}</OrganisationLayout>
    </AppLayout>
);

export default IndexEvents;
