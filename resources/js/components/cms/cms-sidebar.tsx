import { cmsNavigation } from '@/components/cms/cms-navigation';
import { OrganisationSwitcher } from '@/components/cms/organisation-switcher';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarGroupLabel,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { type CmsContext } from '@/types/cms';
import { Link, usePage } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';

export function CmsSidebar({ cms }: { cms: CmsContext }) {
    const page = usePage();
    const groups = cmsNavigation(cms);
    const currentPath = page.url.split('?')[0];

    return (
        <Sidebar
            collapsible="icon"
            variant="inset"
        >
            <SidebarHeader>
                <OrganisationSwitcher cms={cms} />
            </SidebarHeader>

            <SidebarContent>
                {groups.map((group) => (
                    <SidebarGroup
                        key={group.title}
                        className="px-2 py-0"
                    >
                        <SidebarGroupLabel>{group.title}</SidebarGroupLabel>
                        <SidebarMenu>
                            {group.items.map((item) => (
                                <SidebarMenuItem key={item.url}>
                                    <SidebarMenuButton
                                        asChild
                                        isActive={currentPath === item.url}
                                        tooltip={item.title}
                                    >
                                        <Link
                                            href={item.url}
                                            prefetch
                                        >
                                            {item.icon && <item.icon />}
                                            <span>{item.title}</span>
                                        </Link>
                                    </SidebarMenuButton>
                                </SidebarMenuItem>
                            ))}
                        </SidebarMenu>
                    </SidebarGroup>
                ))}
            </SidebarContent>

            <SidebarFooter>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton
                            asChild
                            tooltip="Zur Website"
                        >
                            <Link href={route('dashboard')}>
                                <ArrowLeft />
                                <span>Zur Website</span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
