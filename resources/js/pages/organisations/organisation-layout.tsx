import { DefaultContainer } from '@/components/default-container';
import { DetailHeader } from '@/components/detail-header';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import AppLayout from '@/layouts/app-layout';
import { OrganisationNavigation } from '@/pages/organisations/organisation-navigation';
import { type OrganisationAccessSharedData } from '@/types/organisation-access';
import { usePage } from '@inertiajs/react';
import { CircleCheck, UserRound } from 'lucide-react';
import { type ReactNode } from 'react';

/**
 * The header and tabs of every /organisations/{organisation} page, with the flashed success
 * message. The viewer's role decides which tabs appear.
 */
export default function OrganisationLayout({ children }: { children: ReactNode }) {
    const page = usePage<OrganisationAccessSharedData>();
    const { organisationAccess: access } = page.props;
    const { organisation } = access;
    const success = (page.flash as { success?: string } | undefined)?.success;

    return (
        <div>
            <DetailHeader
                content={
                    <div className="flex items-start gap-4 sm:items-center sm:gap-6">
                        <div className="border-border bg-muted size-14 shrink-0 overflow-hidden rounded-lg border sm:size-20">
                            {organisation.logoPath ? (
                                <img
                                    src={organisation.logoPath}
                                    alt={organisation.name}
                                    className="h-full w-full object-cover"
                                />
                            ) : (
                                <div className="flex h-full w-full items-center justify-center">
                                    <UserRound className="size-10 text-zinc-300 dark:text-zinc-700" />
                                </div>
                            )}
                        </div>
                        <div className="flex min-w-0 flex-col gap-2">
                            <h1 className="font-display tracking-heading text-foreground text-2xl leading-tight font-semibold sm:text-4xl">
                                {organisation.name}
                            </h1>
                            {organisation.description && <p className="text-muted-foreground line-clamp-2 max-w-2xl">{organisation.description}</p>}
                        </div>
                    </div>
                }
                actions={access.role && <Badge variant="secondary">{access.role.label}</Badge>}
                navigation={<OrganisationNavigation access={access} />}
            />
            {success && (
                <DefaultContainer className="pt-6">
                    <Alert>
                        <CircleCheck className="size-4" />
                        <AlertDescription>{success}</AlertDescription>
                    </Alert>
                </DefaultContainer>
            )}
            {children}
        </div>
    );
}

/**
 * A tab of an organisation's page: the app frame, the organisation's header
 * and tabs, and the page's content in the default container.
 */
export function OrganisationTabPage({ children }: { children: ReactNode }) {
    return (
        <AppLayout>
            <OrganisationLayout>
                <DefaultContainer className="flex flex-col gap-6 py-8">{children}</DefaultContainer>
            </OrganisationLayout>
        </AppLayout>
    );
}
