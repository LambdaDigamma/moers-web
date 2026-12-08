import { DefaultContainer } from '@/components/default-container';
import { OrganisationLogo } from '@/components/organisation-logo';
import { PrimaryRubbishStreetCard } from '@/components/primary-rubbish-street-card';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';
import { type MemberOrganisation } from '@/types/organisation-access';
import { Head, Link, usePage } from '@inertiajs/react';
import { CalendarRange, ChevronRight, CircleParking, Newspaper, Trash2, type LucideIcon } from 'lucide-react';

const shortcuts = (): { label: string; description: string; href: string; icon: LucideIcon }[] => [
    { label: 'Veranstaltungen', description: 'Was in Moers los ist', href: route('events.index'), icon: CalendarRange },
    { label: 'Parken', description: 'Freie Plätze in Echtzeit', href: route('parking-areas.index'), icon: CircleParking },
    { label: 'Nachrichten', description: 'Neues aus der Stadt', href: route('news.index'), icon: Newspaper },
    { label: 'Abfallkalender', description: 'Abfuhrtermine deiner Straße', href: route('rubbish.index'), icon: Trash2 },
];

export default function Dashboard({ memberOrganisations }: { memberOrganisations: MemberOrganisation[] }) {
    const { auth } = usePage<SharedData>().props;
    const firstName = auth.user.name.split(' ')[0];

    return (
        <AppLayout>
            <Head title="Übersicht" />
            <DefaultContainer className="flex flex-col gap-8 py-8 md:py-10">
                <div className="space-y-1">
                    <h1 className="font-display tracking-heading text-3xl font-semibold">Hallo, {firstName}</h1>
                    <p className="text-muted-foreground">Dein Überblick über Mein Moers.</p>
                </div>

                <div className="grid gap-6 lg:grid-cols-3">
                    <PrimaryRubbishStreetCard className="lg:col-span-2" />

                    <section
                        aria-labelledby="dashboard-organisations"
                        className="border-border bg-card text-card-foreground flex flex-col overflow-hidden rounded-xl border"
                    >
                        <header className="border-border flex items-center justify-between gap-4 border-b px-[22px] py-[18px]">
                            <h2
                                id="dashboard-organisations"
                                className="font-display tracking-title text-lg leading-[22px] font-semibold"
                            >
                                Deine Organisationen
                            </h2>
                            <Link
                                href={route('organisations.index')}
                                className="text-muted-foreground hover:text-foreground text-sm underline-offset-4 hover:underline"
                            >
                                Alle
                            </Link>
                        </header>
                        {memberOrganisations.length > 0 ? (
                            <ul className="divide-border divide-y">
                                {memberOrganisations.map((organisation) => (
                                    <li key={organisation.id}>
                                        <Link
                                            href={route('organisations.show', [organisation.slug])}
                                            className="hover:bg-muted focus-visible:bg-muted flex items-center gap-3 px-[22px] py-3.5 transition-colors focus-visible:outline-none"
                                        >
                                            <OrganisationLogo
                                                name={organisation.name}
                                                logoPath={organisation.logoPath}
                                                className="size-9 text-sm"
                                            />
                                            <span className="min-w-0 flex-1">
                                                <span className="block truncate text-sm font-semibold">{organisation.name}</span>
                                                <span className="text-muted-foreground block text-[13px]">{organisation.roleLabel}</span>
                                            </span>
                                            <ChevronRight className="text-muted-foreground size-4 shrink-0" />
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        ) : (
                            <div className="flex flex-1 flex-col items-start gap-3 px-[22px] py-5">
                                <p className="text-muted-foreground text-sm">
                                    Du bist noch in keiner Organisation. Lädt dich eine Organisation ein, findest du sie hier.
                                </p>
                                <Link
                                    href={route('organisations.index')}
                                    className="text-sm font-semibold underline-offset-4 hover:underline"
                                >
                                    Organisationen entdecken
                                </Link>
                            </div>
                        )}
                    </section>
                </div>

                <section
                    aria-labelledby="dashboard-shortcuts"
                    className="flex flex-col gap-4"
                >
                    <h2
                        id="dashboard-shortcuts"
                        className="font-display tracking-title text-lg font-semibold"
                    >
                        Schnellzugriff
                    </h2>
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        {shortcuts().map(({ label, description, href, icon: Icon }) => (
                            <Link
                                key={href}
                                href={href}
                                className="border-border bg-card hover:bg-muted focus-visible:outline-ring flex items-center gap-3 rounded-xl border p-4 transition-colors focus-visible:outline-2 focus-visible:outline-offset-2"
                            >
                                <span className="bg-muted text-foreground flex size-10 shrink-0 items-center justify-center rounded-lg">
                                    <Icon className="size-5" />
                                </span>
                                <span className="min-w-0">
                                    <span className="block text-sm font-semibold">{label}</span>
                                    <span className="text-muted-foreground block truncate text-[13px]">{description}</span>
                                </span>
                            </Link>
                        ))}
                    </div>
                </section>
            </DefaultContainer>
        </AppLayout>
    );
}
