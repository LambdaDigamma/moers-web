import { EditEventHeader } from '@/pages/events/edit-event-header';
import { type BreadcrumbItem } from '@/types';
import { type ReactNode } from 'react';

interface EditEventLayoutProps {
    children: ReactNode;
    breadcrumbs?: BreadcrumbItem[];
}

export default ({ children, ...props }: EditEventLayoutProps) => {
    return (
        <div {...props}>
            <EditEventHeader></EditEventHeader>
            {children}
        </div>
    );
};
