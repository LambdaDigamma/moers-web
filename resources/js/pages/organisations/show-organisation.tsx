import { DefaultContainer } from '@/components/default-container';
import { NewsPreview } from '@/components/news-preview';
import { SeoHead } from '@/components/seo-head';
import { default as AppLayout } from '@/layouts/app-layout';
import { EventRow } from '@/pages/events/event-row';
import OrganisationLayout from '@/pages/organisations/organisation-layout';
import { type HomeNewsPost } from '@/types/home';
import { Link } from '@inertiajs/react';
import { ChevronRight, Globe, Mail, MapPin, Phone, type LucideIcon } from 'lucide-react';
import React, { type ReactNode } from 'react';
import Event = Modules.Events.Data.Event;

type Contact = {
    email: string | null;
    phone: string | null;
    website_url: string | null;
    street: string | null;
    postcode: string | null;
    city: string | null;
};

type ShowOrganisationProps = {
    organisation: Modules.Management.Data.Organisation;
    contact: Contact;
    upcomingEvents: Event[];
    latestPosts: HomeNewsPost[];
};

function Section({ title, moreHref, moreLabel, children }: { title: string; moreHref?: string; moreLabel?: string; children: ReactNode }) {
    return (
        <section className="flex flex-col gap-4">
            <div className="flex items-baseline justify-between gap-4">
                <h2 className="font-display tracking-title text-foreground text-xl font-semibold">{title}</h2>
                {moreHref && (
                    <Link
                        href={moreHref}
                        className="text-muted-foreground hover:text-foreground inline-flex items-center gap-1 text-sm font-medium underline-offset-4 hover:underline"
                    >
                        {moreLabel}
                        <ChevronRight className="size-4" />
                    </Link>
                )}
            </div>
            {children}
        </section>
    );
}

function ContactRow({ icon: Icon, children }: { icon: LucideIcon; children: ReactNode }) {
    return (
        <li className="flex items-start gap-3">
            <Icon className="text-muted-foreground mt-0.5 size-4 shrink-0" />
            <span className="min-w-0 text-sm leading-5 break-words">{children}</span>
        </li>
    );
}

const linkClassName = 'text-foreground underline decoration-current/30 underline-offset-4 hover:decoration-current';

const ShowOrganisation = ({ organisation, contact, upcomingEvents, latestPosts }: ShowOrganisationProps) => {
    const address = [contact.street, [contact.postcode, contact.city].filter(Boolean).join(' ')].filter(Boolean).join(', ');
    const hasContact = Boolean(contact.email || contact.phone || contact.website_url || address);
    const description = organisation.description.trim();

    return (
        <>
            <SeoHead
                title={organisation.name}
                description={description || `${organisation.name} stellt sich vor und informiert über Angebote in Moers.`}
                imageUrl={organisation.logoPath}
            />
            <DefaultContainer className="grid gap-10 py-10 lg:grid-cols-[minmax(0,1fr)_320px] lg:gap-12">
                <div className="flex min-w-0 flex-col gap-12">
                    <Section title="Über uns">
                        <p className="text-muted-foreground max-w-3xl leading-7 whitespace-pre-line">
                            {description || `${organisation.name} hat noch keine Beschreibung hinterlegt.`}
                        </p>
                    </Section>

                    <Section
                        title="Nächste Veranstaltungen"
                        moreHref={route('organisations.events.index', { organisation: organisation.slug })}
                        moreLabel="Alle anzeigen"
                    >
                        {upcomingEvents.length > 0 ? (
                            <div className="divide-border border-border bg-card divide-y overflow-hidden rounded-xl border">
                                {upcomingEvents.map((event) => (
                                    <EventRow
                                        key={event.id}
                                        event={event}
                                    />
                                ))}
                            </div>
                        ) : (
                            <p className="border-border text-muted-foreground rounded-xl border border-dashed px-5 py-6 text-sm">
                                Gerade sind keine Veranstaltungen angekündigt.
                            </p>
                        )}
                    </Section>

                    {latestPosts.length > 0 && (
                        <Section
                            title="Neueste Beiträge"
                            moreHref={route('organisations.posts.index', { organisation: organisation.slug })}
                            moreLabel="Alle anzeigen"
                        >
                            <ul className="divide-border flex flex-col divide-y">
                                {latestPosts.map((post) => (
                                    <li
                                        key={post.id}
                                        className="py-5 first:pt-0 last:pb-0"
                                    >
                                        <NewsPreview
                                            post={post}
                                            variant="row"
                                            headingLevel={3}
                                        />
                                    </li>
                                ))}
                            </ul>
                        </Section>
                    )}
                </div>

                <aside className="flex flex-col gap-6 lg:pt-1">
                    <section className="border-border bg-card flex flex-col gap-4 rounded-xl border p-6">
                        <h2 className="text-foreground text-sm font-semibold">Kontakt</h2>
                        {hasContact ? (
                            <ul className="flex flex-col gap-3">
                                {address && <ContactRow icon={MapPin}>{address}</ContactRow>}
                                {contact.phone && (
                                    <ContactRow icon={Phone}>
                                        <a
                                            href={`tel:${contact.phone.replace(/[^0-9+]/g, '')}`}
                                            className={linkClassName}
                                        >
                                            {contact.phone}
                                        </a>
                                    </ContactRow>
                                )}
                                {contact.email && (
                                    <ContactRow icon={Mail}>
                                        <a
                                            href={`mailto:${contact.email}`}
                                            className={linkClassName}
                                        >
                                            {contact.email}
                                        </a>
                                    </ContactRow>
                                )}
                                {contact.website_url && (
                                    <ContactRow icon={Globe}>
                                        <a
                                            href={contact.website_url}
                                            target="_blank"
                                            rel="noreferrer"
                                            className={linkClassName}
                                        >
                                            {contact.website_url.replace(/^https?:\/\/(www\.)?/, '').replace(/\/$/, '')}
                                        </a>
                                    </ContactRow>
                                )}
                            </ul>
                        ) : (
                            <p className="text-muted-foreground text-sm">Keine Kontaktdaten hinterlegt.</p>
                        )}
                    </section>
                </aside>
            </DefaultContainer>
        </>
    );
};

ShowOrganisation.layout = (page: React.ReactNode) => (
    <AppLayout>
        <OrganisationLayout>{page}</OrganisationLayout>
    </AppLayout>
);

export default ShowOrganisation;
