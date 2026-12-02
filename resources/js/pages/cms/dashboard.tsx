import Heading from '@/components/heading';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import CmsLayout from '@/layouts/cms-layout';
import { type CmsSharedData } from '@/types/cms';
import { Head, usePage } from '@inertiajs/react';

interface CmsDashboardProps {
    memberCount: number;
}

export default function CmsDashboard({ memberCount }: CmsDashboardProps) {
    const { cms } = usePage<CmsSharedData>().props;

    return (
        <CmsLayout>
            <Head title={`Übersicht · ${cms.organisation.name}`} />

            <Heading
                title={cms.organisation.name}
                description="Hier verwaltest du die Inhalte deiner Organisation."
            />

            <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                <Card>
                    <CardHeader>
                        <CardDescription>Deine Rolle</CardDescription>
                        <CardTitle>{cms.role?.label ?? (cms.isPlatformAdmin ? 'Plattform-Admin' : '–')}</CardTitle>
                    </CardHeader>
                    {cms.role && (
                        <CardContent>
                            <p className="text-muted-foreground text-sm">{cms.role.description}</p>
                        </CardContent>
                    )}
                </Card>
                <Card>
                    <CardHeader>
                        <CardDescription>Mitglieder</CardDescription>
                        <CardTitle className="text-3xl tabular-nums">{memberCount}</CardTitle>
                    </CardHeader>
                </Card>
            </div>
        </CmsLayout>
    );
}
