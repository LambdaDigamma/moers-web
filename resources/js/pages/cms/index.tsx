import { DefaultContainer } from '@/components/default-container';
import Heading from '@/components/heading';
import { Card, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Empty, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from '@/components/ui/empty';
import AppLayout from '@/layouts/app-layout';
import { type CmsOrganisationSummary } from '@/types/cms';
import { Head, Link } from '@inertiajs/react';
import { Building2 } from 'lucide-react';

interface CmsIndexProps {
    organisations: CmsOrganisationSummary[];
}

export default function CmsIndex({ organisations }: CmsIndexProps) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Redaktion', href: route('cms.index') }]}>
            <Head title="Redaktion" />

            <DefaultContainer className="py-8">
                <Heading
                    title="Redaktion"
                    description="Wähle die Organisation, deren Inhalte du verwalten möchtest."
                />

                {organisations.length === 0 ? (
                    <Empty className="border">
                        <EmptyHeader>
                            <EmptyMedia variant="icon">
                                <Building2 />
                            </EmptyMedia>
                            <EmptyTitle>Noch keine Organisation</EmptyTitle>
                            <EmptyDescription>
                                Du bist noch kein Mitglied einer Organisation. Bitte eine Inhaberin oder einen Inhaber, dich einzuladen.
                            </EmptyDescription>
                        </EmptyHeader>
                    </Empty>
                ) : (
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {organisations.map((organisation) => (
                            <Link
                                key={organisation.id}
                                href={route('cms.dashboard', { organisation: organisation.slug })}
                                className="focus-visible:ring-ring rounded-xl focus-visible:ring-2 focus-visible:outline-none"
                            >
                                <Card className="hover:bg-accent h-full transition-colors">
                                    <CardHeader>
                                        <CardTitle>{organisation.name}</CardTitle>
                                        <CardDescription>{organisation.roleLabel ?? 'Plattform-Admin'}</CardDescription>
                                    </CardHeader>
                                </Card>
                            </Link>
                        ))}
                    </div>
                )}
            </DefaultContainer>
        </AppLayout>
    );
}
