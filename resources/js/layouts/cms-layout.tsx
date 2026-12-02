import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import { CmsSidebar } from '@/components/cms/cms-sidebar';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { type BreadcrumbItem } from '@/types';
import { type CmsSharedData } from '@/types/cms';
import { usePage } from '@inertiajs/react';
import { CircleCheck } from 'lucide-react';
import { type ReactNode } from 'react';

interface CmsLayoutProps {
    children: ReactNode;
    breadcrumbs?: BreadcrumbItem[];
}

/**
 * The frame of every /cms/{organisation} page: sidebar with the organisation
 * switcher and navigation, breadcrumbs and the flashed success message.
 */
export default function CmsLayout({ children, breadcrumbs = [] }: CmsLayoutProps) {
    const page = usePage<CmsSharedData>();
    const { cms } = page.props;
    const success = (page.flash as { success?: string } | undefined)?.success;

    return (
        <AppShell variant="sidebar">
            <CmsSidebar cms={cms} />
            <AppContent variant="sidebar">
                <AppSidebarHeader
                    breadcrumbs={[
                        { title: cms.organisation.name, href: route('cms.dashboard', { organisation: cms.organisation.slug }) },
                        ...breadcrumbs,
                    ]}
                />
                <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                    {success && (
                        <Alert>
                            <CircleCheck className="size-4" />
                            <AlertDescription>{success}</AlertDescription>
                        </Alert>
                    )}
                    {children}
                </div>
            </AppContent>
        </AppShell>
    );
}
