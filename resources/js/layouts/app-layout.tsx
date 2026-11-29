import { AppFooter } from '@/components/app-footer';
import { AppHeader, type AppHeaderVariant } from '@/components/app-header';
import { type BreadcrumbItem } from '@/types';
import { type ReactNode } from 'react';

interface AppLayoutProps {
    children: ReactNode;
    breadcrumbs?: BreadcrumbItem[];
    headerVariant?: AppHeaderVariant;
}

export default function AppLayout({ children, breadcrumbs, headerVariant }: AppLayoutProps) {
    return (
        <div className="relative flex min-h-screen w-full flex-col">
            <AppHeader
                breadcrumbs={breadcrumbs}
                variant={headerVariant}
            />
            <main className="bg-background flex w-full min-w-0 flex-1 flex-col">{children}</main>
            <AppFooter />
        </div>
    );
}
