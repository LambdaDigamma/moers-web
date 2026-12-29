import { DefaultContainer } from '@/components/default-container';
import { DefaultPagination } from '@/components/default-pagination';
import { PageHeader } from '@/components/page-header';
import { RubbishSource } from '@/components/rubbish-source';
import { RubbishStreetSearch } from '@/components/rubbish-street-search';
import { SeoHead } from '@/components/seo-head';
import AppLayout from '@/layouts/app-layout';
import { Link } from '@inertiajs/react';
import { Calendar, ChevronRight, Smartphone } from 'lucide-react';
import { ReactNode } from 'react';

type RubbishStreetListItem = {
    id: number;
    name: string;
    street_addition: string | null;
};

type RubbishIndexProps = {
    filters: {
        q: string;
    };
    streets: Paginator<RubbishStreetListItem>;
};

function RubbishIndex({ filters, streets }: RubbishIndexProps) {
    return (
        <>
            <SeoHead
                title="Abfallkalender für Moers"
                description="Finde die nächsten Abholtermine für deine Straße in Moers und nutze den Abfallkalender für Erinnerungen und Downloads."
            />

            <div className="bg-background min-h-screen">
                <PageHeader
                    badge="Entsorgungstermine"
                    title="Abfallkalender Moers"
                    description="Finde die nächsten Abholtermine für deine Straße. Gib dazu deinen Straßennamen in das Suchfeld ein."
                >
                    <div className="max-w-2xl">
                        <RubbishStreetSearch
                            initialQuery={filters.q}
                            initialResults={streets.data}
                            autoOpen={Boolean(filters.q)}
                        />
                    </div>
                </PageHeader>

                <DefaultContainer className="py-8 md:py-10">
                    <div className="space-y-8">
                        <div className="max-w-3xl">
                            <ul className="grid gap-3 sm:grid-cols-2">
                                <li className="border-border bg-muted flex gap-3 rounded-lg border px-4 py-3">
                                    <Smartphone className="text-muted-foreground mt-0.5 size-4 shrink-0" />
                                    <div>
                                        <h2 className="text-foreground text-sm font-semibold">Erinnerungen in der App</h2>
                                        <p className="text-muted-foreground mt-0.5 text-sm leading-6">
                                            Die App erinnert dich automatisch an die nächste Abholung.
                                        </p>
                                    </div>
                                </li>
                                <li className="border-border bg-muted flex gap-3 rounded-lg border px-4 py-3">
                                    <Calendar className="text-muted-foreground mt-0.5 size-4 shrink-0" />
                                    <div>
                                        <h2 className="text-foreground text-sm font-semibold">Kalender-Abo</h2>
                                        <p className="text-muted-foreground mt-0.5 text-sm leading-6">
                                            Abonniere alle Termine als iCal-Kalender für Outlook, Google oder Apple Kalender.
                                        </p>
                                    </div>
                                </li>
                            </ul>
                        </div>

                        <div className="space-y-4">
                            <h2 className="font-display tracking-heading text-foreground text-xl font-semibold">Alle Straßen</h2>

                            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                {streets.data.map((street) => (
                                    <Link
                                        key={street.id}
                                        href={route('rubbish.show', [street.id])}
                                        className="group border-border bg-card hover:bg-muted focus-visible:outline-ring flex items-center justify-between gap-3 rounded-lg border px-4 py-3 transition-colors focus-visible:outline-2 focus-visible:outline-offset-4"
                                    >
                                        <div className="min-w-0">
                                            <div className="text-foreground truncate font-medium">{street.name}</div>
                                            {street.street_addition && (
                                                <div className="text-muted-foreground truncate text-xs">{street.street_addition}</div>
                                            )}
                                        </div>
                                        <ChevronRight className="text-muted-foreground size-[18px] shrink-0 transition-transform group-hover:translate-x-0.5" />
                                    </Link>
                                ))}
                            </div>

                            <div className="pt-4">
                                <DefaultPagination paginator={streets} />
                            </div>
                        </div>
                    </div>
                    <RubbishSource className="mt-8" />
                </DefaultContainer>
            </div>
        </>
    );
}

RubbishIndex.layout = (page: ReactNode) => <AppLayout children={page} />;

export default RubbishIndex;
