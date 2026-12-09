import { DefaultContainer } from '@/components/default-container';
import { DefaultPagination } from '@/components/default-pagination';
import { IsolatedSearchField } from '@/components/isolated-search-field';
import { OrganisationLogo } from '@/components/organisation-logo';
import { PageHeader } from '@/components/page-header';
import { SeoHead } from '@/components/seo-head';
import { Button } from '@/components/ui/button';
import { Card, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Empty, EmptyContent, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from '@/components/ui/empty';
import AppLayout from '@/layouts/app-layout';
import { type MemberOrganisation } from '@/types/organisation-access';
import { Link, router } from '@inertiajs/react';
import { Plus, Search } from 'lucide-react';
import { ReactNode, useEffect, useState } from 'react';
import { useDebounce } from 'use-debounce';
import Organisation = Modules.Management.Data.Organisation;

interface Props {
    organisations: Paginator<Organisation>;
    filters: {
        search: string;
    };
    memberOrganisations: MemberOrganisation[];
    canCreate: boolean;
}

const OrganisationsIndex = ({ organisations, filters, memberOrganisations, canCreate }: Props) => {
    const [search, setSearch] = useState(filters.search || '');
    const [debouncedSearch] = useDebounce(search, 300);

    useEffect(() => {
        if (debouncedSearch !== filters.search) {
            router.get(route('organisations.index'), { search: debouncedSearch }, { preserveState: true, replace: true });
        }
    }, [debouncedSearch, filters.search]);

    return (
        <>
            <SeoHead
                title="Organisationen in Moers"
                description="Entdecke Vereine, Initiativen und Organisationen in Moers und finde passende Ansprechpartner und Angebote."
            />

            <div className="bg-background min-h-screen">
                <PageHeader
                    badge="Community-Netzwerk"
                    title="Partner & Organisationen"
                    description="Entdecke Vereine, Initiativen und Organisationen in Moers – vom Sportverein bis zur Kulturinitiative."
                    actions={
                        canCreate && (
                            <Button asChild>
                                <Link href={route('organisations.create')}>
                                    <Plus data-icon="inline-start" />
                                    Organisation hinzufügen
                                </Link>
                            </Button>
                        )
                    }
                >
                    <IsolatedSearchField
                        containerClassName="max-w-md"
                        aria-label="Organisationen suchen"
                        placeholder="Nach Namen oder Beschreibung suchen..."
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                    />
                </PageHeader>

                <DefaultContainer className="flex flex-col gap-8 py-8 md:py-10">
                    {memberOrganisations.length > 0 && (
                        <section
                            aria-labelledby="member-organisations"
                            className="flex flex-col gap-4"
                        >
                            <h2
                                id="member-organisations"
                                className="font-display tracking-heading text-xl font-semibold"
                            >
                                Deine Organisationen
                            </h2>
                            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                {memberOrganisations.map((organisation) => (
                                    <Link
                                        key={organisation.id}
                                        href={route('organisations.show', [organisation.slug])}
                                        className="group focus-visible:outline-ring rounded-xl focus-visible:outline-2 focus-visible:outline-offset-4"
                                    >
                                        <Card className="group-hover:bg-muted h-full py-4 transition-colors">
                                            <CardHeader className="flex-row items-center gap-3 px-4">
                                                <OrganisationLogo
                                                    name={organisation.name}
                                                    logoPath={organisation.logoPath}
                                                    className="size-10 text-sm"
                                                />
                                                <div className="flex min-w-0 flex-col gap-1">
                                                    <CardTitle className="truncate leading-snug group-hover:underline">{organisation.name}</CardTitle>
                                                    <CardDescription>{organisation.roleLabel}</CardDescription>
                                                </div>
                                            </CardHeader>
                                        </Card>
                                    </Link>
                                ))}
                            </div>
                        </section>
                    )}
                    {organisations.data.length > 0 ? (
                        <section
                            aria-labelledby="all-organisations"
                            className="flex flex-col gap-4"
                        >
                            <h2
                                id="all-organisations"
                                className={memberOrganisations.length > 0 ? 'font-display tracking-heading text-xl font-semibold' : 'sr-only'}
                            >
                                Alle Organisationen
                            </h2>
                            <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                                {organisations.data.map((org) => (
                                    <Link
                                        key={org.id}
                                        href={route('organisations.show', [org.slug])}
                                        className="group focus-visible:outline-ring rounded-xl focus-visible:outline-2 focus-visible:outline-offset-4"
                                    >
                                        <Card className="group-hover:bg-muted h-full py-5 transition-colors">
                                            <CardHeader className="flex-row items-start gap-4 px-5">
                                                <OrganisationLogo
                                                    name={org.name}
                                                    logoPath={org.logoPath}
                                                    className="size-11 text-base"
                                                />
                                                <div className="flex min-w-0 flex-1 flex-col gap-1.5">
                                                    <CardTitle>
                                                        <h3 className="font-display tracking-title line-clamp-2 text-lg leading-snug group-hover:underline">
                                                            {org.name}
                                                        </h3>
                                                    </CardTitle>
                                                    <CardDescription className="line-clamp-2 leading-6">
                                                        {org.description || 'Noch keine Beschreibung hinterlegt.'}
                                                    </CardDescription>
                                                </div>
                                            </CardHeader>
                                        </Card>
                                    </Link>
                                ))}
                            </div>
                        </section>
                    ) : (
                        <Empty>
                            <EmptyHeader>
                                <EmptyMedia variant="icon">
                                    <Search />
                                </EmptyMedia>
                                <EmptyTitle>Keine Organisationen gefunden</EmptyTitle>
                                <EmptyDescription>
                                    {search ? `Deine Suche nach "${search}" ergab keine Treffer.` : 'Es wurden noch keine Organisationen angelegt.'}
                                </EmptyDescription>
                            </EmptyHeader>
                            {search && (
                                <EmptyContent>
                                    <Button
                                        variant="outline"
                                        onClick={() => setSearch('')}
                                    >
                                        Suche zurücksetzen
                                    </Button>
                                </EmptyContent>
                            )}
                        </Empty>
                    )}

                    <DefaultPagination paginator={organisations} />
                </DefaultContainer>
            </div>
        </>
    );
};

OrganisationsIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;

export default OrganisationsIndex;
