import { Head } from '@inertiajs/react';

import AppearanceTabs from '@/components/appearance-tabs';
import HeadingSmall from '@/components/heading-small';
import { type BreadcrumbItem } from '@/types';

import { DefaultContainer } from '@/components/default-container';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Darstellung',
        href: '/settings/appearance',
    },
];

export default function Appearance() {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Darstellung" />

            <DefaultContainer>
                <SettingsLayout>
                    <div className="space-y-6">
                        <HeadingSmall
                            title="Darstellung"
                            description="Wähle, ob Mein Moers hell, dunkel oder wie dein Gerät erscheint."
                        />
                        <AppearanceTabs />
                    </div>
                </SettingsLayout>
            </DefaultContainer>
        </AppLayout>
    );
}
